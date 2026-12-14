# Tests

<!--
AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
AI-assisted sections, reasons and implications: Assisted with organizing test execution instructions and technical documentation.
Human contribution (as reported): Established testing requirements and expected application functionality.
-->


```bash
cp tests/config.test.example.php tests/config.test.php    # edit DB credentials if needed
php tests/run.php
```

Requirements: PHP 8.3+ with curl and gd, a MySQL/MariaDB server with two disposable databases (`selhomes_test`, `selhomes_restore_test`) and a user with ALL privileges on only those two, and the `mysql`/`mysqldump` client programs (for the backup test). Node is optional (JS syntax check).

What happens: the runner refuses to start unless `APP_ENV=test`, the DB name contains `test` and `SITE_URL` is local; drops and recreates every table from `database/schema.sql`; wipes `tests/.storage`; seeds synthetic listings; starts the PHP development server (port 8099) and a fake Paystack API (port 8098, `fixtures/fake-paystack.php`); then drives the site over HTTP like a browser with JavaScript disabled. Output is one PASS/FAIL line per check and a non-zero exit code on any failure.

Not covered automatically (do these by hand on staging): Apache `.htaccess` behaviour, real HTTPS/HSTS, real Brevo delivery, real Paystack test-mode checkout, disk-full conditions, screen-reader testing. Never run attack-style tests against the live business site without written permission.
