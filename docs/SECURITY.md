# Security design — threats, controls, code and tests

<!--
AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
AI-assisted sections, reasons and implications: Assisted with technical security explanations and threat documentation.
Human contribution (as reported): Established security requirements, confidentiality expectations and project constraints.
-->


**Threat model:** anonymous attacker; logged-in low-privilege staff; malicious upload; stolen session; accidental staff action; database or email unavailable; direct requests with JavaScript disabled. Defence in depth across browser (CSP), PHP (validation, authorisation), database (constraints, least privilege) and hosting (Apache rules, HTTPS).

| Threat | Control | Where (file → function) | Test in `tests/run.php` |
|---|---|---|---|
| SQL injection | Native prepared statements, emulation off; sort orders from an allowlist; LIMIT/OFFSET are computed integers; LIKE wildcards escaped | `app/db.php` → `db()`, `like_escape()`; `app/properties.php` → `PUBLIC_SORTS`, `search_published()` | “SQL metacharacters in search…”, “LIKE wildcard % …”, “non-numeric listing ID…” |
| Stored/reflected XSS | `e()` on every output; `textContent` in JS; no raw HTML from anyone; CSP `script-src 'self'`, no inline scripts/styles | `app/view.php` → `e()`; `bootstrap.php` → `send_security_headers()`; `public/js/main.js` | “reflected search text is HTML-escaped”, “support sees escaped (inert) script text…”, “staff-entered HTML … escaped”, “no inline styles…” |
| CSRF | Session token checked with `hash_equals` on every POST incl. login, logout, uploads and public forms; rotated at login/logout; Origin check as extra layer; SameSite=Lax | `app/csrf.php` → `csrf_verify()`, `csrf_rotate()` | “seller POST without CSRF…”, “login without CSRF…” |
| Broken access control / IDOR | Deny-by-default `require_permission()` on every admin page; object checks (image belongs to this listing, draft only for staff); role matrix server-side | `app/auth.php` → `ROLE_PERMISSIONS`, `require_permission()`; `public/image.php`; `app/images.php` → `delete_listing_image()` | “support is denied …”, “support cannot publish by forging a POST”, “deleting another listing's photo … refused”, “draft listing URL returns 404” |
| Mass assignment | Unexpected fields rejected; role/status/IDs never read from hidden public fields | `app/validation.php` → `reject_unexpected_fields()` | “rejects unexpected fields”, “tampered property ID is refused”, “notification email cannot be changed from the browser” |
| Credential attacks | Argon2id hashes; 12+ char passwords; generic messages; dummy hash for unknown users; throttles 5/account and 30/IP per 10 min; reset 3/account, 6/IP | `app/auth.php` → `attempt_login()`, `dummy_password_hash()`; `app/throttle.php` | “same generic message”, “6th failed login → 429 with Retry-After” |
| Session hijack / fixation | Strict mode, cookies only, HttpOnly, Secure + `__Host-` prefix in production, SameSite=Lax, new ID at login, 30-min idle and 8-hour absolute timeouts, `session_version` re-checked every request | `bootstrap.php` → `start_secure_session()`; `auth.php` → `current_user()` | “strict session mode rejects…”, “session ID changes at login”, “idle session…”, “older than 8 hours…”, “after logout…”, “changing a role signs that user out”, “password reset signs out…” |
| Account takeover via tokens | 32-byte random tokens, only SHA-256 stored, single use, 24 h (invite) / 30 min (reset), moved out of URL immediately, no auto-login | `auth.php` → `issue_staff_token()`, `redeem_staff_token()`; `public/activate.php`, `reset.php` | “only the token hash is stored”, “activation token cannot be reused”, “reset token cannot be reused” |
| Losing the last admin | Row locks on all active admins inside a transaction | `auth.php` → `update_staff_account()` | “last active admin cannot be disabled/demoted” |
| Malicious uploads | Size, count, single extension, MIME by `finfo`, header dimensions before decoding, decode + re-encode to WebP, EXIF/GPS dropped, random names, storage outside web root, private seller photos served only to staff | `app/images.php` → `check_upload_batch()`, `store_image()`, `image_file()`; `public/image.php` | the eight “upload rejected …” checks, “re-encoded WebP with EXIF/GPS removed”, “client file names … never used” |
| Open redirect | `next` limited to `admin/*.php`; saved-list return limited to known pages; payment redirect only to Paystack origin | `view.php` → `safe_next()`; `saved.php`; `payments.php` → `payment_url_allowed()` | “login next cannot point to another site”, “ignores an external return URL” |
| Payment tampering | Amount, currency and status come only from Paystack's verify API (secret key); webhook HMAC-SHA512 signature; idempotent updates; one success per request | `app/payments.php` → `verify_payment()`, `paystack_signature_valid()` | “amount mismatch … failed”, “bad signature 401”, “repeat callback is idempotent”, “cannot pay twice” |
| Abuse / spam | 6 seller and 6 buyer submissions per IP per hour, honeypot, request size limits; limiter fails closed | `throttle.php`, `inquiries.php` → `guard_public_form()` | “7th seller form POST → 429”, “honeypot field blocks bots” |
| Duplicate submissions | Per-form submission key with UNIQUE constraint; notification job UNIQUE per event | `inquiries.php` → `issue_submission_key()` | “re-submitting … creates no duplicate” |
| Concurrent edits | `version` column, conditional UPDATE | `properties.php` → `update_property()` | “stale version is detected (409)” |
| Information leakage | Generic error page with random reference; logs hold no secrets/messages; health shows only status; private pages `no-store` + `noindex` | `errors.php`, `audit.php`, `health.php` | “health endpoint reveals only status”, “logs contain no passwords…”, “portal pages are no-store” |
| Exposed files | Only `public/` is web-served; deny-all `.htaccess` in every private folder; dot-files blocked | `public/.htaccess`, `*/.htaccess` | “private path … is not served” (dev server; **verify Apache on staging**) |
| Database misuse | Runtime account has SELECT/INSERT/UPDATE/DELETE only; CHECK and FK constraints | `docs/DEPLOY.md`, `database/schema.sql` | “cannot be deleted (RESTRICT)”, “CHECK constraint”, “negative prices rejected by the database” |
| Email failure | Inquiry saved first; queued job; retry with lease and back-off | `mail.php` | “mail provider failure…”, “inquiry survives…”, “Retry now sends it” |
| Data loss | Encrypted backups (XChaCha20-Poly1305) of DB + images; restore test into scratch DB | `tools/backup.php`, `restore-test.php` | “encrypted backup created”, “restore … matches” |

