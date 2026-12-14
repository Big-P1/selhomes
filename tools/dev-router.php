<?php
/*
 * SELHOMES — optional router for PHP's built-in development server.
 * Mimics the .htaccess rules (old .html redirects, dot-file blocking).
 *   php -S 127.0.0.1:8000 -t public tools/dev-router.php
 * Development only. Never use the built-in server in production.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with local development routing and request handling.
 * Human contribution (as reported): Established development environment and application accessibility requirements.
 */

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (preg_match('#(^|/)\.#', $path)) {
    http_response_code(403);
    exit('Forbidden');
}
$redirects = ['/index.html' => '/index.php', '/sell.html' => '/sell.php', '/property.html' => '/buy.php'];
if (isset($redirects[$path])) {
    header('Location: ' . $redirects[$path], true, 301);
    exit;
}
if ($path === '/buy.html') {
    $query = $_SERVER['QUERY_STRING'] ?? '';
    header('Location: /buy.php' . ($query !== '' ? '?' . $query : ''), true, 301);
    exit;
}
// Unlike Apache, the built-in server falls back to index.php for unknown
// paths; answer 404 instead so tests see the same behaviour as production.
$file = realpath(__DIR__ . '/../public' . $path);
$publicRoot = realpath(__DIR__ . '/../public');
if ($path !== '/' && ($file === false || !str_starts_with($file, $publicRoot) || is_dir($file))) {
    http_response_code(404);
    exit('Not found');
}
return false; // let the built-in server handle the file normally
