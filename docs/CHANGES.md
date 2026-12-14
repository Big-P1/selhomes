# Decisions, deviations and open items

<!--
AI contribution declaration (supplied estimate; not independently verified): AI 5%, Human 95%.
AI-assisted sections, reasons and implications: Assisted with organizing and formatting documented changes.
Human contribution (as reported): Established business decisions, approved modifications and project development priorities.
-->


## Decisions made in this build
| Decision | Reason |
|---|---|
| **Paystack added for a seller listing service fee** (Mobile Money + card) | The CS442 brief (Task 1.3) requires live payments; the build manual forbade them. The student chose Paystack for a *service fee only*. Property sales, deposits and title transfer still never happen online. Adds the `payments` table and four files. |
| Plain PHP + MySQL instead of static Netlify | Required by the manual and avoids the brief's one-to-one non-PHP session. Netlify cannot run PHP. |
| Fonts self-hosted (Fontsource packages, SIL OFL) | Lets the CSP stay `font-src 'self'` with no Google hosts. |
| Unsplash images removed | Not approved property photos and blocked by the strict CSP. Placeholders used; replace with genuine photos. |
| Old `property.html?slug=` links redirect to `buy.php` | Slugs were dropped (numeric IDs, as the manual asks); a slug cannot be mapped reliably. |
| Pills are native radio buttons | Works without JS, accessible, same look. |
| “Why SELHOMES” and About text softened | Original claimed “100% litigation-free”, “verified title” and “certified valuation specialists” — the manual forbids unverified guarantees. Owner to CONFIRM wording. |
| Sidebar “Litigation-Free Guarantee” removed | Same reason; replaced by a neutral note. “Verified Listing” shows only when staff record a document review. |
| Contact page and Contact nav link added | The manual requires a contact page. |
| Saved properties use the server session | Manual: no sensitive localStorage; works without JS. |
| `.user.ini` sets `max_file_uploads = 20` | So an 11-photo upload reaches PHP and is rejected with a clear message instead of PHP silently dropping files. |

## Not available to the AI (please check yourself)
- `index(1).html` (to reconcile with `index.html`), the original SELHOMES WEBSITE PDF, the lecturer's notes and the build template were **not supplied**; nothing was reconciled with them.
- The live Netlify site was not inspected.

## Remaining blockers before launch
1. Owner CONFIRM values (README list) and genuine photos/listings.
2. PHP hosting + domain; staging verification of Apache rules, HTTPS, headers.
3. Brevo account, verified sender, real notification test.
4. Paystack business account (Ghana), test then live keys, webhook URL, fee amount and refund terms.
5. Owner/legal review of privacy and terms; retention period.
6. Decision on MFA.
7. Student to complete `docs/AI-DECLARATION.md` and set the AI percentages.
8. CS442 items outside the manual: business plan (Task 1.1, signed by the owner), SDLC/architecture write-up (1.2), implementation report (1.3), the PDF, public GitHub link, ≤15-minute public video with the address bar visible.

## Update — real listings, watermark and SOLD display
- Four real SELHOMES listings (Adenta apartments, Borteyman pool house, Oyarifa executive house, Adenta 0.4-acre house) with owner-supplied photos, loaded by `tools/import-listings.php` from `database/listings/`. Duplicate photos removed; Oyarifa limited to 10 photos. Guest washroom counted as a half bathroom (4.5).
- New communities: Adenta, Borteyman, Oyarifa, Accra (migration 002).
- Every public listing photo gets a faint SELHOMES watermark across the centre (`app/watermark.png`, made from the supplied logo); private seller photos are not watermarked.
- Listings marked **Sold** automatically show blurred photos with an orange SOLD stamp, "Sold" instead of the price, no enquiry form, and appear in a homepage **Recently Sold** section and the Buy page **Sold** filter (not among homes for sale).
- Two SOLD demo examples (4-Bedroom Townhouse, 5-Bedroom Contemporary Home) from SELHOMES / The B Group images with text cropped out. Remove before public launch unless they are genuine past sales.
- Homepage hero and About images now use real SELHOMES property photos.
- Demo listing fee set to GH₵ 1.00.
