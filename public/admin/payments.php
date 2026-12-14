<?php
/*
 * SELHOMES — listing-fee payments recorded from Paystack verification.
 * Read-only: the status can only change through server-side verification.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with retrieving verified payment records and displaying transactions.
 * Human contribution (as reported): Established listing-fee policies and payment monitoring requirements.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');
$user = require_permission('payments');

$page = isset($_GET['page']) && is_string($_GET['page']) && ctype_digit($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$total = (int) db_value('SELECT COUNT(*) FROM payments');
$pages = max(1, (int) ceil($total / 25));
$page = min($page, $pages);
$offset = ($page - 1) * 25;
$rows = db_all(
    "SELECT p.reference, p.amount, p.currency, p.status, p.channel, p.paid_at, p.created_at, r.id AS request_id, r.reference AS request_ref
       FROM payments p JOIN seller_requests r ON r.id = p.seller_request_id ORDER BY p.id DESC LIMIT 25 OFFSET $offset"
);
$mode = str_starts_with((string) config('PAYSTACK_SECRET_KEY'), 'sk_live_') ? 'LIVE' : 'TEST';

render('admin-header', ['title' => 'Listing Fees', 'active' => 'payments', 'user' => $user]);
?>
<p class="muted">Paystack: <?= payments_enabled() ? 'enabled (' . e($mode) . ' mode), fee ' . e(listing_fee_label()) : 'not configured' ?>. Channels: Mobile Money and card. Property purchases are never paid on this website.</p>
<?php if (!$rows): ?><p class="empty-admin">No payments yet.</p><?php else: ?>
<div class="table-wrap"><table class="admin-table">
  <thead><tr><th scope="col">Payment</th><th scope="col">Seller request</th><th scope="col">Amount</th><th scope="col">Channel</th><th scope="col">Status</th><th scope="col">Date (UTC)</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $p): ?>
  <tr>
    <td><?= e($p['reference']) ?></td>
    <td><a href="<?= e(url('admin/seller-request.php', ['id' => $p['request_id']])) ?>"><?= e($p['request_ref']) ?></a></td>
    <td><?= e(format_price($p['amount'], $p['currency'])) ?></td>
    <td><?= e($p['channel'] ?? '—') ?></td>
    <td><span class="status-badge status-<?= e($p['status']) ?>"><?= e($p['status']) ?></span></td>
    <td><?= e(substr($p['paid_at'] ?? $p['created_at'], 0, 16)) ?></td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php render('pagination', ['path' => 'admin/payments.php', 'params' => [], 'page' => $page, 'pages' => $pages]); ?>
<?php endif; ?>
<?php render('admin-footer');
