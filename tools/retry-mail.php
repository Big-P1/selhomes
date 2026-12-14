<?php
/*
 * SELHOMES — cron job: send due notification emails and tidy short-lived rows.
 * Example cPanel cron (every 5 minutes):
 *   php /home/USER/selhomes/tools/retry-mail.php >/dev/null 2>&1
 * Safe to run concurrently: each job is claimed atomically with a lease.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with automated email delivery retries to reduce notification failures.
 * Human contribution (as reported): Established communication reliability and notification requirements.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';

$result = process_due_notifications(100);
$expired = db_run('DELETE FROM rate_limits WHERE expires_at < UTC_TIMESTAMP()')->rowCount();
echo sprintf("sent=%d failed=%d skipped=%d expired_rate_limits=%d\n", $result['sent'], $result['failed'], $result['skipped'], $expired);
