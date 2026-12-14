<?php
/*
 * SELHOMES — XML sitemap of public pages and PUBLISHED listings only.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with dynamic XML sitemap generation to support search engine indexing.
 * Human contribution (as reported): Established the public website structure and page visibility requirements.
 */

declare(strict_types=1);

define('SELHOMES_NO_SESSION', true);
require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');
header('Content-Type: application/xml; charset=UTF-8');

$urls = array_map('absolute_url', ['index.php', 'buy.php', 'sell.php', 'contact.php', 'mortgage.php', 'privacy.php', 'terms.php']);
foreach (db_all("SELECT id FROM properties WHERE publication_status = 'published' ORDER BY id") as $row) {
    $urls[] = absolute_url('property.php', ['id' => $row['id']]);
}
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo '  <url><loc>' . e($u) . "</loc></url>\n";
}
echo "</urlset>\n";
