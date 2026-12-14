<?php
/*
 * SELHOMES — secure image upload and storage.
 * Only JPEG, PNG and WebP are accepted. Each file is checked by size,
 * name, detected MIME type and real dimensions BEFORE decoding, then
 * decoded and re-encoded with GD into fresh WebP files. Re-encoding drops
 * EXIF/GPS metadata and anything hidden in the original bytes. Files get
 * random names in fixed folders outside the web root.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with image validation, compression, watermarking and secure storage.
 * Human contribution (as reported): Established property photography requirements, image presentation and watermark preferences.
 */

declare(strict_types=1);

const IMAGE_MAX_FILES = 10;
const IMAGE_MAX_BYTES = 3 * 1024 * 1024;       // 3 MB per photo
const IMAGE_MAX_TOTAL = 30 * 1024 * 1024;      // 30 MB per request
const IMAGE_MAX_SIDE = 6000;
const IMAGE_MAX_PIXELS = 24_000_000;
const IMAGE_ALLOWED = ['image/jpeg' => IMAGETYPE_JPEG, 'image/png' => IMAGETYPE_PNG, 'image/webp' => IMAGETYPE_WEBP];
const IMAGE_SIZES = ['full' => 1600, 'thumb' => 640];

/** Storage folder for a kind of image: 'listing' (published photos) or 'private' (seller uploads). */
function image_dir(string $kind): string
{
    return match ($kind) {
        'listing' => storage_path('listing-images'),
        'private' => storage_path('private-uploads'),
        default => throw new InvalidArgumentException('Unknown image kind'),
    };
}

/**
 * Full path for a stored image. The key must be 32 lowercase hex characters
 * and the size one of two fixed words, so no path traversal is possible.
 */
function image_file(string $kind, string $key, string $size): ?string
{
    if (!preg_match('/^[a-f0-9]{32}$/', $key) || !isset(IMAGE_SIZES[$size])) {
        return null;
    }
    $path = image_dir($kind) . '/' . $key . '-' . $size . '.webp';
    // Refuse symlinks even inside our own folder.
    return is_file($path) && !is_link($path) ? $path : null;
}

/** Turn PHP's $_FILES['x'] arrays into a simple list, dropping empty slots. */
function uploaded_files(string $field): array
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field]['name'] ?? null)) {
        return [];
    }
    $files = [];
    foreach ($_FILES[$field]['name'] as $i => $name) {
        if (!is_string($name) || ($_FILES[$field]['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $files[] = [
            'name' => $name,
            'tmp_name' => (string) $_FILES[$field]['tmp_name'][$i],
            'size' => (int) $_FILES[$field]['size'][$i],
            'error' => (int) $_FILES[$field]['error'][$i],
        ];
    }
    return $files;
}

/**
 * Check a batch of uploads without decoding them. Returns an error message
 * or null if all files may be processed.
 */
function check_upload_batch(array $files, int $alreadyStored = 0): ?string
{
    if (count($files) + $alreadyStored > IMAGE_MAX_FILES) {
        return 'You can upload at most ' . IMAGE_MAX_FILES . ' photos.';
    }
    $total = 0;
    foreach ($files as $file) {
        $name = $file['name'];
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > IMAGE_MAX_BYTES) {
            return "“{$name}” is larger than 3 MB.";
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return "“{$name}” did not upload completely. Please try again.";
        }
        // Exactly one extension, and it must be an image type. Blocks shell.php.jpg and photo.svg.
        if (!preg_match('/^[^.\/\\\\]+\.(jpe?g|png|webp)$/i', $name)) {
            return "“{$name}” must be a JPG, PNG or WebP photo with a simple file name.";
        }
        $total += $file['size'];
    }
    return $total > IMAGE_MAX_TOTAL ? 'The photos together are larger than 30 MB.' : null;
}

/**
 * Validate one file and store clean full-size and thumbnail WebP copies.
 * Returns the metadata row to insert. Throws RuntimeException with a
 * user-safe message on rejection.
 */
