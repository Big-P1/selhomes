<?php
/*
 * SELHOMES — image controller. Every photo is served through here:
 *  - published listing photos: public, cacheable;
 *  - draft/archived listing photos: staff with the "properties" permission only;
 *  - seller-uploaded photos: staff with the "inquiries" permission only, never cached.
 * Anything not allowed returns 404 so private keys cannot be probed.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with secure image delivery and access restrictions.
 * Human contribution (as reported): Defined public and private image visibility requirements.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');

$key = isset($_GET['k']) && is_string($_GET['k']) ? $_GET['k'] : '';
$size = isset($_GET['s']) && is_string($_GET['s']) ? $_GET['s'] : 'thumb';
if (!preg_match('/^[a-f0-9]{32}$/', $key) || !isset(IMAGE_SIZES[$size])) {
    abort(404);
}

$listing = db_one(
    'SELECT p.publication_status FROM property_images i JOIN properties p ON p.id = i.property_id WHERE i.storage_key = ?',
    [$key]
);
if ($listing !== null) {
    $public = $listing['publication_status'] === 'published';
    if (!$public && !can('properties')) {
        abort(404);
    }
    $path = image_file('listing', $key, $size);
    if ($path === null) {
        abort(404);
    }
    send_image_file($path, $public);
}

$sellerImage = db_one('SELECT seller_request_id FROM seller_images WHERE private_storage_key = ?', [$key]);
if ($sellerImage !== null && can('inquiries')) {
    $path = image_file('private', $key, $size);
    if ($path !== null) {
        audit('private_image_viewed', 'seller_requests', (int) $sellerImage['seller_request_id']);
        send_image_file($path, false);
    }
}
abort(404);
