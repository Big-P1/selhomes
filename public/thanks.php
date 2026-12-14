<?php
/*
 * SELHOMES — confirmation page after a seller request or buyer inquiry.
 * Shown only to the browser session that submitted (POST/redirect/GET), so
 * references are never looked up from the URL. Offers the optional Paystack
 * listing-fee payment for seller requests.
 * AI contribution declaration (supplied estimate; not independently verified): AI 25%, Human 75%.
 * AI-assisted sections, reasons and implications: Assisted with dynamic confirmation messages and payment links.
 * Human contribution (as reported): Established the customer confirmation experience and subsequent business workflow.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');

$last = $_SESSION['last_submission'] ?? null;
if (!is_array($last)) {
    redirect('index.php');
}
$isSeller = $last['type'] === 'seller';
$paid = $isSeller && listing_fee_paid((int) $last['id']);

render('header', ['page' => ['title' => 'Thank You | SELHOMES', 'noindex' => true, 'active' => $isSeller ? 'sell' : 'buy']]);
?>
  <section class="page-header-light">
    <div class="container">
      <div class="result-card">
        <div class="result-icon" aria-hidden="true">&#10003;</div>
        <span class="subheading-label">SUBMISSION RECEIVED</span>
        <?php if ($isSeller): ?>
        <h1>Thank You for Listing With SELHOMES</h1>
        <p>Your property details have been saved. Our team will review them and contact you using the phone number or email you gave us.</p>
        <?php else: ?>
        <h1>Your Enquiry Has Been Sent</h1>
        <p>Thank you for your interest in <?= e($last['property'] ?? 'this property') ?>. A SELHOMES advisor will contact you.</p>
        <?php endif; ?>
        <p>Please keep this reference for any follow-up:</p>
        <div class="reference-code"><?= e($last['reference']) ?></div>

        <?php if ($isSeller && payments_enabled()): ?>
        <div class="fee-box">
          <?php if ($paid): ?>
          <p><strong>Listing service fee paid.</strong> Thank you — your payment has been verified.</p>
          <?php else: ?>
          <h2 class="display-3">Listing Service Fee</h2>
          <p>To have SELHOMES prepare and market your listing, pay the listing service fee of <strong><?= e(listing_fee_label()) ?></strong> securely through Paystack using <strong>Mobile Money or card</strong>. This fee is for our marketing service only; the property sale itself is arranged offline.</p>
          <form method="post" action="<?= e(url('pay.php')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-accent">Pay <?= e(listing_fee_label()) ?> with Paystack &rarr;</button>
          </form>
          <p class="small">You will be taken to Paystack's secure checkout. SELHOMES never sees your card or Mobile Money PIN. You can also pay later — our team will contact you either way.</p>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="btn-row-center">
          <a href="<?= e(url('buy.php')) ?>" class="btn btn-primary">Browse Properties</a>
          <a href="<?= e(url('index.php')) ?>" class="btn btn-outline-navy">Return Home</a>
        </div>
      </div>
    </div>
  </section>
<?php render('footer');
