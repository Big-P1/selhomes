<?php
/*
 * SELHOMES test fixture — a tiny fake Paystack API for the test suite ONLY.
 * Run by tests/run.php on 127.0.0.1. Records initialised transactions in a
 * JSON file and answers verify calls. Never deploy this file.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with simulating Paystack API responses for transaction testing.
 * Human contribution (as reported): Established expected payment behaviour and business transaction requirements.
 */

$state = getenv('FAKE_PAYSTACK_STATE') ?: sys_get_temp_dir() . '/fake-paystack.json';
$db = is_file($state) ? json_decode((string) file_get_contents($state), true) : [];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');

if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer sk_test_fake_secret') {
    http_response_code(401);
    echo json_encode(['status' => false, 'message' => 'Invalid key']);
    exit;
}
if ($path === '/transaction/initialize' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode((string) file_get_contents('php://input'), true);
    $db[$body['reference']] = ['amount' => $body['amount'], 'currency' => $body['currency'], 'channels' => $body['channels'], 'email' => $body['email']];
    file_put_contents($state, json_encode($db));
    echo json_encode(['status' => true, 'data' => ['authorization_url' => 'http://127.0.0.1:8098/checkout/' . $body['reference'], 'reference' => $body['reference']]]);
    exit;
}
if (preg_match('#^/transaction/verify/(.+)$#', $path, $m)) {
    $ref = rawurldecode($m[1]);
    $tx = $db[$ref] ?? ['amount' => 15000, 'currency' => 'GHS'];
    echo json_encode(['status' => true, 'data' => ['status' => 'success', 'reference' => $ref, 'amount' => $tx['amount'], 'currency' => $tx['currency'], 'channel' => 'mobile_money', 'id' => 123456]]);
    exit;
}
http_response_code(404);
echo json_encode(['status' => false]);
