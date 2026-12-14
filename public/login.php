<?php
/*
 * SELHOMES — the single staff login page. No public registration exists.
 * Generic error message, throttling per account and per IP, CSRF on the
 * login form itself, and a fresh session ID after success.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with login verification, rate limiting and session protection.
 * Human contribution (as reported): Defined staff-only login requirements and account access restrictions.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD', 'POST');

$next = safe_next(is_string($_REQUEST['next'] ?? null) ? $_REQUEST['next'] : null);
if (current_user() !== null) {
    redirect($next);
}

$error = '';
$email = '';
if (is_post()) {
    csrf_verify();
    reject_unexpected_fields($_POST, ['_csrf', 'email', 'password', 'next']);
    $email = is_string($_POST['email'] ?? null) ? mb_substr(trim($_POST['email']), 0, MAX_EMAIL) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if ($email !== '' && $password !== '' && strlen($password) <= 1024 && attempt_login($email, $password)) {
        redirect($next);
    }
    $error = 'The email or password is incorrect, or the account is not active.';
    http_response_code(401);
}

render('auth-header', ['title' => 'Staff Login']);
?>
      <h1 class="auth-title">Staff Login</h1>
      <p class="auth-intro">For authorised SELHOMES staff only.</p>
      <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form method="post" action="<?= e(url('login.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <div class="form-group">
          <label class="form-label" for="email">Email address</label>
          <input class="form-control" type="email" id="email" name="email" autocomplete="username" required maxlength="254" value="<?= e($email) ?>">
        </div>
        <div class="form-group">
          <label class="form-label" for="password">Password</label>
          <input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Log In</button>
      </form>
      <p class="auth-links"><a href="<?= e(url('forgot.php')) ?>">Forgot your password?</a></p>
<?php render('auth-footer');
