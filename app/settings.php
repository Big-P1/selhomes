<?php
/*
 * SELHOMES — public business settings (phone, email, WhatsApp, address).
 * Strict allowlist: only these keys exist, each with its own validator.
 * Empty settings are simply hidden on the public site; nothing is invented.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with settings management and validation.
 * Human contribution (as reported): Determined configurable business information and operational requirements.
 */

declare(strict_types=1);

const SETTINGS_ALLOWLIST = [
    'public_phone'    => ['label' => 'Public phone number', 'type' => 'phone'],
    'public_email'    => ['label' => 'Public email address', 'type' => 'email'],
    'whatsapp_number' => ['label' => 'WhatsApp number (approved for click-to-chat)', 'type' => 'phone'],
    'office_address'  => ['label' => 'Office address', 'type' => 'text', 'max' => 200],
    'office_hours'    => ['label' => 'Office hours', 'type' => 'text', 'max' => 120],
    'facebook_url'    => ['label' => 'Facebook page URL', 'type' => 'url'],
    'instagram_url'   => ['label' => 'Instagram profile URL', 'type' => 'url'],
];

function setting(string $key): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (db_all('SELECT setting_key, setting_value FROM site_settings') as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable) {
            // Database down: show no contact details rather than failing the page.
        }
    }
    return isset(SETTINGS_ALLOWLIST[$key]) ? (string) ($cache[$key] ?? '') : '';
}

/** Validate submitted settings. Returns [clean values, errors]. */
function validate_settings(array $src): array
{
    $errors = [];
    $clean = [];
    foreach (SETTINGS_ALLOWLIST as $key => $spec) {
        $label = $spec['label'];
        $value = match ($spec['type']) {
            'phone' => input_phone($src, $key, $errors, false),
            'email' => input_email($src, $key, $errors, false),
            'text'  => input_text($src, $key, $label, $spec['max'], false, $errors),
            'url'   => input_text($src, $key, $label, 300, false, $errors),
        };
        if ($spec['type'] === 'url' && $value !== '' && !isset($errors[$key])) {
            // Only https links are allowed, which blocks javascript: and data: URLs.
            if (!filter_var($value, FILTER_VALIDATE_URL) || !str_starts_with(strtolower($value), 'https://')) {
                $errors[$key] = "$label must be a full https:// link.";
            }
        }
        $clean[$key] = $value;
    }
    return [$clean, $errors];
}

function save_settings(array $clean, int $staffId): void
{
    db_transaction(function (PDO $pdo) use ($clean, $staffId) {
        $stmt = $pdo->prepare(
            'INSERT INTO site_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
        );
        foreach ($clean as $key => $value) {
            if (isset(SETTINGS_ALLOWLIST[$key])) {
                $stmt->execute([$key, $value, $staffId]);
            }
        }
    });
}

/** wa.me link with digits only, or '' when no approved number is set. */
function whatsapp_link(string $text = ''): string
{
    $number = preg_replace('/\D/', '', setting('whatsapp_number'));
    if ($number === '') {
        return '';
    }
    return 'https://wa.me/' . $number . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}
