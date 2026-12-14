<?php
/*
 * SELHOMES — start the listing-fee payment (POST only, CSRF protected).
 * The seller request comes from this browser session, never from the form,
 * so nobody can start a payment for someone else's request.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with payment initialization and request verification.
 * Human contribution (as reported): Established listing service fee requirements and payment scope.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('POST');
csrf_verify();

$last = $_SESSION['last_submission'] ?? null;
if (!payments_enabled() || !is_array($last) || $last['type'] !== 'seller') {
    abort(404);
}
throttle_or_fail('payment_ip', client_ip());

try {
    $checkoutUrl = start_listing_fee_payment((int) $last['id']);
} catch (RuntimeException $e) {
    if ($e->getMessage() === 'already_paid') {
        flash('success', 'Your listing fee has already been paid.');
    } else {
        log_event('warning', 'Payment could not be started', ['code' => $e->getMessage()]);
        flash('error', 'We could not reach the payment provider. Your property request is saved — please try the payment again in a few minutes.');
    }
    redirect('thanks.php');
}

// External redirect allowed only to the Paystack checkout origin (checked in payment_url_allowed()).
header('Location: ' . $checkoutUrl, true, 303);
exit;
