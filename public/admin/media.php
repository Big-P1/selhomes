<?php
/*
 * SELHOMES — listing photo library for staff (not a public directory).
 * Seller-uploaded photos are only shown inside their own seller request.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with secure image management and permission checks.
 * Human contribution (as reported): Defined property photography standards and media management requirements.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');
$user = require_permission('media');

$page = isset($_GET['page']) && is_string($_GET['page']) && ctype_digit($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$total = (int) db_value('SELECT COUNT(*) FROM property_images');
$pages = max(1, (int) ceil($total / 24));
$page = min($page, $pages);
$offset = ($page - 1) * 24;
$images = db_all(
    "SELECT i.storage_key, i.alt_text, i.width, i.height, i.byte_size, i.sort_order, p.id AS property_id, p.title, p.publication_status
       FROM property_images i JOIN properties p ON p.id = i.property_id ORDER BY i.id DESC LIMIT 24 OFFSET $offset"
);

render('admin-header', ['title' => 'Media', 'active' => 'media', 'user' => $user]);
?>
<p class="muted"><?= $total ?> listing photo(s). Photos of unpublished listings are visible to staff only. Manage photos from each listing's edit page.</p>
<?php if (!$images): ?><p class="empty-admin">No photos uploaded yet.</p><?php else: ?>
<div class="media-grid">
  <?php foreach ($images as $img): ?>
  <figure class="media-item">
    <img src="<?= e(listing_image_url($img['storage_key'], 'thumb')) ?>" alt="<?= e($img['alt_text']) ?>" loading="lazy" width="240" height="160">
    <figcaption>
      <a href="<?= e(url('admin/property-edit.php', ['id' => $img['property_id']])) ?>"><?= e($img['title']) ?></a><br>
      <span class="status-badge status-<?= e($img['publication_status']) ?>"><?= e($img['publication_status']) ?></span>
      <?= $img['sort_order'] == 0 ? '<span class="status-badge status-featured">Cover</span>' : '' ?>
      <span class="muted"><?= (int) $img['width'] ?>×<?= (int) $img['height'] ?> · <?= round($img['byte_size'] / 1024) ?> KB</span>
    </figcaption>
  </figure>
  <?php endforeach; ?>
</div>
<?php render('pagination', ['path' => 'admin/media.php', 'params' => [], 'page' => $page, 'pages' => $pages]); ?>
<?php endif; ?>
<?php render('admin-footer');
