<?php
/*
 * SELHOMES — CSRF protection.
 * Every state-changing POST (public forms, login, logout, admin edits)
 * must carry the session token. The Origin header check is an extra layer,
 * not a substitute.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with security token generation and verification to protect form submissions.
 * Human contribution (as reported): Defined form security requirements and the need to prevent unauthorized requests.
 */

declare(strict_types=1);

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** New token after login/logout so a token seen before authentication is useless. */
function csrf_rotate(): void
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function csrf_verify(): void
{
    $sent = $_POST['_csrf'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';
    $originOk = true;
    if (!empty($_SERVER['HTTP_ORIGIN'])) {
        $siteOrigin = preg_replace('#^(https?://[^/]+).*$#', '$1', (string) config('SITE_URL'));
        $originOk = hash_equals((string) $siteOrigin, (string) $_SERVER['HTTP_ORIGIN']);
    }
    if (!is_string($sent) || $expected === '' || !hash_equals($expected, $sent) || !$originOk) {
        log_event('warning', 'CSRF check failed', ['path' => $_SERVER['SCRIPT_NAME'] ?? '']);
        abort(403, 'Your session has expired or the form was tampered with. Please go back, refresh the page and try again.');
    }
}
