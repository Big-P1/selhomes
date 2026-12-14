<?php
/*
 * SELHOMES — configuration template.
 * Copy to config.local.php (git-ignored, outside public/) and fill in real values.
 * Any key can also be overridden by an environment variable with the same name.
 * Values marked CONFIRM must come from the business owner; never publish placeholders.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with configuration templates and environment variables.
 * Human contribution (as reported): Defined hosting, database and business configuration requirements.
 */

return [
    // --- Environment -------------------------------------------------------
    'APP_ENV'   => 'local',          // local | test | staging | production
    'DEBUG'     => false,            // never true in staging/production
    'SITE_URL'  => 'http://127.0.0.1:8000',   // canonical URL, no trailing slash. CONFIRM domain.
    'APP_SECRET' => '',              // 64+ random characters: php -r "echo bin2hex(random_bytes(32));"

    // --- Database (runtime account: SELECT/INSERT/UPDATE/DELETE only) -----
    'DB_HOST'     => '127.0.0.1',
    'DB_PORT'     => 3306,
    'DB_NAME'     => 'selhomes',
    'DB_USER'     => 'selhomes_app',
    'DB_PASSWORD' => '',

    // --- Storage (absolute path OUTSIDE the web root) ----------------------
    'STORAGE_PATH' => __DIR__ . '/storage',

    // --- Email ---------------------------------------------------------------
    'MAIL_TRANSPORT' => 'fake',      // brevo | fake (local/test only) | none
    'MAIL_API_KEY'   => '',          // Brevo API key (server-side only). CONFIRM provider.
    'MAIL_API_URL'   => 'https://api.brevo.com/v3/smtp/email',
    'MAIL_FROM'      => 'no-reply@example.com',        // CONFIRM verified sender
    'MAIL_FROM_NAME' => 'SELHOMES',
    'INQUIRY_NOTIFICATION_EMAIL' => 'inquiries@example.com', // CONFIRM

    // --- Paystack (listing service fee only; property sales stay offline) ---
    'PAYSTACK_SECRET_KEY' => '',     // sk_test_... for staging, sk_live_... only after approval
    'PAYSTACK_BASE_URL'   => 'https://api.paystack.co',
    'PAYSTACK_CHECKOUT_ORIGIN' => 'https://checkout.paystack.com',
    'LISTING_FEE_AMOUNT'  => '1.00', // GH₵ 1 for the demo. CONFIRM the real fee. Empty = payments hidden.
    'LISTING_FEE_CURRENCY' => 'GHS',

    // --- Behaviour -------------------------------------------------------------
    'NEW_LISTING_DAYS' => 30,        // listings published within N days show as "New"
    'TRUSTED_PROXIES'  => '',        // comma-separated proxy IPs; empty = trust REMOTE_ADDR only
    'HSTS'             => false,     // enable only after HTTPS is verified on the real domain
    'FORCE_HTTPS'      => true,      // false ONLY on an HTTP-only staging/school server (never production)
    'RETENTION_DAYS'   => '',        // CONFIRM; empty = purge tool refuses to delete anything

    // --- Backups ---------------------------------------------------------------
    'BACKUP_KEY'        => '',       // 64 hex chars; store a copy offline. php -r "echo bin2hex(random_bytes(32));"
    'SCRATCH_DB_NAME'   => 'selhomes_restore_test',

    // --- AI declaration (CS442 Task 1.4) -------------------------------------
    // Fill in honestly; both must add up to 100. Empty = banner says "pending".
    'AI_PERCENT_AI'      => '',
    'AI_PERCENT_STUDENT' => '',
];
