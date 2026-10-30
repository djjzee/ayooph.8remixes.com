<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/environment.php';
ayooEnvironmentEnableBanner();

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('ayoo_admin_' . ayooEnvironmentMode());
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function adminDb(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $pdo = require dirname(__DIR__) . '/config/database.php';
    return $pdo;
}

function adminTableExists(PDO $pdo, string $table): bool
{
    static $cache = [];
    if (array_key_exists($table, $cache)) return $cache[$table];
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
        $stmt->execute([$table]);
        return $cache[$table] = ((int)$stmt->fetchColumn() > 0);
    } catch (Throwable $e) {
        return $cache[$table] = false;
    }
}

function adminRbacReady(?PDO $pdo = null): bool
{
    $pdo ??= adminDb();
    return adminTableExists($pdo, 'admin_profiles')
        && adminTableExists($pdo, 'admin_roles')
        && adminTableExists($pdo, 'admin_permissions')
        && adminTableExists($pdo, 'admin_role_permissions');
}

function adminUser(): ?array
{
    $id = (int)($_SESSION['ayoo_admin_user_id'] ?? 0);
    if ($id <= 0) return null;

    $pdo = adminDb();
    if (adminRbacReady($pdo)) {
        $stmt = $pdo->prepare(
            "SELECT u.id,u.name,u.email,u.status,
                    ap.admin_level,ap.role_id,ap.title,ap.department,
                    ar.role_key,ar.name AS role_name
             FROM users u
             LEFT JOIN admin_profiles ap ON ap.user_id=u.id
             LEFT JOIN admin_roles ar ON ar.id=ap.role_id
             WHERE u.id=? AND u.role='admin' LIMIT 1"
        );
        $stmt->execute([$id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user || $user['status'] !== 'active' || empty($user['admin_level'])) {
            unset($_SESSION['ayoo_admin_user_id']);
            return null;
        }
        if (($user['admin_level'] ?? '') === 'master') {
            $user['role_name'] = 'Master Admin';
            $user['title'] = $user['title'] ?: 'System Owner';
            $user['department'] = $user['department'] ?: 'Executive Administration';
        } elseif (($user['admin_level'] ?? '') === 'ceo') {
            $user['role_name'] = $user['role_name'] ?: 'CEO Administrator';
            $user['title'] = $user['title'] ?: 'Chief Executive Officer';
            $user['department'] = $user['department'] ?: 'Executive Office';
        }
        return $user;
    }

    // Backward-compatible deployment mode before migration 023 is imported.
    $stmt = $pdo->prepare("SELECT id,name,email,status FROM users WHERE id=? AND role='admin' LIMIT 1");
    $stmt->execute([$id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user || $user['status'] !== 'active') {
        unset($_SESSION['ayoo_admin_user_id']);
        return null;
    }
    $user['admin_level'] = 'master';
    $user['role_id'] = null;
    $user['role_key'] = 'legacy_super_admin';
    $user['role_name'] = 'Legacy Super Admin';
    $user['title'] = 'System Administrator';
    $user['department'] = 'Administration';
    return $user;
}

function requireAdmin(): array
{
    $user = adminUser();
    if (!$user) {
        $next = urlencode($_SERVER['REQUEST_URI'] ?? '/admin/');
        header('Location: login.php?next=' . $next);
        exit;
    }
    return $user;
}

function adminPermissionKeys(int $userId): array
{
    static $cache = [];
    if (isset($cache[$userId])) return $cache[$userId];
    $pdo = adminDb();
    if (!adminRbacReady($pdo)) return $cache[$userId] = ['*'];

    $stmt = $pdo->prepare("SELECT ap.admin_level,ap.role_id FROM admin_profiles ap WHERE ap.user_id=? LIMIT 1");
    $stmt->execute([$userId]);
    $profile = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$profile) return $cache[$userId] = [];
    if (($profile['admin_level'] ?? '') === 'master') return $cache[$userId] = ['*'];

    $roleId = (int)($profile['role_id'] ?? 0);
    if ($roleId <= 0) return $cache[$userId] = [];
    $stmt = $pdo->prepare('SELECT permission_key FROM admin_role_permissions WHERE role_id=? ORDER BY permission_key');
    $stmt->execute([$roleId]);
    return $cache[$userId] = array_values(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
}

function adminHasPermission(string $permission, ?array $user = null): bool
{
    $user ??= adminUser();
    if (!$user) return false;
    if (($user['admin_level'] ?? '') === 'master') return true;
    $keys = adminPermissionKeys((int)$user['id']);
    return in_array('*', $keys, true) || in_array($permission, $keys, true);
}

function requireAdminPermission(string $permission): array
{
    $user = requireAdmin();
    if (adminHasPermission($permission, $user)) return $user;
    http_response_code(403);
    $label = htmlspecialchars($permission, ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Access denied · AYOO Admin</title><link rel="stylesheet" href="assets/admin.css?v=7"></head><body class="login-page"><div class="login-shell"><div class="login-card"><span class="eyebrow">AYOO ADMINISTRATION</span><h2>Access denied</h2><p class="muted">Your office account does not have permission to open this area.</p><p class="muted"><code>' . $label . '</code></p><a class="btn primary" href="index.php">Back to dashboard</a></div></div></body></html>';
    exit;
}

function adminSectionPermission(string $section): string
{
    return match ($section) {
        'dashboard' => 'dashboard.view',
        'applications' => 'applications.view',
        'orders' => 'orders.view',
        'pabili' => 'pabili.view',
        'pharmacy' => 'pharmacy.view',
        'social' => 'social.view',
        'vendors' => 'vendors.view',
        'riders' => 'riders.view',
        'customers' => 'customers.view',
        'products' => 'products.view',
        'trash' => 'audit.view',
        'apps' => 'apps.view',
        'finance' => 'finance.view',
        'payouts' => 'payouts.view',
        'promos' => 'promos.view',
        'reports' => 'reports.view',
        'homecontent' => 'homecontent.view',
        'serviceareas' => 'serviceareas.view',
        'settings' => 'settings.view',
        'audit' => 'audit.view',
        'staff' => 'staff.view',
        'roles' => 'roles.view',
        default => 'dashboard.view',
    };
}

function adminRolePermissionKeys(PDO $pdo, int $roleId): array
{
    if ($roleId <= 0) return [];
    $stmt = $pdo->prepare('SELECT permission_key FROM admin_role_permissions WHERE role_id=? ORDER BY permission_key');
    $stmt->execute([$roleId]);
    return array_values(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
}

function adminCanAssignRole(PDO $pdo, array $actor, int $roleId): bool
{
    if ($roleId <= 0) return false;
    $stmt = $pdo->prepare('SELECT role_key FROM admin_roles WHERE id=? LIMIT 1');
    $stmt->execute([$roleId]);
    $roleKey = (string)($stmt->fetchColumn() ?: '');
    if ($roleKey === '') return false;
    if (($actor['admin_level'] ?? '') === 'master') return true;
    if ($roleKey === 'ceo') return false;

    $actorKeys = adminPermissionKeys((int)$actor['id']);
    if (in_array('*', $actorKeys, true)) return true;
    foreach (adminRolePermissionKeys($pdo, $roleId) as $key) {
        if (!in_array($key, $actorKeys, true)) return false;
    }
    return true;
}

function adminRecordLoginAttempt(?int $userId, string $email, bool $success, string $reason = ''): void
{
    try {
        $pdo = adminDb();
        if (!adminTableExists($pdo, 'admin_login_logs')) return;
        $stmt = $pdo->prepare('INSERT INTO admin_login_logs (admin_user_id,email_attempt,was_successful,failure_reason,ip_address,user_agent) VALUES (?,?,?,?,?,?)');
        $stmt->execute([
            $userId ?: null,
            mb_substr(strtolower(trim($email)), 0, 190),
            $success ? 1 : 0,
            $reason !== '' ? mb_substr($reason, 0, 190) : null,
            mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64),
            mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500),
        ]);
    } catch (Throwable $e) {
        // Login must never fail only because audit logging is unavailable.
    }
}

function adminLevelLabel(string $level): string
{
    return match ($level) {
        'master' => 'Master Admin',
        'ceo' => 'CEO Administrator',
        default => 'Office Staff',
    };
}

function csrfToken(): string
{
    if (empty($_SESSION['ayoo_admin_csrf'])) {
        $_SESSION['ayoo_admin_csrf'] = bin2hex(random_bytes(24));
    }
    return (string)$_SESSION['ayoo_admin_csrf'];
}

function verifyCsrf(): void
{
    $sent = (string)($_POST['csrf'] ?? '');
    $stored = (string)($_SESSION['ayoo_admin_csrf'] ?? '');
    if ($stored === '' || !hash_equals($stored, $sent)) {
        http_response_code(419);
        exit('Invalid or expired request. Please go back and try again.');
    }
}

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function money(float|int|string $value): string
{
    return '₱' . number_format((float)$value, 2);
}

function statusLabel(string $status): string
{
    return ucwords(str_replace('_', ' ', $status));
}

function flash(string $type, string $message): void
{
    $_SESSION['ayoo_admin_flash'] = ['type' => $type, 'message' => $message];
}

function takeFlash(): ?array
{
    $flash = $_SESSION['ayoo_admin_flash'] ?? null;
    unset($_SESSION['ayoo_admin_flash']);
    return is_array($flash) ? $flash : null;
}

function redirectBack(string $fallback = 'index.php'): never
{
    $url = (string)($_POST['return_to'] ?? $_SERVER['HTTP_REFERER'] ?? $fallback);
    if ($url === '' || preg_match('/^https?:\/\//i', $url)) $url = $fallback;
    header('Location: ' . $url);
    exit;
}
