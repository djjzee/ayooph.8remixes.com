<?php
declare(strict_types=1);
require_once __DIR__ . '/_portal.php';
$route = (string)($_GET['route'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$routes = [
    'register' => ['POST', 'rider/auth/register.php', false],
    'cities' => ['GET', 'service-areas.php', false],
    'shared-trip' => ['GET', 'rider/dispatch/trip.php', true],
    'session' => ['GET', 'rider/auth/session.php', true],
    'dashboard' => ['GET', 'rider/dashboard.php', true],
    'profile' => ['GET,POST', 'rider/profile/index.php', true],
    'finance' => ['GET', 'rider/finance/index.php', true],
    'cod' => ['GET', 'rider/finance/cod.php', true],
    'payout' => ['POST', 'rider/finance/payout.php', true],
    'remittance' => ['POST', 'rider/finance/remittance.php', true],
    'online' => ['POST', 'rider/status/toggle.php', true],
    'location' => ['POST', 'rider/location/update.php', true],
    'messages' => ['GET,POST', 'orders/messages.php', true],
];
foreach (['orders', 'pabili', 'pharmacy'] as $service) {
    foreach (['index', 'available', 'accept', 'decline', 'arrived', 'status'] as $action) {
        $routes[$service . '/' . $action] = [in_array($action, ['index', 'available'], true) ? 'GET' : 'POST', 'rider/' . $service . '/' . $action . '.php', true];
    }
    $routes[$service . '/release'] = ['POST', 'rider/' . $service . '/' . ($service === 'orders' ? 'cancel' : 'release') . '.php', true];
}
$routes['pabili/purchase'] = ['POST', 'rider/pabili/purchase.php', true];
if (!isset($routes[$route])) ayooJson(['success' => false, 'message' => 'Unknown portal action.'], 404);
[$methods, $script, $needsLogin] = $routes[$route];
if (!in_array($method, explode(',', $methods), true)) ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
if ($method === 'POST') riderValidateCsrf((string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if ($needsLogin && !riderSignedIn()) ayooJson(['success' => false, 'message' => 'Please sign in.'], 401);
if ($route === 'cities') $_GET['role'] = 'rider';
$_SERVER['HTTP_AUTHORIZATION'] = $needsLogin ? 'Bearer ' . (string)$_SESSION['rider_token'] : '';
$_SERVER['HTTP_X_AYOO_SHARED_TRIP']=($_SERVER['HTTP_X_AYOO_SHARED_TRIP']??'')==='1'?'1':'0';
session_write_close();
require dirname(__DIR__) . '/api/v1/' . $script;
