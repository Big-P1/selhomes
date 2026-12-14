<?php
/*
 * SELHOMES — admin pagination links. Variables: $path, $params, $page, $pages.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with pagination calculations and navigation links to improve record management.
 * Human contribution (as reported): Established usability requirements for navigating and managing multiple records.
 */
if ($pages <= 1) {
    return;
}
?>
<nav class="pagination" aria-label="Pagination">
  <?php for ($i = 1; $i <= $pages; $i++): ?>
    <?php if ($i === $page): ?><span class="current" aria-current="page"><?= $i ?></span>
    <?php else: ?><a href="<?= e(url($path, array_merge($params, ['page' => $i]))) ?>"><?= $i ?></a><?php endif; ?>
  <?php endfor; ?>
</nav>
