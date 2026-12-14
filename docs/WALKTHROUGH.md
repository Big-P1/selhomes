# Code walkthrough — how each flow works

<!--
AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
AI-assisted sections, reasons and implications: Assisted with technical explanations and documentation of file relationships.
Human contribution (as reported): Established project requirements, intended functionality and business context.
-->


Read this with the code open. Every flow follows the same shape: **request → bootstrap → controller → business function → SQL → response**, with failures handled explicitly.

## 0. Every request: `app/bootstrap.php`
1. `require`s the helper files in `app/`.
2. `install_error_handlers()` (`app/errors.php`) turns PHP warnings into exceptions and sends any uncaught exception to `handle_exception()`, which shows `templates/errors/error.php` with a random reference and logs the detail privately.
3. `load_config()` (`app/config.php`) reads `config.local.php`, applies environment overrides, and **refuses to start** if a required value is missing or unsafe (e.g. DEBUG on in production).
4. Redirects to HTTPS on staging/production, sends security headers (`send_security_headers()`), and starts the hardened session (`start_secure_session()`).

```php
// public/buy.php — a typical thin controller
require dirname(__DIR__) . '/app/bootstrap.php';   // 1. everything above
allow_methods('GET', 'HEAD');                       // 2. 405 for anything else
$filters = public_filters($_GET);                   // 3. validate input (falls back to "all")
$result = search_published($filters);               // 4. parameterised SQL
render('header', ['page' => $page]);                // 5. output, escaped with e()
```

## 1. Search and catalogue — `public/buy.php`, `app/properties.php`
- `public_filters()` accepts only known category/community names, `GHS`/`USD`, a sort key from `PUBLIC_SORTS`, a page number, and up to 100 characters of search text.
- `search_published()` builds `WHERE p.publication_status = 'published' AND …` from fixed fragments with `?` placeholders. The search text becomes `%text%` after `like_escape()`, so `%` and `_` are literal. The four LIKE conditions are bracketed together so they combine with the other filters using AND.
- Two queries: `COUNT(*)` for the total, then the page with `LIMIT 12 OFFSET n`. Cover images come from a sub-select (lowest `sort_order`), so there is no N+1 query loop in PHP.
- Price sorting is `currency, price` so GHS and USD prices are never compared as if equal.
- Failure: a database error becomes a 500 page with a reference; invalid filters simply show all listings.

## 2. Property page — `public/property.php`
- `id` must be digits → `published_property()` returns the listing only if `publication_status = 'published'`; otherwise `abort(404)`. Staff with the `properties` permission can add `&preview=1` to see drafts (`admin_property()`).
- The gallery prints real links (`?img=2`) so it works without JS; `main.js` upgrades them to instant swaps.
- The inquiry form is inside a modal that opens through the URL fragment `#enquiry-modal` (pure CSS `:target`), and JS adds focus handling.

## 3. Seller questionnaire — `public/sell.php` → `submit_seller_request()` in `app/inquiries.php`
1. `post_body_too_large()` detects when PHP discarded an oversized upload.
2. `csrf_verify()`; `guard_public_form()` rejects unexpected fields and the honeypot, and counts the IP against the 6-per-hour limit.
3. Each field goes through a validator (`input_text`, `input_phone` → E.164 such as `+233241234567`, `input_decimal` → exact string like `450000.00`, `input_enum`…). Errors are collected per field, then the form is re-shown with status **422** and the safe values.
4. `submission_key_is_ours()` makes sure the hidden key was issued to this session.
5. Photos: `check_upload_batch()` (count, size, name) then `store_image()` for each — files are written to `storage/private-uploads/` **before** the database transaction; if anything later fails they are deleted.
6. `db_transaction()` inserts the request, its images and a `notification_jobs` row. If the UNIQUE `submission_key` already exists (refresh/double click) we show the first reference instead of saving twice.
7. After commit: `send_new_job_now()` tries the email; then **303 redirect** to `thanks.php` (POST/redirect/GET). The reference is kept in the session, never looked up from the URL.

