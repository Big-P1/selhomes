<?php
/*
 * SELHOMES — seller questionnaire (server-rendered from sell.html).
 * A real multipart POST form: works without JavaScript. Pills are native
 * radio buttons styled like the original pills. Photos are validated,
 * re-encoded and stored privately; the request is saved in one transaction.
 * AI contribution declaration (supplied estimate; not independently verified): AI 15%, Human 85%.
 * AI-assisted sections, reasons and implications: Assisted with form processing, validation and secure image uploads to improve reliability.
 * Human contribution (as reported): Original seller questionnaire, required property information and submission journey based on business needs.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD', 'POST');

$errors = [];
$values = [];
if (is_post()) {
    if (post_body_too_large()) {
        $errors['photos'] = 'Your upload was larger than 30 MB in total. Please choose fewer or smaller photos.';
        http_response_code(413);
    } else {
        csrf_verify();
        $outcome = submit_seller_request($_POST);
        if (isset($outcome['reference'])) {
            $_SESSION['last_submission'] = ['type' => 'seller', 'reference' => $outcome['reference'], 'id' => $outcome['id']];
            redirect('thanks.php');
        }
        $errors = $outcome['errors'];
        $values = $outcome['values'];
        http_response_code(422);
    }
}

$submissionKey = issue_submission_key();
$val = static fn (string $k, string $default = '') => e($values[$k] ?? $default);
$err = static fn (string $field) => isset($errors[$field]) ? '<span class="field-error" id="err-' . e($field) . '">' . e($errors[$field]) . '</span>' : '';
$invalid = static fn (string $field) => isset($errors[$field]) ? ' aria-invalid="true" aria-describedby="err-' . e($field) . '"' : '';
$type = $values['property_type'] ?? 'House';
$condition = $values['condition'] ?? '';

$page = [
    'title' => 'Sell Your Property | SELHOMES — List With Ease & Confidence',
    'description' => 'Sell your home, commercial property or land in Ghana. Submit your property details to the SELHOMES marketing team.',
    'active' => 'sell',
    'nav_cta_href' => 'buy.php',
    'nav_cta_label' => 'View Listings',
    'canonical' => absolute_url('sell.php'),
];
render('header', ['page' => $page]);
?>
  <section class="sell-hero">
    <div class="container-narrow">
      <span class="subheading-label">PROPERTY LISTING QUESTIONNAIRE</span>
      <h1 class="display-1 page-title">Sell Your Property</h1>
      <p class="lead-text sell-hero-text">Tell us about your property and our team will help you sell it with ease and confidence.</p>
    </div>
  </section>

  <section class="section bg-ivory section-top-tight">
    <div class="container">
      <div class="sell-form-container">
        <?php if ($errors): ?>
        <div class="alert alert-error" role="alert" tabindex="-1" id="form-errors">
          <strong>Please check the following:</strong>
          <ul>
            <?php foreach ($errors as $message): ?><li><?= e($message) ?></li><?php endforeach; ?>
          </ul>
          <?php if (uploaded_files('photos') || isset($errors['photos'])): ?><p>For your security, photos are not kept after an error — please select them again.</p><?php endif; ?>
        </div>
        <?php endif; ?>

        <form id="sell-property-form" method="post" action="<?= e(url('sell.php')) ?>" enctype="multipart/form-data" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="submission_key" value="<?= e($submissionKey) ?>">
          <div class="hp-field" aria-hidden="true">
            <label for="website">Leave this empty</label>
            <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
          </div>

          <h2 class="form-section-title">1. Your Contact Details</h2>
          <div class="form-group">
            <label class="form-label" for="sell-name">Full Name *</label>
            <input type="text" id="sell-name" name="full_name" class="form-control" maxlength="120" autocomplete="name" placeholder="e.g. Samuel K. Mensah" required value="<?= $val('full_name') ?>"<?= $invalid('full_name') ?>>
            <?= $err('full_name') ?>
          </div>
          <div class="form-row-2">
            <div class="form-group">
              <label class="form-label" for="sell-phone">Phone / WhatsApp *</label>
              <input type="tel" id="sell-phone" name="phone" class="form-control" maxlength="30" autocomplete="tel" placeholder="+233 24 000 0000" required value="<?= $val('phone') ?>"<?= $invalid('phone') ?>>
              <?= $err('phone') ?>
            </div>
            <div class="form-group">
              <label class="form-label" for="sell-email">Email Address *</label>
              <input type="email" id="sell-email" name="email" class="form-control" maxlength="254" autocomplete="email" placeholder="samuel@example.com" required value="<?= $val('email') ?>"<?= $invalid('email') ?>>
              <?= $err('email') ?>
            </div>
          </div>

          <h2 class="form-section-title">2. Property Overview</h2>
          <div class="form-group">
            <label class="form-label" for="sell-location">Property Location *</label>
            <input type="text" id="sell-location" name="location" class="form-control" maxlength="200" placeholder="e.g. East Legon, Cantonments, Airport Residential, Spintex..." required value="<?= $val('location') ?>"<?= $invalid('location') ?>>
            <?= $err('location') ?>
          </div>

          <fieldset class="form-group">
            <legend class="form-label">Property Type *</legend>
            <div class="form-pills-row">
              <?php foreach (SELLER_PROPERTY_TYPES as $option): ?>
              <label class="form-pill">
                <input type="radio" name="property_type" value="<?= e($option) ?>"<?= $type === $option ? ' checked' : '' ?> required>
                <span class="form-pill-option"><?= e($option) ?></span>
              </label>
              <?php endforeach; ?>
            </div>
            <?= $err('property_type') ?>
          </fieldset>

          <div class="form-row-2">
            <div class="form-group">
              <label class="form-label" for="sell-bedrooms">Bedrooms</label>
              <input type="number" id="sell-bedrooms" name="bedrooms" class="form-control" min="0" max="50" step="1" placeholder="e.g. 4 (leave empty for land)" value="<?= $val('bedrooms') ?>"<?= $invalid('bedrooms') ?>>
              <?= $err('bedrooms') ?>
            </div>
            <div class="form-group">
              <label class="form-label" for="sell-bathrooms">Bathrooms</label>
              <input type="number" id="sell-bathrooms" name="bathrooms" class="form-control" min="0.5" max="50" step="0.5" placeholder="e.g. 4.5 (leave empty for land)" value="<?= $val('bathrooms') ?>"<?= $invalid('bathrooms') ?>>
              <?= $err('bathrooms') ?>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label" for="sell-size">Property Size</label>
            <div class="input-pair">
              <input type="text" inputmode="decimal" id="sell-size" name="size_value" class="form-control" maxlength="15" placeholder="e.g. 3800 or 0.5" value="<?= $val('size_value') ?>"<?= $invalid('size_value') ?>>
              <label for="sell-size-unit" class="visually-hidden">Size unit</label>
              <select id="sell-size-unit" name="size_unit" class="form-control form-select"<?= $invalid('size_unit') ?>>
                <option value="">Unit</option>
                <?php foreach (SIZE_UNITS as $key => $label): ?>
                <option value="<?= e($key) ?>"<?= ($values['size_unit'] ?? '') === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <?= $err('size_value') ?><?= $err('size_unit') ?>
          </div>

          <h2 class="form-section-title">3. Valuation &amp; Timeline</h2>
          <div class="form-row-2">
            <div class="form-group">
              <label class="form-label" for="sell-price">Expected Selling Price *</label>
              <div class="input-pair">
                <input type="text" inputmode="decimal" id="sell-price" name="expected_price" class="form-control" maxlength="20" placeholder="e.g. 450000" required value="<?= $val('expected_price') ?>"<?= $invalid('expected_price') ?>>
                <label for="sell-currency" class="visually-hidden">Currency</label>
                <select id="sell-currency" name="currency" class="form-control form-select" required<?= $invalid('currency') ?>>
                  <?php foreach (CURRENCIES as $cur): ?>
                  <option value="<?= e($cur) ?>"<?= ($values['currency'] ?? 'GHS') === $cur ? ' selected' : '' ?>><?= e($cur) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <?= $err('expected_price') ?><?= $err('currency') ?>
            </div>
            <div class="form-group">
              <label class="form-label" for="sell-timeline">How soon do you want to sell?</label>
              <select id="sell-timeline" name="timeline" class="form-control form-select"<?= $invalid('timeline') ?>>
                <?php foreach (SELLER_TIMELINES as $option): ?>
                <option value="<?= e($option) ?>"<?= ($values['timeline'] ?? '') === $option ? ' selected' : '' ?>><?= e($option) ?></option>
                <?php endforeach; ?>
              </select>
              <?= $err('timeline') ?>
            </div>
          </div>

          <fieldset class="form-group">
            <legend class="form-label">Property Condition</legend>
            <div class="form-pills-row">
              <?php foreach (SELLER_CONDITIONS as $i => $option): ?>
              <label class="form-pill">
                <input type="radio" name="condition" value="<?= e($option) ?>"<?= ($condition === $option || ($condition === '' && $i === 0)) ? ' checked' : '' ?>>
                <span class="form-pill-option"><?= e($option) ?></span>
              </label>
              <?php endforeach; ?>
            </div>
            <?= $err('condition') ?>
          </fieldset>

          <h2 class="form-section-title">4. Photos &amp; Additional Information</h2>
          <div class="form-group">
            <span class="form-label" id="photos-label">Upload Property Photos</span>
            <label id="photo-dropzone" class="file-dropzone" for="photo-file-input">
              <span class="dropzone-icon" aria-hidden="true">&#128247;</span>
              <span class="dropzone-title">Click to browse or drag &amp; drop photos here</span>
              <span class="dropzone-hint">JPG, PNG or WebP · up to 10 photos · 3 MB each</span>
              <input type="hidden" name="MAX_FILE_SIZE" value="<?= IMAGE_MAX_BYTES ?>">
              <input type="file" id="photo-file-input" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" aria-labelledby="photos-label" aria-describedby="photo-preview-summary"<?= $invalid('photos') ?>>
            </label>
            <div id="photo-preview-grid" class="uploaded-preview-grid" aria-live="polite"></div>
            <p id="photo-preview-summary" class="preview-summary">No photos selected. Photos are optional and are only seen by SELHOMES staff.</p>
            <?= $err('photos') ?>
          </div>

          <div class="form-group">
            <label class="form-label" for="sell-additional">Additional Information</label>
            <textarea id="sell-additional" name="additional_info" class="form-control" rows="4" maxlength="4000" placeholder="Tell us about special features, land title status, compound amenities, or preferred inspection times..."<?= $invalid('additional_info') ?>><?= $val('additional_info') ?></textarea>
            <span class="form-hint">Please do not upload or type ID numbers or title-deed copies here.</span>
            <?= $err('additional_info') ?>
          </div>

          <div class="form-group">
            <label class="checkbox-row">
              <input type="checkbox" name="privacy_ack" value="1" required<?= $invalid('privacy_ack') ?>>
              <span>I have read the <a href="<?= e(url('privacy.php')) ?>" target="_blank" rel="noopener">privacy notice</a> and agree that SELHOMES may store these details and contact me about listing my property. *</span>
            </label>
            <?= $err('privacy_ack') ?>
          </div>

          <div class="form-submit">
            <button type="submit" class="btn btn-primary">Submit Property &rarr;</button>
            <p class="form-footnote">Submitting does not publish anything. The SELHOMES team reviews every request before a listing is prepared.</p>
          </div>
        </form>
      </div>
    </div>
  </section>
<?php render('footer', ['footerCtaHref' => 'buy.php', 'footerCtaLabel' => 'Explore Listings']);
