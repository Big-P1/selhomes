<?php
/*
 * SELHOMES — configuration for the automated tests. Copy to
 * tests/config.test.php. Uses a SEPARATE disposable database and storage;
 * tests/run.php refuses to run unless APP_ENV is "test" and DB_NAME
 * contains "test".
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with isolated testing environment configuration to protect production data.
 * Human contribution (as reported): Defined testing environment requirements and the need to separate testing from production.
 */
return [
    'APP_ENV' => 'test',
    'DEBUG' => false,
    'SITE_URL' => 'http://127.0.0.1:8099',
    'APP_SECRET' => 'test-secret-test-secret-test-secret-0123456789',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => 3306,
    'DB_NAME' => 'selhomes_test',
    'DB_USER' => 'selhomes_test',
    'DB_PASSWORD' => 'test-only-password',
    'STORAGE_PATH' => __DIR__ . '/.storage',
    'MAIL_TRANSPORT' => 'fake',
    'MAIL_FROM' => 'no-reply@example.test',
    'INQUIRY_NOTIFICATION_EMAIL' => 'staff@example.test',
    'PAYSTACK_SECRET_KEY' => 'sk_test_fake_secret',
    'PAYSTACK_BASE_URL' => 'http://127.0.0.1:8098',
    'PAYSTACK_CHECKOUT_ORIGIN' => 'http://127.0.0.1:8098',
    'LISTING_FEE_AMOUNT' => '150.00',
    'LISTING_FEE_CURRENCY' => 'GHS',
    'RETENTION_DAYS' => '',
    'BACKUP_KEY' => str_repeat('ab', 32),
    'SCRATCH_DB_NAME' => 'selhomes_restore_test',
    'AI_PERCENT_AI' => '',
    'AI_PERCENT_STUDENT' => '',
];
