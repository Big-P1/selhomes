# Demonstration plan (≤ 15 minutes) and likely questions

<!--
AI contribution declaration (supplied estimate; not independently verified): AI 25%, Human 75%.
AI-assisted sections, reasons and implications: Assisted with organizing the demonstration plan and suggesting relevant questions.
Human contribution (as reported): Established project demonstration requirements and intended functionality to showcase.
-->


Use local or staging with the real listings (`php tools/import-listings.php`) and synthetic test submissions only. Keep the browser address bar visible the whole time (CS442 requirement) and make sure it matches the domain/IP in your PDF.

## Script
| Time | Show | Point to make |
|---|---|---|
| 0:00 | Homepage at full width and on a phone width | Original design kept; round logo; AI declaration banner on every page |
| 1:00 | Hero search by community → Buy tabs (Land), sort by price | Real database queries via GET; prices grouped by currency |
| 2:30 | Property page gallery; turn JavaScript off and click a thumbnail | Works without JS |
| 3:30 | Sell form: submit with a missing email (JS off) | Server-side validation, 422, field errors |
| 4:30 | Submit valid request with a photo → reference | One transaction; photo re-encoded and private |
| 5:30 | Pay listing fee → Paystack test checkout → Mobile Money test → callback “Payment Successful” | Verified server-to-server; amount/currency checked; only the *fee* is paid online, never property |
| 7:00 | Log in as admin → Overview counts; Seller request with photo; Listing Fees | Role-based portal; private photo via image.php |
| 8:00 | Approve → Create draft → add description → Publish → show on public site | Workflow + publish checks |
| 9:30 | Buyer inquiry on that listing → appears in portal | |
| 10:00 | Log in as **support** in a private window → open /admin/staff.php → 403 | Authorisation enforced on the server |
| 10:45 | Dev tools: edit a form's hidden `_csrf` value → 403 | CSRF |
| 11:15 | Open a seller photo URL in a logged-out window → 404 | Private upload protection |
| 11:45 | phpMyAdmin/ERD: properties ↔ images ↔ inquiries; `docs/ERD.md` | Normalisation, foreign keys |
| 13:00 | Terminal: `php tests/run.php` → 200 passed | Evidence |
| 14:00 | Why no online property payments; why Mortgage is “Coming Soon” | Ethical/legal scope |

## Likely questions (with where to look)
- **Why each table/field?** `docs/ERD.md` data dictionary.
- **Normalisation?** Features and images in their own tables (1NF); categories/communities by ID (3NF); “New” is derived.
- **How do prepared statements stop SQL injection?** `app/db.php` → `db()` sets `ATTR_EMULATE_PREPARES=false`; values travel separately from SQL. Sort orders: `PUBLIC_SORTS` allowlist.
- **Validation vs escaping?** Validation (`app/validation.php`) decides what is accepted; escaping (`e()` in `app/view.php`) makes output safe in HTML. Both are needed.
- **CSRF vs XSS?** CSRF tricks a logged-in browser into sending a request (`app/csrf.php`); XSS injects script into a page (stopped by `e()` + CSP).
- **Session fixation?** `session_regenerate_id(true)` in `attempt_login()` + strict mode.
- **Authentication vs access control?** `attempt_login()` proves who you are; `require_permission()` + `ROLE_PERMISSIONS` decide what you may do, on every request.
- **Upload safety?** `app/images.php` → `check_upload_batch()` then `store_image()`.
- **Why transactions?** `db_transaction()` in seller submission: request, photos and email job are saved together or not at all.
- **What if email fails?** Inquiry is already committed; `notification_jobs` retries (`app/mail.php`).
- **How is the payment trusted?** `verify_payment()` calls Paystack with the secret key and checks amount/currency; webhook signatures are HMAC-checked.
- **Hosting and backups?** `docs/DEPLOY.md`, `tools/backup.php`, `tools/restore-test.php`.

## Lecturer-notes items (outline only — fill in yourself)
Title slide (thesis title, your name, major, supervisor), slide numbers, rehearsed timing, manual slide advance, your contribution, related work, demo. Note: the CS442 brief says “Presentation: No presentation” but requires a ≤15-minute video — confirm which applies. Some handwritten lecturer notes were not supplied to the AI; please check them yourself rather than relying on this outline.
