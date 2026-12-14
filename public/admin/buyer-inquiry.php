<?php
/*
 * SELHOMES — one buyer inquiry with its listing, workflow and private notes.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with individual enquiry processing and workflow controls.
 * Human contribution (as reported): Established customer information requirements and follow-up procedures.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD', 'POST');
$user = require_permission('inquiries');

$id = isset($_GET['id']) && is_string($_GET['id']) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;
$r = db_one(
    'SELECT b.*, p.title AS property_title, p.price, p.currency, p.availability, p.publication_status
       FROM buyer_inquiries b JOIN properties p ON p.id = b.property_id WHERE b.id = ?',
    [$id]
);
if ($r === null) {
    abort(404);
}
if (is_post()) {
    handle_inquiry_action('buyer', $id, $user, 'admin/buyer-inquiry.php');
}
audit('buyer_inquiry_viewed', 'buyer_inquiries', $id);
$notes = inquiry_notes('buyer', $id);

render('admin-header', ['title' => 'Buyer inquiry ' . $r['reference'], 'active' => 'buyer', 'user' => $user]);
?>
<div class="admin-columns">
  <div>
    <section class="admin-panel">
      <h2>Inquiry</h2>
      <dl class="detail-list">
        <dt>Name</dt><dd><?= e($r['name']) ?></dd>
        <dt>Phone</dt><dd><a href="tel:<?= e($r['phone']) ?>"><?= e($r['phone']) ?></a></dd>
        <dt>Email</dt><dd><a href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a></dd>
        <dt>Message</dt><dd class="preserve-lines"><?= e($r['message'] ?? '—') ?></dd>
        <dt>Received</dt><dd><?= e($r['created_at']) ?> UTC</dd>
      </dl>
    </section>
    <section class="admin-panel">
      <h2>Listing</h2>
      <p><?php if (can('properties', $user)): ?><a href="<?= e(url('admin/property-edit.php', ['id' => $r['property_id']])) ?>"><?= e($r['property_title']) ?></a><?php else: ?><?= e($r['property_title']) ?><?php endif; ?></p>
      <p><?= e(format_price($r['price'], $r['currency'])) ?> · <?= e(AVAILABILITY[$r['availability']]) ?> · <?= e(PUBLICATION[$r['publication_status']]) ?></p>
    </section>
  </div>
  <div>
    <?php render('inquiry-workflow', ['type' => 'buyer', 'record' => $r, 'page' => 'admin/buyer-inquiry.php', 'notes' => $notes]); ?>
  </div>
</div>
<?php render('admin-footer');
