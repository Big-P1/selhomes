<?php
/*
 * SELHOMES — error handling and structured logging.
 * Public users see a generic message plus a random reference; the detail
 * (exception, file, line) goes only to the private log.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with error handling, private logging and safe public messages.
 * Human contribution (as reported): Defined requirements for protecting confidential information during application failures.
 */

declare(strict_types=1);

/** An expected HTTP failure (404, 403, 422 ...). Its message is safe to show. */
final class HttpError extends RuntimeException
{
    public function __construct(public readonly int $status, string $message = '', public readonly array $headers = [])
    {
        parent::__construct($message);
    }
}

function abort(int $status, string $message = '', array $headers = []): never
{
    throw new HttpError($status, $message, $headers);
}

/** Random per-request ID used in logs and shown to users as an error reference. */
function request_id(): string
{
    static $id = null;
    return $id ??= bin2hex(random_bytes(8));
}

/** Write one JSON log line. Never pass passwords, tokens or message bodies here. */
function log_event(string $level, string $message, array $context = []): void
{
    $clean = static fn ($v) => is_scalar($v) || $v === null
        ? str_replace(["\r", "\n"], ' ', (string) $v)
        : '[' . gettype($v) . ']';
    $line = json_encode([
        'ts' => gmdate('c'),
        'request_id' => request_id(),
        'level' => $level,
        'message' => $clean($message),
        'context' => array_map($clean, $context),
    ], JSON_UNESCAPED_SLASHES) . "\n";

    try {
        $dir = storage_path('logs');
        file_put_contents($dir . '/app-' . gmdate('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    } catch (Throwable) {
        error_log(trim($line));
    }
}

const HTTP_REASONS = [
    400 => 'Bad request', 403 => 'Access denied', 404 => 'Page not found',
    405 => 'Method not allowed', 409 => 'Conflict', 413 => 'Upload too large',
    422 => 'Please check your details', 429 => 'Too many requests',
    500 => 'Something went wrong', 503 => 'Service unavailable',
];

function handle_exception(Throwable $e): void
{
    $status = $e instanceof HttpError ? $e->status : 500;
    $public = $e instanceof HttpError && $e->getMessage() !== '' ? $e->getMessage() : null;

    if ($status >= 500) {
        log_event('error', get_class($e) . ': ' . $e->getMessage(), [
            'file' => $e->getFile(), 'line' => $e->getLine(),
        ]);
    }

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Error ($status): " . $e->getMessage() . "\n");
        exit(1);
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($status);
        header('Cache-Control: no-store');
        if ($e instanceof HttpError) {
            foreach ($e->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }
    }

    $title = HTTP_REASONS[$status] ?? 'Error';
    $message = $public ?? match (true) {
        $status === 404 => 'The page you are looking for does not exist or is no longer available.',
        $status === 403 => 'You do not have permission to view this page.',
        default => 'An unexpected error occurred. Please try again later.',
    };
    $reference = request_id();
    $debug = (function_exists('config') && @config('DEBUG') && $status >= 500) ? (string) $e : null;

    try {
        require dirname(__DIR__) . '/templates/errors/error.php';
    } catch (Throwable) {
        echo 'Error ' . $status . '. Reference: ' . $reference;
    }
}

function install_error_handlers(): void
{
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $severity)) {
            return false;
        }
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    set_exception_handler('handle_exception');
}
