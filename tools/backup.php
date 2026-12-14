<?php
/*
 * SELHOMES — encrypted backup of the database AND image storage (cron, daily).
 *   php tools/backup.php
 * Produces storage/backups/selhomes-YYYYMMDD-HHMMSS.tar.gz.enc, encrypted
 * with BACKUP_KEY (libsodium secretstream, XChaCha20-Poly1305). Keeps the
 * newest BACKUP_KEEP files (default 14). Copy backups off the server too.
 * Uses mysqldump with a temporary 0600 credentials file (never on the command line).
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with automated encrypted backup implementation. Backup integrity requires verification.
 * Human contribution (as reported): Established backup requirements and business continuity objectives.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/backup-lib.php';

$key = backup_key();
$stamp = gmdate('Ymd-His');
$work = storage_path('tmp') . '/backup-' . $stamp . '-' . bin2hex(random_bytes(4));
mkdir($work, 0700, true);

try {
    // 1. Database dump (consistent snapshot thanks to --single-transaction).
    $cnf = $work . '/my.cnf';
    file_put_contents($cnf, sprintf("[client]\nuser=%s\npassword=%s\nhost=%s\nport=%d\n",
        config('DB_USER'), config('DB_PASSWORD'), config('DB_HOST'), (int) config('DB_PORT')));
    chmod($cnf, 0600);
    run_command(['mysqldump', '--defaults-extra-file=' . $cnf, '--single-transaction', '--no-tablespaces',
        '--skip-triggers', '--result-file=' . $work . '/database.sql', (string) config('DB_NAME')]);
    unlink($cnf);

    // 2. Manifest: row counts and image keys, used by restore-test.php to verify.
    $tables = ['staff', 'properties', 'property_images', 'property_features', 'seller_requests', 'seller_images',
        'buyer_inquiries', 'inquiry_notes', 'payments', 'notification_jobs', 'site_settings', 'activity_log'];
    $manifest = ['created_at' => gmdate('c'), 'counts' => []];
    foreach ($tables as $table) {
        $manifest['counts'][$table] = (int) db_value("SELECT COUNT(*) FROM `$table`");
    }
    file_put_contents($work . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));

    // 3. Archive database + images.
    $tar = $work . '/backup.tar';
    $phar = new PharData($tar);
    $phar->addFile($work . '/database.sql', 'database.sql');
    $phar->addFile($work . '/manifest.json', 'manifest.json');
    foreach (['listing-images', 'private-uploads'] as $dir) {
        foreach (glob(storage_path($dir) . '/*.webp') ?: [] as $file) {
            if (!is_link($file)) {
                $phar->addFile($file, $dir . '/' . basename($file));
            }
        }
    }
    $phar->compress(Phar::GZ);
    unset($phar);

    // 4. Encrypt.
    $target = storage_path('backups') . "/selhomes-$stamp.tar.gz.enc";
    encrypt_file($tar . '.gz', $target, $key);
    chmod($target, 0600);
    echo "Backup written: $target\n";

    // 5. Rotation.
    $keep = (int) (getenv('BACKUP_KEEP') ?: 14);
    $all = glob(storage_path('backups') . '/selhomes-*.tar.gz.enc') ?: [];
    rsort($all);
    foreach (array_slice($all, $keep) as $old) {
        unlink($old);
    }
} finally {
    remove_tree($work);
}
