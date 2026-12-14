<?php
/*
 * SELHOMES — retention clean-up (cron, daily). Only runs when the owner has
 * approved RETENTION_DAYS in config. Use --dry-run first.
 *  - Closed/rejected seller requests and closed buyer inquiries older than
 *    RETENTION_DAYS are anonymised (contact details and messages removed,
 *    private photos deleted). Rows stay so payments/listings keep their links.
 *  - Expired tokens and rate-limit rows are deleted.
 *  - Image files with no database row (older than 1 hour) are removed.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with automated data retention and anonymization mechanisms.
 * Human contribution (as reported): Defined business data retention and confidentiality requirements.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
$dry = in_array('--dry-run', $argv, true);
$days = (string) config('RETENTION_DAYS');

if ($days !== '' && ctype_digit($days) && (int) $days >= 30) {
    $sellers = db_all(
        "SELECT id FROM seller_requests WHERE status IN ('closed', 'rejected') AND updated_at < UTC_TIMESTAMP() - INTERVAL ? DAY AND email <> ''",
        [(int) $days]
    );
    $buyers = db_all(
        "SELECT id FROM buyer_inquiries WHERE status = 'closed' AND updated_at < UTC_TIMESTAMP() - INTERVAL ? DAY AND email <> ''",
        [(int) $days]
    );
    echo count($sellers) . " seller request(s) and " . count($buyers) . " buyer inquiry(ies) to anonymise.\n";
    if (!$dry) {
        foreach ($sellers as $row) {
            $keys = db_transaction(function (PDO $pdo) use ($row) {
                $stmt = $pdo->prepare('SELECT private_storage_key FROM seller_images WHERE seller_request_id = ?');
                $stmt->execute([$row['id']]);
                $keys = $stmt->fetchAll(PDO::FETCH_COLUMN);
                $pdo->prepare('DELETE FROM seller_images WHERE seller_request_id = ?')->execute([$row['id']]);
                $pdo->prepare("UPDATE seller_requests SET name = '[removed]', phone = '', email = '', additional_info = NULL WHERE id = ?")->execute([$row['id']]);
                $pdo->prepare("UPDATE inquiry_notes SET note = '[removed under retention policy]' WHERE seller_request_id = ?")->execute([$row['id']]);
                return $keys;
            });
            foreach ($keys as $key) {
                delete_image_files('private', $key); // only after the transaction committed
            }
            audit('retention_anonymised', 'seller_requests', (int) $row['id'], 'success', null);
        }
        foreach ($buyers as $row) {
            db_transaction(function (PDO $pdo) use ($row) {
                $pdo->prepare("UPDATE buyer_inquiries SET name = '[removed]', phone = '', email = '', message = NULL WHERE id = ?")->execute([$row['id']]);
                $pdo->prepare("UPDATE inquiry_notes SET note = '[removed under retention policy]' WHERE buyer_inquiry_id = ?")->execute([$row['id']]);
            });
            audit('retention_anonymised', 'buyer_inquiries', (int) $row['id'], 'success', null);
        }
    }
} else {
    echo "RETENTION_DAYS is not set (or under 30): no personal data was removed. The owner must approve a retention period.\n";
}

if (!$dry) {
    $tokens = db_run('DELETE FROM staff_tokens WHERE expires_at < UTC_TIMESTAMP() - INTERVAL 7 DAY')->rowCount();
    $limits = db_run('DELETE FROM rate_limits WHERE expires_at < UTC_TIMESTAMP()')->rowCount();
    echo "Deleted $tokens old token(s) and $limits rate-limit row(s).\n";
}

// Orphan files: present on disk, unknown to the database, older than 1 hour.
$known = [
    'listing' => array_flip(array_column(db_all('SELECT storage_key FROM property_images'), 'storage_key')),
    'private' => array_flip(array_column(db_all('SELECT private_storage_key FROM seller_images'), 'private_storage_key')),
];
$orphans = 0;
foreach ($known as $kind => $keys) {
    foreach (glob(image_dir($kind) . '/*.webp*') ?: [] as $file) {
        if (!preg_match('/([a-f0-9]{32})-(full|thumb)\.webp(\.part)?$/', basename($file), $m) || isset($keys[$m[1]]) || filemtime($file) > time() - 3600) {
            continue;
        }
        $orphans++;
        if (!$dry && !is_link($file)) {
            unlink($file);
        }
    }
}
echo ($dry ? 'Would remove ' : 'Removed ') . "$orphans orphan image file(s).\n";
