<?php
/*
 * SELHOMES — private staff portal layout. The sidebar only lists sections
 * the user's role allows, but every page also checks permission itself.
 * Variables: $title, $active, $user.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with role-based navigation and reusable dashboard structure.
 * Human contribution (as reported): Established administrative sections, navigation requirements and branding preferences.
 */
$menu = [
    'overview'  => ['admin/index.php', 'Overview', 'overview'],
    'properties' => ['admin/properties.php', 'Properties', 'properties'],
    'add'       => ['admin/property-edit.php', 'Add Property', 'properties'],
    'seller'    => ['admin/seller-requests.php', 'Seller Requests', 'inquiries'],
    'buyer'     => ['admin/buyer-inquiries.php', 'Buyer Inquiries', 'inquiries'],
    'payments'  => ['admin/payments.php', 'Listing Fees', 'payments'],
    'media'     => ['admin/media.php', 'Media', 'media'],
    'settings'  => ['admin/settings.php', 'Settings', 'settings'],
    'staff'     => ['admin/staff.php', 'Staff', 'staff'],
    'activity'  => ['admin/activity.php', 'Activity', 'activity'],
];
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($title) ?> | SELHOMES Staff Portal</title>
  <link rel="icon" type="image/png" href="<?= e(asset('assets/favicon.png')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
  <script src="<?= e(asset('js/admin.js')) ?>" defer></script>
</head>
<body class="admin-body">
  <a class="skip-link" href="#main">Skip to main content</a>
  <?php render('ai-banner'); ?>
  <div class="admin-shell">
    <aside class="admin-sidebar" aria-label="Staff portal navigation">
      <a href="<?= e(url('admin/index.php')) ?>" class="admin-logo"><span class="logo-badge"><img src="<?= e(asset('assets/selhomes-round.webp')) ?>" alt="SELHOMES" width="453" height="283"></span><span class="admin-logo-text">Staff Portal</span></a>
      <nav>
        <ul class="admin-menu">
          <?php foreach ($menu as $key => [$href, $label, $perm]): if (!can($perm, $user)) { continue; } ?>
          <li><a href="<?= e(url($href)) ?>" class="<?= $active === $key ? 'active' : '' ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </nav>
      <a href="<?= e(url('index.php')) ?>" class="admin-view-site" target="_blank" rel="noopener">View public site &rarr;</a>
    </aside>
    <div class="admin-content">
      <header class="admin-topbar">
        <div><span class="admin-user"><?= e($user['display_name']) ?></span> <span class="admin-role"><?= e(STAFF_ROLES[$user['role']]) ?></span></div>
        <form method="post" action="<?= e(url('logout.php')) ?>">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-outline-navy btn-sm">Log out</button>
        </form>
      </header>
      <main id="main" class="admin-main">
        <h1 class="admin-title"><?= e($title) ?></h1>
        <?php foreach (take_flashes() as $f): ?>
        <div class="alert alert-<?= e($f['type'] === 'error' ? 'error' : ($f['type'] === 'success' ? 'success' : 'info')) ?>" role="status"><?= e($f['message']) ?></div>
        <?php endforeach; ?>
