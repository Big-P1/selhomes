<?php
/*
 * SELHOMES — generic error page. Shows a safe message and a random
 * reference; never SQL, file paths or stack traces (unless DEBUG locally).
 * Variables: $status, $title, $message, $reference, $debug.
 * AI contribution declaration (supplied estimate; not independently verified): AI 35%, Human 65%.
 * AI-assisted sections, reasons and implications: Assisted with safe error messages and reference handling to prevent information exposure.
 * Human contribution (as reported): Established error presentation and confidentiality requirements.
 */
$css = '/css/style.css';
$home = '/index.php';
try {
    $css = asset('css/style.css');
    $home = url('index.php');
} catch (Throwable) {
    // configuration unavailable; keep root-relative fallbacks
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex">
  <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?> | SELHOMES</title>
  <link rel="stylesheet" href="<?= htmlspecialchars($css, ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="bg-ivory">
  <main id="main" class="section">
    <div class="container">
      <div class="result-card">
        <div class="result-icon" aria-hidden="true">!</div>
        <h1><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
        <p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
        <p class="form-footnote">Error <?= (int) $status ?> · Reference <?= htmlspecialchars($reference, ENT_QUOTES, 'UTF-8') ?></p>
        <a class="btn btn-primary" href="<?= htmlspecialchars($home, ENT_QUOTES, 'UTF-8') ?>">Return to the homepage</a>
        <?php if ($debug): ?><pre class="form-footnote"><?= htmlspecialchars($debug, ENT_QUOTES, 'UTF-8') ?></pre><?php endif; ?>
      </div>
    </div>
  </main>
</body>
</html>
