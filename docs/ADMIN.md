# Staff portal guide

<!--
AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
AI-assisted sections, reasons and implications: Assisted with drafting technical instructions for the staff portal.
Human contribution (as reported): Defined administrative responsibilities, staff roles and operational workflows.
-->


Log in at `https://yourdomain/login.php`. Sessions end after 30 minutes without activity or 8 hours in total. Always use **Log out** on shared computers.

## Roles
| Section | Admin | Property manager | Support |
|---|:-:|:-:|:-:|
| Overview | ✓ | ✓ | ✓ |
| Properties, Add Property, photos, publish, feature, verify | ✓ | ✓ | – |
| Seller requests, buyer inquiries (status, assign, notes) | ✓ | ✓ | ✓ |
| Create draft listing from a seller request | ✓ | ✓ | – |
| Listing fees | ✓ | ✓ | – |
| Media | ✓ | ✓ | – |
| Settings, Staff, Activity | ✓ | – | – |

## Add and publish a listing
1. **Add Property** → fill title, category, community, type, public location, price and **currency** (GHS or USD — never converted), availability, beds/baths (leave empty for land), size + unit, description, one feature per line → **Create draft**.
2. **Photos**: upload JPG/PNG/WebP (3 MB each, max 10). Use **Make cover**, **↑/↓** to order, add a short description for each photo (used by screen readers). Only upload photos SELHOMES may use.
3. **Private preview** shows the public page to staff only.
4. **Publish**. If something is missing, the portal lists what to fix.
5. Later: **Feature on homepage**, **Mark reserved / sold**, **Unpublish** or **Archive** (archive hides it permanently without deleting history).
6. **Mark documents verified** only after a staff member has actually reviewed the title documents; it shows “Verified Listing” publicly and is logged.

If you see “Someone else saved this listing while you were editing”, reload the page and redo your change — nothing was overwritten.

## Seller requests
1. **Seller Requests** → open a reference. Contact details, property details and private photos are shown (viewing is logged).
2. Move it through **reviewing → contacted → approved / rejected → closed**. Only these steps are allowed.
3. Assign it to a colleague and add private notes.
4. Once **approved**, choose the community and tick the photos approved for public use → **Create draft listing**. Only property facts are copied — never the seller's name, phone or email — and nothing is published automatically.
5. The **Listing fee** box shows whether the seller paid through Paystack (verified payments only).

## Buyer inquiries
Open the reference → **Mark contacted** → **Mark closed**. Assign and add notes as needed.

## Settings (admin)
Enter only owner-approved public details: phone, email, WhatsApp, address, hours, Facebook/Instagram (https links). Empty fields are hidden on the site. Your current password is required for every change. The notification email, mail provider and Paystack keys are server settings in `config.local.php`.

## Staff (admin)
- **Invite**: name, email, role, your password → they get a 24-hour single-use link to set their own password.
- **Change role**, **Disable**, **Re-enable**, **Resend invitation** — each needs your password and immediately signs the person out.
- The last active administrator cannot be disabled or demoted.

## Email notifications
New requests, inquiries and paid fees email the notification address with a reference and a portal link (no customer contact details). If sending fails, the Overview lists it; press **Retry now**, or wait for the automatic retry.
