<?php
/*
 * SELHOMES — activate an invited staff account (link valid 24 hours).
 * The emailed token is moved from the URL into the session at once, so it
 * does not stay in the address bar, history or Referer headers. Setting the
 * password does NOT log the person in; they log in normally afterwards.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with account activation and secure token handling to prevent unauthorized registration.
 * Human contribution (as reported): Established staff invitation and account activation requirements.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD', 'POST');
$purpose = 'activate';

if (isset($_GET['token']) && is_string($_GET['token'])) {
    $_SESSION['pending_token'] = ['purpose' => $purpose, 'token' => substr($_GET['token'], 0, 100)];
    redirect('activate.php');
}
$pending = $_SESSION['pending_token'] ?? null;
$token = is_array($pending) && $pending['purpose'] === $purpose ? $pending['token'] : '';
$tokenRow = $token !== '' ? find_valid_token($token, $purpose) : null;
$errors = [];

if (is_post() && $tokenRow !== null) {
    csrf_verify();
    reject_unexpected_fields($_POST, ['_csrf', 'username', 'password', 'password_confirm']);
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm = is_string($_POST['password_confirm'] ?? null) ? $_POST['password_confirm'] : '';
    validate_new_password($password, $confirm, $errors);
    if (!$errors) {
        if (redeem_staff_token($token, $purpose, $password)) {
            unset($_SESSION['pending_token']);
            end_staff_session();
            flash('success', 'Your password has been saved. Please log in.');
            redirect('login.php');
        }
        $tokenRow = null;
    } else {
        http_response_code(422);
    }
} elseif (is_post()) {
    csrf_verify();
}

render('set-password', ['purpose' => $purpose, 'tokenRow' => $tokenRow, 'errors' => $errors, 'action' => 'activate.php']);