function store_image(string $tmpPath, string $kind, bool $requireUploaded = true): array
{
    if ($requireUploaded && !is_uploaded_file($tmpPath)) {
        throw new RuntimeException('The upload could not be verified.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpPath) ?: '';
    if (!isset(IMAGE_ALLOWED[$mime])) {
        throw new RuntimeException('Only JPG, PNG and WebP photos are accepted.');
    }
    // getimagesize reads only the header, so huge images are rejected before decoding.
    $info = @getimagesize($tmpPath);
    if ($info === false || $info[2] !== IMAGE_ALLOWED[$mime]) {
        throw new RuntimeException('That file is not a valid image.');
    }
    [$width, $height] = $info;
    if ($width < 1 || $height < 1 || $width > IMAGE_MAX_SIDE || $height > IMAGE_MAX_SIDE || $width * $height > IMAGE_MAX_PIXELS) {
        throw new RuntimeException('Photos must be at most 6000 × 6000 pixels (24 megapixels).');
    }

    $previousLimit = ini_get('memory_limit');
    ini_set('memory_limit', '384M');
    set_time_limit(30);
    try {
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmpPath),
            'image/png' => @imagecreatefrompng($tmpPath),
            'image/webp' => @imagecreatefromwebp($tmpPath),
        };
        if (!$image instanceof GdImage) {
            throw new RuntimeException('That image is damaged and could not be read.');
        }
        if ($mime === 'image/jpeg') {
            $image = apply_exif_orientation($image, $tmpPath);
        }

        $meta = write_image_variants($image, $kind);
        imagedestroy($image);
        return $meta;
    } finally {
        ini_set('memory_limit', (string) $previousLimit);
    }
}

/**
 * Write the full-size and thumbnail WebP files for a decoded image under a
 * new random key. Listing photos get the SELHOMES watermark; private seller
 * uploads do not. Returns the metadata row to insert.
 */
function write_image_variants(GdImage $image, string $kind): array
{
    $key = bin2hex(random_bytes(16));
    $dir = image_dir($kind);
    $written = [];
    $meta = ['key' => $key, 'mime' => 'image/webp'];
    try {
        foreach (IMAGE_SIZES as $size => $maxSide) {
            $resized = resize_to_fit($image, $maxSide);
            if ($resized === $image) {
                $resized = copy_image($image); // never watermark the source twice
            }
            if ($kind === 'listing') {
                apply_watermark($resized);
            }
            $target = "$dir/$key-$size.webp";
            $temp = $target . '.part';
            if (!imagewebp($resized, $temp, 82)) {
                throw new RuntimeException('The photo could not be saved. Please try again later.');
            }
            rename($temp, $target); // atomic within the same folder
            chmod($target, 0640);
            $written[] = $target;
            if ($size === 'full') {
                $meta += ['bytes' => (int) filesize($target), 'width' => imagesx($resized), 'height' => imagesy($resized)];
            }
            imagedestroy($resized);
        }
    } catch (Throwable $e) {
        foreach ($written as $path) {
            @unlink($path);
        }
        @unlink("$dir/$key-full.webp.part");
        @unlink("$dir/$key-thumb.webp.part");
        throw $e instanceof RuntimeException ? $e : new RuntimeException('The photo could not be saved. Please try again later.');
    }
    return $meta;
}

