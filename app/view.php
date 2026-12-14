<?php
/*
 * SELHOMES — view and request helpers: escaping, URLs, redirects, flash
 * messages, rendering templates, prices and references.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with rendering helpers, output escaping and URL handling.
 * Human contribution (as reported): Established presentation requirements and information display conventions.
 */

declare(strict_types=1);

/** HTML-escape any value for element text or a quoted attribute. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Path prefix taken from the configured SITE_URL (never from the Host header). */
function base_path(): string
{
    $path = (string) parse_url((string) config('SITE_URL'), PHP_URL_PATH);
    return rtrim($path, '/');
}

/** Site-relative URL such as /buy.php?category=Land. */
function url(string $path = '', array $params = []): string
{
    $url = base_path() . '/' . ltrim($path, '/');
    $params = array_filter($params, static fn ($v) => $v !== null && $v !== '');
    if ($params) {
        $url .= '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }
    return $url;
}

/** Absolute URL for emails, canonical links and payment callbacks. */
function absolute_url(string $path = '', array $params = []): string
{
    $origin = (string) config('SITE_URL');
    $basePath = base_path();
    $originOnly = $basePath === '' ? $origin : substr($origin, 0, -strlen($basePath));
    return $originOnly . url($path, $params);
}

/** Static asset URL with a modification-time version for cache busting. */
function asset(string $path): string
{
    $file = dirname(__DIR__) . '/public/' . ltrim($path, '/');
    $version = is_file($file) ? (string) filemtime($file) : '1';
    return url($path, ['v' => $version]);
}

/** POST/redirect/GET helper. Only local paths are accepted. */
function redirect(string $path, array $params = [], int $status = 303): never
{
    header('Location: ' . url($path, $params), true, $status);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

/** Include a template from templates/ with the given variables in scope. */
function render(string $template, array $vars = []): void
{
    extract($vars, EXTR_SKIP);
    require dirname(__DIR__) . '/templates/' . $template . '.php';
}

function request_method(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

function is_post(): bool
{
    return request_method() === 'POST';
}

/** Reject any method not listed with 405 and an Allow header. */
function allow_methods(string ...$methods): void
{
    if (!in_array(request_method(), $methods, true)) {
        abort(405, 'This action is not available with that request method.', ['Allow' => implode(', ', $methods)]);
    }
}

/** Display a stored DECIMAL price with its own currency; never converts. */
function format_price(string|float|int $amount, string $currency): string
{
    $number = (float) $amount;
    $decimals = fmod($number, 1.0) === 0.0 ? 0 : 2;
    $formatted = number_format($number, $decimals);
    return match ($currency) {
        'USD' => '$' . $formatted,
        'GHS' => 'GH₵ ' . $formatted,
        default => $currency . ' ' . $formatted,
    };
}

/** Human-readable size such as "5,400 sq ft" or "0.65 acres". */
function format_size(?string $value, ?string $unit): string
{
    if ($value === null || $unit === null) {
        return '';
    }
    $number = (float) $value;
    $text = number_format($number, fmod($number, 1.0) === 0.0 ? 0 : 2);
    return $text . ' ' . (SIZE_UNITS[$unit] ?? $unit);
}

const SIZE_UNITS = ['sq_ft' => 'sq ft', 'sq_m' => 'sq m', 'acres' => 'acres', 'plots' => 'plots'];

/** Unguessable public reference such as SR-7KQ2M9XH4D (Crockford base32). */
function new_reference(string $prefix): string
{
    $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    $out = '';
    for ($i = 0; $i < 10; $i++) {
        $out .= $alphabet[random_int(0, 31)];
    }
    return $prefix . '-' . $out;
}

/** Client IP; X-Forwarded-For is only honoured when the direct peer is a configured proxy. */
function client_ip(): string
{
    $remote = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $trusted = array_filter(array_map('trim', explode(',', (string) config('TRUSTED_PROXIES'))));
    if ($trusted && in_array($remote, $trusted, true) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $chain = array_reverse(array_map('trim', explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])));
        foreach ($chain as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP) && !in_array($ip, $trusted, true)) {
                return $ip;
            }
        }
    }
    return $remote;
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    $trusted = array_filter(array_map('trim', explode(',', (string) config('TRUSTED_PROXIES'))));
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', $trusted, true)
        && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

/**
 * Validate a post-login "next" path. Only local admin paths are allowed,
 * which blocks open redirects such as //evil.example or https://evil.example.
 */
function safe_next(?string $next, string $default = 'admin/index.php'): string
{
    if (!is_string($next) || $next === '') {
        return $default;
    }
    if (!preg_match('#^admin/[a-z0-9\-]+\.php(\?[A-Za-z0-9=&_\-]*)?$#', $next)) {
        return $default;
    }
    return $next;
}

/** The current admin path, e.g. "admin/properties.php?page=2", for ?next=. */
function current_admin_path(): string
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $prefix = base_path() . '/';
    $relative = str_starts_with($uri, $prefix) ? substr($uri, strlen($prefix)) : ltrim($uri, '/');
    return safe_next($relative);
}

/** Text for the AI declaration banner (CS442 Task 1.4). */
function ai_declaration_text(): string
{
    $ai = (string) config('AI_PERCENT_AI');
    $student = (string) config('AI_PERCENT_STUDENT');
    if ($ai === '' || $student === '' || (int) $ai + (int) $student !== 100) {
        return 'AI declaration: percentages pending student confirmation.';
    }
    return sprintf('AI contribution: %d%% AI-assisted · %d%% independent student work.', (int) $ai, (int) $student);
}
