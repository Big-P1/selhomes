<?php
/*
 * SELHOMES — layout for staff login, activation and reset pages.
 * Expects $title. Private: noindex, no-store.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with authentication page structure and privacy headers.
 * Human contribution (as reported): Defined branding and authentication presentation requirements.
 */
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($title) ?> | SELHOMES Staff</title>
  <link rel="icon" type="image/png" href="<?= e(asset('assets/favicon.png')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body class="auth-body">
  <?php render('ai-banner'); ?>
  <main id="main" class="auth-main">
    <div class="auth-card">
      <a href="<?= e(url('index.php')) ?>" class="auth-logo"><img src="<?= e(asset('assets/selhomes-round.webp')) ?>" alt="SELHOMES" width="453" height="283"></a>
      <?php foreach (take_flashes() as $f): ?>
      <div class="alert alert-<?= e($f['type'] === 'error' ? 'error' : ($f['type'] === 'success' ? 'success' : 'info')) ?>" role="status"><?= e($f['message']) ?></div>
      <?php endforeach; ?>
