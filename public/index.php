<?php
/*
 * SELHOMES — homepage (server-rendered from index.html).
 * Hero search, About, Featured, New Listings, Communities, Why SELHOMES, CTA.
 * Empty sections are hidden rather than filled with sample data.
 * AI contribution declaration (supplied estimate; not independently verified): AI 5%, Human 95%.
 * AI-assisted sections, reasons and implications: Assisted with PHP conversion and dynamic property retrieval to support database integration. Displayed information requires verification.
 * Human contribution (as reported): Original homepage, hero section, navigation, featured properties and visual arrangement reflecting the intended customer experience.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');

$featured = featured_properties(6);
$newListings = new_listings(6);
$recentlySold = recently_sold(3);

// Community cards: only communities that currently have published listings.
$communityBlurbs = [
    'Cantonments' => 'Diplomatic avenues, secluded residences and leading international schools.',
    'Airport Residential' => 'Cosmopolitan apartments and corporate offices minutes from Kotoka Airport.',
    'East Legon' => 'Modern family living close to dining, retail and schools.',
    'Labone' => 'Boutique townhouses and leafy streets in one of Accra\'s cultural centres.',
    'Ridge' => 'Central, established neighbourhood close to business and government districts.',
    'Spintex' => 'Accessible family homes and commercial hubs with good road connections.',
    'Aburi Hills' => 'Hillside retreats with cooler air and wide views over the plains.',
    'Adenta' => 'Established estates and new homes on the eastern side of Accra.',
    'Borteyman' => 'Newer homes close to the Tema Motorway.',
    'Oyarifa' => 'Quiet residential area near Adenta and the Aburi road.',
    'Accra' => 'Homes across Greater Accra.',
];
$communityCards = db_all(
    "SELECT m.name, COUNT(p.id) AS listing_count,
            (SELECT i.storage_key FROM properties p2 JOIN property_images i ON i.property_id = p2.id
              WHERE p2.community_id = m.id AND p2.publication_status = 'published' AND p2.availability <> 'sold'
              ORDER BY p2.featured DESC, p2.published_at DESC, i.sort_order LIMIT 1) AS cover_key
       FROM communities m JOIN properties p ON p.community_id = m.id AND p.publication_status = 'published' AND p.availability <> 'sold'
      GROUP BY m.id, m.name ORDER BY listing_count DESC, m.name LIMIT 6"
);

$page = [
    'title' => 'SELHOMES | Buy & Sell Property in Ghana',
    'description' => 'SELHOMES is a real-estate marketing company helping you buy and sell homes, land and commercial property in Accra, Ghana with ease, confidence and trust.',
    'active' => 'home',
    'hero' => true,
    'canonical' => absolute_url('index.php'),
];
render('header', ['page' => $page]);
?>
  <!-- SECTION 1: HERO & PROPERTY SEARCH -->
  <section class="hero-section">
    <div class="hero-backdrop"></div>
    <div class="container hero-content">
      <span class="hero-eyebrow">SELHOMES — GHANA REAL ESTATE</span>
      <h1 class="hero-title">Find a Place That<br>Feels Like Home.</h1>
      <p class="hero-subtitle">Discover carefully selected properties and trusted real-estate opportunities with SELHOMES.</p>

      <div class="hero-search-wrapper">
        <form id="hero-search-form" class="hero-search-form" method="get" action="<?= e(url('buy.php')) ?>" role="search">
          <div class="search-input-group">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
            <label for="hero-search-input" class="visually-hidden">Search by community, location or property</label>
            <input type="search" id="hero-search-input" name="q" class="hero-input" maxlength="100" placeholder="Search by community, location or property">
          </div>

          <div class="search-input-group">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
            <label for="hero-community-select" class="visually-hidden">Community</label>
            <select id="hero-community-select" name="community" class="hero-select">
              <option value="">All Communities</option>
              <?php foreach (communities() as $c): ?>
              <option value="<?= e($c['name']) ?>"><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <button type="submit" class="hero-search-btn">
            <span>Search Properties</span>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
          </button>
        </form>
      </div>
    </div>

    <div class="scroll-indicator" aria-hidden="true">
      <span>Scroll</span>
      <div class="scroll-line"></div>
    </div>
  </section>

  <!-- SECTION 2: ABOUT SELHOMES -->
  <section class="section bg-white">
    <div class="container">
      <div class="about-grid">
        <div>
          <span class="subheading-label">ABOUT SELHOMES</span>
          <h2 class="display-2 about-heading">Your Trusted Real Estate Partner in Ghana.</h2>
          <p class="lead-text about-lead">Selhomes is a trusted real estate marketing company helping people buy and sell homes with ease, confidence, and trust.</p>
          <p class="about-body">Whether you are searching for a family residence, expanding your commercial footprint, or looking for land to build on, our team helps you find suitable listings, arrange viewings and connect with sellers. Property sales are completed offline with the appropriate legal professionals.</p>
          <div class="btn-row">
            <a href="<?= e(url('buy.php')) ?>" class="btn btn-primary">Browse Available Homes &rarr;</a>
            <a href="<?= e(url('sell.php')) ?>" class="btn btn-outline-navy">Sell Your Property</a>
          </div>
        </div>
        <div>
          <div class="about-image">
            <img src="<?= e(asset('assets/about.jpg')) ?>" alt="SELHOMES — buy and sell property in Ghana" width="800" height="1000" loading="lazy">
          </div>
        </div>
      </div>
    </div>
  </section>

  <?php if ($featured): ?>
  <!-- SECTION 3: FEATURED PROPERTIES -->
  <section class="section bg-ivory">
    <div class="container">
      <div class="section-header-flex">
        <div>
          <span class="subheading-label">CURATED SELECTION</span>
          <h2 class="display-2">Featured Properties</h2>
          <p class="lead-text lead-narrow">Handpicked residences, commercial spaces, and investment plots ready for acquisition.</p>
        </div>
        <a href="<?= e(url('buy.php')) ?>" class="btn-link">View All Properties &rarr;</a>
      </div>
      <div class="properties-grid">
        <?php foreach ($featured as $p) { render('property-card', ['p' => $p, 'returnTo' => 'index.php']); } ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($newListings): ?>
  <!-- SECTION 4: NEW LISTINGS (derived from published_at) -->
  <section id="new-listings-section" class="section bg-white section-bordered">
    <div class="container">
      <div class="section-header-flex">
        <div>
          <span class="subheading-label subheading-label-orange">JUST ADDED</span>
          <h2 class="display-2">New Listings</h2>
          <p class="lead-text lead-narrow">The newest residential and commercial property arrivals in prime Ghana communities.</p>
        </div>
        <a href="<?= e(url('buy.php', ['sort' => 'newest'])) ?>" class="btn-link">Explore Marketplace &rarr;</a>
      </div>
      <div class="properties-grid">
        <?php foreach ($newListings as $p) { render('property-card', ['p' => $p, 'returnTo' => 'index.php']); } ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($recentlySold): ?>
  <!-- RECENTLY SOLD -->
  <section class="section bg-white section-bordered">
    <div class="container">
      <div class="section-header-flex">
        <div>
          <span class="subheading-label">TRACK RECORD</span>
          <h2 class="display-2">Recently Sold</h2>
        </div>
        <a href="<?= e(url('buy.php', ['status' => 'sold'])) ?>" class="btn-link">View Sold Properties &rarr;</a>
      </div>
      <div class="properties-grid">
        <?php foreach ($recentlySold as $p) { render('property-card', ['p' => $p, 'returnTo' => 'index.php']); } ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($communityCards): ?>
  <!-- SECTION 5: COMMUNITIES -->
  <section class="section bg-ivory">
    <div class="container">
      <div class="center-intro">
        <span class="subheading-label">PRIME NEIGHBORHOODS</span>
        <h2 class="display-2">Explore by Community</h2>
        <p class="lead-text">Discover properties across Accra's most sought-after residential and commercial destinations.</p>
      </div>
      <div class="locations-grid">
        <?php foreach ($communityCards as $card): ?>
        <a href="<?= e(url('buy.php', ['community' => $card['name']])) ?>" class="location-card">
          <?php if ($card['cover_key']): ?>
          <img src="<?= e(listing_image_url($card['cover_key'], 'thumb')) ?>" class="location-card-image" alt="" loading="lazy">
          <?php endif; ?>
          <div class="location-card-overlay"></div>
          <div class="location-card-content">
            <h3 class="location-card-title"><?= e($card['name']) ?></h3>
            <p class="location-card-text"><?= e($communityBlurbs[$card['name']] ?? '') ?></p>
            <span class="location-card-link"><?= (int) $card['listing_count'] ?> listing<?= (int) $card['listing_count'] === 1 ? '' : 's' ?> &rarr;</span>
          </div>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- SECTION 6: WHY SELHOMES (claims limited to what the business actually does; CONFIRM wording) -->
  <section class="section bg-navy">
    <div class="container">
      <div class="section-intro">
        <span class="subheading-label subheading-label-white">THE SELHOMES ADVANTAGE</span>
        <h2 class="display-2">Real estate built on clarity and trust.</h2>
      </div>
      <div class="pillars-grid">
        <div class="pillar-item">
          <div class="pillar-num">01</div>
          <h3 class="pillar-title">Careful Listing Review</h3>
          <p class="pillar-desc">Our team reviews each listing's details and photos before it is published. Ask us what has been checked for any property you are considering.</p>
        </div>
        <div class="pillar-item">
          <div class="pillar-num">02</div>
          <h3 class="pillar-title">Clear Pricing</h3>
          <p class="pillar-desc">Every listing shows its asking price in its own currency. We never silently convert or hide prices.</p>
        </div>
        <div class="pillar-item">
          <div class="pillar-num">03</div>
          <h3 class="pillar-title">Support From Abroad</h3>
          <p class="pillar-desc">Buyers and sellers in the diaspora can enquire online and arrange viewings through our team.</p>
        </div>
        <div class="pillar-item">
          <div class="pillar-num">04</div>
          <h3 class="pillar-title">Guidance Throughout</h3>
          <p class="pillar-desc">From first enquiry to viewing and offer, our advisors keep you informed. Sales are completed offline with the relevant professionals.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- SECTION 7: FINAL CTA -->
  <section class="section bg-ivory text-center">
    <div class="container-narrow">
      <span class="subheading-label">START YOUR JOURNEY</span>
      <h2 class="display-2 cta-heading">Ready to Buy or Sell with Confidence?</h2>
      <p class="lead-text cta-text">Whether you are searching for your next residence or preparing to list a property on the market, the SELHOMES team is ready to assist you.</p>
      <div class="btn-row-center">
        <a href="<?= e(url('buy.php')) ?>" class="btn btn-primary">Browse All Properties &rarr;</a>
        <a href="<?= e(url('sell.php')) ?>" class="btn btn-accent">Submit Your Property to Sell</a>
      </div>
    </div>
  </section>
<?php render('footer');
