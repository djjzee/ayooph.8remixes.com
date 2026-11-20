<?php
declare(strict_types=1);

// Run explicitly from trusted server CLI only; never expose as a web endpoint.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__.'/_paymongo_wallet_preflight.php';

try {
    require_once dirname(__DIR__).'/api/v1/browser/payments/_paymongo.php';
    $walletId = (string) ayooEnv('PAYMONGO_LIVE_WALLET_ID', '');
    if (!preg_match('/^wallet_[A-Za-z0-9]+$/D', $walletId)) {
        throw new RuntimeException('PAYMONGO_LIVE_WALLET_ID must be configured on the server.');
    }
    $cfg = ayooPaymongoSettings(true);
    if (($cfg['livemode'] ?? false) !== true) {
        throw new RuntimeException('Live PayMongo configuration not selected.');
    }
    // The ONLY provider operation in this script is a GET. No authorization,
    // reservation, transfer submission, recipient details or ledger writes.
    $response = ayooPaymongoApi('GET', '/v2/wallets/'.rawurlencode($walletId), null, $cfg);
    $facts = ayooPaymongoWalletPreflightFacts($response, $walletId);
    echo json_encode($facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
    // This exit status is ONLY for wallet readiness, never outgoing QR readiness.
    exit($facts['wallet_activated'] && $facts['covers_500_cents_excluding_fees'] ? 0 : 2);
} catch (Throwable $e) {
    // Do not echo provider response, credentials, account/recipient IDs or QR data.
    fwrite(STDERR, "Wallet preflight BLOCKED. Check live Wallet ID, API credentials, provider response and activation privately in PayMongo Dashboard. No money sent.\n");
    exit(2);
}
