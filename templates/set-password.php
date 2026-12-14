<?php
/*
 * SELHOMES — shared "choose a password" page for activation and reset.
 * Variables: $purpose ('activate'|'reset'), $tokenRow (or null), $errors, $action.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with password form implementation and validation.
 * Human contribution (as reported): Established staff password management and account security requirements.
 */
$title = $purpose === 'activate' ? 'Activate Your Account' : 'Choose a New Password';
render('auth-header', ['title' => $title]);
?>
      <h1 class="auth-title"><?= e($title) ?></h1>
      <?php if ($tokenRow === null): ?>
      <div class="alert alert-error" role="alert">This link is invalid, has expired or has already been used. Ask an administrator for a new <?= $purpose === 'activate' ? 'invitation' : 'reset link' ?>.</div>
      <p class="auth-links"><a href="<?= e(url($purpose === 'activate' ? 'login.php' : 'forgot.php')) ?>"><?= $purpose === 'activate' ? 'Go to login' : 'Request a new link' ?></a></p>
      <?php else: ?>
      <p class="auth-intro">Account: <strong><?= e($tokenRow['email']) ?></strong>. Use at least 12 characters; a passphrase of several words is ideal. Password managers are welcome.</p>
      <form method="post" action="<?= e(url($action)) ?>">
        <?= csrf_field() ?>
        <input type="text" name="username" value="<?= e($tokenRow['email']) ?>" autocomplete="username" class="visually-hidden" tabindex="-1" readonly aria-hidden="true">
        <div class="form-group">
          <label class="form-label" for="password">New password</label>
          <input class="form-control" type="password" id="password" name="password" autocomplete="new-password" minlength="12" required<?= isset($errors['password']) ? ' aria-invalid="true" aria-describedby="err-password"' : '' ?>>
          <?php if (isset($errors['password'])): ?><span class="field-error" id="err-password"><?= e($errors['password']) ?></span><?php endif; ?>
        </div>
        <div class="form-group">
          <label class="form-label" for="password_confirm">Confirm new password</label>
          <input class="form-control" type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required<?= isset($errors['password_confirm']) ? ' aria-invalid="true" aria-describedby="err-password_confirm"' : '' ?>>
          <?php if (isset($errors['password_confirm'])): ?><span class="field-error" id="err-password_confirm"><?= e($errors['password_confirm']) ?></span><?php endif; ?>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Save Password</button>
      </form>
      <?php endif; ?>
<?php render('auth-footer');
