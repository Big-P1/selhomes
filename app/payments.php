<?php
/*
 * SELHOMES — Paystack payments for the seller LISTING SERVICE FEE only.
 * Property purchases never happen on this website. The browser is sent to
 * Paystack's hosted checkout (mobile money + card), and the result is only
 * trusted after a server-to-server verification call using the secret key.
 * Card and mobile-money details never touch this server.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with Paystack integration and transaction verification. Financial processing requires thorough testing.
 * Human contribution (as reported): Defined the payment scope and decision to restrict online payments to listing service fees.
 */

declare(strict_types=1);

const PAYMENT_CHANNELS = ['card', 'mobile_money'];

function payments_enabled(): bool
{
    return (string) config('PAYSTACK_SECRET_KEY') !== ''
        && preg_match('/^\d{1,9}(\.\d{1,2})?$/', (string) config('LISTING_FEE_AMOUNT')) === 1
        && in_array(config('LISTING_FEE_CURRENCY'), CURRENCIES, true);
}

function listing_fee_label(): string
{
    return format_price((string) config('LISTING_FEE_AMOUNT'), (string) config('LISTING_FEE_CURRENCY'));
}

/** Call the Paystack REST API. Throws RuntimeException with a short code on failure. */
function paystack_request(string $method, string $path, ?array $body = null): array
{
    $ch = curl_init(rtrim((string) config('PAYSTACK_BASE_URL'), '/') . $path);
    $options = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . config('PAYSTACK_SECRET_KEY'), 'Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
        // Only the test suite may talk to a local fake gateway over plain HTTP.
        CURLOPT_PROTOCOLS => app_env_is('test') ? (CURLPROTO_HTTPS | CURLPROTO_HTTP) : CURLPROTO_HTTPS,
    ];
    if ($body !== null) {
        $options[CURLOPT_POSTFIELDS] = json_encode($body);
    }
    curl_setopt_array($ch, $options);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $failed = $raw === false || curl_errno($ch) !== 0;
    curl_close($ch);
    if ($failed) {
        throw new RuntimeException('gateway_unreachable');
    }
    $data = json_decode((string) $raw, true);
    if (!is_array($data) || $status >= 500) {
        throw new RuntimeException('gateway_error_' . $status);
    }
    return $data + ['_http_status' => $status];
}

function listing_fee_paid(int $sellerRequestId): bool
{
    return (bool) db_value("SELECT 1 FROM payments WHERE seller_request_id = ? AND purpose = 'listing_fee' AND status = 'success' LIMIT 1", [$sellerRequestId]);
}

/**
 * Create a pending payment and ask Paystack for a checkout URL.
 * Returns the URL to redirect to, or throws RuntimeException.
 */
function start_listing_fee_payment(int $sellerRequestId): string
{
    $request = db_one('SELECT id, reference, email FROM seller_requests WHERE id = ?', [$sellerRequestId]);
    if ($request === null) {
        throw new HttpError(404);
    }
    if (listing_fee_paid($sellerRequestId)) {
        throw new RuntimeException('already_paid');
    }
    $amount = (string) config('LISTING_FEE_AMOUNT');
    $currency = (string) config('LISTING_FEE_CURRENCY');
    $reference = new_reference('PAY');
    db_run(
        "INSERT INTO payments (reference, seller_request_id, purpose, amount, currency, status) VALUES (?, ?, 'listing_fee', ?, ?, 'pending')",
        [$reference, $sellerRequestId, $amount, $currency]
    );

    $response = paystack_request('POST', '/transaction/initialize', [
        'email' => $request['email'],
        'amount' => decimal_to_minor($amount),   // Paystack expects pesewas/cents as an integer
        'currency' => $currency,
        'reference' => $reference,
        'channels' => PAYMENT_CHANNELS,
        'callback_url' => absolute_url('payment-callback.php'),
        'metadata' => ['seller_request_reference' => $request['reference'], 'purpose' => 'listing_fee'],
    ]);
    $url = $response['data']['authorization_url'] ?? '';
    if (($response['status'] ?? false) !== true || !is_string($url) || !payment_url_allowed($url)) {
        db_run("UPDATE payments SET status = 'failed' WHERE reference = ?", [$reference]);
        throw new RuntimeException('initialize_failed');
    }
    audit('payment_started', 'payments', (int) db_value('SELECT id FROM payments WHERE reference = ?', [$reference]), 'success', null);
    return $url;
}

