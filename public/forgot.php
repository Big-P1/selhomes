<?php
/*
 * SELHOMES — request a password reset link. The response is identical
 * whether or not the email belongs to a staff account (no enumeration).
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with password recovery mechanisms and account privacy protection.
 * Human contribution (as reported): Defined password recovery requirements and the intended staff experience.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD', 'POST');

$sent = false;
if (is_post()) {
    csrf_verify();
    reject_unexpected_fields($_POST, ['_csrf', 'email']);
    $errors = [];
    $email = input_email($_POST, 'email', $errors);
    if (!$errors) {
        try {
            request_password_reset($email);
        } catch (MailError $e) {
            log_event('warning', 'Reset email failed', ['code' => $e->errorCode]);
        }
    }
    $sent = true;
}

render('auth-header', ['title' => 'Reset Password']);
?>
      <h1 class="auth-title">Reset Password</h1>
      <?php if ($sent): ?>
      <div class="alert alert-info" role="status">If that email belongs to an active staff account, a reset link has been sent. It expires in 30 minutes.</div>
      <p class="auth-links"><a href="<?= e(url('login.php')) ?>">Back to login</a></p>
      <?php else: ?>
      <p class="auth-intro">Enter your staff email address and we will send you a single-use reset link.</p>
      <form method="post" action="<?= e(url('forgot.php')) ?>">
        <?= csrf_field() ?>
        <div class="form-group">
          <label class="form-label" for="email">Email address</label>
          <input class="form-control" type="email" id="email" name="email" autocomplete="username" required maxlength="254">
        </div>
        <button type="submit" class="btn btn-primary btn-block">Send Reset Link</button>
      </form>
      <p class="auth-links"><a href="<?= e(url('login.php')) ?>">Back to login</a></p>
      <?php endif; ?>
<?php render('auth-footer');