## 4. Secure images — `app/images.php`, `public/image.php`
`store_image()` order matters: `finfo` MIME → `getimagesize()` dimensions (header only, so a 20,000-pixel bomb is rejected before decoding) → decode with GD → fix orientation → resize to 1600 px and 640 px → `imagewebp()` to a `.part` file → atomic `rename()`. The new file has none of the original bytes, so EXIF/GPS and hidden payloads are gone. Keys are `bin2hex(random_bytes(16))`; `image_file()` only accepts that pattern, which makes path traversal impossible.
`image.php` decides who may see a key (published → everyone; draft → staff with `properties`; seller upload → staff with `inquiries`) and returns 404 otherwise.

## 5. Buyer inquiry — `submit_buyer_inquiry()`
Same pattern as the seller form. The property comes from the URL and is re-checked **inside** the transaction with `SELECT … FOR UPDATE` so a listing unpublished a moment earlier cannot receive an inquiry. The hidden `property_id` must match; title and price are never read from the form.

## 6. Staff login and sessions — `app/auth.php`
- `attempt_login()`: check throttles → fetch by normalised email → `password_verify()` (against a dummy hash if the account does not exist) → on failure count it and return a generic message → on success `session_regenerate_id(true)`, store `staff_id`, `session_version`, `login_at`, rotate CSRF.
- `current_user()` runs on every portal request: idle (30 min) and absolute (8 h) limits, then reloads the staff row and compares `status` and `session_version`. Changing a role, disabling or resetting a password increments `session_version`, so all old sessions fail this check.
- `require_permission('properties')` = login required + role check via `ROLE_PERMISSIONS` + `no-store` headers; failures are audited.
- Tokens: `issue_staff_token()` stores `hash('sha256', $token)`; `redeem_staff_token()` locks the row, checks it is unused and unexpired, marks it used and sets the password in one transaction.

## 7. Listing management — `public/admin/property-edit.php`
- Save: `validate_property_form()` → `create_property()` or `update_property($id, $version, …)`. The UPDATE has `WHERE id = ? AND version = ?`; zero rows changed means someone else saved first → **409** and nothing is overwritten.
- State buttons call `change_property_state()`, which locks the row, checks the version, and for **publish** runs `publish_problems_for()` (title, description, location, type, price, ≥1 photo, land without beds/baths).
- Photos: `add_listing_images()`, `move_listing_image()` (re-numbers `sort_order` in two passes to respect the UNIQUE constraint), `delete_listing_image()` (refuses to remove the last photo of a published listing; deletes files only after commit).

## 8. Seller → draft — `convert_seller_request()`
Locks the seller row; requires status `approved` and no previous conversion; maps the type to a category; inserts a **draft** with property facts only; copies only the ticked photos to new random keys with `copy_private_to_listing()`; sets `converted_property_id` (UNIQUE). Copied files are removed again if the transaction fails.

## 9. Email queue — `app/mail.php`
`queue_notification()` (inside the inquiry transaction) → `process_notification()` claims the job with an atomic `UPDATE … WHERE status IN (…) AND lease expired`, sends a minimal message (reference + portal link) through `mail_send()`, and records `sent` or `failed` with a short code and exponential back-off. `tools/retry-mail.php` runs from cron.

## 10. Listing-fee payment — `app/payments.php`
`start_listing_fee_payment()` creates a pending `payments` row, calls Paystack `transaction/initialize` (amount in pesewas from `decimal_to_minor()`, channels card + mobile_money) and redirects to the checkout URL only if it starts with the configured Paystack origin. `verify_payment()` calls `transaction/verify` with the secret key, checks amount and currency, and updates the row with `WHERE status <> 'success'` so repeated callbacks/webhooks change nothing twice. `paystack-webhook.php` accepts only bodies whose HMAC-SHA512 matches `x-paystack-signature`.

## Why these variables and tables exist
See `docs/ERD.md` for every table and column. Constants at the top of each `app/*.php` file (for example `IMAGE_MAX_BYTES`, `SESSION_IDLE_SECONDS`, `THROTTLE_LIMITS`, `SELLER_TRANSITIONS`) hold the rules in one place so they are easy to explain and change.
