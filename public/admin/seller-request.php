<?php
/*
 * SELHOMES — one seller request: contact details, property details, private
 * photos (served through image.php after a permission check), listing-fee
 * payments, workflow, notes, and "create draft listing" once approved.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with seller request processing and conversion into draft listings.
 * Human contribution (as reported): Defined seller approval procedures and the listing creation workflow.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD', 'POST');
$user = require_permission('inquiries');

$id = isset($_GET['id']) && is_string($_GET['id']) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;
$r = db_one('SELECT r.*, s.display_name AS assignee FROM seller_requests r LEFT JOIN staff s ON s.id = r.assigned_staff_id WHERE r.id = ?', [$id]);
if ($r === null) {
    abort(404);
}

if (is_post()) {
    if (($_POST['action'] ?? '') === 'convert') {
        csrf_verify();
        if (!can('properties', $user)) {
            abort(403);
        }
        $community = isset($_POST['community_id']) && is_string($_POST['community_id']) && ctype_digit($_POST['community_id']) ? (int) $_POST['community_id'] : 0;
        $imageIds = array_map('intval', array_filter((array) ($_POST['image_ids'] ?? []), static fn ($v) => is_string($v) && ctype_digit($v)));
        $result = convert_seller_request($id, $community, $imageIds, $user['id']);
        if (is_int($result)) {
            flash('success', 'Draft listing created. Complete the description and review it before publishing.');
            redirect('admin/property-edit.php', ['id' => $result]);
        }
        flash('error', $result);
        redirect('admin/seller-request.php', ['id' => $id]);
    }
    handle_inquiry_action('seller', $id, $user, 'admin/seller-request.php');
}

audit('seller_request_viewed', 'seller_requests', $id);
$images = db_all('SELECT id, private_storage_key FROM seller_images WHERE seller_request_id = ? ORDER BY sort_order', [$id]);
$payments = db_all('SELECT reference, amount, currency, status, channel, paid_at, created_at FROM payments WHERE seller_request_id = ? ORDER BY id DESC', [$id]);
$notes = inquiry_notes('seller', $id);

render('admin-header', ['title' => 'Seller request ' . $r['reference'], 'active' => 'seller', 'user' => $user]);
?>
<div class="admin-columns">
  <div>
    <section class="admin-panel">
      <h2>Contact</h2>
      <dl class="detail-list">
        <dt>Name</dt><dd><?= e($r['name']) ?></dd>
        <dt>Phone</dt><dd><a href="tel:<?= e($r['phone']) ?>"><?= e($r['phone']) ?></a></dd>
        <dt>Email</dt><dd><a href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a></dd>
        <dt>Privacy notice accepted</dt><dd><?= e($r['privacy_ack_at']) ?> UTC</dd>
      </dl>
    </section>
    <section class="admin-panel">
      <h2>Property</h2>
      <dl class="detail-list">
        <dt>Location</dt><dd><?= e($r['location']) ?></dd>
        <dt>Type</dt><dd><?= e($r['property_type']) ?></dd>
        <dt>Bedrooms / bathrooms</dt><dd><?= e($r['bedrooms'] ?? '—') ?> / <?= e($r['bathrooms'] ?? '—') ?></dd>
        <dt>Size</dt><dd><?= e(format_size($r['size_value'], $r['size_unit']) ?: '—') ?></dd>
        <dt>Expected price</dt><dd><?= e(format_price($r['expected_price'], $r['currency'])) ?></dd>
        <dt>Condition</dt><dd><?= e($r['property_condition'] ?? '—') ?></dd>
        <dt>Timeline</dt><dd><?= e($r['timeline'] ?? '—') ?></dd>
        <dt>Additional information</dt><dd class="preserve-lines"><?= e($r['additional_info'] ?? '—') ?></dd>
        <dt>Received</dt><dd><?= e($r['created_at']) ?> UTC</dd>
      </dl>
    </section>
    <section class="admin-panel">
      <h2>Seller photos (private)</h2>
      <?php if (!$images): ?><p class="muted">No photos were uploaded.</p><?php else: ?>
      <div class="photo-grid">
        <?php foreach ($images as $img): ?>
        <a href="<?= e(url('image.php', ['k' => $img['private_storage_key'], 's' => 'full'])) ?>" target="_blank" rel="noopener"><img src="<?= e(url('image.php', ['k' => $img['private_storage_key'], 's' => 'thumb'])) ?>" alt="Seller photo" width="200" height="130"></a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </section>
  </div>
  <div>
    <?php render('inquiry-workflow', ['type' => 'seller', 'record' => $r, 'page' => 'admin/seller-request.php', 'notes' => $notes]); ?>

    <?php if (can('payments', $user)): ?>
    <section class="admin-panel">
      <h2>Listing fee</h2>
      <?php if (!$payments): ?><p class="muted">No payment attempts.</p><?php else: ?>
      <ul class="plain-list">
        <?php foreach ($payments as $pay): ?>
        <li><span class="status-badge status-<?= e($pay['status']) ?>"><?= e($pay['status']) ?></span> <?= e(format_price($pay['amount'], $pay['currency'])) ?> · <?= e($pay['channel'] ?? '—') ?> · <?= e($pay['reference']) ?> · <?= e(substr($pay['paid_at'] ?? $pay['created_at'], 0, 16)) ?></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if (can('properties', $user)): ?>
    <section class="admin-panel">
      <h2>Create draft listing</h2>
      <?php if ($r['converted_property_id']): ?>
      <p>Draft created: <a href="<?= e(url('admin/property-edit.php', ['id' => $r['converted_property_id']])) ?>">open listing #<?= (int) $r['converted_property_id'] ?></a></p>
      <?php elseif ($r['status'] !== 'approved'): ?>
      <p class="muted">Available once the request is marked <strong>approved</strong>.</p>
      <?php else: ?>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="convert">
        <p class="muted">Copies the property details only — never the seller's name, phone or email. Nothing is published automatically.</p>
        <label class="form-label" for="community_id">Community</label>
        <select class="form-control form-select" name="community_id" id="community_id" required>
          <option value="">Choose…</option>
          <?php foreach (communities() as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
        </select>
        <?php if ($images): ?>
        <fieldset class="photo-pick"><legend class="form-label">Photos approved for public use</legend>
          <?php foreach ($images as $i => $img): ?>
          <label class="photo-pick-item"><input type="checkbox" name="image_ids[]" value="<?= (int) $img['id'] ?>"><img src="<?= e(url('image.php', ['k' => $img['private_storage_key'], 's' => 'thumb'])) ?>" alt="Seller photo <?= $i + 1 ?>" width="120" height="80"></label>
          <?php endforeach; ?>
        </fieldset>
        <?php endif; ?>
        <button class="btn btn-accent btn-sm" type="submit">Create draft listing</button>
      </form>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>
</div>
<?php render('admin-footer');
