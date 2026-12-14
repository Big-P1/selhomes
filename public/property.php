<?php
/*
 * SELHOMES — single property page (server-rendered from property.html).
 * GET shows a PUBLISHED listing (anything else is 404). POST handles the
 * buyer inquiry form for this listing, re-validated on the server.
 * The gallery works without JS (thumbnails are links with ?img=N).
 * AI contribution declaration (supplied estimate; not independently verified): AI 15%, Human 85%.
 * AI-assisted sections, reasons and implications: Assisted with dynamic property retrieval, gallery integration and enquiry processing.
 * Human contribution (as reported): Original property details layout, gallery presentation and customer interaction design.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD', 'POST');

$id = isset($_GET['id']) && is_string($_GET['id']) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;
// Staff with the "properties" permission may preview drafts privately.
$preview = isset($_GET['preview']) && $id > 0 && can('properties');
$property = $id > 0 ? ($preview ? admin_property($id) : published_property($id)) : null;
if ($preview) {
    header('Cache-Control: no-store, private');
}
if ($property === null) {
    abort(404, 'This property is not available. It may have been sold, withdrawn or the link is incorrect.');
}

$errors = [];
$values = [];
$openForm = false;
if (is_post() && $preview) {
    abort(405, 'Inquiries cannot be sent from a preview.');
}
if (is_post()) {
    if (post_body_too_large()) {
        abort(413, 'Your message was too large to send.');
    }
    csrf_verify();
    $outcome = submit_buyer_inquiry($_POST, $property);
    if (isset($outcome['reference'])) {
        $_SESSION['last_submission'] = ['type' => 'buyer', 'reference' => $outcome['reference'], 'id' => $outcome['id'], 'property' => $property['title']];
        redirect('thanks.php');
    }
    $errors = $outcome['errors'];
    $values = $outcome['values'];
    $openForm = true;
    http_response_code(422);
}

$images = $property['images'];
$current = isset($_GET['img']) && is_string($_GET['img']) && ctype_digit($_GET['img']) ? min((int) $_GET['img'], max(0, count($images) - 1)) : 0;
$isLand = $property['category'] === 'Land';
$isSold = $property['availability'] === 'sold';
$whatsapp = $isSold ? '' : whatsapp_link("Hello SELHOMES, I am interested in \"{$property['title']}\" (" . format_price($property['price'], $property['currency']) . ") in {$property['location_detail']}. Please share more details.");
$phone = setting('public_phone');
$canEnquire = $property['availability'] !== 'sold' && !$preview;
$submissionKey = issue_submission_key();
$isSaved = in_array((int) $property['id'], $_SESSION['saved_properties'] ?? [], true);

$page = [
    'title' => $property['title'] . ' | SELHOMES Real Estate',
    'description' => mb_substr($property['description'], 0, 155),
    'active' => 'buy',
    'canonical' => absolute_url('property.php', ['id' => $property['id']]),
    'noindex' => $preview,
];
render('header', ['page' => $page]);

/** Field error helper for this form. */
$err = static fn (string $field) => isset($errors[$field]) ? '<span class="field-error" id="err-' . e($field) . '">' . e($errors[$field]) . '</span>' : '';
$invalid = static fn (string $field) => isset($errors[$field]) ? ' aria-invalid="true" aria-describedby="err-' . e($field) . '"' : '';
?>
  <?php if ($preview): ?>
  <div class="container"><p class="draft-notice preview-banner"><strong>Private staff preview</strong> — status: <?= e(PUBLICATION[$property['publication_status']]) ?>. The public cannot see this page unless it is published.</p></div>
  <?php endif; ?>
  <!-- BREADCRUMB -->
  <div class="breadcrumb-bar">
    <nav class="container breadcrumb" aria-label="Breadcrumb">
      <a href="<?= e(url('index.php')) ?>">Home</a>
      <span aria-hidden="true">&rsaquo;</span>
      <a href="<?= e(url('buy.php')) ?>">Properties for Sale</a>
      <span aria-hidden="true">&rsaquo;</span>
      <span class="current" aria-current="page"><?= e($property['title']) ?></span>
    </nav>
  </div>

  <!-- GALLERY -->
  <section class="property-detail-hero" aria-label="Photo gallery">
    <div class="property-hero-gallery<?= $property['availability'] === 'sold' ? ' is-sold' : '' ?>">
      <?php if ($images): ?>
      <?php if ($property['availability'] === 'sold'): ?><span class="sold-stamp sold-stamp-lg" aria-hidden="true">SOLD</span><?php endif; ?>
      <img id="detail-main-photo" src="<?= e(listing_image_url($images[$current]['storage_key'], 'full')) ?>" alt="<?= e($images[$current]['alt_text'] !== '' ? $images[$current]['alt_text'] : $property['title']) ?>" class="hero-main-photo">
      <?php endif; ?>
    </div>
    <?php if (count($images) > 1): ?>
    <div class="gallery-thumbnails-strip">
      <div class="container">
        <div id="detail-thumbnails" class="thumbnail-carousel<?= $property['availability'] === 'sold' ? ' is-sold' : '' ?>">
          <?php foreach ($images as $i => $img): ?>
          <a href="<?= e(url('property.php', ['id' => $property['id'], 'img' => $i, 'preview' => $preview ? 1 : null])) ?>" class="thumb-item<?= $i === $current ? ' active' : '' ?>"
             data-full="<?= e(listing_image_url($img['storage_key'], 'full')) ?>" data-alt="<?= e($img['alt_text'] !== '' ? $img['alt_text'] : $property['title']) ?>"
             aria-label="Show photo <?= $i + 1 ?> of <?= count($images) ?>"<?= $i === $current ? ' aria-current="true"' : '' ?>>
            <img src="<?= e(listing_image_url($img['storage_key'], 'thumb')) ?>" alt="" loading="lazy">
          </a>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>
  </section>

  <!-- TITLE & PRICE -->
  <section class="property-title-bar">
    <div class="container">
      <div class="title-bar-flex">
        <div>
          <div class="status-row">
            <span class="detail-status-pill <?= e($property['availability']) ?>"><?= e($property['availability'] === 'available' ? 'For Sale' : AVAILABILITY[$property['availability']]) ?></span>
            <?php if ($property['verified_at'] !== null): ?><span class="verified-label">Verified Listing</span><?php endif; ?>
          </div>
          <h1 class="display-2 detail-title"><?= e($property['title']) ?></h1>
          <div class="detail-location">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
            <span><?= e($property['location_detail']) ?></span>
          </div>
        </div>
        <div class="title-bar-price">
          <?php if ($property['availability'] === 'sold'): ?>
          <div class="offered-label">STATUS</div>
          <div class="detail-price price-sold">Sold</div>
          <?php else: ?>
          <div class="offered-label">OFFERED AT</div>
          <div class="detail-price"><?= e(format_price($property['price'], $property['currency'])) ?></div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>

  <!-- SPECS RIBBON -->
  <section class="specs-ribbon">
    <div class="container">
      <div class="specs-ribbon-grid">
        <?php if ($isLand): ?>
          <?php if ($property['size_value'] !== null): ?><div class="ribbon-spec"><span class="ribbon-label">Plot Size</span><span class="ribbon-value"><?= e(format_size($property['size_value'], $property['size_unit'])) ?></span></div><?php endif; ?>
          <div class="ribbon-spec"><span class="ribbon-label">Category</span><span class="ribbon-value"><?= e($property['category']) ?></span></div>
          <div class="ribbon-spec"><span class="ribbon-label">Land Type</span><span class="ribbon-value"><?= e($property['property_type']) ?></span></div>
        <?php else: ?>
          <?php if ($property['bedrooms'] !== null): ?><div class="ribbon-spec"><span class="ribbon-label">Bedrooms</span><span class="ribbon-value"><?= e($property['bedrooms']) ?> Beds</span></div><?php endif; ?>
          <?php if ($property['bathrooms'] !== null): ?><div class="ribbon-spec"><span class="ribbon-label">Bathrooms</span><span class="ribbon-value"><?= e(rtrim(rtrim((string) $property['bathrooms'], '0'), '.')) ?> Baths</span></div><?php endif; ?>
          <?php if ($property['size_value'] !== null): ?><div class="ribbon-spec"><span class="ribbon-label"><?= $property['category'] === 'Commercial' ? 'Floor Area' : 'Living Area' ?></span><span class="ribbon-value"><?= e(format_size($property['size_value'], $property['size_unit'])) ?></span></div><?php endif; ?>
          <div class="ribbon-spec"><span class="ribbon-label">Property Type</span><span class="ribbon-value"><?= e($property['property_type']) ?></span></div>
        <?php endif; ?>
        <div class="ribbon-spec"><span class="ribbon-label">Community</span><span class="ribbon-value"><?= e($property['community']) ?></span></div>
      </div>
    </div>
  </section>

  <!-- MAIN CONTENT -->
  <section class="section bg-ivory">
    <div class="container">
      <div class="property-detail-layout">
        <div class="property-main-content">
          <div class="detail-content-block">
            <h2 class="detail-heading">About This Property</h2>
            <p class="detail-description"><?= e($property['description']) ?></p>
          </div>

          <?php if ($property['features']): ?>
          <div class="detail-content-block">
            <h2 class="detail-heading">Key Features &amp; Amenities</h2>
            <div class="amenities-grid">
              <?php foreach ($property['features'] as $feature): ?>
              <div class="amenity-card">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
                <span><?= e($feature) ?></span>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
          <?php endif; ?>

          <div class="detail-content-block">
            <h2 class="detail-heading">Community &amp; Location</h2>
            <p class="detail-community-text">This property is in <?= e($property['community']) ?>, <?= e($property['region']) ?> Region.</p>
            <div class="map-placeholder-box">
              <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
              <h3><?= e($property['community']) ?> Location</h3>
              <p>Exact site details are shared during a consultation with our team.</p>
            </div>
          </div>
        </div>

        <!-- STICKY ENQUIRY SIDEBAR -->
        <aside class="property-sidebar" aria-label="Enquire about this property">
          <div class="sticky-enquiry-sidebar">
            <div class="enquiry-card">
              <div class="enquiry-agent-row">
                <div class="agent-avatar" aria-hidden="true">SH</div>
                <div class="agent-info">
                  <h2 class="visually-hidden">Contact SELHOMES</h2>
                  <h3>SELHOMES Advisory</h3>
                  <p>Property enquiries team</p>
                </div>
              </div>
              <div class="enquiry-actions">
                <?php if ($canEnquire): ?>
                <a href="#enquiry-modal" id="detail-open-enquiry-btn" class="btn btn-primary">Enquire About This Property &rarr;</a>
                <?php else: ?>
                <p class="enquiry-closed">This property has been sold.</p>
                <?php endif; ?>
                <?php if ($whatsapp !== '' && $canEnquire): ?>
                <a href="<?= e($whatsapp) ?>" class="btn btn-whatsapp" target="_blank" rel="noopener noreferrer">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/></svg>
                  Chat on WhatsApp
                </a>
                <?php endif; ?>
                <?php if ($phone !== ''): ?>
                <a href="tel:<?= e($phone) ?>" class="btn btn-outline-navy">Call Property Advisor</a>
                <?php endif; ?>
                <form method="post" action="<?= e(url('saved.php')) ?>">
                  <?= csrf_field() ?>
                  <input type="hidden" name="property_id" value="<?= e($property['id']) ?>">
                  <input type="hidden" name="return" value="property.php?id=<?= (int) $property['id'] ?>">
                  <button type="submit" class="btn btn-outline-navy btn-block" aria-pressed="<?= $isSaved ? 'true' : 'false' ?>"><?= $isSaved ? '♥ Saved — remove' : '♡ Save this property' ?></button>
                </form>
              </div>
              <div class="enquiry-footnote">
                <strong>Please note:</strong> SELHOMES markets properties and arranges viewings. We do not take property payments online or transfer title. Ask our team which documents have been reviewed for this listing.
              </div>
            </div>
          </div>
        </aside>
      </div>
    </div>
  </section>

  <?php if ($canEnquire): ?>
  <!-- ENQUIRY MODAL: opens with #enquiry-modal (no JS needed) or stays open after a validation error -->
  <div id="enquiry-modal" class="modal-backdrop<?= $openForm ? ' open' : '' ?>" role="dialog" aria-modal="true" aria-labelledby="enquiry-title">
    <div class="modal-box">
      <a href="#" class="modal-close-btn" aria-label="Close enquiry form">&times;</a>
      <span class="subheading-label">SCHEDULE INQUIRY</span>
      <h2 class="modal-title" id="enquiry-title">Enquire About This Property</h2>
      <p class="modal-intro">Leave your details and a SELHOMES property advisor will contact you about <?= e($property['title']) ?>.</p>

      <?php if ($errors): ?>
      <div class="alert alert-error" role="alert">
        Please correct the highlighted fields.
        <?php if (isset($errors['form'])): ?><br><?= e($errors['form']) ?><?php endif; ?>
      </div>
      <?php endif; ?>

      <form method="post" action="<?= e(url('property.php', ['id' => $property['id']])) ?>#enquiry-modal" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="submission_key" value="<?= e($submissionKey) ?>">
        <input type="hidden" name="property_id" value="<?= e($property['id']) ?>">
        <div class="hp-field" aria-hidden="true">
          <label for="website">Leave this empty</label>
          <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
        </div>

        <div class="form-group">
          <label class="form-label" for="modal-name">Your Full Name *</label>
          <input type="text" id="modal-name" name="full_name" class="form-control" maxlength="120" autocomplete="name" required value="<?= e($values['full_name'] ?? '') ?>"<?= $invalid('full_name') ?>>
          <?= $err('full_name') ?>
        </div>
        <div class="form-group">
          <label class="form-label" for="modal-email">Email Address *</label>
          <input type="email" id="modal-email" name="email" class="form-control" maxlength="254" autocomplete="email" required value="<?= e($values['email'] ?? '') ?>"<?= $invalid('email') ?>>
          <?= $err('email') ?>
        </div>
        <div class="form-group">
          <label class="form-label" for="modal-phone">Phone / WhatsApp *</label>
          <input type="tel" id="modal-phone" name="phone" class="form-control" maxlength="30" autocomplete="tel" placeholder="+233 20 000 0000" required value="<?= e($values['phone'] ?? '') ?>"<?= $invalid('phone') ?>>
          <?= $err('phone') ?>
        </div>
        <div class="form-group">
          <label class="form-label" for="modal-message">Message (Optional)</label>
          <textarea id="modal-message" name="message" class="form-control" rows="3" maxlength="4000" placeholder="I would like to arrange a viewing..."<?= $invalid('message') ?>><?= e($values['message'] ?? '') ?></textarea>
          <?= $err('message') ?>
        </div>
        <div class="form-group">
          <label class="checkbox-row">
            <input type="checkbox" name="privacy_ack" value="1" required<?= $invalid('privacy_ack') ?>>
            <span>I have read the <a href="<?= e(url('privacy.php')) ?>" target="_blank" rel="noopener">privacy notice</a> and agree that SELHOMES may contact me about this property. *</span>
          </label>
          <?= $err('privacy_ack') ?>
        </div>
        <button type="submit" class="btn btn-accent btn-block">Send Enquiry &rarr;</button>
      </form>
    </div>
  </div>
  <?php endif; ?>
<?php render('footer');
