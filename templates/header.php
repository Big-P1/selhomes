<?php
/*
 * SELHOMES — public page header: <head>, AI banner, navigation and mobile drawer.
 * Expects $page = ['title', 'description', 'active', 'hero' => bool, 'canonical', 'noindex' => bool].
 * AI contribution declaration (supplied estimate; not independently verified): AI 5%, Human 95%.
 * AI-assisted sections, reasons and implications: Assisted with PHP template conversion and dynamic navigation.
 * Human contribution (as reported): Original navigation structure, branding, header design and visual presentation.
 */

$active = $page['active'] ?? '';
$hero = !empty($page['hero']);
$navCtaHref = $page['nav_cta_href'] ?? 'sell.php';
$navCtaLabel = $page['nav_cta_label'] ?? 'List With Us';
$navCtaClass = $hero ? 'btn-outline-white' : ($active === 'sell' ? 'btn-outline-navy' : 'btn-primary');
$links = ['home' => ['index.php', 'Home'], 'buy' => ['buy.php', 'Buy'], 'sell' => ['sell.php', 'Sell']];
?><!DOCTYPE html>
<html lang="en" class="no-js">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($page['title'] ?? 'SELHOMES | Buy & Sell Property in Ghana') ?></title>
  <meta name="description" content="<?= e($page['description'] ?? 'SELHOMES helps you buy and sell homes, land and commercial property in Ghana with ease, confidence and trust.') ?>">
  <?php if (!empty($page['canonical'])): ?>
  <link rel="canonical" href="<?= e($page['canonical']) ?>">
  <?php endif; ?>
  <?php if (!empty($page['noindex'])): ?>
  <meta name="robots" content="noindex, nofollow">
  <?php endif; ?>
  <link rel="icon" type="image/png" href="<?= e(asset('assets/favicon.png')) ?>">
  <link rel="apple-touch-icon" href="<?= e(asset('assets/apple-touch-icon.png')) ?>">
  <link rel="preload" href="<?= e(url('assets/fonts/plus-jakarta-sans-latin-400-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
  <script src="<?= e(asset('js/main.js')) ?>" defer></script>
</head>
<body class="bg-ivory">
  <a class="skip-link" href="#main">Skip to main content</a>

  <header class="navbar <?= $hero ? 'navbar-transparent' : 'navbar-scrolled' ?>"<?= $hero ? ' data-hero="true"' : '' ?>>
    <?php render('ai-banner'); ?>
    <div class="container navbar-container">
      <a href="<?= e(url('index.php')) ?>" class="navbar-logo" aria-label="SELHOMES homepage">
        <span class="logo-badge"><img src="<?= e(asset('assets/selhomes-round.webp')) ?>" alt="SELHOMES" width="453" height="283"></span>
      </a>

      <nav aria-label="Main navigation">
        <ul class="nav-links">
          <?php foreach ($links as $key => [$href, $label]): ?>
          <li><a href="<?= e(url($href)) ?>" class="nav-link<?= $active === $key ? ' active' : '' ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a></li>
          <?php endforeach; ?>
          <li>
            <a href="<?= e(url('mortgage.php')) ?>" class="nav-link nav-link-mortgage disabled<?= $active === 'mortgage' ? ' active' : '' ?>">
              Mortgage <span class="coming-soon-badge">Coming Soon</span>
            </a>
          </li>
          <li><a href="<?= e(url('contact.php')) ?>" class="nav-link<?= $active === 'contact' ? ' active' : '' ?>">Contact</a></li>
        </ul>
      </nav>

      <div class="nav-actions">
        <a href="<?= e(url($navCtaHref)) ?>" class="btn <?= $navCtaClass ?> navbar-cta"><?= e($navCtaLabel) ?></a>
        <a href="#mobile-menu" class="mobile-toggle" aria-label="Open navigation menu" aria-controls="mobile-menu" aria-expanded="false">
          <span class="hamburger-line"></span>
          <span class="hamburger-line"></span>
        </a>
      </div>
    </div>
  </header>

  <!-- Full-screen mobile drawer: opens via #mobile-menu (:target) without JS; JS adds focus handling. -->
  <div class="mobile-menu" id="mobile-menu" aria-label="Mobile navigation">
    <div>
      <div class="mobile-menu-head">
        <a href="<?= e(url('index.php')) ?>"><span class="logo-badge"><img src="<?= e(asset('assets/selhomes-round.webp')) ?>" alt="SELHOMES" width="453" height="283"></span></a>
        <a href="#" class="mobile-menu-close" aria-label="Close menu">&times;</a>
      </div>
      <ul class="mobile-nav-links">
        <?php foreach ($links as $key => [$href, $label]): ?>
        <li class="mobile-nav-item"><a href="<?= e(url($href)) ?>" class="mobile-nav-link<?= $active === $key ? ' active' : '' ?>"><?= e($label) ?></a></li>
        <?php endforeach; ?>
        <li class="mobile-nav-item">
          <a href="<?= e(url('mortgage.php')) ?>" class="mobile-nav-link nav-link-mortgage disabled">
            Mortgage <span class="coming-soon-badge coming-soon-badge-lg">Coming Soon</span>
          </a>
        </li>
        <li class="mobile-nav-item"><a href="<?= e(url('contact.php')) ?>" class="mobile-nav-link<?= $active === 'contact' ? ' active' : '' ?>">Contact</a></li>
        <li class="mobile-nav-item"><a href="<?= e(url('saved.php')) ?>" class="mobile-nav-link">Saved Properties</a></li>
      </ul>
    </div>
    <div>
      <?php if ($active === 'sell'): ?>
      <a href="<?= e(url('buy.php')) ?>" class="btn btn-accent btn-block">Explore Properties &rarr;</a>
      <?php else: ?>
      <a href="<?= e(url('sell.php')) ?>" class="btn btn-accent btn-block">Sell Your Property &rarr;</a>
      <?php endif; ?>
    </div>
  </div>

  <main id="main">
  <?php $flashes = take_flashes(); if ($flashes): ?>
    <div class="flash-area container" role="status">
      <?php foreach ($flashes as $f): ?>
      <div class="alert alert-<?= e($f['type'] === 'error' ? 'error' : ($f['type'] === 'success' ? 'success' : 'info')) ?>"><?= e($f['message']) ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
