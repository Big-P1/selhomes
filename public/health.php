<?php
/*
 * SELHOMES — health check for monitoring. Reveals only "ok" or "unavailable".
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with application availability monitoring.
 * Human contribution (as reported): Established system reliability and availability requirements.
 */

declare(strict_types=1);

define('SELHOMES_NO_SESSION', true);
require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');
header('Content-Type: application/json');
header('Cache-Control: no-store');

try {
    db_value('SELECT 1');
    echo json_encode(['status' => 'ok']);
} catch (Throwable) {
    http_response_code(503);
    echo json_encode(['status' => 'unavailable']);
}
