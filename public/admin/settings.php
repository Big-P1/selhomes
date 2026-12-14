<?php
/*
 * SELHOMES — public business settings (admin only). Requires the admin's
 * current password for every change. Notification email and payment keys
 * are server configuration and cannot be changed from the browser.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with secure configuration updates and password verification.
 * Human contribution (as reported): Determined business information and administrative responsibilities.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD', 'POST');
$user = require_permission('settings');

$values = [];
foreach (array_keys(SETTINGS_ALLOWLIST) as $key) {
    $values[$key] = setting($key);
}
$errors = [];
if (is_post()) {
    csrf_verify();
    reject_unexpected_fields($_POST, array_merge(['_csrf', 'current_password'], array_keys(SETTINGS_ALLOWLIST)));
    [$clean, $errors] = validate_settings($_POST);
    if (!verify_current_password($user, $_POST['current_password'] ?? '')) {
        $errors['current_password'] = 'Enter your current password to confirm this change.';
        audit('settings_update', 'site_settings', null, 'denied');
    }
    if (!$errors) {
        save_settings($clean, $user['id']);
        audit('settings_update', 'site_settings');
        flash('success', 'Settings saved. Empty fields are hidden on the public site.');
        redirect('admin/settings.php');
    }
    $values = array_merge($values, $clean);
    http_response_code(422);
}

render('admin-header', ['title' => 'Settings', 'active' => 'settings', 'user' => $user]);
?>
<section class="admin-panel">
  <h2>Public contact details</h2>
  <p class="muted">Only enter details the owner has approved for publication. Leave a field empty to hide it.</p>
  <?php if ($errors): ?><div class="alert alert-error" role="alert">Please correct the highlighted fields.</div><?php endif; ?>
  <form method="post" novalidate>
    <?= csrf_field() ?>
    <?php foreach (SETTINGS_ALLOWLIST as $key => $spec): ?>
    <div class="form-group">
      <label class="form-label" for="<?= e($key) ?>"><?= e($spec['label']) ?></label>
      <input class="form-control" id="<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e($values[$key] ?? '') ?>" maxlength="300"<?= isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="err-' . e($key) . '"' : '' ?>>
      <?php if (isset($errors[$key])): ?><span class="field-error" id="err-<?= e($key) ?>"><?= e($errors[$key]) ?></span><?php endif; ?>
    </div>
    <?php endforeach; ?>
    <div class="form-group">
      <label class="form-label" for="current_password">Your current password *</label>
      <input class="form-control" type="password" id="current_password" name="current_password" autocomplete="current-password" required<?= isset($errors['current_password']) ? ' aria-invalid="true" aria-describedby="err-current_password"' : '' ?>>
      <?php if (isset($errors['current_password'])): ?><span class="field-error" id="err-current_password"><?= e($errors['current_password']) ?></span><?php endif; ?>
    </div>
    <button class="btn btn-primary" type="submit">Save settings</button>
  </form>
</section>
<section class="admin-panel">
  <h2>Server configuration (read-only)</h2>
  <dl class="detail-list">
    <dt>Inquiry notification email</dt><dd><?= e(config('INQUIRY_NOTIFICATION_EMAIL')) ?></dd>
    <dt>Email transport</dt><dd><?= e(config('MAIL_TRANSPORT')) ?></dd>
    <dt>Paystack</dt><dd><?= payments_enabled() ? 'Enabled — listing fee ' . e(listing_fee_label()) : 'Not configured' ?></dd>
    <dt>Environment</dt><dd><?= e(config('APP_ENV')) ?></dd>
  </dl>
  <p class="muted">These values are changed in the server's config.local.php by the site operator, not from the browser.</p>
</section>
<?php render('admin-footer');
