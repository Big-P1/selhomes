<?php
/*
 * SELHOMES — saved properties. Stored in the server session (only listing
 * IDs, nothing sensitive). Toggled by a CSRF-protected POST so it works
 * without JavaScript.
 * AI contribution declaration (supplied estimate; not independently verified): AI 15%, Human 85%.
 * AI-assisted sections, reasons and implications: Assisted with session management and security protection for saved properties.
 * Human contribution (as reported): Original saved-properties concept, functionality requirements and customer interaction design.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD', 'POST');

if (is_post()) {
    csrf_verify();
    reject_unexpected_fields($_POST, ['_csrf', 'property_id', 'return']);
    $id = isset($_POST['property_id']) && is_string($_POST['property_id']) && ctype_digit($_POST['property_id']) ? (int) $_POST['property_id'] : 0;
    if ($id === 0 || published_property($id) === null) {
        abort(404);
    }
    $saved = array_map('intval', $_SESSION['saved_properties'] ?? []);
    if (in_array($id, $saved, true)) {
        $saved = array_values(array_diff($saved, [$id]));
        flash('info', 'Property removed from your saved list.');
    } else {
        $saved[] = $id;
        $saved = array_slice($saved, -50);
        flash('success', 'Property saved. View your list any time under “Saved Properties”.');
    }
    $_SESSION['saved_properties'] = $saved;

    // Return only to known local pages.
    $return = is_string($_POST['return'] ?? null) ? $_POST['return'] : '';
    if (preg_match('#^(index\.php|saved\.php|property\.php\?id=\d+|buy\.php(\?[A-Za-z0-9=&%._~+\-]*)?)$#', $return)) {
        header('Location: ' . url('') . $return, true, 303);
        exit;
    }
    redirect('saved.php');
}

$ids = array_map('intval', $_SESSION['saved_properties'] ?? []);
$items = [];
if ($ids) {
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $items = db_all(
        "SELECT " . CARD_SELECT . " FROM properties p JOIN property_categories c ON c.id = p.category_id JOIN communities m ON m.id = p.community_id
          WHERE p.publication_status = 'published' AND p.id IN ($placeholders) ORDER BY p.published_at DESC",
        $ids
    );
}

render('header', ['page' => ['title' => 'Saved Properties | SELHOMES', 'noindex' => true, 'active' => 'buy']]);
?>
  <section class="catalog-header">
    <div class="container">
      <span class="subheading-label">YOUR SHORTLIST</span>
      <h1 class="display-1 page-title">Saved Properties</h1>
      <p class="lead-text lead-max">Properties you save are kept for this browser session only. Nothing is shared with SELHOMES until you send an enquiry.</p>
    </div>
  </section>
  <section class="section bg-ivory">
    <div class="container">
      <div class="properties-grid">
        <?php if (!$items): ?>
        <div class="empty-state">
          <h2>No Saved Properties Yet</h2>
          <p>Tap the heart on any listing to keep it here while you browse.</p>
          <a href="<?= e(url('buy.php')) ?>" class="btn btn-primary">Browse Properties</a>
        </div>
        <?php else: foreach ($items as $p) { render('property-card', ['p' => $p, 'returnTo' => 'saved.php']); } endif; ?>
      </div>
    </div>
  </section>
<?php render('footer');
