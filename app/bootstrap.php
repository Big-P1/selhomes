<?php
/*
 * SELHOMES — bootstrap. Every web entry point and CLI tool requires this
 * file before producing output. It loads configuration, error handling,
 * the database helpers, security headers and the session.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with application initialization, dependency loading and security headers.
 * Human contribution (as reported): Established application structure and technology requirements.
 */

declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

require __DIR__ . '/errors.php';
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
require __DIR__ . '/view.php';
require __DIR__ . '/csrf.php';
require __DIR__ . '/audit.php';
require __DIR__ . '/throttle.php';
require __DIR__ . '/validation.php';
require __DIR__ . '/settings.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/properties.php';
require __DIR__ . '/images.php';
require __DIR__ . '/mail.php';
require __DIR__ . '/inquiries.php';
require __DIR__ . '/payments.php';

install_error_handlers();
date_default_timezone_set('UTC');
ini_set('display_errors', '0');
ini_set('log_errors', '1');
mb_internal_encoding('UTF-8');

try {
    load_config();
} catch (RuntimeException) {
    abort(500);
}

if (PHP_SAPI !== 'cli') {
    header_remove('X-Powered-By');

    // Redirect plain HTTP to HTTPS on staging/production (not local development).
    if (config('FORCE_HTTPS') && app_env_is('staging', 'production') && !is_https()) {
        $target = (string) config('SITE_URL') . substr((string) ($_SERVER['REQUEST_URI'] ?? '/'), strlen(base_path()));
        header('Location: ' . $target, true, 301);
        exit;
    }

    send_security_headers();

    if (!defined('SELHOMES_NO_SESSION')) {
        start_secure_session();
    }
}

function send_security_headers(): void
{
    $formAction = "'self'";
    if (payments_enabled()) {
        // Needed because the pay form redirects to the Paystack checkout page.
        $formAction .= ' ' . config('PAYSTACK_CHECKOUT_ORIGIN');
    }
    $csp = implode('; ', [
        "default-src 'self'",
        "script-src 'self'",
        "style-src 'self'",
        "img-src 'self' data: blob:",
        "font-src 'self'",
        "connect-src 'self'",
        "form-action $formAction",
        "frame-ancestors 'none'",
        "base-uri 'self'",
        "object-src 'none'",
    ]);
    header('Content-Security-Policy: ' . $csp);
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    if (config('HSTS') && is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function start_secure_session(): void
{
    // Secure cookies need HTTPS; an HTTP-only school server sets FORCE_HTTPS=false.
    $secure = is_https() || (config('FORCE_HTTPS') && app_env_is('staging', 'production'));
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.gc_maxlifetime', (string) SESSION_ABSOLUTE_SECONDS);
    session_save_path(storage_path('sessions'));
    session_name($secure ? '__Host-selhomes' : 'selhomes_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $secure ? '/' : (base_path() === '' ? '/' : base_path() . '/'),
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
