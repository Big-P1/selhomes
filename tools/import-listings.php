<?php
/*
 * SELHOMES — import the owner-approved listings in database/listings/
 * (listings.json + photos/). Real business content, so it may run in any
 * environment. Photos go through the normal secure pipeline (re-encoded,
 * watermarked). Safe to re-run: listings whose title already exists are skipped.
 *   php tools/import-listings.php
 * Run tools/create-admin.php first (listings record which staff member created them).
 * AI assistance: drafted with Claude (Anthropic); see docs/AI-DECLARATION.md.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';

$adminId = (int) db_value("SELECT id FROM staff WHERE role = 'admin' AND status = 'active' ORDER BY id LIMIT 1");
if ($adminId === 0) {
    fwrite(STDERR, "Create the first admin first: php tools/create-admin.php\n");
    exit(1);
}
if (!function_exists('imagecreatefromjpeg') || !function_exists('imagewebp')) {
    fwrite(STDERR, "The PHP GD extension is off. In php.ini remove the ; before extension=gd, save, then run this again.\n");
    exit(1);
}
$dir = APP_ROOT . '/database/listings';
$listings = json_decode((string) file_get_contents("$dir/listings.json"), true, 512, JSON_THROW_ON_ERROR);
$categoryId = (int) db_value("SELECT id FROM property_categories WHERE name = 'Residential'");

foreach ($listings as $n => $l) {
    // A half-finished earlier run leaves a draft with no photos: remove it and import again.
    db_run("DELETE p FROM properties p LEFT JOIN property_images i ON i.property_id = p.id WHERE p.title = ? AND p.publication_status = 'draft' AND i.id IS NULL", [$l['title']]);
    if (db_value('SELECT id FROM properties WHERE title = ?', [$l['title']])) {
        echo "Skipped (already exists): {$l['title']}\n";
        continue;
    }
    $communityId = (int) db_value('SELECT id FROM communities WHERE name = ?', [$l['community']]);
    if ($communityId === 0) {
        fwrite(STDERR, "Unknown community {$l['community']} — run tools/migrate.php (or import database/schema.sql) first.\n");
        exit(1);
    }
    $id = create_property([
        'category_id' => $categoryId, 'community_id' => $communityId, 'title' => $l['title'],
        'property_type' => $l['type'], 'location_detail' => $l['location'], 'description' => $l['description'],
        'price' => $l['price'], 'currency' => $l['currency'], 'bedrooms' => $l['beds'], 'bathrooms' => $l['baths'],
        'size_value' => $l['size'], 'size_unit' => $l['unit'], 'availability' => $l['availability'], 'features' => $l['features'],
    ], $adminId);
    for ($i = 1; $i <= $l['photos']; $i++) {
        $file = sprintf('%s/photos/%s-%02d.jpg', $dir, $l['key'], $i);
        $meta = store_image($file, 'listing', false);
        db_run(
            'INSERT INTO property_images (property_id, storage_key, mime, byte_size, width, height, alt_text, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $meta['key'], $meta['mime'], $meta['bytes'], $meta['width'], $meta['height'], $l['title'] . ' — photo ' . $i, $i - 1]
        );
    }
    // Stagger publish times so the order on the site is stable.
    db_run(
        "UPDATE properties SET publication_status = 'published', featured = ?, published_at = UTC_TIMESTAMP() - INTERVAL ? MINUTE WHERE id = ?",
        [$l['featured'] ? 1 : 0, $n, $id]
    );
    audit('listing_imported', 'properties', $id, 'success', $adminId);
    echo "Imported: {$l['title']} ({$l['photos']} photo(s))\n";
}
