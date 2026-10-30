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
  <meta name="description" content="Privacy Policy for the Ayoo Customer app, including information about data collection, use, sharing, location, pharmacy requests, security, and account deletion.">
  <meta property="og:title" content="Privacy Policy | Ayoo Customer">
  <meta property="og:description" content="Learn how Ayoo Customer handles personal and sensitive user data.">
  <meta property="og:type" content="website">
  <meta property="og:image" content="/admin/assets/app-customer-icon.webp">
  <title>Privacy Policy | Ayoo Customer</title>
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
      <a class="is-active" href="/privacy/">Privacy</a>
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
            <span class="legal-kicker">Privacy Policy</span>
            <h1>Your privacy at <span>Ayoo.</span></h1>
            <p>This Privacy Policy explains how the Ayoo Customer app collects, uses, stores, and shares information when you create an account, place orders, request deliveries, use pharmacy features, communicate about an order, or otherwise use Ayoo.</p>
            <div class="legal-meta"><span>Effective: October 5, 2026</span><span>Ayoo Customer app</span><span>Users: 18+</span></div>
          </div>
          <img class="legal-hero-icon" src="/admin/assets/app-customer-icon.webp" alt="Ayoo Customer app icon">
        </div>
      </div>
    </div>
  </section>

  <section class="legal-main">
    <div class="container legal-layout">
      <aside class="legal-toc" aria-label="Privacy policy contents">
        <h2>Contents</h2>
        <a href="#scope">1. Scope</a>
        <a href="#collect">2. Data we collect</a>
        <a href="#use">3. How we use data</a>
        <a href="#share">4. How we share data</a>
        <a href="#location">5. Location data</a>
        <a href="#pharmacy">6. Pharmacy data</a>
        <a href="#security">7. Security</a>
        <a href="#retention">8. Retention & deletion</a>
        <a href="#rights">9. Your choices</a>
        <a href="#children">10. Age requirement</a>
        <a href="#changes">11. Changes</a>
        <a href="#contact">12. Contact</a>
        <a class="toc-special" href="/delete-account/">Delete account →</a>
      </aside>

      <article class="legal-content">
        <section id="scope">
          <h2>1. Scope and who we are</h2>
          <p>This policy applies specifically to the <strong>Ayoo Customer</strong> mobile application and the Ayoo services used by customers. References to “Ayoo,” “we,” “us,” or “our” mean the operator of the Ayoo Customer service shown on the app’s Google Play listing.</p>
          <div class="legal-notice"><strong>Important:</strong> Ayoo uses personal and sensitive information only for operating, securing, supporting, and improving the services described here. We do not sell personal or sensitive user data.</div>
        </section>

        <section id="collect">
          <h2>2. Information we collect</h2>
          <div class="privacy-list">
            <div class="privacy-item"><b>Account and identity information</b>Name, email address and/or phone number, date of birth, account identifiers, password hash, and the front and back images of the valid ID you submit during customer registration.</div>
            <div class="privacy-item"><b>Address and location information</b>Home or delivery address, saved address labels, and precise map coordinates or delivery pins that you provide so Ayoo can determine service availability, delivery distance, pricing, and routing.</div>
            <div class="privacy-item"><b>Orders and transactions</b>Items ordered or requested, store or pharmacy, order notes, quantities, prices, discounts, delivery fees, tips, order status, order history, selected payment method, and payment status.</div>
            <div class="privacy-item"><b>User content</b>Profile photo, order messages, images you send in order conversations, ratings, reviews, issue reports, and other content you choose to submit.</div>
            <div class="privacy-item"><b>Pharmacy and prescription information</b>If you use the pharmacy feature, Ayoo may collect requested medicines or products, prescription images, pharmacy notes, and related delivery information. This can be sensitive health-related information.</div>
            <div class="privacy-item"><b>Security and technical records</b>Authentication/session tokens, timestamps, server logs, request information, and security or audit records that may include an IP address or similar network information.</div>
          </div>
          <p>We collect information directly from you, from your use of Ayoo, and from vendors, riders, or service partners involved in completing a transaction you requested.</p>
        </section>

        <section id="use">
          <h2>3. How we use information</h2>
          <ul>
            <li>Create, authenticate, maintain, and secure your customer account.</li>
            <li>Verify eligibility, identity, and age, and reduce fraud, abuse, duplicate accounts, or unauthorized activity.</li>
            <li>Save addresses, determine whether a location is serviceable, calculate delivery distance or fees, and complete deliveries.</li>
            <li>Process food, mart, pabili, pharmacy, and other customer orders and requests.</li>
            <li>Connect you with the appropriate vendor, pharmacy, and rider for a transaction you initiate.</li>
            <li>Provide order status, customer support, dispute handling, safety, fraud prevention, and service communications.</li>
            <li>Maintain financial, transaction, and operational records and comply with applicable legal obligations.</li>
            <li>Maintain and improve the reliability, usability, and security of Ayoo.</li>
          </ul>
        </section>

        <section id="share">
          <h2>4. How we share information</h2>
          <p>We share information only as needed to provide Ayoo services or for legitimate legal and security purposes. Depending on the service you request, recipients may include:</p>
          <ul>
            <li><strong>Vendors and stores</strong> — order details and information needed to prepare and fulfill your order.</li>
            <li><strong>Riders or delivery partners</strong> — your name, contact information when needed for delivery, delivery address/pin, order details, and delivery instructions.</li>
            <li><strong>Pharmacies</strong> — pharmacy requests, prescription images, requested items, notes, and delivery information when you use the pharmacy feature.</li>
            <li><strong>Infrastructure and service providers</strong> — providers that help host, secure, communicate, map, deliver, store, or otherwise operate Ayoo, only to the extent necessary for their service.</li>
            <li><strong>Authorities or other parties when legally required</strong> — when disclosure is necessary to comply with law, protect users, investigate fraud or security incidents, or establish or defend legal claims.</li>
            <li><strong>Business successors</strong> — if the Ayoo service or business is reorganized, transferred, merged, or acquired, subject to appropriate notice and legal safeguards.</li>
          </ul>
          <p><strong>Ayoo does not sell your personal or sensitive user data.</strong></p>
        </section>

        <section id="location">
          <h2>5. Precise location and delivery pins</h2>
          <p>Ayoo uses the address and map coordinates you provide to support delivery-related functionality, such as confirming the service area, calculating distance and delivery fees, assigning or assisting delivery, and helping a rider find the correct destination.</p>
          <p>If the app requests Android location permission, you can deny or revoke that permission in your device settings. Some delivery functions may require you to provide a delivery location manually or through a map pin.</p>
        </section>

        <section id="pharmacy">
          <h2>6. Pharmacy and prescription data</h2>
          <p>Prescription images and requested medicine information can reveal health-related information. Ayoo uses this data only to process the pharmacy request you submit, allow the selected pharmacy and necessary delivery participants to fulfill the request, support the transaction, and meet applicable safety or legal requirements.</p>
          <p>Do not upload medical or prescription information that is not needed for the request you are making.</p>
        </section>

        <section id="security">
          <h2>7. Data security</h2>
          <p>Ayoo applies reasonable technical and organizational safeguards designed to protect personal and sensitive information, including access controls, authentication protections, restricted private file storage where appropriate, and encrypted transmission through HTTPS on the production service.</p>
          <p>No system is completely secure. Users should protect their passwords, verification codes, devices, and account access and should never send a GCash PIN, one-time password (OTP), or banking password through Ayoo chat or order notes.</p>
        </section>

        <section id="retention">
          <h2>8. Data retention and account deletion</h2>
          <p>We retain account and service data for as long as reasonably necessary to operate your account, complete transactions, provide support, maintain security and fraud records, resolve disputes, and satisfy applicable accounting, tax, legal, or regulatory requirements. Different records may be kept for different periods depending on their purpose.</p>
          <p>You may request deletion of your Ayoo Customer account and associated personal data. After we verify the request, we will delete or de-identify data that is not required to be retained for legitimate legal, security, fraud-prevention, or transaction-record obligations. Data that must be retained will be limited to the required purpose and period.</p>
          <div class="legal-actions"><a class="btn btn-primary" href="/delete-account/">Request account deletion</a></div>
        </section>

        <section id="rights">
          <h2>9. Your choices and privacy requests</h2>
          <p>You may ask to access, correct, or delete personal information associated with your Ayoo Customer account, subject to identity verification and applicable law. You can also update certain profile information directly in the app.</p>
          <p>You may control app permissions such as location, photos, or camera access through Android settings. Disabling a permission may limit the feature that requires it.</p>
        </section>

        <section id="children">
          <h2>10. Age requirement</h2>
          <p>Ayoo Customer registration is intended for users <strong>18 years old and above</strong>. The service is not intended for children. If we learn that an underage person has submitted information contrary to this requirement, we may take steps to remove the account and associated information as appropriate.</p>
        </section>

        <section id="changes">
          <h2>11. Changes to this Privacy Policy</h2>
          <p>We may update this Privacy Policy when Ayoo features, data practices, service providers, or legal requirements change. The effective date shown at the top will be updated when a revised policy is published. Material changes may also be communicated in the app or through another appropriate notice.</p>
        </section>

        <section id="contact">
          <h2>12. Contact Ayoo about privacy</h2>
          <p>You can submit a privacy question or request using the form below. Please do not send passwords, OTPs, GCash PINs, or unnecessary identity documents through this form.</p>
          <?php if ($status === 'sent'): ?><div class="status ok">Your privacy request has been submitted.</div><?php elseif ($status === 'error'): ?><div class="status err">We could not submit your request. Please check the form and try again.</div><?php endif; ?>
          <form class="form-card" method="post" action="/legal/request.php">
            <input type="hidden" name="request_type" value="privacy">
            <input class="hp" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
            <div class="form-row">
              <div class="field"><label for="name">Name</label><input id="name" name="name" maxlength="120" required></div>
              <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" maxlength="190" required></div>
            </div>
            <div class="field"><label for="phone">Phone number <span class="help">(optional)</span></label><input id="phone" name="phone" maxlength="30"></div>
            <div class="field"><label for="message">Privacy question or request</label><textarea id="message" name="message" maxlength="4000" required></textarea></div>
            <button class="btn btn-dark" type="submit">Submit privacy request</button>
          </form>
        </section>
      </article>
    </div>
  </section>
</main>

<footer>
  <div class="container footer-grid">
    <div class="footer-brand">
      <a class="brand" href="/"><img class="brand-mark" src="/admin/assets/app-customer-icon.webp" alt="Ayoo"><span>ayoo<small>local delivery platform</small></span></a>
      <p>Ayoo is a local on-demand marketplace and delivery ecosystem connecting customers, participating vendors, and delivery riders.</p>
      <p class="legal-footer-note">Privacy Policy for the Ayoo Customer app.</p>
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
