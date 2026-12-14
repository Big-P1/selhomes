<?php
/*
 * SELHOMES — AI declaration page (CS442 Task 1.4). The student must edit
 * the "Your contribution" section and set the percentages in config.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with implementing and formatting the AI disclosure page.
 * Human contribution (as reported): Established academic disclosure requirements and responsibility for confirming actual contributions.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');

render('header', ['page' => ['title' => 'AI Declaration | SELHOMES', 'noindex' => true]]);
?>
  <section class="catalog-header">
    <div class="container">
      <span class="subheading-label">CS442 TASK 1.4</span>
      <h1 class="display-1 page-title">AI Declaration</h1>
      <p class="lead-text lead-max"><?= e(ai_declaration_text()) ?></p>
    </div>
  </section>
  <section class="section bg-ivory">
    <div class="container prose">
      <h2>Human-written parts (student and SELHOMES)</h2>
      <ul>
        <li><strong>Website design:</strong> the original page layouts, sections, navigation, colours, typography and stylesheet.</li>
        <li><strong>Requirements:</strong> the build manual describing features, database tables, staff roles, security rules and tests.</li>
        <li><strong>Content:</strong> the SELHOMES logo, all real listing descriptions, prices and property photos.</li>
        <li><strong>Decisions:</strong> PHP hosting, Paystack for listing fees only, no online property sales, the watermark and SOLD styles.</li>
        <li><strong>Setup and testing:</strong> Paystack account, server deployment, manual testing and the demo.</li>
      </ul>
      <h2>AI-assisted parts</h2>
      <ul>
        <li><strong>PHP code</strong> (pages, staff portal, database access, security, Paystack): generated with Claude (Anthropic) from the student's build manual, then reviewed and tested.</li>
        <li><strong>Templates</strong> converted from the student's original HTML; <strong>JavaScript</strong> rewritten from the original.</li>
        <li><strong>Database schema, tools, automated tests and documentation:</strong> generated with Claude.</li>
        <li><strong>Image work:</strong> watermark, SOLD stamp and photo cropping, done to the student's choices.</li>
      </ul>
      <h2>Why AI was used, and the implications</h2>
      <p>AI was used to implement the student's detailed specification securely and consistently within the project timeline. The student remains responsible for understanding and explaining every part; each file states at the top whether it was written by the student, generated with AI, or both.</p>
      <h2>Student's independent contribution</h2>
      <p>The original website and design, the business relationship with SELHOMES, the requirements, the real listing content and photos, the design decisions, setup, testing and the demo.</p>
    </div>
  </section>
  <section class="section bg-ivory">
    <div class="container prose">
      <h2>AI-assisted sections</h2>
      <ul>
        <li><strong>PHP back end</strong> (app/, public/*.php, public/admin/, tools/): generated with Claude (Anthropic) from the student's build manual, then run, tested and reviewed by the student.</li>
        <li><strong>Database schema</strong> (database/schema.sql): generated with Claude from the manual's table list.</li>
        <li><strong>Security controls</strong> (CSRF, sessions, uploads, rate limits, CSP): generated with Claude following the manual's security baseline.</li>
        <li><strong>Paystack integration</strong> (app/payments.php): generated with Claude.</li>
        <li><strong>Test suite and documentation</strong> (tests/, docs/): generated with Claude.</li>
      </ul>
      <h2>Why AI was used, and the implications</h2>
      <p>AI was used to produce a secure, working implementation of a detailed specification within the project timeline. The implication is that the student must be able to explain every file; docs/WALKTHROUGH.md maps each flow to its code for that purpose. AI output can contain mistakes, so every feature was checked with the automated test suite.</p>
      <h2>Student's independent contribution</h2>
      <p class="draft-notice">To be completed by the student: list the parts you wrote or decided yourself (for example the original website design, the business plan, the build manual and requirements, content and photos, testing, deployment and the demo video) and why you chose to do them yourself.</p>
    </div>
  </section>
<?php render('footer');
