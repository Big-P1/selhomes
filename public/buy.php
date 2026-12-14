<?php
/*
 * SELHOMES — property catalogue (server-rendered from buy.html).
 * Filters are ordinary GET parameters validated in public_filters(), so
 * search works without JavaScript and results can be bookmarked.
 * AI contribution declaration (supplied estimate; not independently verified): AI 15%, Human 85%.
 * AI-assisted sections, reasons and implications: Assisted with database queries and dynamic filtering to improve property searches. Filtering accuracy requires testing.
 * Human contribution (as reported): Original property catalogue, categories, search requirements and filtering concept based on customer needs.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');

$filters = public_filters($_GET);
$result = search_published($filters);

/** Build a catalogue URL keeping current filters, overriding some. */
$link = static function (array $changes) use ($filters): string {
    $params = array_merge($filters, $changes);
    if (($params['sort'] ?? '') === 'featured') {
        $params['sort'] = '';
    }
    if ((int) ($params['page'] ?? 1) === 1) {
        $params['page'] = '';
    }
    return url('buy.php', $params);
};

$title = $filters['status'] === 'sold'
    ? ($filters['category'] !== '' ? 'Sold ' . $filters['category'] . ' Properties' : 'Sold Properties')
    : ($filters['category'] !== '' ? $filters['category'] . ' Properties for Sale' : 'Properties for Sale');
