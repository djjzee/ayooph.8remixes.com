<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/environment.php';
require_once __DIR__.'/_rider_online_session.php';
$ayooRequestEnvironment = ayooEnvironmentMode();
header('Content-Type: application/json; charset=utf-8');
header('X-AYOO-Environment: ' . $ayooRequestEnvironment);
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
$ayooOrigin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
$ayooAllowedOrigins = array_values(array_filter(array_unique(array_map(
    static fn(string $origin): string => rtrim(trim($origin), '/'),
    array_merge(
        [ayooEnv('APP_URL'), ayooEnv('AYOO_LIVE_APP_URL', 'https://ayooph.8remixes.com')],
        preg_split('/\s*,\s*/', ayooEnv('AYOO_CORS_ALLOWED_ORIGINS'), -1, PREG_SPLIT_NO_EMPTY) ?: []
    )
))));
if ($ayooOrigin !== '' && in_array(rtrim($ayooOrigin, '/'), $ayooAllowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $ayooOrigin);
    header('Vary: Origin');
}
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-AYOO-Environment, X-AYOO-Shared-Trip');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function ayooJson(array $payload, int $status = 200): never
{
    require_once __DIR__ . '/_contact_privacy.php';
    $payload = ayooSerializePrivateContacts($payload);
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$ayooExpectedEnvironment = strtolower(trim((string)($_SERVER['HTTP_X_AYOO_ENVIRONMENT'] ?? '')));
if ($ayooExpectedEnvironment !== '' && in_array($ayooExpectedEnvironment, ['test','live'], true) && $ayooExpectedEnvironment !== $ayooRequestEnvironment) {
    ayooJson([
        'success' => false,
        'message' => 'AYOO environment changed. Refresh the page before continuing.',
        'environment_changed' => true,
        'environment' => $ayooRequestEnvironment,
    ], 409);
}

function ayooInput(): array
{
    $raw = file_get_contents('php://input') ?: '';
    if ($raw === '') {
        return $_POST;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        ayooJson(['success' => false, 'message' => 'Invalid JSON body.'], 400);
    }
    return $decoded;
}

function ayooDb(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $pdo = require dirname(__DIR__, 2) . '/config/database.php';
    return $pdo;
}

require_once __DIR__.'/_record_visibility.php';

/** Shared IP/route limiter. It intentionally fails open before migration 042 is installed. */
function ayooApplyApiRateLimit(): void
{
    if (PHP_SAPI === 'cli') return;
    $ip = substr(trim((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown')), 0, 64);
    $route = substr((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), 0, 190);
    $limit = str_contains($route, '/auth/') ? 20 : (preg_match('#/(wallet|finance|payments)/#', $route) ? 60 : 300);
    $window = gmdate('Y-m-d H:i:00');
    $key = hash('sha256', $ip . '|' . $route);
    try {
        $pdo = ayooDb();
        $stmt = $pdo->prepare('INSERT INTO api_rate_limits(bucket_key,route,window_start,request_count) VALUES(?,?,?,1) ON DUPLICATE KEY UPDATE request_count=request_count+1');
        $stmt->execute([$key,$route,$window]);
        $read = $pdo->prepare('SELECT request_count FROM api_rate_limits WHERE bucket_key=? AND window_start=? LIMIT 1');
        $read->execute([$key,$window]);
        if ((int)$read->fetchColumn() > $limit) {
            header('Retry-After: 60');
            ayooJson(['success'=>false,'message'=>'Too many requests. Please wait and try again.'],429);
        }
        if (random_int(1, 500) === 1) $pdo->exec("DELETE FROM api_rate_limits WHERE window_start < UTC_TIMESTAMP() - INTERVAL 1 DAY");
    } catch (Throwable $ignored) {
        // Deployment remains compatible while migration 042 is pending.
    }
}

ayooApplyApiRateLimit();

function ayooBearerToken(): ?string
{
    // Authorization is exposed differently depending on Apache/PHP/FastCGI.
    // Check all common locations so Android Bearer tokens work both locally
    // (Laragon/Apache) and on the live host.
    $candidates = [
        $_SERVER['HTTP_AUTHORIZATION'] ?? null,
        $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null,
        $_SERVER['Authorization'] ?? null,
    ];

    if (function_exists('getallheaders')) {
        $headers = getallheaders();
        if (is_array($headers)) {
            foreach ($headers as $name => $value) {
                if (strcasecmp((string)$name, 'Authorization') === 0) {
                    $candidates[] = (string)$value;
                    break;
                }
            }
        }
    }

    if (function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        if (is_array($headers)) {
            foreach ($headers as $name => $value) {
                if (strcasecmp((string)$name, 'Authorization') === 0) {
                    $candidates[] = (string)$value;
                    break;
                }
            }
        }
    }

    foreach ($candidates as $header) {
        if (!is_string($header) || trim($header) === '') continue;
        if (preg_match('/^Bearer\s+(.+)$/i', trim($header), $m) === 1) {
            $token = trim($m[1]);
            if ($token !== '') return $token;
        }
    }

    return null;
}

function ayooIssueToken(PDO $pdo, int $userId): string
{
    $raw = bin2hex(random_bytes(32));
    $hash = hash('sha256', $raw);
    $stmt = $pdo->prepare('INSERT INTO api_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 DAY))');
    $stmt->execute([$userId, $hash]);
    return $raw;
}


function ayooHasUserProfilePhotoColumn(PDO $pdo): bool
{
    static $hasColumn = null;
    if ($hasColumn !== null) return $hasColumn;
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'profile_photo'");
        $hasColumn = (bool)$stmt->fetch();
    } catch (Throwable $e) {
        $hasColumn = false;
    }
    return $hasColumn;
}

function ayooAuthUser(PDO $pdo): array
{
    $raw = ayooBearerToken();
    if ($raw === null || $raw === '') {
        ayooJson(['success' => false, 'message' => 'Authentication required.'], 401);
    }
    $hash = hash('sha256', $raw);
    $photoSelect = ayooHasUserProfilePhotoColumn($pdo) ? 'u.profile_photo' : 'NULL AS profile_photo';
    $stmt = $pdo->prepare(
        "SELECT u.id, u.role, u.name, u.email, u.phone, {$photoSelect}, u.status, t.id AS token_id
         FROM api_tokens t
         JOIN users u ON u.id = t.user_id
         WHERE t.token_hash = ? AND t.expires_at > NOW() AND u.status = 'active'
         LIMIT 1"
    );
    $stmt->execute([$hash]);
    $user = $stmt->fetch();
    if (!$user) {
        ayooJson(['success' => false, 'message' => 'Session expired. Please log in again.'], 401);
    }
    if (($user['role'] ?? '') === 'customer' && ayooRecordIsDeleted($pdo,'customer',(int)$user['id'])) {
        ayooJson(['success' => false, 'message' => 'This account is no longer available.'], 401);
    }
    if(($user['role']??'')==='rider')ayooRiderRegisterCapabilities($pdo,(int)$user['token_id']);
    return $user;
}

function ayooCustomerPayload(array $user): array
{
    return [
        'id' => (int) $user['id'],
        'name' => (string) $user['name'],
        'email' => $user['email'] !== null ? (string) $user['email'] : null,
        'phone' => $user['phone'] !== null ? (string) $user['phone'] : null,
        'profile_photo' => !empty($user['profile_photo']) ? '/' . ltrim((string)$user['profile_photo'], '/') : null,
    ];
}