## Headers sent on every page
`Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; form-action 'self' [Paystack checkout origin]; frame-ancestors 'none'; base-uri 'self'; object-src 'none'`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (camera, microphone, geolocation, payment, usb off), `Cross-Origin-Opener-Policy: same-origin`, HSTS once enabled. `X-Powered-By` removed. Fonts are self-hosted so no third-party hosts are needed.

## Known limitations and accepted risks (owner decision needed)
- **No multi-factor authentication.** Risk: a phished staff password gives portal access. Mitigations: strong password policy, throttling, short sessions, audit log. Recommendation: add TOTP before public launch.
- **Apache rules untested here** — verify the 403/404 responses on staging (see DEPLOY step 9).
- **Rate limits by IP** can affect several people behind one mobile-network NAT; limits are deliberately modest and temporary (never permanent lockout).
- **Email provider duplicates**: if Brevo times out after accepting a message, the retry may send it twice. Brevo's API has no idempotency key; the impact is a duplicate staff notification only.
- **Seller photos** are stored privately but not virus-scanned; they are re-encoded, which removes non-image content.
- Passing tests does not prove the system is perfectly secure.

## Incident response (short)
1. Disable affected staff accounts (Staff page) — this ends their sessions immediately.
2. Rotate `APP_SECRET`, database passwords, Brevo and Paystack keys in `config.local.php`.
3. Review `activity_log` and `storage/logs/` using the request IDs shown on error pages.
4. Restore from the latest verified backup if data was changed (owner approval required).
5. If personal data was exposed, the owner should seek advice on notifying the Data Protection Commission under Act 843.
