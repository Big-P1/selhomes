<?php
/*
 * SELHOMES — where Paystack sends the customer back after checkout.
 * The query string is NOT trusted: we call Paystack's verify API with our
 * secret key and record only what Paystack confirms.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with server-side payment verification to reduce fraudulent confirmations.
 * Human contribution (as reported): Defined payment confirmation requirements and expected transaction outcomes.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');
header('Cache-Control: no-store');

$reference = isset($_GET['reference']) && is_string($_GET['reference']) ? $_GET['reference'] : '';
$status = 'unknown';
if (payments_enabled() && $reference !== '') {
    try {
        $status = verify_payment($reference);
    } catch (RuntimeException) {
        $status = 'pending'; // gateway unreachable: the webhook or a later visit will settle it
    }
}

[$heading, $text, $icon] = match ($status) {
    'success' => ['Payment Successful', 'Thank you. Your listing service fee has been received and verified. Our team will be in touch.', '✓'],
    'failed'  => ['Payment Not Completed', 'The payment was not completed and you have not been charged by SELHOMES. Your property request is still saved; you can try again from the confirmation page.', '!'],
    'pending' => ['Payment Being Confirmed', 'We are still waiting for confirmation from Paystack. Please refresh this page in a minute. You will not be charged twice.', '…'],
    default   => ['Payment Not Found', 'We could not find that payment. If money left your account, contact us with the reference shown on your Paystack receipt.', '?'],
};

render('header', ['page' => ['title' => $heading . ' | SELHOMES', 'noindex' => true, 'active' => 'sell']]);
?>
  <section class="page-header-light">
    <div class="container">
      <div class="result-card" role="status">
        <div class="result-icon" aria-hidden="true"><?= e($icon) ?></div>
        <h1><?= e($heading) ?></h1>
        <p><?= e($text) ?></p>
        <?php if ($status !== 'unknown' && preg_match('/^PAY-[0-9A-Z]{10}$/', $reference)): ?><div class="reference-code"><?= e($reference) ?></div><?php endif; ?>
        <div class="btn-row-center">
          <?php if (isset($_SESSION['last_submission'])): ?><a href="<?= e(url('thanks.php')) ?>" class="btn btn-primary">Back to your request</a><?php endif; ?>
          <a href="<?= e(url('index.php')) ?>" class="btn btn-outline-navy">Return Home</a>
        </div>
      </div>
    </div>
  </section>
<?php render('footer');
