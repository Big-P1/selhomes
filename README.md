# SELHOMES — Ghana real-estate marketing website (PHP)

<!--
AI contribution declaration (supplied estimate; not independently verified): AI 25%, Human 75%.
AI-assisted sections, reasons and implications: Assisted with organizing the project overview and installation instructions.
Human contribution (as reported): Established project objectives, business context and intended website functionality.
-->


SELHOMES helps people buy and sell homes, land and commercial property in Ghana. This project turns the original static site (Netlify) into a secure, server-rendered PHP application with a private staff portal, while keeping the public design.

## What it does

**Public site** (no visitor accounts)
- Home: hero search, About, Featured Properties, New Listings (derived from publish date), Explore by Community, Why SELHOMES.
- Buy: Residential / Commercial / Land tabs, community, keyword and currency filters, sorting, pagination — all plain GET links, so it works without JavaScript.
- Property page: gallery, price and currency, specs (no beds/baths for land), features, buyer inquiry form, optional WhatsApp/phone (only if approved in Settings).
- Sell: the original questionnaire as a real form with up to 10 photos, saved to the database.
- **Listing service fee via Paystack** (Mobile Money and card) after a seller submits. Property sales themselves never happen online.
- Saved properties (session-based), Contact, Mortgage (“Coming Soon”, no calculator), Privacy and Terms drafts, AI declaration.

**Staff portal** (`/admin/`, login required)
- Overview with live counts and failed-email retry.
- Properties: create draft, edit, private preview, publish/unpublish/archive, feature, availability, “documents verified” label, photo upload/reorder/cover/delete.
- Seller requests and buyer inquiries: status workflow, assignment, private notes; approved seller requests become one draft listing.
- Listing fees, Media, Settings (public contact details), Staff (invite, roles, disable), Activity log.
- Roles: **admin**, **property_manager**, **support** (see `docs/ADMIN.md`).

## Technology
Plain PHP 8.3+, PDO + MySQL 8 / MariaDB 10.6+ (InnoDB, utf8mb4), Apache (cPanel compatible), vanilla CSS/JS, no framework or build step. PHP extensions: pdo_mysql, mbstring, fileinfo, gd (JPEG/PNG/WebP), openssl, curl, sodium, session, intl (optional).

## File tree
```
selhomes/
  README.md  .gitignore  .htaccess  config.example.php  (config.local.php — you create, git-ignored)
  app/          bootstrap, config, db, auth, csrf, validation, properties, inquiries,
                images, mail, payments, throttle, audit, settings, view, errors
  templates/    header, footer, property-card, admin/auth layouts, pagination, errors/
  public/       ← the ONLY web document root
    index.php buy.php property.php sell.php thanks.php saved.php contact.php mortgage.php
    privacy.php terms.php ai-declaration.php login.php logout.php activate.php forgot.php
    reset.php image.php health.php sitemap.php pay.php payment-callback.php paystack-webhook.php
    admin/      index, properties, property-edit, seller-requests, seller-request,
                buyer-inquiries, buyer-inquiry, payments, media, settings, staff, activity
    assets/     selhomes-round.webp, favicon.png, apple-touch-icon.png, hero.jpg, about.jpg, fonts/
    css/        style.css (original + PHP-build additions), admin.css
    js/         main.js, admin.js
    .htaccess .user.ini robots.txt
  database/     schema.sql, migrations/001_initial_schema.sql
  storage/      listing-images/ private-uploads/ sessions/ logs/ backups/ tmp/   (git-ignored)
  tools/        migrate, create-admin, seed-test, retry-mail, backup, restore-test, purge, dev-router
  tests/        run.php, config.test.example.php, fixtures/
  docs/         WALKTHROUGH, ERD, FLOWCHARTS, SECURITY, DEPLOY, ADMIN, DEMO, AI-DECLARATION, TEST-RESULTS, CHANGES
```

## Quick start (local)
Full Windows-friendly steps are in `docs/DEPLOY.md`. In short:
```bash
cp config.example.php config.local.php          # then edit DB settings and APP_SECRET
DB_USER=selhomes_migrate DB_PASSWORD=... php tools/migrate.php
php tools/create-admin.php                       # first admin, no default password
php tools/import-listings.php                    # real SELHOMES listings + photos (watermarked) + SOLD examples
php -d upload_max_filesize=3M -d post_max_size=32M -S 127.0.0.1:8000 -t public tools/dev-router.php
```
Public site: http://127.0.0.1:8000 — Staff portal: http://127.0.0.1:8000/login.php

## Tests
```bash
cp tests/config.test.example.php tests/config.test.php
php tests/run.php
```
200 automated checks against a real MariaDB database (last run: all passed — see `docs/TEST-RESULTS.md`).

## Values the owner must CONFIRM before launch
Official phone, public email, WhatsApp number, notification email, office address/hours, social links, genuine property photos and permission to use them, real listings/prices/currencies, staff names and emails, domain and PHP hosting, email provider (Brevo proposed) and verified sender, **listing fee amount and refund terms**, Paystack live account, retention period, approved privacy/terms wording, and the “Why SELHOMES” wording. None of these are invented in the code; empty values are hidden.

## Known limitations
- Multi-factor authentication is not implemented (recommended before public launch; see `docs/SECURITY.md`).
- Apache `.htaccess` rules are verified only by reading; they must be tested on staging.
- Real Brevo and real Paystack calls are untested here (the tests use a fake transport and a fake gateway).
- The two SOLD examples are for the demo; remove them (or replace with genuine past sales) before the public launch.
