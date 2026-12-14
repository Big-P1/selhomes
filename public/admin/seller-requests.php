<?php
/*
 * SELHOMES — staff list of seller requests with status filter, search and pagination.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with request retrieval, filtering and pagination.
 * Human contribution (as reported): Established seller management requirements and administrative priorities.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');
$user = require_permission('inquiries');
$list = inquiry_list('seller', $_GET);

render('admin-header', ['title' => 'Seller Requests', 'active' => 'seller', 'user' => $user]);
?>
<div class="admin-toolbar">
  <form method="get" action="<?= e(url('admin/seller-requests.php')) ?>" class="admin-filters">
    <label for="status" class="visually-hidden">Status</label>
    <select name="status" id="status" class="catalog-select">
      <option value="">All statuses</option>
      <?php foreach ($list['statuses'] as $s): ?><option value="<?= e($s) ?>"<?= $list['status'] === $s ? ' selected' : '' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?>
    </select>
    <label for="q" class="visually-hidden">Search</label>
    <input type="search" name="q" id="q" class="catalog-search-input" placeholder="Reference or name" value="<?= e($list['q']) ?>" maxlength="100">
    <button class="btn btn-primary btn-sm" type="submit">Filter</button>
  </form>
</div>
<?php if (!$list['items']): ?>
<p class="empty-admin">Nothing here yet.</p>
<?php else: ?>
<p class="muted"><?= (int) $list['total'] ?> record(s)</p>
<div class="table-wrap"><table class="admin-table">
  <thead><tr><th scope="col">Reference</th><th scope="col">Name</th><th scope="col">Type</th><th scope="col">Location</th><th scope="col">Status</th><th scope="col">Assigned</th><th scope="col">Received (UTC)</th></tr></thead>
  <tbody>
  <?php foreach ($list['items'] as $r): ?>
    <tr>
      <td><a href="<?= e(url('admin/seller-request.php', ['id' => $r['id']])) ?>"><?= e($r['reference']) ?></a></td>
      <td><?= e($r['name']) ?></td>
      <td><?= e($r['property_type']) ?></td><td><?= e($r['location']) ?></td>
      <td><span class="status-badge status-<?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span></td>
      <td><?= e($r['assignee'] ?? '—') ?></td>
      <td><?= e(substr($r['created_at'], 0, 16)) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php render('pagination', ['path' => 'admin/seller-requests.php', 'params' => ['status' => $list['status'], 'q' => $list['q']], 'page' => $list['page'], 'pages' => $list['pages']]); ?>
<?php endif; ?>
<?php render('admin-footer');
