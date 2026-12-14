<?php
/*
 * SELHOMES — privacy notice. DRAFT for owner and legal review (Ghana Data
 * Protection Act, 2012 (Act 843)). Does not claim legal compliance.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with drafting and organizing the privacy notice. Legal review remains necessary.
 * Human contribution (as reported): Defined business data collection practices and customer privacy requirements.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');
$email = setting('public_email');
$retention = (string) config('RETENTION_DAYS');

render('header', ['page' => ['title' => 'Privacy Notice | SELHOMES', 'canonical' => absolute_url('privacy.php')]]);
?>
  <section class="catalog-header">
    <div class="container">
      <span class="subheading-label">YOUR INFORMATION</span>
      <h1 class="display-1 page-title">Privacy Notice</h1>
    </div>
  </section>
  <section class="section bg-ivory">
    <div class="container prose">
      <p class="draft-notice"><strong>Draft for owner and legal review.</strong> This notice must be approved by SELHOMES before the site launches.</p>
      <h2>Who we are</h2>
      <p>SELHOMES is a real-estate marketing company in Accra, Ghana. This notice explains what we do with information you give us through this website.</p>
      <h2>What we collect</h2>
      <ul>
        <li><strong>Seller requests:</strong> your name, phone/WhatsApp number, email, property location and details, expected price, optional photos and any notes you add.</li>
        <li><strong>Buyer enquiries:</strong> your name, phone/WhatsApp number, email, the listing you asked about and your optional message.</li>
        <li><strong>Listing fee payments:</strong> a payment reference, amount, status and payment channel (card or Mobile Money) confirmed by Paystack. We never receive your card number or Mobile Money PIN.</li>
        <li><strong>Technical data:</strong> a session cookie needed for security and your saved-properties list, and short-lived security records (such as hashed IP addresses for rate limiting).</li>
      </ul>
      <p>We do not use advertising or tracking cookies. Please do not send ID documents or title deeds through the website.</p>
      <h2>Why we use it</h2>
      <p>To respond to your enquiry, review and market your property, arrange viewings, process the optional listing service fee, and keep the website secure.</p>
      <h2>Who can see it</h2>
      <p>Only authorised SELHOMES staff. Seller photos stay private until you agree they can be used in a published listing. We use service providers to send email notifications and (for listing fees) Paystack to process payments. We do not sell your information.</p>
      <h2>How long we keep it</h2>
      <p><?= $retention !== '' ? 'Closed requests and enquiries are deleted after ' . (int) $retention . ' days, unless we must keep them longer by law.' : 'Retention period to be confirmed by SELHOMES.' ?></p>
      <h2>Your choices</h2>
      <p>You can ask to see, correct or delete the information we hold about you<?= $email !== '' ? ' by emailing <a href="mailto:' . e($email) . '">' . e($email) . '</a>' : ' by contacting us' ?>. You may also contact the Data Protection Commission of Ghana.</p>
      <h2>Security</h2>
      <p>We use HTTPS, access controls and other safeguards, but no website can be completely secure.</p>
    </div>
  </section>
<?php render('footer');
