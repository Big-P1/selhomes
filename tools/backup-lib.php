<?php
/*
 * SELHOMES — helpers shared by backup.php and restore-test.php (CLI only).
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with reusable backup and restoration functions.
 * Human contribution (as reported): Established data protection and recovery requirements.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function backup_key(): string
{
    $hex = (string) config('BACKUP_KEY');
    if (!preg_match('/^[a-f0-9]{64}$/', $hex)) {
        fwrite(STDERR, "BACKUP_KEY must be 64 hex characters. Generate one with: php -r \"echo bin2hex(random_bytes(32));\"\n");
        exit(1);
    }
    return sodium_hex2bin($hex);
}

/** Run a program with a fixed argument list (no shell, so nothing can be injected). */
function run_command(array $args, ?string $stdinFile = null): void
{
    $spec = [0 => $stdinFile ? ['file', $stdinFile, 'r'] : ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($args, $spec, $pipes);
    if (!is_resource($proc)) {
        throw new RuntimeException('Could not start ' . $args[0]);
    }
    if (!$stdinFile) {
        fclose($pipes[0]);
    }
    stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($proc) !== 0) {
        throw new RuntimeException($args[0] . ' failed: ' . trim(preg_replace('/password\S*/i', '[hidden]', (string) $err)));
    }
}

const BACKUP_CHUNK = 65536;

function encrypt_file(string $source, string $target, string $key): void
{
    $in = fopen($source, 'rb');
    $out = fopen($target, 'wb');
    [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
    fwrite($out, $header);
    while (!feof($in)) {
        $chunk = (string) fread($in, BACKUP_CHUNK);
        $tag = feof($in) ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
        fwrite($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $tag));
    }
    fclose($in);
    fclose($out);
}

function decrypt_file(string $source, string $target, string $key): void
{
    $in = fopen($source, 'rb');
    $out = fopen($target, 'wb');
    $header = fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
    $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
    $finished = false;
    while (!feof($in)) {
        $chunk = fread($in, BACKUP_CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
        if ($chunk === '' || $chunk === false) {
            break;
        }
        $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk);
        if ($result === false) {
            throw new RuntimeException('Backup is corrupted or the key is wrong.');
        }
        [$plain, $tag] = $result;
        fwrite($out, $plain);
        if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
            $finished = true;
            break;
        }
    }
    fclose($in);
    fclose($out);
    if (!$finished) {
        throw new RuntimeException('Backup is truncated.');
    }
}

function remove_tree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($dir);
}
