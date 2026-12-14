<?php
/*
 * SELHOMES — server-side input validation. Browser checks are a
 * convenience only; everything is re-checked here. Each function returns a
 * clean value or records a field error in $errors.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with reusable server-side validation functions.
 * Human contribution (as reported): Defined mandatory fields, acceptable information and business validation requirements.
 */

declare(strict_types=1);

const MAX_NAME = 120;
const MAX_EMAIL = 254;
const MAX_LOCATION = 200;
const MAX_MESSAGE = 4000;

/**
 * Read one text field. Rejects arrays, trims whitespace, normalises Unicode,
 * removes nothing silently: control characters cause an error instead.
 */
function input_text(array $src, string $key, string $label, int $max, bool $required, array &$errors, bool $multiline = false): string
{
    $raw = $src[$key] ?? '';
    if (!is_string($raw)) {
        $errors[$key] = "$label has an invalid format.";
        return '';
    }
    if (!mb_check_encoding($raw, 'UTF-8')) {
        $errors[$key] = "$label contains invalid characters.";
        return '';
    }
    $value = trim(str_replace("\r\n", "\n", $raw));
    if (class_exists('Normalizer')) {
        $value = Normalizer::normalize($value, Normalizer::FORM_C) ?: $value;
    }
    $controls = $multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u';
    if (preg_match($controls, $value)) {
        $errors[$key] = "$label contains characters that are not allowed.";
        return $value;
    }
    if ($required && $value === '') {
        $errors[$key] = "$label is required.";
    } elseif (mb_strlen($value) > $max) {
        $errors[$key] = "$label must be $max characters or fewer.";
    }
    return $value;
}

function input_email(array $src, string $key, array &$errors, bool $required = true): string
{
    $value = input_text($src, $key, 'Email address', MAX_EMAIL, $required, $errors);
    if ($value !== '' && !isset($errors[$key])) {
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $errors[$key] = 'Enter a valid email address, like name@example.com.';
        }
        $value = normalize_email($value);
    }
    return $value;
}

function normalize_email(string $email): string
{
    return mb_strtolower(trim($email));
}

/**
 * Normalise a phone number to international E.164 form.
 * Ghana local numbers such as 024 123 4567 become +233241234567.
 */
function validate_phone(string $raw): ?string
{
    $digits = preg_replace('/[\s\-().]/', '', $raw);
    if (preg_match('/^0\d{9}$/', $digits)) {
        $digits = '+233' . substr($digits, 1);
    } elseif (str_starts_with($digits, '00')) {
        $digits = '+' . substr($digits, 2);
    }
    return preg_match('/^\+[1-9]\d{7,14}$/', $digits) ? $digits : null;
}

function input_phone(array $src, string $key, array &$errors, bool $required = true): string
{
    $value = input_text($src, $key, 'Phone number', 30, $required, $errors);
    if ($value === '' || isset($errors[$key])) {
        return $value;
    }
    $normalized = validate_phone($value);
    if ($normalized === null) {
        $errors[$key] = 'Enter a valid phone number, e.g. 024 123 4567 or +233 24 123 4567.';
        return $value;
    }
    return $normalized;
}

/**
 * Positive decimal with at most 2 places, returned as a string so it is
 * stored exactly in DECIMAL(15,2) without floating-point rounding.
 */
function input_decimal(array $src, string $key, string $label, bool $required, array &$errors, string $max = '9999999999999.99'): ?string
{
    $value = input_text($src, $key, $label, 20, $required, $errors);
    if ($value === '' || isset($errors[$key])) {
        return null;
    }
    $clean = str_replace([',', ' '], '', $value);
    if (!preg_match('/^\d{1,13}(\.\d{1,2})?$/', $clean) || bccomp_simple($clean, '0') <= 0 || bccomp_simple($clean, $max) > 0) {
        $errors[$key] = "$label must be a positive number (up to 2 decimal places).";
        return null;
    }
    return $clean;
}

/** Compare two non-negative decimal strings without floats. */
function bccomp_simple(string $a, string $b): int
{
    [$ai, $af] = array_pad(explode('.', $a), 2, '');
    [$bi, $bf] = array_pad(explode('.', $b), 2, '');
    $ai = ltrim($ai, '0') ?: '0';
    $bi = ltrim($bi, '0') ?: '0';
    if (strlen($ai) !== strlen($bi)) {
        return strlen($ai) <=> strlen($bi);
    }
    $cmp = strcmp($ai . str_pad($af, 2, '0'), $bi . str_pad($bf, 2, '0'));
    return $cmp <=> 0;
}

/** Decimal string "150.5" -> integer minor units 15050 (pesewas/cents). */
function decimal_to_minor(string $amount): int
{
    [$whole, $frac] = array_pad(explode('.', $amount), 2, '');
    return (int) $whole * 100 + (int) str_pad(substr($frac, 0, 2), 2, '0');
}

function input_enum(array $src, string $key, string $label, array $allowed, bool $required, array &$errors): ?string
{
    $value = $src[$key] ?? '';
    if (!is_string($value)) {
        $errors[$key] = "$label has an invalid format.";
        return null;
    }
    if ($value === '') {
        if ($required) {
            $errors[$key] = "Choose a $label.";
        }
        return null;
    }
    if (!in_array($value, $allowed, true)) {
        $errors[$key] = "Choose a valid $label.";
        return null;
    }
    return $value;
}

function input_int(array $src, string $key, string $label, int $min, int $max, bool $required, array &$errors): ?int
{
    $value = $src[$key] ?? '';
    if (!is_string($value) && !is_int($value)) {
        $errors[$key] = "$label has an invalid format.";
        return null;
    }
    $value = trim((string) $value);
    if ($value === '') {
        if ($required) {
            $errors[$key] = "$label is required.";
        }
        return null;
    }
    if (!preg_match('/^-?\d{1,9}$/', $value) || (int) $value < $min || (int) $value > $max) {
        $errors[$key] = "$label must be a whole number from $min to $max.";
        return null;
    }
    return (int) $value;
}

/** Bathrooms allow halves (4.5). Returned as a string for DECIMAL(3,1). */
function input_half_number(array $src, string $key, string $label, float $max, array &$errors): ?string
{
    $value = $src[$key] ?? '';
    if (!is_string($value)) {
        $errors[$key] = "$label has an invalid format.";
        return null;
    }
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    if (!preg_match('/^\d{1,2}(\.[05])?$/', $value) || (float) $value <= 0 || (float) $value > $max) {
        $errors[$key] = "$label must be a number like 3 or 4.5 (up to $max).";
        return null;
    }
    return $value;
}

function input_checkbox(array $src, string $key): bool
{
    return isset($src[$key]) && $src[$key] === '1';
}

/** Reject requests carrying fields the form never had (mass-assignment guard). */
function reject_unexpected_fields(array $src, array $allowed): void
{
    $unexpected = array_diff(array_keys($src), $allowed);
    if ($unexpected) {
        log_event('warning', 'Unexpected form fields', ['fields' => implode(',', array_slice($unexpected, 0, 5))]);
        abort(400, 'The form contained unexpected fields. Please refresh the page and try again.');
    }
}

/** True when PHP discarded the body because it exceeded post_max_size. */
function post_body_too_large(): bool
{
    $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    return is_post() && $length > 0 && empty($_POST) && empty($_FILES);
}
