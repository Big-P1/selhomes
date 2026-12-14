<?php
/*
 * SELHOMES — public footer. Contact details appear only when the owner
 * has approved them in Settings; nothing is invented.
 * AI contribution declaration (supplied estimate; not independently verified): AI 5%, Human 95%.
 * AI-assisted sections, reasons and implications: Assisted with reusable PHP structure and dynamic contact information.
 * Human contribution (as reported): Original footer layout, branding and business information requirements.
 */
$footerCtaHref = $footerCtaHref ?? 'sell.php';
$footerCtaLabel = $footerCtaLabel ?? 'Sell With Us';
$phone = setting('public_phone');
$email = setting('public_email');
$address = setting('office_address');
?>
  </main>

  <footer class="footer">
    <div class="container">
      <div class="footer-grid">
        <div class="footer-brand">
          <span class="logo-badge"><img src="<?= e(asset('assets/selhomes-round.webp')) ?>" alt="SELHOMES" width="453" height="283" loading="lazy"></span>
          <p class="footer-tagline">Helping you buy and sell homes with ease, confidence and trust.</p>
        </div>

        <div>
          <h2 class="footer-heading">Navigation</h2>
          <ul class="footer-links">
            <li><a href="<?= e(url('index.php')) ?>">Home</a></li>
            <li><a href="<?= e(url('buy.php')) ?>">Buy Properties</a></li>
            <li><a href="<?= e(url('sell.php')) ?>">Sell Your Property</a></li>
            <li><a href="<?= e(url('saved.php')) ?>">Saved Properties</a></li>
            <li>
              <a href="<?= e(url('mortgage.php')) ?>" class="nav-link-mortgage">
                Mortgage <span class="coming-soon-badge coming-soon-badge-sm">Coming Soon</span>
              </a>
            </li>
          </ul>
        </div>

        <div>
          <h2 class="footer-heading">Categories</h2>
          <ul class="footer-links">
            <li><a href="<?= e(url('buy.php', ['category' => 'Residential'])) ?>">Residential Homes</a></li>
            <li><a href="<?= e(url('buy.php', ['category' => 'Commercial'])) ?>">Commercial Real Estate</a></li>
            <li><a href="<?= e(url('buy.php', ['category' => 'Land'])) ?>">Land Parcels</a></li>
          </ul>
        </div>

        <div>
          <h2 class="footer-heading">Connect</h2>
          <ul class="footer-links">
            <li><span><?= e($address !== '' ? $address : 'Accra, Ghana') ?></span></li>
            <?php if ($phone !== ''): ?><li><a href="tel:<?= e($phone) ?>"><?= e($phone) ?></a></li><?php endif; ?>
            <?php if ($email !== ''): ?><li><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></li><?php endif; ?>
            <li><a href="<?= e(url('contact.php')) ?>">Contact Us</a></li>
          </ul>
          <div class="footer-cta">
            <a href="<?= e(url($footerCtaHref)) ?>" class="btn btn-accent btn-sm"><?= e($footerCtaLabel) ?> &rarr;</a>
          </div>
        </div>
      </div>

      <div class="footer-bottom">
        <div>&copy; <?= gmdate('Y') ?> SELHOMES. All rights reserved.</div>
        <div class="footer-small-links">
          <a href="<?= e(url('privacy.php')) ?>">Privacy Policy</a>
          <a href="<?= e(url('terms.php')) ?>">Terms of Service</a>
          <a href="<?= e(url('ai-declaration.php')) ?>">AI Declaration</a>
        </div>
      </div>
    </div>
  </footer>
</body>
</html>
