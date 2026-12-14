<?php
/*
 * SELHOMES — create and edit a listing, manage its photos and its state
 * (publish, feature, availability, verification). Every change is a POST
 * with CSRF, carries the version number it was based on (optimistic
 * locking), and is written to the activity log.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with editing functionality, validation, image management and concurrent-update protection.
 * Human contribution (as reported): Established property fields, verification requirements and publication decisions.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD', 'POST');
$user = require_permission('properties');

$id = isset($_GET['id']) && is_string($_GET['id']) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;
$property = $id > 0 ? admin_property($id) : null;
if ($id > 0 && $property === null) {
    abort(404);
}

$errors = [];
$form = $property ? array_merge($property, ['features_text' => implode("\n", $property['features'])]) : [
    'title' => '', 'property_type' => '', 'category_id' => '', 'community_id' => '', 'location_detail' => '',
    'description' => '', 'price' => '', 'currency' => 'GHS', 'bedrooms' => '', 'bathrooms' => '',
    'size_value' => '', 'size_unit' => '', 'availability' => 'available', 'features_text' => '', 'version' => 0,
];

if (is_post()) {
    if (post_body_too_large()) {
        flash('error', 'The upload was too large (30 MB maximum in total).');
        redirect('admin/property-edit.php', ['id' => $id ?: null]);
    }
    csrf_verify();
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $version = isset($_POST['version']) && is_string($_POST['version']) && ctype_digit($_POST['version']) ? (int) $_POST['version'] : -1;
    $imageId = isset($_POST['image_id']) && is_string($_POST['image_id']) && ctype_digit($_POST['image_id']) ? (int) $_POST['image_id'] : 0;

    if ($action === 'save') {
        $post = $_POST;
        unset($post['action']);
        reject_unexpected_fields($post, PROPERTY_FORM_FIELDS);
        [$data, $errors] = validate_property_form($post);
        if (!$errors) {
            if ($property === null) {
                $newId = create_property($data, $user['id']);
                audit('property_created', 'properties', $newId);
                flash('success', 'Draft listing created. Add photos, then publish when it is complete.');
                redirect('admin/property-edit.php', ['id' => $newId]);
            }
            if (update_property($id, $version, $data, $user['id'])) {
                audit('property_updated', 'properties', $id);
                flash('success', 'Listing saved.');
                redirect('admin/property-edit.php', ['id' => $id]);
            }
            http_response_code(409);
            $errors['form'] = 'Someone else saved this listing while you were editing. Your changes were NOT saved. Reload the page to see the latest version, then make your changes again.';
        } else {
            http_response_code(422);
        }
        $form = array_merge($form, $data, ['features_text' => $data['features_text']]);
    } elseif ($property === null) {
        abort(400, 'Save the listing before managing photos or status.');
    } elseif ($action === 'state') {
        $change = is_string($_POST['change'] ?? null) ? $_POST['change'] : '';
        $needsPublish = in_array($change, ['publish', 'unpublish', 'archive', 'feature', 'unfeature', 'verify', 'unverify'], true);
        if ($needsPublish && !can('publish', $user)) {
            abort(403);
        }
        $result = change_property_state($id, $version, $change, $user['id']);
        if ($result === 'ok') {
            audit('property_' . $change, 'properties', $id);
            flash('success', 'Listing updated: ' . $change . '.');
        } elseif ($result === 'conflict') {
            flash('error', 'This listing changed since you opened it. Please review the latest version and try again.');
        } else {
            audit('property_' . $change, 'properties', $id, 'failure');
            flash('error', 'Cannot ' . $change . ' yet: ' . implode(' ', $result));
        }
        redirect('admin/property-edit.php', ['id' => $id]);
    } elseif ($action === 'upload') {
        throttle_or_fail('upload_staff', (string) $user['id']);
        $problems = add_listing_images($id, uploaded_files('photos'), $user['id']);
        if ($problems) {
            flash('error', 'No photos were added. ' . implode(' ', $problems));
        } else {
            audit('property_photos_added', 'properties', $id);
            flash('success', 'Photos added. The first photo is the cover image.');
        }
        redirect('admin/property-edit.php', ['id' => $id]);
    } elseif ($action === 'image_move') {
        $direction = is_string($_POST['direction'] ?? null) ? $_POST['direction'] : '';
        move_listing_image($id, $imageId, $direction, $user['id']);
        audit('property_photo_moved', 'properties', $id);
        redirect('admin/property-edit.php', ['id' => $id]);
    } elseif ($action === 'image_delete') {
        $problem = delete_listing_image($id, $imageId, $user['id']);
        audit('property_photo_deleted', 'properties', $id, $problem ? 'failure' : 'success');
        flash($problem ? 'error' : 'success', $problem ?? 'Photo deleted.');
        redirect('admin/property-edit.php', ['id' => $id]);
    } elseif ($action === 'image_alt') {
        $altErrors = [];
        $alt = input_text($_POST, 'alt_text', 'Description', 200, false, $altErrors);
        if (!$altErrors) {
            db_run('UPDATE property_images SET alt_text = ? WHERE id = ? AND property_id = ?', [$alt, $imageId, $id]);
            flash('success', 'Photo description saved.');
        } else {
            flash('error', reset($altErrors));
        }
        redirect('admin/property-edit.php', ['id' => $id]);
    } else {
        abort(400, 'Unknown action.');
    }
}

$err = static fn (string $f) => isset($errors[$f]) ? '<span class="field-error" id="err-' . e($f) . '">' . e($errors[$f]) . '</span>' : '';
$inv = static fn (string $f) => isset($errors[$f]) ? ' aria-invalid="true" aria-describedby="err-' . e($f) . '"' : '';
$v = static fn (string $f) => e($form[$f] ?? '');
$title = $property ? 'Edit: ' . $property['title'] : 'Add Property';
render('admin-header', ['title' => $title, 'active' => $property ? 'properties' : 'add', 'user' => $user]);

/** Small helper: one state-change button form. */
$stateButton = static function (string $change, string $label, string $class = 'btn-outline-navy', bool $confirm = false) use ($property): string {
    return '<form method="post" class="inline-form"' . ($confirm ? ' data-confirm="Are you sure you want to ' . e(strtolower($label)) . ' this listing?"' : '') . '>'
        . csrf_field()
        . '<input type="hidden" name="action" value="state"><input type="hidden" name="change" value="' . e($change) . '">'
        . '<input type="hidden" name="version" value="' . (int) $property['version'] . '">'
        . '<button type="submit" class="btn ' . $class . ' btn-sm">' . e($label) . '</button></form>';
};
?>
<?php if ($property): ?>
<section class="admin-panel">
  <h2>Status</h2>
  <p>
    <span class="status-badge status-<?= e($property['publication_status']) ?>"><?= e(PUBLICATION[$property['publication_status']]) ?></span>
    <span class="status-badge"><?= e(AVAILABILITY[$property['availability']]) ?></span>
    <?php if ($property['featured']): ?><span class="status-badge status-featured">Featured</span><?php endif; ?>
    <?php if ($property['verified_at']): ?><span class="status-badge status-published">Verified <?= e(substr($property['verified_at'], 0, 10)) ?></span><?php endif; ?>
    <span class="muted">Version <?= (int) $property['version'] ?></span>
  </p>
  <div class="button-row">
    <a class="btn btn-outline-navy btn-sm" href="<?= e(url('property.php', ['id' => $property['id'], 'preview' => 1])) ?>" target="_blank" rel="noopener">Private preview</a>
    <?php if (can('publish', $user)): ?>
      <?php if ($property['publication_status'] !== 'published'): ?><?= $stateButton('publish', 'Publish', 'btn-accent') ?><?php else: ?><?= $stateButton('unpublish', 'Unpublish') ?><?php endif; ?>
      <?php if ($property['publication_status'] !== 'archived'): ?><?= $stateButton('archive', 'Archive', 'btn-outline-navy', true) ?><?php endif; ?>
      <?php if ($property['publication_status'] === 'published'): ?><?= $property['featured'] ? $stateButton('unfeature', 'Remove from featured') : $stateButton('feature', 'Feature on homepage') ?><?php endif; ?>
      <?= $property['verified_at'] ? $stateButton('unverify', 'Remove verified label', 'btn-outline-navy', true) : $stateButton('verify', 'Mark documents verified', 'btn-outline-navy', true) ?>
    <?php endif; ?>
    <?php foreach (AVAILABILITY as $key => $label): if ($key !== $property['availability']): ?><?= $stateButton($key, 'Mark ' . strtolower($label)) ?><?php endif; endforeach; ?>
  </div>
  <p class="muted">Only mark documents verified after a staff member has actually reviewed the title documents; this shows a “Verified Listing” label publicly.</p>
