<?php
/*
 * SELHOMES — load SYNTHETIC sample listings for local development, testing
 * and the lecturer demo. Refuses to run in production (local, test and staging only).
 *   php tools/seed-test.php
 * Listing text comes from the old static site's demo data
 * (tests/fixtures/sample-listings.json). Photos are generated placeholders
 * labelled "SAMPLE". Never run against the production database.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with inserting synthetic testing data into the database.
 * Human contribution (as reported): Established sample property information requirements and relevant testing scenarios.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';

if (!app_env_is('local', 'test', 'staging')) {
    fwrite(STDERR, "Refusing to seed: APP_ENV must be local, test or staging (it is " . config('APP_ENV') . ").\n");
    exit(1);
}
if (db_value('SELECT COUNT(*) FROM properties') > 0) {
    fwrite(STDERR, "Properties already exist; seed skipped.\n");
    exit(0);
}

// A disabled, password-less account owns the sample data (it can never log in).
db_run("INSERT IGNORE INTO staff (email, display_name, role, status) VALUES ('sample-data@example.invalid', 'Sample data (synthetic)', 'property_manager', 'disabled')");
$ownerId = (int) db_value("SELECT id FROM staff WHERE email = 'sample-data@example.invalid'");

/** Draw a simple labelled placeholder photo with GD. */
function placeholder_photo(string $label, int $variant): string
{
    $w = 1600;
    $h = 1050;
    $img = imagecreatetruecolor($w, $h);
    $palettes = [[12, 24, 43, 42, 78, 128], [22, 42, 71, 120, 90, 60], [16, 33, 56, 60, 110, 90], [6, 14, 26, 160, 80, 40]];
    [$r1, $g1, $b1, $r2, $g2, $b2] = $palettes[$variant % 4];
    for ($y = 0; $y < $h; $y++) {
        $t = $y / $h;
        $c = imagecolorallocate($img, (int) ($r1 + ($r2 - $r1) * $t), (int) ($g1 + ($g2 - $g1) * $t), (int) ($b1 + ($b2 - $b1) * $t));
        imageline($img, 0, $y, $w, $y, $c);
    }
    $white = imagecolorallocatealpha($img, 255, 255, 255, 60);
    $orange = imagecolorallocate($img, 242, 95, 34);
    // simple building silhouette
    imagefilledrectangle($img, 420, 520, 1180, 900, $white);
    imagefilledpolygon($img, [380, 540, 800, 300, 1220, 540], $white);
    imagefilledrectangle($img, 740, 700, 860, 900, $orange);
    imagefilledrectangle($img, 0, 900, $w, $h, imagecolorallocate($img, 30, 50, 40));
    $font = 5;
    $text = 'SAMPLE PHOTO - ' . strtoupper(substr($label, 0, 40));
    $scale = imagecreatetruecolor(imagefontwidth($font) * strlen($text), imagefontheight($font));
    imagefill($scale, 0, 0, imagecolorallocate($scale, 6, 14, 26));
    imagestring($scale, $font, 0, 0, $text, imagecolorallocate($scale, 255, 255, 255));
    $tw = imagesx($scale) * 4;
    imagecopyresized($img, $scale, (int) (($w - $tw) / 2), 120, 0, 0, $tw, imagesy($scale) * 4, imagesx($scale), imagesy($scale));
    $path = tempnam(storage_path('tmp'), 'seed');
    imagejpeg($img, $path, 85);
    imagedestroy($img);
    imagedestroy($scale);
    return $path;
}

$listings = json_decode((string) file_get_contents(APP_ROOT . '/tests/fixtures/sample-listings.json'), true);
$categories = array_column(categories(), 'id', 'name');
$communities = array_column(communities(), 'id', 'name');
foreach ($listings as $n => $l) {
    $id = create_property([
        'category_id' => (int) $categories[$l['category']], 'community_id' => (int) $communities[$l['community']],
        'title' => $l['title'], 'property_type' => $l['type'], 'location_detail' => $l['location'],
        'description' => $l['description'], 'price' => $l['price'], 'currency' => $l['currency'],
        'bedrooms' => $l['beds'], 'bathrooms' => $l['baths'] === null ? null : (string) $l['baths'],
        'size_value' => $l['size_value'], 'size_unit' => $l['size_unit'], 'availability' => 'available',
        'features' => $l['features'],
    ], $ownerId);
    for ($i = 0; $i < min(3, $l['photos']); $i++) {
        $tmp = placeholder_photo($l['type'], $n + $i);
        $meta = store_image($tmp, 'listing', false);
        unlink($tmp);
        db_run(
            'INSERT INTO property_images (property_id, storage_key, mime, byte_size, width, height, alt_text, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $meta['key'], $meta['mime'], $meta['bytes'], $meta['width'], $meta['height'], 'Sample photo ' . ($i + 1) . ' of ' . $l['title'], $i]
        );
    }
    // "New" listings get a recent published_at; others an older one.
    $age = $l['new'] ? 3 + $n : 60 + $n;
    db_run(
        "UPDATE properties SET publication_status = 'published', featured = ?, published_at = UTC_TIMESTAMP() - INTERVAL ? DAY WHERE id = ?",
        [$l['featured'] ? 1 : 0, $age, $id]
    );
    echo "Seeded: {$l['title']}\n";
}
echo "Done. These are SYNTHETIC samples — never import them into production.\n";
