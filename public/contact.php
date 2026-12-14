<?php
/*
 * SELHOMES — contact page. Shows only owner-approved details from Settings;
 * if nothing is approved yet it says so instead of showing fake numbers.
 * AI contribution declaration (supplied estimate; not independently verified): AI 25%, Human 75%.
 * AI-assisted sections, reasons and implications: Assisted with retrieving configurable contact information to simplify maintenance.
 * Human contribution (as reported): Business contact information, communication channels and customer contact requirements.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
allow_methods('GET', 'HEAD');

$phone = setting('public_phone');
$email = setting('public_email');
$whatsapp = whatsapp_link('Hello SELHOMES, I have a question.');
$address = setting('office_address');
$hours = setting('office_hours');
$facebook = setting('facebook_url');
$instagram = setting('instagram_url');
$hasAny = $phone . $email . $whatsapp . $address . $hours !== '';

render('header', ['page' => ['title' => 'Contact SELHOMES | Ghana Real Estate', 'description' => 'Contact the SELHOMES team about buying or selling property in Ghana.', 'active' => 'contact', 'canonical' => absolute_url('contact.php')]]);
?>
  <section class="catalog-header">
    <div class="container">
      <span class="subheading-label">GET IN TOUCH</span>
      <h1 class="display-1 page-title">Contact SELHOMES</h1>
      <p class="lead-text lead-max">Questions about a listing or selling your property? Reach our team using the details below, or use the enquiry form on any listing.</p>
    </div>
  </section>
  <section class="section bg-ivory">
    <div class="container">
      <?php if (!$hasAny): ?>
      <div class="alert alert-info">Our contact details are being updated. In the meantime, please use the <a href="<?= e(url('sell.php')) ?>">seller form</a> or the enquiry form on any property page and we will get back to you.</div>
      <?php endif; ?>
      <div class="contact-grid">
        <?php if ($phone !== ''): ?><div class="contact-card"><h2>Phone</h2><a href="tel:<?= e($phone) ?>"><?= e($phone) ?></a></div><?php endif; ?>
        <?php if ($email !== ''): ?><div class="contact-card"><h2>Email</h2><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></div><?php endif; ?>
        <?php if ($whatsapp !== ''): ?><div class="contact-card"><h2>WhatsApp</h2><a href="<?= e($whatsapp) ?>" target="_blank" rel="noopener noreferrer">Chat with us</a></div><?php endif; ?>
        <?php if ($address !== ''): ?><div class="contact-card"><h2>Office</h2><p><?= e($address) ?></p></div><?php endif; ?>
        <?php if ($hours !== ''): ?><div class="contact-card"><h2>Hours</h2><p><?= e($hours) ?></p></div><?php endif; ?>
        <?php if ($facebook !== '' || $instagram !== ''): ?>
        <div class="contact-card"><h2>Social</h2>
          <?php if ($facebook !== ''): ?><p><a href="<?= e($facebook) ?>" target="_blank" rel="noopener noreferrer">Facebook</a></p><?php endif; ?>
          <?php if ($instagram !== ''): ?><p><a href="<?= e($instagram) ?>" target="_blank" rel="noopener noreferrer">Instagram</a></p><?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="contact-card"><h2>Selling?</h2><a href="<?= e(url('sell.php')) ?>">Submit your property &rarr;</a></div>
      </div>
    </div>
  </section>
<?php render('footer');