/** Only redirect to Paystack's own checkout origin (or the local fake in tests). */
function payment_url_allowed(string $url): bool
{
    $origin = rtrim((string) config('PAYSTACK_CHECKOUT_ORIGIN'), '/');
    return str_starts_with($url, $origin . '/');
}

/**
 * Ask Paystack for the real outcome and record it. Amount and currency
 * must match what we asked for. Safe to call many times (idempotent).
 * Returns 'success', 'failed', 'pending' or 'unknown'.
 */
function verify_payment(string $reference): string
{
    if (!preg_match('/^PAY-[0-9A-Z]{10}$/', $reference)) {
        return 'unknown';
    }
    $payment = db_one('SELECT * FROM payments WHERE reference = ?', [$reference]);
    if ($payment === null) {
        return 'unknown';
    }
    if ($payment['status'] === 'success') {
        return 'success';
    }
    $response = paystack_request('GET', '/transaction/verify/' . rawurlencode($reference));
    $data = $response['data'] ?? [];
    $gatewayStatus = is_array($data) ? (string) ($data['status'] ?? '') : '';

    if ($gatewayStatus === 'success') {
        $amountOk = (int) ($data['amount'] ?? -1) === decimal_to_minor((string) $payment['amount']);
        $currencyOk = ($data['currency'] ?? '') === $payment['currency'];
        if (!$amountOk || !$currencyOk) {
            log_event('error', 'Payment amount/currency mismatch', ['reference' => $reference]);
            db_run("UPDATE payments SET status = 'failed' WHERE id = ? AND status <> 'success'", [$payment['id']]);
            audit('payment_mismatch', 'payments', (int) $payment['id'], 'failure', null);
            return 'failed';
        }
        $channel = in_array($data['channel'] ?? '', ['card', 'mobile_money', 'bank', 'ussd', 'qr', 'bank_transfer'], true) ? $data['channel'] : 'other';
        db_transaction(function (PDO $pdo) use ($payment, $channel, $data) {
            $stmt = $pdo->prepare(
                "UPDATE payments SET status = 'success', channel = ?, gateway_transaction_id = ?, paid_at = UTC_TIMESTAMP()
                  WHERE id = ? AND status <> 'success'"
            );
            $stmt->execute([$channel, substr((string) ($data['id'] ?? ''), 0, 40), $payment['id']]);
            if ($stmt->rowCount() === 1) {
                queue_notification($pdo, 'listing_fee_paid', (int) $payment['seller_request_id'], null);
            }
        });
        audit('payment_verified', 'payments', (int) $payment['id'], 'success', null);
        send_new_job_now('seller_request_id', (int) $payment['seller_request_id']);
        return 'success';
    }
    if (in_array($gatewayStatus, ['failed', 'abandoned', 'reversed'], true)) {
        $new = $gatewayStatus === 'abandoned' ? 'abandoned' : 'failed';
        db_run("UPDATE payments SET status = ? WHERE id = ? AND status <> 'success'", [$new, $payment['id']]);
        return 'failed';
    }
    return 'pending';
}

/** Paystack signs webhooks with HMAC-SHA512 of the raw body using the secret key. */
function paystack_signature_valid(string $rawBody, string $signature): bool
{
    $expected = hash_hmac('sha512', $rawBody, (string) config('PAYSTACK_SECRET_KEY'));
    return $signature !== '' && hash_equals($expected, strtolower($signature));
}