if ($filters['community'] !== '') {
    $title .= ' in ' . $filters['community'];
}
$page = [
    'title' => $title . ' | SELHOMES — Ghana Real Estate',
    'description' => 'Explore residential houses, apartments, commercial buildings and land for sale across Accra\'s prime neighbourhoods with SELHOMES.',
    'active' => 'buy',
    'canonical' => absolute_url('buy.php', array_filter(['category' => $filters['category'], 'community' => $filters['community']])),
];
render('header', ['page' => $page]);
$tabs = ['' => 'All Properties', 'Residential' => 'Residential', 'Commercial' => 'Commercial', 'Land' => 'Land'];
?>
  <!-- CATALOG HEADER -->
  <section class="catalog-header">
    <div class="container">
      <span class="subheading-label">PROPERTY MARKETPLACE</span>
      <h1 class="display-1 page-title"><?= e($title) ?></h1>
      <p class="lead-text lead-max">Discover residential villas, apartments, commercial assets and land across Ghana's prime communities.</p>
    </div>
  </section>

  <!-- CATEGORY TABS & FILTERS -->
  <section class="filter-bar-container" aria-label="Search and filter properties">
    <div class="container">
      <nav class="category-tabs" aria-label="Property categories">
        <?php foreach ($tabs as $value => $label): ?>
        <a href="<?= e($link(['category' => $value, 'page' => 1])) ?>" class="category-tab-btn<?= $filters['category'] === $value ? ' active' : '' ?>"<?= $filters['category'] === $value ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
      </nav>

      <form method="get" action="<?= e(url('buy.php')) ?>" class="catalog-filter-row" id="catalog-filter-form" role="search">
        <?php if ($filters['category'] !== ''): ?><input type="hidden" name="category" value="<?= e($filters['category']) ?>"><?php endif; ?>
        <div class="filter-group">
          <label for="catalog-status-select" class="visually-hidden">For sale or sold</label>
          <select id="catalog-status-select" name="status" class="catalog-select" data-autosubmit>
            <option value="">For sale</option>
            <option value="sold"<?= $filters['status'] === 'sold' ? ' selected' : '' ?>>Sold</option>
          </select>
          <label for="catalog-community-select" class="visually-hidden">Filter by community</label>
          <select id="catalog-community-select" name="community" class="catalog-select" data-autosubmit>
            <option value="">All Communities</option>
            <?php foreach (communities() as $c): ?>
            <option value="<?= e($c['name']) ?>"<?= $filters['community'] === $c['name'] ? ' selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <label for="catalog-search-input" class="visually-hidden">Search properties</label>
          <input type="search" id="catalog-search-input" name="q" class="catalog-search-input" maxlength="100" placeholder="Search by keyword, address..." value="<?= e($filters['q']) ?>">
          <label for="catalog-currency-select" class="visually-hidden">Currency</label>
          <select id="catalog-currency-select" name="currency" class="catalog-select" data-autosubmit>
            <option value="">All currencies</option>
            <?php foreach (CURRENCIES as $cur): ?>
            <option value="<?= e($cur) ?>"<?= $filters['currency'] === $cur ? ' selected' : '' ?>><?= e($cur) ?> only</option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="btn btn-primary btn-sm">Search</button>
        </div>

        <div class="filter-group">
          <div class="results-meta" aria-live="polite">Showing <?= (int) $result['total'] ?> <?= $result['total'] === 1 ? 'property' : 'properties' ?></div>
          <label for="catalog-sort-select" class="visually-hidden">Sort properties</label>
          <select id="catalog-sort-select" name="sort" class="catalog-select" data-autosubmit>
            <option value="featured"<?= $filters['sort'] === 'featured' ? ' selected' : '' ?>>Sort by: Featured</option>
            <option value="newest"<?= $filters['sort'] === 'newest' ? ' selected' : '' ?>>Newest first</option>
            <option value="price-asc"<?= $filters['sort'] === 'price-asc' ? ' selected' : '' ?>>Price: Low to High</option>
            <option value="price-desc"<?= $filters['sort'] === 'price-desc' ? ' selected' : '' ?>>Price: High to Low</option>
          </select>
        </div>
      </form>
      <?php if (str_starts_with($filters['sort'], 'price') && $filters['currency'] === ''): ?>
      <p class="currency-note">Prices are sorted within each currency (GHS listings first, then USD). Choose a currency to compare like with like.</p>
      <?php endif; ?>
    </div>
  </section>

  <!-- RESULTS -->
  <section class="section bg-ivory">
    <div class="container">
      <div class="properties-grid">
        <?php if (!$result['items']): ?>
        <div class="empty-state">
          <h2>No Properties Match Your Search</h2>
          <p>Try adjusting your search, removing filters, or exploring all communities.</p>
          <a href="<?= e(url('buy.php')) ?>" class="btn btn-primary">Reset All Filters</a>
        </div>
        <?php else: ?>
          <?php $returnTo = ltrim(substr($link([]), strlen(base_path())), '/'); ?>
          <?php foreach ($result['items'] as $p) { render('property-card', ['p' => $p, 'returnTo' => $returnTo]); } ?>
        <?php endif; ?>
      </div>

      <?php if ($result['pages'] > 1): ?>
      <nav class="pagination" aria-label="Pagination">
        <?php if ($result['page'] > 1): ?><a href="<?= e($link(['page' => $result['page'] - 1])) ?>" rel="prev">&larr; Previous</a><?php endif; ?>
        <?php for ($i = 1; $i <= $result['pages']; $i++): ?>
          <?php if ($i === $result['page']): ?>
          <span class="current" aria-current="page"><?= $i ?></span>
          <?php else: ?>
          <a href="<?= e($link(['page' => $i])) ?>"><?= $i ?></a>
          <?php endif; ?>
        <?php endfor; ?>
        <?php if ($result['page'] < $result['pages']): ?><a href="<?= e($link(['page' => $result['page'] + 1])) ?>" rel="next">Next &rarr;</a><?php endif; ?>
      </nav>
      <?php endif; ?>
    </div>
  </section>

  <!-- SELL CTA BANNER -->
  <section class="section bg-navy text-center">
    <div class="container-narrow">
      <span class="subheading-label subheading-label-white">OWN PROPERTY IN GHANA?</span>
      <h2 class="display-2 cta-banner-heading">Looking to Sell Your Property?</h2>
      <p class="lead-text lead-text-white cta-banner-text">Connect with buyers across Ghana and the diaspora. List your residential, commercial, or land asset with SELHOMES today.</p>
      <a href="<?= e(url('sell.php')) ?>" class="btn btn-accent">Submit Your Property Details &rarr;</a>
    </div>
  </section>
<?php render('footer');
