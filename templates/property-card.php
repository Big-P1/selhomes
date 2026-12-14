<?php
/*
 * SELHOMES — one property card (homepage, catalogue, saved list).
 * Expects $p (a row from CARD_SELECT). Every value is escaped with e().
 * The heart is a real POST form, so saving works without JavaScript.
 * AI contribution declaration (supplied estimate; not independently verified): AI 15%, Human 85%.
 * AI-assisted sections, reasons and implications: Assisted with dynamic property rendering and secure saving functionality.
 * Human contribution (as reported): Original property card design, information hierarchy and presentation requirements.
 */
$isSaved = in_array((int) $p['id'], $_SESSION['saved_properties'] ?? [], true);
$detailUrl = url('property.php', ['id' => $p['id']]);
$returnTo = $returnTo ?? 'buy.php';
?>
<article class="property-card<?= $p['availability'] === 'sold' ? ' is-sold' : '' ?>">
  <div class="property-image-wrapper">
    <?php if (!empty($p['cover_key'])): ?>
    <img src="<?= e(listing_image_url($p['cover_key'], 'thumb')) ?>" alt="<?= e($p['cover_alt'] !== '' ? $p['cover_alt'] : $p['title']) ?>" class="property-image" loading="lazy" width="640" height="420">
    <?php endif; ?>
    <?php if ($p['availability'] === 'sold'): ?><span class="sold-stamp" aria-hidden="true">SOLD</span><?php endif; ?>
    <div class="property-badge-wrapper">
      <?php if (!empty($p['featured'])): ?><span class="badge-tag badge-featured">Featured</span><?php endif; ?>
      <?php if (is_new_listing($p)): ?><span class="badge-tag badge-new">New</span><?php endif; ?>
      <span class="badge-tag badge-category"><?= e($p['category']) ?></span>
      <?php if ($p['availability'] === 'reserved'): ?><span class="badge-tag badge-status">Reserved</span><?php endif; ?>
    </div>
    <form method="post" action="<?= e(url('saved.php')) ?>" class="property-save-form">
      <?= csrf_field() ?>
      <input type="hidden" name="property_id" value="<?= e($p['id']) ?>">
      <input type="hidden" name="return" value="<?= e($returnTo) ?>">
      <button type="submit" class="property-save-btn<?= $isSaved ? ' saved' : '' ?>" aria-pressed="<?= $isSaved ? 'true' : 'false' ?>" aria-label="<?= $isSaved ? 'Remove from saved properties' : 'Save property' ?>: <?= e($p['title']) ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="<?= $isSaved ? 'currentColor' : 'none' ?>" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
      </button>
    </form>
  </div>

  <div class="property-body">
    <div class="property-price<?= $p['availability'] === 'sold' ? ' price-sold' : '' ?>"><?= $p['availability'] === 'sold' ? 'Sold' : e(format_price($p['price'], $p['currency'])) ?></div>
    <h3 class="property-title"><a href="<?= e($detailUrl) ?>"><?= e($p['title']) ?></a></h3>
    <div class="property-location">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
      <span><?= e($p['location_detail']) ?></span>
    </div>

    <div class="property-specs">
      <?php if ($p['category'] === 'Land'): ?>
        <?php if ($p['size_value'] !== null): ?>
        <div class="spec-item"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg><span><?= e(format_size($p['size_value'], $p['size_unit'])) ?></span></div>
        <?php endif; ?>
        <div class="spec-item"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="3" y1="9" x2="21" y2="9"></line><line x1="9" y1="21" x2="9" y2="9"></line></svg><span><?= e($p['property_type']) ?></span></div>
      <?php else: ?>
        <?php if ($p['bedrooms'] !== null): ?>
        <div class="spec-item"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 4v16M2 8h18a2 2 0 0 1 2 2v10M2 17h20M6 8v9"></path></svg><span><strong><?= e($p['bedrooms']) ?></strong> Beds</span></div>
        <?php endif; ?>
        <?php if ($p['bathrooms'] !== null): ?>
        <div class="spec-item"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 12h16a1 1 0 0 1 1 1v3a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4v-3a1 1 0 0 1 1-1z"></path><path d="M6 12V5a2 2 0 0 1 2-2h1a2 2 0 0 1 2 2v1"></path></svg><span><strong><?= e(rtrim(rtrim((string) $p['bathrooms'], '0'), '.')) ?></strong> Baths</span></div>
        <?php endif; ?>
        <?php if ($p['size_value'] !== null): ?>
        <div class="spec-item"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="21 8 21 21 3 21 3 8"></polyline><line x1="1" y1="3" x2="23" y2="3"></line><line x1="10" y1="12" x2="14" y2="12"></line></svg><span><?= e(format_size($p['size_value'], $p['size_unit'])) ?></span></div>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <div class="property-footer-row">
      <span class="property-type-label"><?= e($p['property_type']) ?></span>
      <a href="<?= e($detailUrl) ?>" class="btn btn-outline-navy btn-sm">View Details &rarr;</a>
    </div>
  </div>
</article>
