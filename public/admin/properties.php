<?php
/*
 * SELHOMES — staff list of all listings (drafts, published, archived).
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with property management queries and publication controls.
 * Human contribution (as reported): Defined listing management procedures, property categories and publication requirements.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');
$user = require_permission('properties');
$list = admin_property_list($_GET);

render('admin-header', ['title' => 'Properties', 'active' => 'properties', 'user' => $user]);
?>
<div class="admin-toolbar">
  <form method="get" action="<?= e(url('admin/properties.php')) ?>" class="admin-filters">
    <label for="status" class="visually-hidden">Status</label>
    <select name="status" id="status" class="catalog-select">
      <option value="">All statuses</option>
      <?php foreach (PUBLICATION as $key => $label): ?><option value="<?= e($key) ?>"<?= $list['status'] === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
    <label for="q" class="visually-hidden">Search</label>
    <input type="search" name="q" id="q" class="catalog-search-input" placeholder="Title or community" value="<?= e($list['q']) ?>" maxlength="100">
    <button class="btn btn-primary btn-sm" type="submit">Filter</button>
  </form>
  <a class="btn btn-accent btn-sm" href="<?= e(url('admin/property-edit.php')) ?>">+ Add Property</a>
</div>

<?php if (!$list['items']): ?>
<p class="empty-admin">No listings found. <a href="<?= e(url('admin/property-edit.php')) ?>">Create the first draft</a>.</p>
<?php else: ?>
<p class="muted"><?= (int) $list['total'] ?> listing(s)</p>
<div class="table-wrap"><table class="admin-table">
  <thead><tr><th scope="col">Title</th><th scope="col">Category</th><th scope="col">Community</th><th scope="col">Price</th><th scope="col">Status</th><th scope="col">Availability</th><th scope="col">Photos</th><th scope="col">Updated</th></tr></thead>
  <tbody>
  <?php foreach ($list['items'] as $p): ?>
    <tr>
      <td><a href="<?= e(url('admin/property-edit.php', ['id' => $p['id']])) ?>"><?= e($p['title']) ?></a><?= $p['featured'] ? ' <span class="status-badge status-featured">Featured</span>' : '' ?></td>
      <td><?= e($p['category']) ?></td>
      <td><?= e($p['community']) ?></td>
      <td><?= e(format_price($p['price'], $p['currency'])) ?></td>
      <td><span class="status-badge status-<?= e($p['publication_status']) ?>"><?= e(PUBLICATION[$p['publication_status']]) ?></span></td>
      <td><?= e(AVAILABILITY[$p['availability']]) ?></td>
      <td><?= (int) $p['image_count'] ?></td>
      <td><?= e(substr($p['updated_at'], 0, 16)) ?> UTC</td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php render('pagination', ['path' => 'admin/properties.php', 'params' => ['status' => $list['status'], 'q' => $list['q']], 'page' => $list['page'], 'pages' => $list['pages']]); ?>
<?php endif; ?>
<?php render('admin-footer');
