<?php
declare(strict_types=1);

/**
 * Read-only assessment of PayMongo's documented v2 wallet response.
 * A funded wallet is necessary but NEVER sufficient to authorize QR payouts.
 * No DB, network, secret, or payment side effects are allowed here.
 */
function ayooPaymongoWalletPreflightFacts(array $response, string $expectedId): array
{
    if (!preg_match('/^wallet_[A-Za-z0-9]+$/D', $expectedId)) {
        throw new InvalidArgumentException('Configured live Wallet ID is missing or invalid.');
    }
    $wallet = $response['data'] ?? null;
    if (!is_array($wallet) || ($wallet['id'] ?? null) !== $expectedId) {
        throw new RuntimeException('Wallet ID does not match the requested live Wallet.');
    }
    $a = isset($wallet['attributes']) && is_array($wallet['attributes'])
        ? $wallet['attributes'] : $wallet;
    if (($a['livemode'] ?? null) !== true) {
        throw new RuntimeException('PayMongo did not confirm a LIVE Wallet.');
    }
    $available = $a['balance']['available'] ?? $a['available_balance'] ?? null;
    $pending = $a['balance']['pending'] ?? $a['pending_balance'] ?? null;
    if (!is_int($available) || $available < 0) {
        throw new RuntimeException('Wallet available balance is missing or unrecognized.');
    }
    if ($pending !== null && (!is_int($pending) || $pending < 0)) {
        throw new RuntimeException('Wallet pending balance is unrecognized.');
    }
    $status = (string)($a['status'] ?? 'unknown');
    return [
        'check' => 'read_only_live_wallet_preflight',
        'wallet_status' => $status,
        'wallet_activated' => $status === 'activated',
        'available_cents' => $available,
        'pending_cents' => $pending,
        'covers_500_cents_excluding_fees' => $available >= 500,
        'outgoing_qr_contract_verified' => false,
        'rider_app_live_payment_ready' => false,
        'money_moved' => false,
    ];
}
