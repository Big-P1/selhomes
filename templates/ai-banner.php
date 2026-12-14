<?php
/*
 * SELHOMES — AI declaration banner shown at the top of every page (CS442 Task 1.4).
 * Percentages come from config (AI_PERCENT_AI / AI_PERCENT_STUDENT).
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with displaying contribution percentages dynamically.
 * Human contribution (as reported): Defined academic disclosure requirements and the information to be presented.
 */
?>
<div class="ai-banner" role="note">
  <div class="container"><?= e(ai_declaration_text()) ?><a href="<?= e(url('ai-declaration.php')) ?>">AI declaration details</a></div>
</div>
