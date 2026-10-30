<?php
declare(strict_types=1);
require_once __DIR__ . '/_portal.php';
require_once dirname(__DIR__) . '/api/v1/_phone.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: ./'); exit;
}
riderValidateCsrf((string)($_POST['csrf'] ?? ''));
$identifier = trim((string)($_POST['identifier'] ?? ''));
$password = (string)($_POST['password'] ?? '');
try {
    $pdo = ayooDb();
    $st = $pdo->prepare("SELECT u.id,u.password_hash,u.status FROM users u JOIN riders r ON r.user_id=u.id WHERE u.role='rider' AND (LOWER(u.email)=LOWER(?) OR u.phone IN (?, ?, ?, ?)) LIMIT 1");
    $st->execute([$identifier, ...ayooMobileLoginVariants($identifier)]);
    $user = $st->fetch();
    if (!$user || !password_verify($password, (string)$user['password_hash'])) {
        $error = 'Invalid rider email/phone or password.';
    } elseif ((string)$user['status'] !== 'active') {
        $app = $pdo->prepare("SELECT status FROM partner_applications WHERE user_id=? AND partner_type='rider' LIMIT 1");
        $app->execute([(int)$user['id']]);
        $error = (string)$user['status'] === 'suspended' ? 'This rider account is suspended. Contact AYOO support.' :
            ((string)$app->fetchColumn() === 'rejected' ? 'Your application was rejected. Contact AYOO support.' : 'Your application is pending AYOO admin approval.');
    } else {
        $token = ayooIssueToken($pdo, (int)$user['id']);
        // Revoke only this browser's previous token; Android sessions stay valid.
        if (riderSignedIn()) $pdo->prepare('DELETE FROM api_tokens WHERE token_hash=?')->execute([hash('sha256', (string)$_SESSION['rider_token'])]);
        session_regenerate_id(true);
        $_SESSION['rider_token'] = $token;
        $_SESSION['rider_csrf'] = bin2hex(random_bytes(24));
        header('Location: ./'); exit;
    }
} catch (Throwable $e) {
    $error = 'Unable to sign in right now. Please try again.';
}
$_SESSION['rider_login_error'] = $error;
$_SESSION['rider_identifier'] = $identifier;
header('Location: ./');
