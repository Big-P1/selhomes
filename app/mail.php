<?php
/*
 * SELHOMES — email delivery and the notification queue.
 * Inquiries are saved first; a notification job is queued in the same
 * transaction. Sending happens afterwards (immediately, then by the cron
 * retry tool). A mail failure never loses an inquiry.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with notification queues, email delivery and retry mechanisms. Delivery reliability requires testing.
 * Human contribution (as reported): Established communication requirements and intended notification recipients.
 */

declare(strict_types=1);

const MAIL_MAX_ATTEMPTS = 6;
const MAIL_LEASE_SECONDS = 120;

final class MailError extends RuntimeException
{
    public function __construct(public readonly string $errorCode)
    {
        parent::__construct($errorCode);
    }
}

/** Remove CR/LF so a value can never inject extra email headers. */
function mail_header_safe(string $value): string
{
    return trim(str_replace(["\r", "\n"], ' ', $value));
}

/**
 * Send one plain-text email with the fixed sender. Throws MailError with a
 * short code (never the provider's full response) on failure.
 */
function mail_send(string $to, string $subject, string $text): void
{
    $to = mail_header_safe($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        throw new MailError('invalid_recipient');
    }
    $subject = mail_header_safe($subject);

    switch (config('MAIL_TRANSPORT')) {
        case 'none':
            throw new MailError('not_configured');

        case 'fake':
            // Local/test only (config.php refuses it elsewhere): write to a file.
            $dir = storage_path('tmp/mail-outbox');
            $file = $dir . '/' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.json';
            file_put_contents($file, json_encode(['to' => $to, 'subject' => $subject, 'text' => $text], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            return;

        case 'brevo':
            $payload = json_encode([
                'sender' => ['email' => mail_header_safe((string) config('MAIL_FROM')), 'name' => mail_header_safe((string) config('MAIL_FROM_NAME'))],
                'to' => [['email' => $to]],
                'subject' => $subject,
                'textContent' => $text,
            ]);
            $ch = curl_init((string) config('MAIL_API_URL'));
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'api-key: ' . config('MAIL_API_KEY')],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            ]);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $curlError = curl_errno($ch);
            curl_close($ch);
            if ($body === false || $curlError) {
                throw new MailError('network_error');
            }
            if ($status < 200 || $status >= 300) {
                throw new MailError('http_' . $status);
            }
            return;
    }
    throw new MailError('unknown_transport');
}

/** Queue a staff notification inside the caller's transaction. Duplicate events are ignored. */
function queue_notification(PDO $pdo, string $eventType, ?int $sellerRequestId, ?int $buyerInquiryId): void
{
    $pdo->prepare(
        'INSERT IGNORE INTO notification_jobs (seller_request_id, buyer_inquiry_id, event_type, status, attempts, next_attempt_at)
         VALUES (?, ?, ?, \'pending\', 0, UTC_TIMESTAMP())'
    )->execute([$sellerRequestId, $buyerInquiryId, $eventType]);
}

/**
 * Atomically claim a job with a short lease so two cron runs (or a web
 * request and a cron run) never send the same job at the same time.
 */
function claim_notification(int $jobId): bool
{
    $stmt = db_run(
        "UPDATE notification_jobs
            SET status = 'sending', lease_until = UTC_TIMESTAMP() + INTERVAL " . MAIL_LEASE_SECONDS . " SECOND, attempts = attempts + 1
          WHERE id = ? AND attempts < ? AND next_attempt_at <= UTC_TIMESTAMP()
            AND (status = 'pending' OR status = 'failed' OR (status = 'sending' AND lease_until < UTC_TIMESTAMP()))",
        [$jobId, MAIL_MAX_ATTEMPTS]
    );
    return $stmt->rowCount() === 1;
}

/** Build the minimal notification text: reference + private admin link, no contact details. */
function notification_message(array $job): array
{
    if ($job['seller_request_id'] !== null) {
        $ref = db_value('SELECT reference FROM seller_requests WHERE id = ?', [$job['seller_request_id']]);
        $link = absolute_url('admin/seller-request.php', ['id' => $job['seller_request_id']]);
        if ($job['event_type'] === 'listing_fee_paid') {
            return ["Listing fee paid for $ref", "The listing fee for seller request $ref has been paid and verified with Paystack.\n\nOpen it in the staff portal (login required):\n$link\n"];
        }
        return ["New seller request $ref", "A new seller request ($ref) was submitted on the SELHOMES website.\n\nReview it in the staff portal (login required):\n$link\n"];
    }
    $ref = db_value('SELECT reference FROM buyer_inquiries WHERE id = ?', [$job['buyer_inquiry_id']]);
    $link = absolute_url('admin/buyer-inquiry.php', ['id' => $job['buyer_inquiry_id']]);
    return ["New buyer inquiry $ref", "A new buyer inquiry ($ref) was submitted on the SELHOMES website.\n\nReview it in the staff portal (login required):\n$link\n"];
}

/** Try to send one job. Returns the resulting status. */
function process_notification(int $jobId): string
{
    if (!claim_notification($jobId)) {
        return 'skipped';
    }
    $job = db_one('SELECT * FROM notification_jobs WHERE id = ?', [$jobId]);
    try {
        [$subject, $text] = notification_message($job);
        mail_send((string) config('INQUIRY_NOTIFICATION_EMAIL'), $subject, $text);
        db_run("UPDATE notification_jobs SET status = 'sent', sent_at = UTC_TIMESTAMP(), lease_until = NULL, last_error_code = NULL WHERE id = ?", [$jobId]);
        return 'sent';
    } catch (Throwable $e) {
        $code = $e instanceof MailError ? $e->errorCode : 'internal_error';
        // Exponential backoff: 2, 4, 8, 16 ... minutes.
        $delay = 60 * (2 ** min((int) $job['attempts'], 8));
        db_run(
            "UPDATE notification_jobs SET status = 'failed', lease_until = NULL, last_error_code = ?,
                    next_attempt_at = UTC_TIMESTAMP() + INTERVAL ? SECOND WHERE id = ?",
            [substr($code, 0, 40), $delay, $jobId]
        );
        log_event('warning', 'Notification send failed', ['job' => $jobId, 'code' => $code]);
        return 'failed';
    }
}

/** Process every job that is due (used by tools/retry-mail.php). */
function process_due_notifications(int $limit = 50): array
{
    $ids = db_all(
        "SELECT id FROM notification_jobs
          WHERE attempts < ? AND next_attempt_at <= UTC_TIMESTAMP()
            AND (status IN ('pending', 'failed') OR (status = 'sending' AND lease_until < UTC_TIMESTAMP()))
          ORDER BY id LIMIT " . (int) $limit,
        [MAIL_MAX_ATTEMPTS]
    );
    $results = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
    foreach ($ids as $row) {
        $results[process_notification((int) $row['id'])]++;
    }
    return $results;
}

/** Staff-triggered retry: reset the backoff and try once more now. */
function retry_notification_now(int $jobId): string
{
    db_run("UPDATE notification_jobs SET next_attempt_at = UTC_TIMESTAMP(), attempts = LEAST(attempts, ?) WHERE id = ? AND status = 'failed'", [MAIL_MAX_ATTEMPTS - 1, $jobId]);
    return process_notification($jobId);
}