</section>
<?php endif; ?>

<section class="admin-panel">
  <h2><?= $property ? 'Listing details' : 'New draft listing' ?></h2>
  <?php if ($errors): ?><div class="alert alert-error" role="alert"><?= e($errors['form'] ?? 'Please correct the highlighted fields.') ?></div><?php endif; ?>
  <form method="post" action="<?= e(url('admin/property-edit.php', ['id' => $id ?: null])) ?>" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="version" value="<?= (int) ($property['version'] ?? 0) ?>">
    <div class="form-group"><label class="form-label" for="title">Title *</label><input class="form-control" id="title" name="title" maxlength="160" required value="<?= $v('title') ?>"<?= $inv('title') ?>><?= $err('title') ?></div>
    <div class="form-row-3">
      <div class="form-group"><label class="form-label" for="category_id">Category *</label>
        <select class="form-control form-select" id="category_id" name="category_id"<?= $inv('category_id') ?>>
          <option value="">Choose…</option>
          <?php foreach (categories() as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (string) $form['category_id'] === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
        </select><?= $err('category_id') ?></div>
      <div class="form-group"><label class="form-label" for="community_id">Community *</label>
        <select class="form-control form-select" id="community_id" name="community_id"<?= $inv('community_id') ?>>
          <option value="">Choose…</option>
          <?php foreach (communities() as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (string) $form['community_id'] === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
        </select><?= $err('community_id') ?></div>
      <div class="form-group"><label class="form-label" for="property_type">Property type *</label><input class="form-control" id="property_type" name="property_type" maxlength="80" placeholder="e.g. Townhouse, Office Complex, Residential Plot" value="<?= $v('property_type') ?>"<?= $inv('property_type') ?>><?= $err('property_type') ?></div>
    </div>
    <div class="form-group"><label class="form-label" for="location_detail">Location shown publicly *</label><input class="form-control" id="location_detail" name="location_detail" maxlength="200" placeholder="e.g. East Legon, Accra" value="<?= $v('location_detail') ?>"<?= $inv('location_detail') ?>><?= $err('location_detail') ?></div>
    <div class="form-row-3">
      <div class="form-group"><label class="form-label" for="price">Price *</label><input class="form-control" id="price" name="price" inputmode="decimal" maxlength="20" value="<?= $v('price') ?>"<?= $inv('price') ?>><?= $err('price') ?></div>
      <div class="form-group"><label class="form-label" for="currency">Currency *</label>
        <select class="form-control form-select" id="currency" name="currency"><?php foreach (CURRENCIES as $cur): ?><option value="<?= e($cur) ?>"<?= $form['currency'] === $cur ? ' selected' : '' ?>><?= e($cur) ?></option><?php endforeach; ?></select><?= $err('currency') ?></div>
      <div class="form-group"><label class="form-label" for="availability">Availability *</label>
        <select class="form-control form-select" id="availability" name="availability"><?php foreach (AVAILABILITY as $key => $label): ?><option value="<?= e($key) ?>"<?= $form['availability'] === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select><?= $err('availability') ?></div>
    </div>
    <div class="form-row-3">
      <div class="form-group"><label class="form-label" for="bedrooms">Bedrooms</label><input class="form-control" id="bedrooms" name="bedrooms" type="number" min="0" max="50" value="<?= $v('bedrooms') ?>"<?= $inv('bedrooms') ?>><?= $err('bedrooms') ?></div>
      <div class="form-group"><label class="form-label" for="bathrooms">Bathrooms</label><input class="form-control" id="bathrooms" name="bathrooms" type="number" min="0.5" max="50" step="0.5" value="<?= $v('bathrooms') ?>"<?= $inv('bathrooms') ?>><?= $err('bathrooms') ?></div>
      <div class="form-group"><label class="form-label" for="size_value">Size</label>
        <div class="input-pair"><input class="form-control" id="size_value" name="size_value" inputmode="decimal" value="<?= $v('size_value') ?>"<?= $inv('size_value') ?>>
        <label for="size_unit" class="visually-hidden">Size unit</label>
        <select class="form-control form-select" id="size_unit" name="size_unit"><option value="">Unit</option><?php foreach (SIZE_UNITS as $key => $label): ?><option value="<?= e($key) ?>"<?= ($form['size_unit'] ?? '') === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
        <?= $err('size_value') ?><?= $err('size_unit') ?></div>
    </div>
    <p class="muted">Leave bedrooms and bathrooms empty for land.</p>
    <div class="form-group"><label class="form-label" for="description">Description *</label><textarea class="form-control" id="description" name="description" rows="7" maxlength="4000"<?= $inv('description') ?>><?= $v('description') ?></textarea><?= $err('description') ?></div>
    <div class="form-group"><label class="form-label" for="features">Features (one per line)</label><textarea class="form-control" id="features" name="features" rows="6"<?= $inv('features') ?>><?= $v('features_text') ?></textarea><?= $err('features') ?></div>
    <button class="btn btn-primary" type="submit"><?= $property ? 'Save changes' : 'Create draft' ?></button>
  </form>
</section>

<?php if ($property): ?>
<section class="admin-panel">
  <h2>Photos (<?= count($property['images']) ?>/<?= IMAGE_MAX_FILES ?>)</h2>
  <p class="muted">The first photo is the cover. Upload only photos SELHOMES has permission to use.</p>
  <?php if ($property['images']): ?>
  <ol class="photo-admin-list">
    <?php foreach ($property['images'] as $i => $img): ?>
    <li class="photo-admin-item">
      <img src="<?= e(listing_image_url($img['storage_key'], 'thumb')) ?>" alt="<?= e($img['alt_text']) ?>" width="160" height="105">
      <div class="photo-admin-actions">
        <?php if ($i === 0): ?><span class="status-badge status-featured">Cover</span><?php endif; ?>
        <form method="post" class="inline-form photo-alt-form"><?= csrf_field() ?><input type="hidden" name="action" value="image_alt"><input type="hidden" name="image_id" value="<?= (int) $img['id'] ?>">
          <label class="visually-hidden" for="alt-<?= (int) $img['id'] ?>">Photo description</label>
          <input class="form-control" id="alt-<?= (int) $img['id'] ?>" name="alt_text" maxlength="200" value="<?= e($img['alt_text']) ?>" placeholder="Describe the photo">
          <button class="btn btn-outline-navy btn-sm" type="submit">Save</button></form>
        <div class="button-row">
          <?php foreach (['first' => 'Make cover', 'up' => '↑ Up', 'down' => '↓ Down'] as $dir => $label): if (($dir !== 'down' && $i === 0) || ($dir === 'down' && $i === count($property['images']) - 1)) { continue; } ?>
          <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="image_move"><input type="hidden" name="image_id" value="<?= (int) $img['id'] ?>"><input type="hidden" name="direction" value="<?= e($dir) ?>"><button class="btn btn-outline-navy btn-sm" type="submit"><?= e($label) ?></button></form>
          <?php endforeach; ?>
          <form method="post" class="inline-form" data-confirm="Delete this photo permanently?"><?= csrf_field() ?><input type="hidden" name="action" value="image_delete"><input type="hidden" name="image_id" value="<?= (int) $img['id'] ?>"><button class="btn btn-danger btn-sm" type="submit">Delete</button></form>
        </div>
      </div>
    </li>
    <?php endforeach; ?>
  </ol>
  <?php endif; ?>
  <?php if (count($property['images']) < IMAGE_MAX_FILES): ?>
  <form method="post" enctype="multipart/form-data" class="upload-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="upload">
    <label class="form-label" for="photos">Add photos (JPG, PNG or WebP, 3 MB each)</label>
    <input type="file" id="photos" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" required>
    <button class="btn btn-primary btn-sm" type="submit">Upload</button>
  </form>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php render('admin-footer');
