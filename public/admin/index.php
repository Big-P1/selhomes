<?php
/*
 * SELHOMES — staff overview. All numbers come from live database queries.
 * Also lists notification emails that are pending or failed, with a retry
 * button (POST + CSRF).
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with dynamic dashboard statistics and notifications.
 * Human contribution (as reported): Defined dashboard objectives, information priorities and staff monitoring requirements.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD', 'POST');
$user = require_permission('overview');

if (is_post()) {
    csrf_verify();
    if (!can('inquiries', $user)) {
        abort(403);
    }
    $jobId = isset($_POST['job_id']) && is_string($_POST['job_id']) && ctype_digit($_POST['job_id']) ? (int) $_POST['job_id'] : 0;
    $result = retry_notification_now($jobId);
    audit('notification_retry', 'notification_jobs', $jobId, $result === 'sent' ? 'success' : 'failure');
    flash($result === 'sent' ? 'success' : 'error', $result === 'sent' ? 'Notification sent.' : 'The notification could not be sent yet. It will be retried automatically.');
    redirect('admin/index.php');
}

$listing = db_one(
    "SELECT SUM(publication_status = 'published') AS published,
            SUM(publication_status = 'published' AND availability = 'available') AS available,
            SUM(publication_status = 'published' AND availability = 'sold') AS sold,
            SUM(publication_status = 'draft') AS drafts
       FROM properties"
);
$newSeller = (int) db_value("SELECT COUNT(*) FROM seller_requests WHERE status = 'new'");
$openBuyer = (int) db_value("SELECT COUNT(*) FROM buyer_inquiries WHERE status <> 'closed'");
$fees = db_all("SELECT currency, COUNT(*) AS n, SUM(amount) AS total FROM payments WHERE status = 'success' GROUP BY currency");
$jobs = db_all(
    "SELECT j.id, j.event_type, j.status, j.attempts, j.last_error_code, j.next_attempt_at, j.created_at,
            COALESCE(s.reference, b.reference) AS reference
       FROM notification_jobs j
       LEFT JOIN seller_requests s ON s.id = j.seller_request_id
       LEFT JOIN buyer_inquiries b ON b.id = j.buyer_inquiry_id
      WHERE j.status IN ('pending', 'failed', 'sending') ORDER BY j.created_at DESC LIMIT 20"
);

render('admin-header', ['title' => 'Overview', 'active' => 'overview', 'user' => $user]);
?>
<div class="stat-grid">
  <div class="stat-card"><span class="stat-label">Published listings</span><span class="stat-value"><?= (int) $listing['published'] ?></span></div>
  <div class="stat-card"><span class="stat-label">Available</span><span class="stat-value"><?= (int) $listing['available'] ?></span></div>
  <div class="stat-card"><span class="stat-label">Sold</span><span class="stat-value"><?= (int) $listing['sold'] ?></span></div>
  <div class="stat-card"><span class="stat-label">Drafts</span><span class="stat-value"><?= (int) $listing['drafts'] ?></span></div>
  <a class="stat-card stat-link" href="<?= e(url('admin/seller-requests.php', ['status' => 'new'])) ?>"><span class="stat-label">New seller requests</span><span class="stat-value"><?= $newSeller ?></span></a>
  <a class="stat-card stat-link" href="<?= e(url('admin/buyer-inquiries.php')) ?>"><span class="stat-label">Open buyer inquiries</span><span class="stat-value"><?= $openBuyer ?></span></a>
  <?php if (can('payments', $user)): ?>
  <div class="stat-card"><span class="stat-label">Listing fees received</span><span class="stat-value stat-small">
    <?php if (!$fees): ?>None yet<?php else: foreach ($fees as $f): ?><?= e(format_price($f['total'], $f['currency'])) ?> (<?= (int) $f['n'] ?>)<br><?php endforeach; endif; ?>
  </span></div>
  <?php endif; ?>
</div>

<section class="admin-panel">
  <h2>Email notifications needing attention</h2>
  <?php if (config('MAIL_TRANSPORT') === 'none'): ?>
  <p class="alert alert-info">Email is not configured yet. Inquiries are still saved here; notifications will be sent once a mail provider is set up.</p>
  <?php endif; ?>
  <?php if (!$jobs): ?>
  <p class="muted">All notifications have been sent.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th scope="col">Reference</th><th scope="col">Event</th><th scope="col">Status</th><th scope="col">Attempts</th><th scope="col">Last error</th><th scope="col">Action</th></tr></thead>
    <tbody>
    <?php foreach ($jobs as $job): ?>
      <tr>
        <td><?= e($job['reference']) ?></td>
        <td><?= e(str_replace('_', ' ', $job['event_type'])) ?></td>
        <td><span class="status-badge status-<?= e($job['status']) ?>"><?= e($job['status']) ?></span></td>
        <td><?= (int) $job['attempts'] ?></td>
        <td><?= e($job['last_error_code'] ?? '—') ?></td>
        <td>
          <?php if ($job['status'] === 'failed' && can('inquiries', $user)): ?>
          <form method="post" action="<?= e(url('admin/index.php')) ?>"><?= csrf_field() ?><input type="hidden" name="job_id" value="<?= (int) $job['id'] ?>"><button class="btn btn-outline-navy btn-sm" type="submit">Retry now</button></form>
          <?php else: ?>—<?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php render('admin-footer');
