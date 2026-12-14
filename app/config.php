<?php
/*
 * SELHOMES — configuration loader.
 * Reads config.local.php (or the file named by SELHOMES_CONFIG), applies
 * environment overrides for known keys only, and refuses to run with
 * missing or unsafe values.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with configuration loading and environment validation to improve portability.
 * Human contribution (as reported): Established hosting requirements and business configuration decisions.
 */

declare(strict_types=1);

const CONFIG_DEFAULTS = [
    'APP_ENV' => 'production', 'DEBUG' => false, 'SITE_URL' => '', 'APP_SECRET' => '',
    'DB_HOST' => '', 'DB_PORT' => 3306, 'DB_NAME' => '', 'DB_USER' => '', 'DB_PASSWORD' => '',
    'STORAGE_PATH' => '', 'MAIL_TRANSPORT' => 'none', 'MAIL_API_KEY' => '',
    'MAIL_API_URL' => 'https://api.brevo.com/v3/smtp/email', 'MAIL_FROM' => '', 'MAIL_FROM_NAME' => 'SELHOMES',
    'INQUIRY_NOTIFICATION_EMAIL' => '', 'PAYSTACK_SECRET_KEY' => '',
    'PAYSTACK_BASE_URL' => 'https://api.paystack.co', 'PAYSTACK_CHECKOUT_ORIGIN' => 'https://checkout.paystack.com',
    'LISTING_FEE_AMOUNT' => '', 'LISTING_FEE_CURRENCY' => 'GHS', 'NEW_LISTING_DAYS' => 30,
    'TRUSTED_PROXIES' => '', 'HSTS' => false, 'FORCE_HTTPS' => true, 'RETENTION_DAYS' => '', 'BACKUP_KEY' => '',
    'SCRATCH_DB_NAME' => 'selhomes_restore_test', 'AI_PERCENT_AI' => '', 'AI_PERCENT_STUDENT' => '',
];

const CONFIG_REQUIRED = [
    'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'SITE_URL', 'APP_ENV', 'APP_SECRET',
    'STORAGE_PATH', 'MAIL_FROM', 'INQUIRY_NOTIFICATION_EMAIL',
];

function load_config(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $path = getenv('SELHOMES_CONFIG') ?: dirname(__DIR__) . '/config.local.php';
    $fromFile = is_file($path) ? require $path : [];
    $merged = array_merge(CONFIG_DEFAULTS, is_array($fromFile) ? $fromFile : []);

    // Environment variables override only keys we already know about.
    foreach (array_keys(CONFIG_DEFAULTS) as $key) {
        $env = getenv($key);
        if ($env !== false && $env !== '') {
            $merged[$key] = $env;
        }
    }
    $merged['DEBUG'] = filter_var($merged['DEBUG'], FILTER_VALIDATE_BOOLEAN);
    $merged['HSTS'] = filter_var($merged['HSTS'], FILTER_VALIDATE_BOOLEAN);
    $merged['FORCE_HTTPS'] = filter_var($merged['FORCE_HTTPS'], FILTER_VALIDATE_BOOLEAN);
    $merged['SITE_URL'] = rtrim((string) $merged['SITE_URL'], '/');

    $problems = [];
    foreach (CONFIG_REQUIRED as $key) {
        if (!isset($merged[$key]) || $merged[$key] === '') {
            $problems[] = "missing $key";
        }
    }
    if (!in_array($merged['APP_ENV'], ['local', 'test', 'staging', 'production'], true)) {
        $problems[] = 'APP_ENV must be local, test, staging or production';
    }
    if (strlen((string) $merged['APP_SECRET']) < 32) {
        $problems[] = 'APP_SECRET must be at least 32 characters';
    }
    if (!filter_var($merged['SITE_URL'], FILTER_VALIDATE_URL)) {
        $problems[] = 'SITE_URL is not a valid URL';
    }
    if (!in_array($merged['MAIL_TRANSPORT'], ['brevo', 'fake', 'none'], true)) {
        $problems[] = 'MAIL_TRANSPORT must be brevo, fake or none';
    }
    if ($merged['MAIL_TRANSPORT'] === 'brevo' && $merged['MAIL_API_KEY'] === '') {
        $problems[] = 'MAIL_API_KEY is required for the brevo transport';
    }
    $isLive = in_array($merged['APP_ENV'], ['staging', 'production'], true);
    if ($isLive && $merged['DEBUG']) {
        $problems[] = 'DEBUG must be false outside local/test';
    }
    if ($isLive && $merged['MAIL_TRANSPORT'] === 'fake') {
        $problems[] = 'the fake mail transport is only allowed in local/test';
    }
    if ($merged['APP_ENV'] === 'production' && !$merged['FORCE_HTTPS']) {
        $problems[] = 'production must use HTTPS (FORCE_HTTPS true); use APP_ENV=staging on an HTTP-only server';
    }
    if ($merged['APP_ENV'] === 'production' && str_starts_with((string) $merged['PAYSTACK_SECRET_KEY'], 'sk_test_')) {
        $problems[] = 'production must not use a Paystack test key';
    }

    if ($problems) {
        // Log the detail for the operator; the browser only gets a generic 500.
        error_log('SELHOMES configuration error: ' . implode('; ', $problems));
        throw new RuntimeException('Configuration invalid');
    }

    $config = $merged;
    return $config;
}

function config(string $key): mixed
{
    return load_config()[$key] ?? null;
}

function app_env_is(string ...$envs): bool
{
    return in_array(config('APP_ENV'), $envs, true);
}

/** Absolute storage sub-directory, created on demand with restrictive permissions. */
function storage_path(string $sub = ''): string
{
    $root = rtrim((string) config('STORAGE_PATH'), '/');
    $path = $sub === '' ? $root : $root . '/' . $sub;
    if (!is_dir($path)) {
        mkdir($path, 0750, true);
    }
    return $path;
}
