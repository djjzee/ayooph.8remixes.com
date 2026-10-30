<?php
declare(strict_types=1);
require_once __DIR__ . '/_portal.php';
require_once dirname(__DIR__) . '/config/app_downloads.php';
header('Content-Type: text/html; charset=utf-8');
ayooEnvironmentEnableBanner();
$signedIn = riderSignedIn();
$register = !$signedIn && (($_GET['view'] ?? '') === 'register');
$error = (string)($_SESSION['rider_login_error'] ?? '');
$identifier = (string)($_SESSION['rider_identifier'] ?? '');
unset($_SESSION['rider_login_error'], $_SESSION['rider_identifier']);
$googleRegistration=null;
if($register&&!empty($_SESSION['rider_google_registration']['google_registration_token'])){
    require_once dirname(__DIR__).'/api/v1/auth/google/_rider.php';
    try{$profile=ayooGoogleRiderEnrollment(ayooDb(),(string)$_SESSION['rider_google_registration']['google_registration_token']);$googleRegistration=['google_registration_token'=>$_SESSION['rider_google_registration']['google_registration_token'],'email'=>$profile['email'],'first_name'=>$profile['first_name'],'last_name'=>$profile['last_name']];}
    catch(Throwable $e){unset($_SESSION['rider_google_registration']);$error='Google registration expired. Your draft is kept. Return to sign in and continue with Google again.';}
}
$documents = [
    'profile_image' => ['Your picture', ''],
    'or_image' => ['Official Receipt (OR)', 'Clear photo of your motorcycle OR.'],
    'cr_image' => ['Certificate of Registration (CR)', 'Clear photo of your motorcycle CR.'],
    'motor_front_image' => ['Motorcycle · front', 'Show the full motorcycle and plate when visible.'],
    'motor_back_image' => ['Motorcycle · back', 'A clear rear view of your motorcycle.'],
    'motor_side_image' => ['Motorcycle · side', 'Show the entire side of your motorcycle.'],
    'license_front_image' => ["Driver’s license · front", 'Keep your name, photo and details readable.'],
    'license_back_image' => ["Driver’s license · back", 'Include all edges of the license.'],
    'license_selfie_image' => ['Selfie with your license', 'Hold the same license beside your face.'],
];
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#8723ca"><meta name="robots" content="noindex">
<title>AYOO Rider<?= $register ? ' · Apply to ride' : ' · Rider Portal' ?></title>
<link rel="icon" href="../vendor/assets/ayoo-brand-mark.webp" type="image/webp">
<link rel="stylesheet" href="assets/rider.css?v=8">
<link rel="stylesheet" href="../assets/app-downloads.css?v=1">
</head>
<body data-page="<?= $signedIn ? 'dashboard' : ($register ? 'register' : 'login') ?>">
<?php if (!$signedIn): ?>
<div class="auth-shell">
    <aside class="hero-panel">
        <img class="hero-photo" src="assets/rider-hero.webp" alt="AYOO mascot riding a purple delivery motorcycle">
        <a class="hero-home" href="../">← AYOO home</a>
        <div class="hero-copy"><span class="hero-tag">AYOO RIDER PARTNERS</span><h1>Your next<br>chapter.<br>Your next ride.</h1><p>Deliver smiles. Earn on your schedule.<br>Kasama mo ang AYOO, bawat biyahe.</p><?php if(!$register):?><?=ayooAppDownloadButtons(ayooDb(),'rider','desktop-downloads compact')?><?php else:?><div class="hero-pills"><span>Food & Mart</span><span>Pharmacy</span><span>Pabili</span></div><?php endif;?></div>
    </aside>
    <main class="auth-panel <?= $register ? 'registration-panel' : '' ?>">
        <div class="auth-content">
            <div class="auth-heading">
                <a class="auth-brand" href="../" aria-label="AYOO home"><img src="../vendor/assets/ayoo-logo-full.webp" alt="AYOO"></a>
                <span class="auth-portal-label">RIDER PORTAL</span>
            </div>
            <?php if (!$register): ?>
            <h2>Welcome back,<br><span>AYOO Rider.</span></h2>
            <p class="intro">Sign in to manage jobs, deliveries, earnings and your rider account.</p>
            
            <?php if ($error !== ''): ?><div class="notice error" role="alert"><?= riderH($error) ?></div><?php endif; ?>
            <form method="post" action="google.php" class="google-signin-form">
                <input type="hidden" name="csrf" value="<?= riderH((string)$_SESSION['rider_csrf']) ?>">
                <button class="secondary google-signin" type="submit"><img src="../assets/google-g.png" width="20" height="20" alt="">Continue with Google</button>
            </form>
            <p class="auth-divider">or sign in with email or mobile</p>
            <form method="post" action="login.php" class="stack">
                <input type="hidden" name="csrf" value="<?= riderH((string)$_SESSION['rider_csrf']) ?>">
                <label>Email or mobile number<input name="identifier" value="<?= riderH($identifier) ?>" placeholder="Enter your email or mobile number" autocomplete="username" required></label>
                <label>Password<div class="password-field"><input name="password" id="loginPassword" type="password" placeholder="Enter your password" autocomplete="current-password" required><button type="button" data-password="loginPassword" aria-label="Show password">Show</button></div></label>
                <button class="primary large" type="submit">Sign in <span>→</span></button>
            </form>
            <?=ayooAppDownloadButtons(ayooDb(),'rider','mobile-downloads compact')?>
            <p class="auth-switch">New to the AYOO crew? <a href="?view=register">Apply as a rider →</a></p>
            
            <p class="legal">By using AYOO, you agree to our <a href="../privacy/">Privacy Policy</a>.</p>
            <?php else: ?>
            <div class="registration-title"><div><a href="./" class="back-link">← Back to sign in</a><h2>Become an AYOO Rider</h2><p class="intro">Complete the four short steps below. You can save your progress and continue later.</p></div><span class="registration-badge">Application</span></div>
            <?php if($googleRegistration):?><div class="notice" role="status">Google email verified: <b><?=riderH($googleRegistration['email'])?></b>. Finish the rider form and documents. Admin approval is still required.</div><?php endif;?>
            <?php if($error!==''):?><div class="notice error" role="alert"><?=riderH($error)?></div><?php endif;?>
            <div id="registerNotice" class="notice" role="status" hidden></div>
            <form id="registerForm" class="stack" novalidate>
                <div class="step-track" aria-label="Registration progress"><span id="stepLabel">1 / 4 · Details</span><progress id="stepProgress" max="4" value="1"></progress></div>
                <fieldset data-step="0"><legend>Your details</legend><div class="form-grid">
                    <label>Firstname<input name="first_name" autocomplete="given-name" required maxlength="50"></label>
                    <label>Lastname<input name="last_name" autocomplete="family-name" required maxlength="50"></label>
                    <label class="wide">Middlename <small>(optional)</small><input name="middle_name" autocomplete="additional-name" maxlength="50"></label>
                    <label>Email<input name="email" type="email" autocomplete="email" required maxlength="190" <?=$googleRegistration?'readonly':''?> value="<?=riderH($googleRegistration['email']??'')?>"></label>
                    <label>Mobile number<div class="phone-field"><span>+63</span><input name="phone" type="tel" inputmode="numeric" autocomplete="tel-national" placeholder="9XXXXXXXXX" pattern="9[0-9]{9}" required maxlength="10" aria-describedby="phoneHint"></div><small id="phoneHint">10 digits starting with 9</small></label>
                    <input name="vehicle_type" type="hidden" value="Motorcycle">
                    <label class="wide">Plate number<input name="vehicle_plate" class="uppercase" autocapitalize="characters" required maxlength="6" pattern="[A-Z0-9]{1,6}"></label>
                    <label>Password<input name="password" id="registrationPassword" type="password" minlength="8" autocomplete="new-password" required aria-describedby="passwordStrengthText"><progress id="passwordStrength" max="4" value="0" aria-label="Password strength"></progress><small id="passwordStrengthText" role="status" aria-live="polite">Use at least 8 characters</small></label>
                    <label>Confirm password<input name="confirm_password" type="password" minlength="8" autocomplete="new-password" required></label>
                </div><iframe id="addressPicker" src="address.php" title="Address and map pin" class="address-frame"></iframe></fieldset>
                <?php foreach ([['profile_image','or_image','cr_image'], ['license_front_image','license_back_image','license_selfie_image'], ['motor_front_image','motor_back_image','motor_side_image']] as $step => $keys): ?>
                <fieldset data-step="<?= $step + 1 ?>" hidden><legend><?= ['Verification','Driver’s license','Motorcycle'][$step] ?></legend><div class="document-grid">
                    <?php foreach ($keys as $key): [$label] = $documents[$key]; ?>
                    <div class="document-card"><span class="document-top"><b><?= riderH($label) ?></b><span class="document-check">＋</span></span><img class="document-preview" alt="<?= riderH($label) ?> preview" hidden><input type="file" name="<?= riderH($key) ?>" data-document accept="image/*" hidden><input type="file" data-camera="<?= riderH($key) ?>" accept="image/*" capture="<?= $key === 'profile_image' || $key === 'license_selfie_image' ? 'user' : 'environment' ?>" hidden><div class="photo-actions"><button type="button" class="secondary" data-pick="<?= riderH($key) ?>">Upload</button><button type="button" class="secondary" data-take="<?= riderH($key) ?>">Take picture</button></div><small class="document-name"></small></div>
                    <?php endforeach; ?>
                </div></fieldset>
                <?php endforeach; ?>
                <div id="uploadStatus" hidden role="status" aria-live="polite"><span id="uploadLabel">Preparing photos…</span><progress id="uploadProgress" max="100" value="0"></progress></div>
                <div class="step-actions"><button type="button" class="secondary" id="previousStep" hidden>Back</button><button type="button" class="primary large" id="nextStep">Next →</button><button type="submit" class="primary large" id="submitApplication" hidden>Submit for approval →</button></div>
            </form>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php else: ?>
