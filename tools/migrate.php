<?php
/*
 * SELHOMES — apply database migrations in order (CLI only).
 * Run with a privileged MIGRATION account, not the runtime web account:
 *   DB_USER=selhomes_migrate DB_PASSWORD=... php tools/migrate.php
 * Applied versions are recorded in schema_migrations, so re-running is safe.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with automated database migrations to improve installation consistency.
 * Human contribution (as reported): Established database structure and application deployment requirements.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';

$pdo = db();
$pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
    version VARCHAR(100) PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB');

$applied = array_column(db_all('SELECT version FROM schema_migrations'), 'version');
$files = glob(APP_ROOT . '/database/migrations/*.sql');
sort($files);

foreach ($files as $file) {
    $version = basename($file, '.sql');
    if (in_array($version, $applied, true)) {
        continue;
    }
    echo "Applying $version ... ";
    // DDL statements auto-commit in MySQL, so run each statement separately.
    $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($file));
    foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $statement) {
        $pdo->exec($statement);
    }
    db_run('INSERT INTO schema_migrations (version) VALUES (?)', [$version]);
    echo "done\n";
}
echo "Database is up to date.\n";
