<?php
/*
 * SELHOMES — Mortgage (Coming Soon). A real page so the nav link is never
 * broken and the explanation is readable without JavaScript. No calculator.
 * AI contribution declaration (supplied estimate; not independently verified): AI 5%, Human 95%.
 * AI-assisted sections, reasons and implications: Assisted with implementing the PHP placeholder structure.
 * Human contribution (as reported): Original mortgage service concept and decision to introduce the functionality later.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');

render('header', ['page' => ['title' => 'Mortgage — Coming Soon | SELHOMES', 'active' => 'mortgage', 'canonical' => absolute_url('mortgage.php')]]);
?>
  <section class="page-header-light">
    <div class="container">
      <div class="result-card">
        <span class="coming-soon-badge">Coming Soon</span>
        <h1>Mortgage Tools</h1>
        <p>Mortgage information and banking-partner resources are not available yet. SELHOMES does not provide mortgages, loans or financial advice, and this website does not calculate repayments.</p>
        <p>If you need financing, please speak to a licensed bank or mortgage provider. Our team can still help you find a property and arrange viewings.</p>
        <div class="btn-row-center">
          <a href="<?= e(url('buy.php')) ?>" class="btn btn-primary">Browse Properties</a>
          <a href="<?= e(url('contact.php')) ?>" class="btn btn-outline-navy">Contact Us</a>
        </div>
      </div>
    </div>
  </section>
<?php render('footer');
