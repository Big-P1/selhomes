<?php
/*
 * SELHOMES — terms of use. DRAFT for owner and legal review.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with drafting and structuring website terms. Legal review remains necessary.
 * Human contribution (as reported): Established business policies, service limitations and customer responsibilities.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');

render('header', ['page' => ['title' => 'Terms of Service | SELHOMES', 'canonical' => absolute_url('terms.php')]]);
?>
  <section class="catalog-header">
    <div class="container">
      <span class="subheading-label">USING THIS WEBSITE</span>
      <h1 class="display-1 page-title">Terms of Service</h1>
    </div>
  </section>
  <section class="section bg-ivory">
    <div class="container prose">
      <p class="draft-notice"><strong>Draft for owner and legal review.</strong> These terms must be approved by SELHOMES before the site launches.</p>
      <h2>What SELHOMES does</h2>
      <p>SELHOMES markets properties for sale and puts buyers and sellers in touch. We arrange viewings and share information provided by sellers.</p>
      <h2>What this website does not do</h2>
      <ul>
        <li>It does not sell property online, take deposits or accept payment for any property.</li>
        <li>It does not transfer land title or ownership. Purchases are completed offline with the appropriate lawyers, surveyors and the Lands Commission.</li>
        <li>It does not provide mortgages, loans or financial advice.</li>
      </ul>
      <h2>Listing service fee</h2>
      <p>Sellers may pay a listing service fee through Paystack (card or Mobile Money) for SELHOMES to prepare and market a listing. The fee does not guarantee a sale or a particular price. Refund terms: to be confirmed by SELHOMES.</p>
      <h2>Accuracy of listings</h2>
      <p>We take care to present listings accurately, but details, prices and availability come from sellers and can change. Always inspect the property and carry out your own legal checks before buying. A listing marked “Verified” only means SELHOMES staff recorded a document review; ask us what was checked.</p>
      <h2>Acceptable use</h2>
      <p>Do not submit false information, other people's personal data or harmful files, or try to access areas of the site you are not authorised to use.</p>
    </div>
  </section>
<?php render('footer');
