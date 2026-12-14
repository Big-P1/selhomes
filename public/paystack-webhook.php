<?php
/*
 * SELHOMES — Paystack webhook endpoint (server-to-server, no session).
 * Accepts only requests whose HMAC-SHA512 signature matches our secret key,
 * then re-verifies the transaction with Paystack before recording it.
 * Configure this URL in the Paystack dashboard: https://<domain>/paystack-webhook.php
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with webhook authentication and transaction processing.
 * Human contribution (as reported): Selected Paystack as the payment provider and established payment limitations.
 */

declare(strict_types=1);

define('SELHOMES_NO_SESSION', true);
require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('POST');
header('Content-Type: application/json');
header('Cache-Control: no-store');

if (!payments_enabled()) {
    abort(404);
}
$raw = (string) file_get_contents('php://input', false, null, 0, 65536);
$signature = (string) ($_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '');
if (!paystack_signature_valid($raw, $signature)) {
    log_event('warning', 'Webhook signature rejected');
    http_response_code(401);
    echo json_encode(['status' => 'rejected']);
    exit;
}

$event = json_decode($raw, true);
if (is_array($event) && ($event['event'] ?? '') === 'charge.success') {
    $reference = (string) ($event['data']['reference'] ?? '');
    try {
        verify_payment($reference);
    } catch (RuntimeException $e) {
        // Tell Paystack to retry later.
        http_response_code(503);
        echo json_encode(['status' => 'retry']);
        exit;
    }
}
http_response_code(200);
echo json_encode(['status' => 'ok']);
