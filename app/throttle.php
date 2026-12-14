<?php
/*
 * SELHOMES — rate limiting with fixed windows stored in MySQL.
 * Keys are HMACs of "bucket|identifier" so raw IPs and emails are not
 * stored. Updates are atomic (INSERT ... ON DUPLICATE KEY UPDATE).
 * If the limiter itself fails we fail closed: the action is refused.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with rate limiting to reduce repeated malicious requests.
 * Human contribution (as reported): Established security and abuse-prevention requirements.
 */

declare(strict_types=1);

/** Starting limits from the build manual: [max events, window seconds]. */
const THROTTLE_LIMITS = [
    'login_account' => [5, 600],
    'login_ip'      => [30, 600],
    'reset_account' => [3, 600],
    'reset_ip'      => [6, 600],
    'seller_ip'     => [6, 3600],
    'buyer_ip'      => [6, 3600],
    'upload_staff'  => [10, 600],
    'payment_ip'    => [10, 600],
];

function throttle_key(string $bucket, string $identifier): string
{
    return hash_hmac('sha256', $bucket . '|' . mb_strtolower($identifier), (string) config('APP_SECRET'));
}

function throttle_window_start(int $window): string
{
    return gmdate('Y-m-d H:i:s', intdiv(time(), $window) * $window);
}

/** Seconds until the current window ends, or 0 if the bucket is under its limit. */
function throttle_blocked_for(string $bucket, string $identifier): int
{
    [$max, $window] = THROTTLE_LIMITS[$bucket];
    try {
        $count = (int) db_value(
            'SELECT count FROM rate_limits WHERE key_hash = ? AND window_start = ?',
            [throttle_key($bucket, $identifier), throttle_window_start($window)]
        );
    } catch (Throwable $e) {
        log_event('error', 'Rate limiter unavailable', ['bucket' => $bucket]);
        return $window; // fail closed
    }
    if ($count < $max) {
        return 0;
    }
    return $window - (time() % $window);
}

/** Record one event. */
function throttle_hit(string $bucket, string $identifier): void
{
    [, $window] = THROTTLE_LIMITS[$bucket];
    db_run(
        'INSERT INTO rate_limits (key_hash, window_start, count, expires_at)
         VALUES (?, ?, 1, ?)
         ON DUPLICATE KEY UPDATE count = count + 1',
        [
            throttle_key($bucket, $identifier),
            throttle_window_start($window),
            gmdate('Y-m-d H:i:s', intdiv(time(), $window) * $window + $window),
        ]
    );
}

/** Check and count in one step; abort with 429 + Retry-After when over the limit. */
function throttle_or_fail(string $bucket, string $identifier): void
{
    $wait = throttle_blocked_for($bucket, $identifier);
    if ($wait > 0) {
        log_event('warning', 'Rate limit reached', ['bucket' => $bucket]);
        abort(429, 'Too many attempts. Please wait ' . ceil($wait / 60) . ' minute(s) and try again.', ['Retry-After' => (string) $wait]);
    }
    try {
        throttle_hit($bucket, $identifier);
    } catch (Throwable) {
        abort(503, 'This form is temporarily unavailable. Please try again shortly.');
    }
}
