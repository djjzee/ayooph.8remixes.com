<?php
declare(strict_types=1);
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
$status = $_GET['status'] ?? '';
$year = (int)date('Y');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="index,follow">
  <meta name="theme-color" content="#ff0aa8">
  <meta name="description" content="Request deletion of an Ayoo Customer account and associated personal data.">
  <meta property="og:title" content="Delete Ayoo Account | Ayoo Customer">
  <meta property="og:description" content="Submit an account and data deletion request for Ayoo Customer.">
  <meta property="og:type" content="website">
  <meta property="og:image" content="/admin/assets/app-customer-icon.webp">
  <title>Delete Ayoo Account | Ayoo Customer</title>
  <link rel="icon" href="/admin/assets/app-customer-icon.webp">
  <link rel="stylesheet" href="/assets/landing.css?v=1">
  <link rel="stylesheet" href="/assets/legal-branding.css?v=1">
</head>
<body class="legal-page">
<header class="site-header" id="top">
  <div class="container nav" id="navWrap">
    <a class="brand" href="/" aria-label="Ayoo home">
      <img class="brand-mark" src="/admin/assets/app-customer-icon.webp" alt="Ayoo logo">
      <span>ayoo<small>local delivery platform</small></span>
    </a>
    <nav class="nav-links" aria-label="Main navigation">
      <a href="/#about">About</a>
      <a href="/#services">Services</a>
      <a href="/#ecosystem">Ayoo Apps</a>
      <a href="/#how">How it works</a>
      <a href="/privacy/">Privacy</a>
    </nav>
    <a class="nav-cta" href="/#ecosystem">Explore Ayoo</a>
    <button class="menu-btn" type="button" aria-label="Open menu" aria-expanded="false" onclick="toggleMenu(this)">☰</button>
  </div>
</header>

<main>
  <section class="legal-hero">
    <div class="container">
      <div class="legal-hero-card">
        <div class="legal-hero-inner">
          <div>
            <span class="legal-kicker">Account & Data Deletion</span>
            <h1>Delete your <span>Ayoo account.</span></h1>
            <p>Use this page to request permanent deletion of your Ayoo Customer account and associated personal data. You do not need to sign in to submit a request.</p>
            <div class="legal-meta"><span>Ayoo Customer</span><span>Public deletion request page</span><span>No sign-in required</span></div>
          </div>
          <img class="legal-hero-icon" src="/admin/assets/app-customer-icon.webp" alt="Ayoo Customer app icon">
        </div>
      </div>
    </div>
  </section>

  <section class="legal-main">
    <div class="container delete-grid">
      <article class="delete-card">
        <span class="section-tag">Before you submit</span>
        <h2>What happens after your request</h2>
        <p>Ayoo will use the account details you provide to locate the account and verify that the request is authorized. We may contact you for additional verification before deleting account data.</p>
        <div class="delete-steps">
          <div class="delete-step"><div><strong>Submit your account details</strong><span>Provide the name and email or phone number connected to your Ayoo Customer account.</span></div></div>
          <div class="delete-step"><div><strong>Ayoo verifies the request</strong><span>We may contact you through your registered contact information to confirm ownership.</span></div></div>
          <div class="delete-step"><div><strong>Eligible data is deleted</strong><span>Personal data is deleted or de-identified unless retention is required for legitimate legal, transaction, security, or fraud-prevention purposes.</span></div></div>
        </div>
        <div class="legal-notice delete-warning"><strong>Never submit:</strong> passwords, GCash PINs, OTP codes, banking passwords, or new ID images in this form.</div>
        <div class="legal-actions"><a class="btn btn-light" href="/privacy/">Read Privacy Policy</a><a class="btn btn-secondary" href="/">Back to Ayoo</a></div>
      </article>

      <article class="delete-card">
        <span class="section-tag">Deletion request</span>
        <h2>Request account deletion</h2>
        <p>Enter the information connected to your Ayoo Customer account so we can locate and verify your request.</p>
        <?php if ($status === 'sent'): ?>
          <div class="status ok">Your account deletion request has been submitted. Keep access to the email or phone number connected to the account in case verification is required.</div>
        <?php elseif ($status === 'error'): ?>
          <div class="status err">We could not submit the request. Enter your name and at least one account email address or phone number.</div>
        <?php endif; ?>
        <form class="form-card" method="post" action="/legal/request.php">
          <input type="hidden" name="request_type" value="deletion">
          <input class="hp" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
          <div class="field"><label for="name">Full name on the Ayoo account</label><input id="name" name="name" maxlength="120" required></div>
          <div class="form-row">
            <div class="field"><label for="email">Account email <span class="help">(if registered)</span></label><input id="email" name="email" type="email" maxlength="190"></div>
            <div class="field"><label for="phone">Account phone number <span class="help">(if registered)</span></label><input id="phone" name="phone" maxlength="30"></div>
          </div>
          <div class="field"><label for="message">Additional details <span class="help">(optional)</span></label><textarea id="message" name="message" maxlength="2000" placeholder="Example: I want to permanently delete my Ayoo Customer account."></textarea></div>
          <label class="checkbox"><input type="checkbox" name="confirm_delete" value="1" required><span>I am requesting permanent deletion of my Ayoo Customer account and understand that deleted account data may not be recoverable.</span></label>
          <div class="legal-actions"><button class="btn btn-primary" type="submit">Submit deletion request</button></div>
        </form>
      </article>
    </div>
  </section>
</main>

<footer>
  <div class="container footer-grid">
    <div class="footer-brand">
      <a class="brand" href="/"><img class="brand-mark" src="/admin/assets/app-customer-icon.webp" alt="Ayoo"><span>ayoo<small>local delivery platform</small></span></a>
      <p>Ayoo is a local on-demand marketplace and delivery ecosystem connecting customers, participating vendors, and delivery riders.</p>
      <p class="legal-footer-note">Account deletion request page for Ayoo Customer.</p>
    </div>
    <div class="footer-col"><h4>Explore</h4><a href="/#about">About Ayoo</a><a href="/#services">Services</a><a href="/#ecosystem">Ayoo Apps</a><a href="/#how">How it works</a></div>
    <div class="footer-col"><h4>Legal</h4><a href="/privacy/">Privacy Policy</a><a href="/delete-account/">Delete Account</a></div>
  </div>
  <div class="container copyright">© <?= htmlspecialchars((string)$year, ENT_QUOTES, 'UTF-8') ?> Ayoo. All rights reserved.</div>
</footer>
<script>
function toggleMenu(btn){
  const wrap=document.getElementById('navWrap');
  const open=wrap.classList.toggle('menu-open');
  btn.setAttribute('aria-expanded',open?'true':'false');
  btn.textContent=open?'✕':'☰';
}
document.querySelectorAll('.nav-links a').forEach(function(a){a.addEventListener('click',function(){const w=document.getElementById('navWrap');w.classList.remove('menu-open');const b=document.querySelector('.menu-btn');if(b){b.setAttribute('aria-expanded','false');b.textContent='☰';}})});
</script>
</body>
</html>
