<?php
/*
 * SELHOMES — staff accounts (admin only): invite, change role, disable,
 * re-enable and resend invitations. Every change needs the admin's current
 * password, ends the affected person's sessions, and is audited. The last
 * active administrator can never be disabled or demoted.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with staff invitations, role management and account restrictions.
 * Human contribution (as reported): Established staff hierarchy, responsibilities, roles and permissions.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD', 'POST');
$user = require_permission('staff');

$errors = [];
$invite = ['email' => '', 'display_name' => '', 'role' => 'support'];
if (is_post()) {
    csrf_verify();
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    if (!verify_current_password($user, $_POST['current_password'] ?? '')) {
        audit('staff_change', 'staff', null, 'denied');
        flash('error', 'Your current password was not correct. No change was made.');
        redirect('admin/staff.php');
    }
    $targetId = isset($_POST['staff_id']) && is_string($_POST['staff_id']) && ctype_digit($_POST['staff_id']) ? (int) $_POST['staff_id'] : 0;

    if ($action === 'invite') {
        reject_unexpected_fields($_POST, ['_csrf', 'action', 'current_password', 'email', 'display_name', 'role']);
        $email = input_email($_POST, 'email', $errors);
        $name = input_text($_POST, 'display_name', 'Name', MAX_NAME, true, $errors);
        $role = input_enum($_POST, 'role', 'role', array_keys(STAFF_ROLES), true, $errors);
        if (!$errors && db_value('SELECT id FROM staff WHERE email = ?', [$email])) {
            $errors['email'] = 'A staff account with this email already exists.';
        }
        if (!$errors) {
            try {
                $link = invite_staff($email, $name, $role, $user['id']);
                flash('success', "Invitation sent to $email.");
            } catch (MailError $e) {
                $link = null;
                flash('error', 'The account was created but the invitation email could not be sent (' . $e->errorCode . '). Use “Resend invitation” once email works.');
            }
            if ($link !== null && (app_env_is('local', 'test') || config('MAIL_TRANSPORT') === 'none')) {
                flash('info', 'Email is off - give this single-use activation link to the person: ' . $link);
            }
            redirect('admin/staff.php');
        }
        $invite = ['email' => $email, 'display_name' => $name, 'role' => $role ?? 'support'];
        http_response_code(422);
    } elseif ($action === 'role') {
        $role = input_enum($_POST, 'role', 'role', array_keys(STAFF_ROLES), true, $errors);
        $problem = $errors ? 'Choose a valid role.' : update_staff_account($targetId, $role, null, $user['id']);
        flash($problem ? 'error' : 'success', $problem ?? 'Role updated. Their existing sessions were signed out.');
        redirect('admin/staff.php');
    } elseif ($action === 'disable' || $action === 'enable') {
        $problem = update_staff_account($targetId, null, $action === 'disable' ? 'disabled' : 'active', $user['id']);
        flash($problem ? 'error' : 'success', $problem ?? ($action === 'disable' ? 'Account disabled and signed out.' : 'Account re-enabled.'));
        redirect('admin/staff.php');
    } elseif ($action === 'resend') {
        try {
            $link = resend_invitation($targetId, $user['id']);
            flash($link ? 'success' : 'error', $link ? 'Invitation re-sent.' : 'Only invited accounts can be re-sent an invitation.');
            if ($link && (app_env_is('local', 'test') || config('MAIL_TRANSPORT') === 'none')) {
                flash('info', 'Email is off - give this single-use activation link to the person: ' . $link);
            }
        } catch (MailError $e) {
            flash('error', 'The invitation email could not be sent (' . $e->errorCode . ').');
        }
        redirect('admin/staff.php');
    } else {
        abort(400, 'Unknown action.');
    }
}

$staff = db_all('SELECT id, email, display_name, role, status, created_at FROM staff ORDER BY status, display_name');
$pw = '<label class="visually-hidden" for="%s">Your current password</label><input class="form-control form-control-sm" type="password" id="%s" name="current_password" placeholder="Your password" autocomplete="current-password" required>';

render('admin-header', ['title' => 'Staff', 'active' => 'staff', 'user' => $user]);
?>
<section class="admin-panel">
  <h2>Staff accounts</h2>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col">Actions (confirm with your password)</th></tr></thead>
    <tbody>
    <?php foreach ($staff as $s): $sid = (int) $s['id']; ?>
    <tr>
      <td><?= e($s['display_name']) ?><?= $sid === $user['id'] ? ' <span class="muted">(you)</span>' : '' ?></td>
      <td><?= e($s['email']) ?></td>
      <td><?= e(STAFF_ROLES[$s['role']]) ?></td>
      <td><span class="status-badge status-<?= e($s['status']) ?>"><?= e($s['status']) ?></span></td>
      <td>
        <form method="post" class="staff-action-form">
          <?= csrf_field() ?><input type="hidden" name="staff_id" value="<?= $sid ?>">
          <label class="visually-hidden" for="role-<?= $sid ?>">Role</label>
          <select class="form-control form-control-sm" name="role" id="role-<?= $sid ?>"><?php foreach (STAFF_ROLES as $k => $label): ?><option value="<?= e($k) ?>"<?= $s['role'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
          <?= sprintf($pw, 'pw-' . $sid, 'pw-' . $sid) ?>
          <button class="btn btn-outline-navy btn-sm" type="submit" name="action" value="role">Change role</button>
          <?php if ($s['status'] === 'active'): ?><button class="btn btn-danger btn-sm" type="submit" name="action" value="disable" data-confirm="Disable this account? They will be signed out immediately.">Disable</button><?php endif; ?>
          <?php if ($s['status'] === 'disabled'): ?><button class="btn btn-outline-navy btn-sm" type="submit" name="action" value="enable">Re-enable</button><?php endif; ?>
          <?php if ($s['status'] === 'invited'): ?><button class="btn btn-outline-navy btn-sm" type="submit" name="action" value="resend">Resend invitation</button><?php endif; ?>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<section class="admin-panel">
  <h2>Invite a staff member</h2>
  <p class="muted">They receive a single-use link (valid 24 hours) to set their own password. There is no public sign-up.</p>
  <form method="post" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="invite">
    <div class="form-row-3">
      <div class="form-group"><label class="form-label" for="invite-name">Name *</label><input class="form-control" id="invite-name" name="display_name" maxlength="120" value="<?= e($invite['display_name']) ?>"><?php if (isset($errors['display_name'])): ?><span class="field-error"><?= e($errors['display_name']) ?></span><?php endif; ?></div>
      <div class="form-group"><label class="form-label" for="invite-email">Email *</label><input class="form-control" id="invite-email" name="email" type="email" maxlength="254" value="<?= e($invite['email']) ?>"><?php if (isset($errors['email'])): ?><span class="field-error"><?= e($errors['email']) ?></span><?php endif; ?></div>
      <div class="form-group"><label class="form-label" for="invite-role">Role *</label><select class="form-control form-select" id="invite-role" name="role"><?php foreach (STAFF_ROLES as $k => $label): ?><option value="<?= e($k) ?>"<?= $invite['role'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="form-group"><label class="form-label" for="invite-pw">Your current password *</label><input class="form-control" type="password" id="invite-pw" name="current_password" autocomplete="current-password" required></div>
    <button class="btn btn-primary" type="submit">Send invitation</button>
  </form>
  <h3 class="admin-subheading">What each role can do</h3>
  <ul class="plain-list">
    <li><strong>Administrator:</strong> everything, including settings, staff and the activity log.</li>
    <li><strong>Property manager:</strong> listings, photos, publishing, seller requests, buyer inquiries and listing fees.</li>
    <li><strong>Support:</strong> seller requests and buyer inquiries (status, assignment, notes) only.</li>
  </ul>
</section>
<?php render('admin-footer');