function copy_image(GdImage $image): GdImage
{
    $copy = imagecreatetruecolor(imagesx($image), imagesy($image));
    imagealphablending($copy, false);
    imagesavealpha($copy, true);
    imagecopy($copy, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
    return $copy;
}

/**
 * Stamp the SELHOMES logo watermark across the CENTRE of the photo (about
 * 60% of its width) so it cannot be cropped off. app/watermark.png is the
 * supplied round logo with its background removed, lettering lightened and
 * transparency already applied (faint but visible).
 */
function apply_watermark(GdImage $image): void
{
    static $mark = null;
    $path = __DIR__ . '/watermark.png';
    if ($mark === null) {
        $mark = is_file($path) ? imagecreatefrompng($path) : false;
    }
    if (!$mark instanceof GdImage) {
        return;
    }
    $w = imagesx($image);
    $h = imagesy($image);
    $targetW = (int) round($w * 0.6);
    $targetH = (int) round($targetW * imagesy($mark) / imagesx($mark));
    if ($targetH > $h * 0.8) { // very wide/short photos: fit by height instead
        $targetH = (int) round($h * 0.8);
        $targetW = (int) round($targetH * imagesx($mark) / imagesy($mark));
    }
    if ($targetW < 40) {
        return; // too small to carry a watermark
    }
    $scaled = imagecreatetruecolor($targetW, $targetH);
    imagealphablending($scaled, false);
    imagesavealpha($scaled, true);
    imagefill($scaled, 0, 0, imagecolorallocatealpha($scaled, 0, 0, 0, 127));
    imagecopyresampled($scaled, $mark, 0, 0, 0, 0, $targetW, $targetH, imagesx($mark), imagesy($mark));
    imagealphablending($image, true);
    imagecopy($image, $scaled, intdiv($w - $targetW, 2), intdiv($h - $targetH, 2), 0, 0, $targetW, $targetH);
    imagedestroy($scaled);
}

/** Rotate camera photos the right way up before the EXIF data is discarded. */
function apply_exif_orientation(GdImage $image, string $path): GdImage
{
    if (!function_exists('exif_read_data')) {
        return $image;
    }
    $exif = @exif_read_data($path);
    $angle = match ((int) ($exif['Orientation'] ?? 1)) {
        3 => 180, 6 => -90, 8 => 90, default => 0,
    };
    if ($angle === 0) {
        return $image;
    }
    $rotated = imagerotate($image, $angle, 0);
    if ($rotated instanceof GdImage) {
        imagedestroy($image);
        return $rotated;
    }
    return $image;
}

function resize_to_fit(GdImage $image, int $maxSide): GdImage
{
    $w = imagesx($image);
    $h = imagesy($image);
    if (max($w, $h) <= $maxSide) {
        return $image;
    }
    $scale = $maxSide / max($w, $h);
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $out = imagecreatetruecolor($nw, $nh);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagecopyresampled($out, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);
    return $out;
}

function delete_image_files(string $kind, string $key): void
{
    if (!preg_match('/^[a-f0-9]{32}$/', $key)) {
        return;
    }
    foreach (array_keys(IMAGE_SIZES) as $size) {
        $path = image_dir($kind) . "/$key-$size.webp";
        if (is_file($path) && !is_link($path)) {
            unlink($path);
        }
    }
}

/**
 * Make a public listing photo from an approved private seller photo: decode
 * the private copy and write new watermarked files under a NEW key.
 * The private original is left untouched. Returns the metadata row.
 */
function copy_private_to_listing(string $privateKey): array
{
    $source = image_file('private', $privateKey, 'full');
    $image = $source !== null ? @imagecreatefromwebp($source) : false;
    if (!$image instanceof GdImage) {
        throw new RuntimeException('A seller photo could not be copied.');
    }
    try {
        return write_image_variants($image, 'listing');
    } finally {
        imagedestroy($image);
    }
}

/** Send a stored image with safe headers. Callers do the authorisation first. */
function send_image_file(string $path, bool $public): never
{
    header('Content-Type: image/webp');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: inline');
    header($public ? 'Cache-Control: public, max-age=86400' : 'Cache-Control: private, no-store');
    readfile($path);
    exit;
}

/** Add uploaded photos to a listing (staff). Returns list of error messages. */
function add_listing_images(int $propertyId, array $files, int $staffId): array
{
    $existing = (int) db_value('SELECT COUNT(*) FROM property_images WHERE property_id = ?', [$propertyId]);
    $batchError = check_upload_batch($files, $existing);
    if ($batchError) {
        return [$batchError];
    }
    $stored = [];
    $errors = [];
    foreach ($files as $file) {
        try {
            $meta = store_image($file['tmp_name'], 'listing');
            $meta['alt'] = mb_substr(pathinfo($file['name'], PATHINFO_FILENAME), 0, 120);
            $stored[] = $meta;
        } catch (RuntimeException $e) {
            $errors[] = "“{$file['name']}”: " . $e->getMessage();
        }
    }
    if ($errors) {
        foreach ($stored as $meta) {
            delete_image_files('listing', $meta['key']);
        }
        return $errors;
    }
    try {
        db_transaction(function (PDO $pdo) use ($propertyId, $stored, $staffId) {
            $pdo->prepare('SELECT id FROM properties WHERE id = ? FOR UPDATE')->execute([$propertyId]);
            $next = (int) $pdo->query('SELECT COALESCE(MAX(sort_order) + 1, 0) FROM property_images WHERE property_id = ' . (int) $propertyId)->fetchColumn();
            $insert = $pdo->prepare(
                'INSERT INTO property_images (property_id, storage_key, mime, byte_size, width, height, alt_text, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($stored as $meta) {
                $insert->execute([$propertyId, $meta['key'], $meta['mime'], $meta['bytes'], $meta['width'], $meta['height'], $meta['alt'], $next++]);
            }
            $pdo->prepare('UPDATE properties SET version = version + 1, updated_by = ? WHERE id = ?')->execute([$staffId, $propertyId]);
        });
    } catch (Throwable $e) {
        // Database failed: remove the files so no orphans are left behind.
        foreach ($stored as $meta) {
            delete_image_files('listing', $meta['key']);
        }
        throw $e;
    }
    return [];
}

/** Rewrite sort_order 0..n-1 in the given order (two passes avoid unique-key clashes). */
function renumber_images(PDO $pdo, int $propertyId, array $orderedIds): void
{
    $pdo->prepare('UPDATE property_images SET sort_order = sort_order + 1000 WHERE property_id = ?')->execute([$propertyId]);
    $update = $pdo->prepare('UPDATE property_images SET sort_order = ? WHERE id = ? AND property_id = ?');
    foreach (array_values($orderedIds) as $position => $id) {
        $update->execute([$position, $id, $propertyId]);
    }
}

/** Move one image: 'up', 'down' or 'first' (cover). */
function move_listing_image(int $propertyId, int $imageId, string $direction, int $staffId): void
{
    db_transaction(function (PDO $pdo) use ($propertyId, $imageId, $direction, $staffId) {
        $pdo->prepare('SELECT id FROM properties WHERE id = ? FOR UPDATE')->execute([$propertyId]);
        $stmt = $pdo->prepare('SELECT id FROM property_images WHERE property_id = ? ORDER BY sort_order');
        $stmt->execute([$propertyId]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $pos = array_search($imageId, $ids, true);
        if ($pos === false) {
            throw new HttpError(404);
        }
        $swap = match ($direction) {
            'up' => $pos - 1, 'down' => $pos + 1, 'first' => 0, default => $pos,
        };
        if ($swap < 0 || $swap >= count($ids) || $swap === $pos) {
            return;
        }
        if ($direction === 'first') {
            array_splice($ids, $pos, 1);
            array_unshift($ids, $imageId);
        } else {
            [$ids[$pos], $ids[$swap]] = [$ids[$swap], $ids[$pos]];
        }
        renumber_images($pdo, $propertyId, $ids);
        $pdo->prepare('UPDATE properties SET version = version + 1, updated_by = ? WHERE id = ?')->execute([$staffId, $propertyId]);
    });
}

/** Delete an image. A published listing must keep at least one photo. */
function delete_listing_image(int $propertyId, int $imageId, int $staffId): ?string
{
    $key = db_transaction(function (PDO $pdo) use ($propertyId, $imageId, $staffId) {
        $lock = $pdo->prepare('SELECT publication_status FROM properties WHERE id = ? FOR UPDATE');
        $lock->execute([$propertyId]);
        $status = $lock->fetchColumn();
        $row = $pdo->prepare('SELECT storage_key FROM property_images WHERE id = ? AND property_id = ?');
        $row->execute([$imageId, $propertyId]);
        $key = $row->fetchColumn();
        if ($key === false) {
            throw new HttpError(404);
        }
        $count = $pdo->prepare('SELECT COUNT(*) FROM property_images WHERE property_id = ?');
        $count->execute([$propertyId]);
        if ($status === 'published' && (int) $count->fetchColumn() <= 1) {
            return null;
        }
        $pdo->prepare('DELETE FROM property_images WHERE id = ?')->execute([$imageId]);
        $remaining = $pdo->prepare('SELECT id FROM property_images WHERE property_id = ? ORDER BY sort_order');
        $remaining->execute([$propertyId]);
        renumber_images($pdo, $propertyId, array_map('intval', $remaining->fetchAll(PDO::FETCH_COLUMN)));
        $pdo->prepare('UPDATE properties SET version = version + 1, updated_by = ? WHERE id = ?')->execute([$staffId, $propertyId]);
        return $key;
    });
    if ($key === null) {
        return 'A published listing must keep at least one photo. Unpublish it first or upload another photo.';
    }
    // Files are removed only after the database change committed.
    delete_image_files('listing', $key);
    return null;
}
