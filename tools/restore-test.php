<?php
/*
 * SELHOMES — prove a backup can be restored, WITHOUT touching live data.
 *   RESTORE_DB_USER=... RESTORE_DB_PASSWORD=... php tools/restore-test.php [backup-file]
 * Decrypts the newest (or given) backup into a temporary folder, imports the
 * SQL into SCRATCH_DB_NAME (dropped and recreated), then checks row counts
 * against the backup manifest and that every image the database refers to
 * exists in the archive. The account needs CREATE/DROP on the scratch DB only.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with automated backup restoration testing.
 * Human contribution (as reported): Established recovery objectives and system reliability requirements.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/backup-lib.php';

$scratch = (string) config('SCRATCH_DB_NAME');
if ($scratch === '' || $scratch === config('DB_NAME') || !preg_match('/^[A-Za-z0-9_]+$/', $scratch)) {
    fwrite(STDERR, "SCRATCH_DB_NAME must be set, valid, and different from the live DB_NAME.\n");
    exit(1);
}
$file = $argv[1] ?? null;
if ($file === null) {
    $all = glob(storage_path('backups') . '/selhomes-*.tar.gz.enc') ?: [];
    rsort($all);
    $file = $all[0] ?? null;
}
if ($file === null || !is_file($file)) {
    fwrite(STDERR, "No backup file found.\n");
    exit(1);
}

$work = storage_path('tmp') . '/restore-' . bin2hex(random_bytes(4));
mkdir($work, 0700, true);
$failures = 0;
try {
    decrypt_file($file, $work . '/backup.tar.gz', backup_key());
    (new PharData($work . '/backup.tar.gz'))->extractTo($work . '/x');
    $manifest = json_decode((string) file_get_contents($work . '/x/manifest.json'), true);

    $user = getenv('RESTORE_DB_USER') ?: (string) config('DB_USER');
    $pass = getenv('RESTORE_DB_PASSWORD') !== false ? (string) getenv('RESTORE_DB_PASSWORD') : (string) config('DB_PASSWORD');
    $pdo = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', config('DB_HOST'), (int) config('DB_PORT')), $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("DROP DATABASE IF EXISTS `$scratch`");
    $pdo->exec("CREATE DATABASE `$scratch` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    $cnf = $work . '/my.cnf';
    file_put_contents($cnf, sprintf("[client]\nuser=%s\npassword=%s\nhost=%s\nport=%d\n", $user, $pass, config('DB_HOST'), (int) config('DB_PORT')));
    chmod($cnf, 0600);
    run_command(['mysql', '--defaults-extra-file=' . $cnf, $scratch], $work . '/x/database.sql');

    $pdo->exec("USE `$scratch`");
    foreach ($manifest['counts'] as $table => $expected) {
        $actual = (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
        $ok = $actual === (int) $expected;
        $failures += $ok ? 0 : 1;
        printf("%s  %-20s expected %d, restored %d\n", $ok ? 'PASS' : 'FAIL', $table, $expected, $actual);
    }
    $checks = [
        'listing-images' => $pdo->query('SELECT storage_key FROM property_images')->fetchAll(PDO::FETCH_COLUMN),
        'private-uploads' => $pdo->query('SELECT private_storage_key FROM seller_images')->fetchAll(PDO::FETCH_COLUMN),
    ];
    foreach ($checks as $dir => $keys) {
        $missing = 0;
        foreach ($keys as $key) {
            foreach (['full', 'thumb'] as $size) {
                if (!is_file("$work/x/$dir/$key-$size.webp")) {
                    $missing++;
                }
            }
        }
        $failures += $missing ? 1 : 0;
        printf("%s  %-20s %d image file(s) missing\n", $missing ? 'FAIL' : 'PASS', $dir, $missing);
    }
    $orphanFk = (int) $pdo->query('SELECT COUNT(*) FROM property_images i LEFT JOIN properties p ON p.id = i.property_id WHERE p.id IS NULL')->fetchColumn();
    $failures += $orphanFk ? 1 : 0;
    printf("%s  relations            %d broken image->property link(s)\n", $orphanFk ? 'FAIL' : 'PASS', $orphanFk);
    $pdo->exec("DROP DATABASE `$scratch`");
} finally {
    remove_tree($work);
}
echo $failures ? "RESTORE TEST FAILED\n" : "RESTORE TEST PASSED\n";
exit($failures ? 1 : 0);
