<?php
declare(strict_types=1);
require_once __DIR__ . '/_admin.php';

if (adminUser()) {
    header('Location: index.php');
    exit;
}

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Enter your admin email and password.';
        adminRecordLoginAttempt(null, $email, false, 'Missing credentials');
    } else {
        $stmt = adminDb()->prepare("SELECT id,name,email,password_hash,status FROM users WHERE role='admin' AND email=? LIMIT 1");
        $stmt->execute([$email]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$admin || $admin['status'] !== 'active' || !password_verify($password, (string)$admin['password_hash'])) {
            $error = 'Invalid admin email or password.';
            adminRecordLoginAttempt($admin ? (int)$admin['id'] : null, $email, false, 'Invalid credentials or inactive account');
        } else {
            if (adminRbacReady()) {
                $profile = adminDb()->prepare('SELECT admin_level FROM admin_profiles WHERE user_id=? LIMIT 1');
                $profile->execute([(int)$admin['id']]);
                if (!$profile->fetchColumn()) {
                    $error = 'This admin account is not assigned to an Administration profile. Contact the Master Admin.';
                    adminRecordLoginAttempt((int)$admin['id'], $email, false, 'Missing RBAC profile');
                }
            }
            if ($error === '') {
                session_regenerate_id(true);
                $_SESSION['ayoo_admin_user_id'] = (int)$admin['id'];
                csrfToken();
                adminRecordLoginAttempt((int)$admin['id'], $email, true);
                $next = (string)($_POST['next'] ?? 'index.php');
                if ($next === '' || preg_match('/^https?:\/\//i', $next)) $next = 'index.php';
                header('Location: ' . $next);
                exit;
            }
        }
    }
}
$next = (string)($_GET['next'] ?? 'index.php');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>AYOO Administration</title>
<link rel="icon" type="image/webp" href="assets/ayoo-logo-full.webp">
<link rel="stylesheet" href="assets/admin.css?v=9">
</head>
<body class="login-page admin-staff-login">
<div class="admin-login-shell admin-reference-login">
    <section class="admin-login-photo" aria-hidden="true"></section>

    <main class="admin-login-form-panel">
        <div class="admin-login-content">
            <div class="admin-login-logo" aria-label="AYOO">
                <img src="assets/ayoo-logo-full.webp" alt="AYOO logo" loading="eager" decoding="async">
            </div>

            <header class="admin-login-heading">
                <h1>Ayoo Administration</h1>
                <h2>Welcome back, team</h2>
                <p>Sign in to access the staff and operations workspace.</p>
            </header>

            <?php if ($error !== ''): ?><div class="alert danger admin-login-alert"><?= e($error) ?></div><?php endif; ?>

            <form method="post" class="admin-simple-login-form" autocomplete="on">
                <input type="hidden" name="next" value="<?= e($next) ?>">

                <label class="admin-field">
                    <span class="admin-field-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none">
                            <path d="M4 6.75h16v10.5H4z" stroke="currentColor" stroke-width="1.7" rx="1.5"/>
                            <path d="m5.4 8.1 6.6 5.1 6.6-5.1" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                    <input class="input" type="email" name="email" placeholder="Email address" required autofocus>
                </label>

                <label class="admin-field admin-password-field">
                    <span class="admin-field-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none">
                            <rect x="5" y="10" width="14" height="10" rx="2" stroke="currentColor" stroke-width="1.7"/>
                            <path d="M8 10V7.5a4 4 0 0 1 8 0V10" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                            <path d="M12 14v2.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                        </svg>
                    </span>
                    <input class="input" id="adminPassword" type="password" name="password" placeholder="Password" required>
                    <button class="admin-password-toggle" type="button" data-password-toggle aria-label="Show or hide password">Show</button>
                </label>

                <button class="btn primary full admin-signin-btn" type="submit">Sign in <span aria-hidden="true">→</span></button>
            </form>

            <p class="admin-login-note">For authorized staff and officers only.</p>
        </div>
    </main>
</div>
<script src="assets/admin.js?v=9"></script>
</body>
</html>
