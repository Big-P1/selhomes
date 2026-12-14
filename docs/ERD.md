# Database design (ERD, normalisation, data dictionary)

<!--
AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
AI-assisted sections, reasons and implications: Assisted with ERD syntax, relationship representation and data dictionary formatting.
Human contribution (as reported): Identified business entities, information requirements and relevant business relationships.
-->


```mermaid
erDiagram
    STAFF ||--o{ STAFF_TOKENS : "has"
    STAFF ||--o{ PROPERTIES : "creates/updates/verifies"
    CATEGORIES ||--o{ PROPERTIES : "classifies"
    COMMUNITIES ||--o{ PROPERTIES : "locates"
    PROPERTIES ||--o{ PROPERTY_FEATURES : "lists"
    PROPERTIES ||--o{ PROPERTY_IMAGES : "shows"
    PROPERTIES ||--o{ BUYER_INQUIRIES : "receives"
    PROPERTIES |o--o| SELLER_REQUESTS : "created from (0..1)"
    SELLER_REQUESTS ||--o{ SELLER_IMAGES : "uploads"
    SELLER_REQUESTS ||--o{ PAYMENTS : "pays listing fee"
    SELLER_REQUESTS ||--o{ INQUIRY_NOTES : "annotated by"
    BUYER_INQUIRIES ||--o{ INQUIRY_NOTES : "annotated by"
    SELLER_REQUESTS ||--o{ NOTIFICATION_JOBS : "notifies"
    BUYER_INQUIRIES ||--o{ NOTIFICATION_JOBS : "notifies"
    STAFF |o--o{ SELLER_REQUESTS : "assigned"
    STAFF |o--o{ BUYER_INQUIRIES : "assigned"
    STAFF ||--o{ INQUIRY_NOTES : "writes"
    STAFF ||--o{ SITE_SETTINGS : "last updated"
    STAFF |o--o{ ACTIVITY_LOG : "performs"
```
`RATE_LIMITS` stands alone (keyed by an HMAC, not by a person).

## Normalisation
- **1NF** — every column holds one value. Features are not a comma list: each is a row in `property_features`. Photos are rows in `property_images` / `seller_images`.
- **2NF** — tables with composite keys (`property_features(property_id, feature)`, `rate_limits(key_hash, window_start)`) have no column that depends on only part of the key.
- **3NF** — no column depends on another non-key column. Category and community names live once in their own tables; listings store only the IDs. “New listing” is *derived* from `published_at` (not a stored flag) and counts on the dashboard are calculated, not stored.
- **Deliberate exceptions**: `payments.amount` copies the fee at the time of payment, because the configured fee can change later and the record must show what was actually charged. `seller_requests` keeps its own property fields because they are what the *seller* claimed, which staff may correct in the listing.

## Relationships and deletion behaviour
| Relationship | Rule | Why |
|---|---|---|
| properties → categories / communities | RESTRICT | Reference data cannot disappear under a listing. |
| buyer_inquiries → properties | RESTRICT | Listings with inquiries are archived, never deleted. |
| property_images → properties | RESTRICT | Image files must be removed by the app, not silently orphaned. |
| property_features → properties | CASCADE | Features have no meaning without their listing. |
| staff_tokens → staff | CASCADE | Tokens belong to an account. |
| everything → staff | RESTRICT | Staff are disabled, not deleted, so the audit trail stays intact. |
| seller_requests.converted_property_id | UNIQUE + RESTRICT | One seller request → at most one listing. |

## Data dictionary (main fields)
| Table.column | Purpose |
|---|---|
| staff.password_hash | Argon2id (bcrypt fallback) hash; NULL until the invitation is activated. |
| staff.session_version | Incremented on disable, role change or reset → all old sessions stop working. |
| staff_tokens.token_hash | SHA-256 of the emailed token; the token itself is never stored. |
| properties.price | DECIMAL(15,2): exact money, never a float. Always paired with `currency` (GHS/USD); no conversion. |
| properties.size_value/size_unit | Number plus unit (sq ft, sq m, acres, plots); both or neither (CHECK). |
| properties.availability | available / reserved / sold — shown publicly. |
| properties.publication_status | draft / published / archived — only “published” is public. Used instead of a soft-delete timestamp. |
| properties.featured | Kept because the homepage explicitly needs a curated selection. |
| properties.verified_at/by | Set only when staff record a document review; drives the “Verified Listing” label. |
| properties.published_at | First publication time; “New” listings are derived from it (NEW_LISTING_DAYS). |
| properties.version | Optimistic locking: an edit only succeeds if nobody saved since it was loaded. |
| property_images.storage_key | 32 random hex chars → file name on disk; never the uploader's name. sort_order 0 = cover. |
| seller_requests.reference | Random public reference (SR-XXXXXXXXXX) shown to the seller; never used to look records up publicly. |
| seller_requests.submission_key | One per rendered form; UNIQUE, so a refresh cannot create a duplicate. |
| seller_requests.privacy_ack_at | When the person accepted the privacy notice. |
| inquiry_notes | Private staff notes; CHECK makes each note belong to exactly one inquiry. |
| notification_jobs | Email queue: status, attempts, back-off (`next_attempt_at`) and a lease so two workers never send the same job. UNIQUE per inquiry + event. |
| payments | Paystack listing-fee attempts. `reference` is sent to Paystack; status only becomes `success` after server-side verification. |
| site_settings | Allowlisted public contact details only. |
| activity_log | Who did what, to which record, with what outcome and request ID. No personal message content. |
| rate_limits | HMAC of “bucket + IP/email”, window start and count. |