<div class="portal-shell">
    <aside class="sidebar"><a class="brand" href="../"><img src="../vendor/assets/ayoo-logo-full.webp" alt="AYOO"></a><span class="eyebrow">RIDER PORTAL</span><nav aria-label="Rider navigation"><a class="secondary" href="wallet.php">AYOO Pay</a><button data-tab="dashboard" class="active">Overview</button><button data-tab="available">Available jobs</button><button data-tab="deliveries">My deliveries</button><button data-tab="finance">Earnings & wallet</button><button data-tab="profile">My account</button></nav><div class="sidebar-bottom"><p>Same account.<br>Every AYOO journey.</p><form method="post" action="logout.php"><input type="hidden" name="csrf" value="<?= riderH((string)$_SESSION['rider_csrf']) ?>"><button class="secondary" type="submit">Sign out</button></form></div></aside>
    <main class="portal-main"><header class="portal-header"><div><span class="eyebrow">LET’S MAKE EVERY RIDE COUNT</span><h1 id="pageTitle">Overview</h1></div><div class="header-controls"><button class="secondary" id="shareLocation">⌖ Share location</button><button class="primary" id="onlineToggle" disabled>Loading status…</button></div></header><div id="portalNotice" class="notice" role="status" hidden></div><div class="section-toolbar"><span id="riderGreeting">Loading your rider account…</span><button id="refreshPortal" class="text-button">Refresh ↻</button></div><section id="portalContent" aria-live="polite"><div class="empty">Loading…</div></section></main>
</div>
<dialog id="actionDialog"><div class="dialog-head"><h2 id="dialogTitle">Delivery action</h2><button type="button" id="closeDialog" aria-label="Close">×</button></div><div id="dialogContent"></div></dialog>
<?php endif; ?>
<script>window.AYOO_RIDER=<?= json_encode(['csrf' => $_SESSION['rider_csrf'], 'environment' => ayooEnvironmentMode(),'googleRegistration'=>$googleRegistration,'googleDraftScope'=>$googleRegistration?hash('sha256',$googleRegistration['email']):null], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="../assets/registration-draft.js?v=1" defer></script>
<script src="assets/rider.js?v=9" defer></script>
</body></html>
