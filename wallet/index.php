<?php
declare(strict_types=1);
require_once __DIR__ . '/_web.php';
require_once dirname(__DIR__) . '/api/v1/_phase6_settlement.php';
header('Content-Type: text/html; charset=utf-8');

$user = walletWebUser();
$settlementTestMode = $user && in_array((string)$user['role'], ['vendor','rider'], true) && ayooP6Enabled();
$error = (string) ($_SESSION['wallet_error'] ?? '');
unset($_SESSION['wallet_error']);

$backUrl = '../';
if ($user) {
    $backUrl = match ($user['role']) {
        'rider' => '../rider/',
        'vendor' => '../vendor/',
        default => '../',
    };
}

// Server-delivered assets: avoids broken CSS/JS when local Apache rewrite rules,
// static-file routing, or asset paths fail for the /wallet/ subdirectory.
$walletStyles = @file_get_contents(__DIR__ . '/wallet.css');
$walletScript = @file_get_contents(__DIR__ . '/wallet.js');
$walletLogo = @file_get_contents(__DIR__ . '/brand-logo.webp');
$walletLogoData = is_string($walletLogo) && $walletLogo !== ''
    ? 'data:image/webp;base64,' . base64_encode($walletLogo)
    : '';
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#8723ca">
    <title>AYOO Pay | Your AYOO Wallet</title>
    <?php if (is_string($walletStyles) && $walletStyles !== ''): ?>
    <style><?= str_ireplace('</style', '<\/style', $walletStyles) ?></style>
    <?php endif; ?>
</head>
<body class="<?= $user ? 'wallet-role-' . walletH((string)$user['role']) : 'wallet-guest' ?>">
    <main class="wallet-shell">
        <header class="wallet-header">
            <a class="wallet-brand" href="../" aria-label="AYOO home">
                <?php if ($walletLogoData !== ''): ?>
                    <img src="<?= walletH($walletLogoData) ?>" alt="AYOO" width="62" height="62">
                <?php else: ?>
                    <strong>AYOO</strong>
                <?php endif; ?>
                <span>PAY</span>
            </a>
            <a class="wallet-back" href="<?= walletH($backUrl) ?>">← Back to AYOO</a>
        </header>

        <section class="wallet-intro" aria-labelledby="walletTitle">
            <div class="wallet-intro-row">
                <div>
                    <span class="eyebrow">YOUR MONEY, YOUR NEXT MOVE</span>
                    <h1 id="walletTitle">AYOO <span>Pay</span></h1>
                    <p class="muted">Top up, pay and manage your earnings in one place.</p>
                </div>
                <?php if ($user): ?>
                <form method="post" action="logout.php" class="wallet-logout">
                    <input type="hidden" name="csrf" value="<?= walletH((string) $_SESSION['wallet_csrf']) ?>">
                    <button class="text-button" type="submit">Sign out</button>
                </form>
                <?php endif; ?>
            </div>
        </section>

        <div class="notice error" id="walletNotice" role="status" aria-live="polite" <?= $error === '' ? 'hidden' : '' ?>><?= walletH($error) ?></div>

        <?php if (!$user): ?>
            <section class="panel wallet-empty">
                <h2>Open your wallet from your AYOO account</h2>
                <p class="muted">Sign in to your Customer, Vendor or Rider account, then choose AYOO Pay.</p>
                <div class="wallet-entry-links">
                    <a class="secondary" href="../">Customer</a>
                    <a class="secondary" href="../vendor/login.php">Vendor</a>
                    <a class="secondary" href="../rider/">Rider</a>
                </div>
            </section>
        <?php else: ?>
            <section class="wallet-balance" aria-label="Wallet balance">
                <div class="wallet-balance-top">
                    <span><?= walletH(ucfirst((string) $user['role'])) ?> wallet</span>
                    <span class="wallet-active">AYOO Pay</span>
                </div>
                <span class="wallet-balance-label">Available balance</span>
                <strong id="walletBalance" aria-live="polite">Loading…</strong>
                <span class="wallet-owner"><?= walletH((string) $user['name']) ?></span>
                <div class="wallet-balance-foot">
                    <div>
                        <span id="walletReserved"></span>
                        <small>Transaction fees paid by AYOO · ₱0 charged to you</small>
                    </div>
                    <button class="wallet-refresh" type="button" id="walletRefresh">↻ Refresh</button>
                </div>
            </section>

            <div class="wallet-actions">
                <form id="topupForm" class="panel stack">
                    <div class="panel-title">
                        <span class="panel-icon">+</span>
                        <div>
                            <h2>Top up your wallet</h2>
                            <p>Add funds to your AYOO Pay balance</p>
                        </div>
                    </div>
                    <label for="topupAmount">Amount (₱)
                        <input id="topupAmount" name="amount" type="number" inputmode="decimal" min="20" max="50000" step="0.01" required placeholder="500.00">
                    </label>
                    <label for="topupMethods">Pay with
                        <select name="payment_method" id="topupMethods" required>
                            <option value="">Loading activated methods…</option>
                        </select>
                    </label>
                    <p class="muted wallet-fineprint">The full top-up amount is added once payment provider confirms your payment.</p>
                    <button class="primary" type="submit" id="topupButton" disabled>Continue to payment provider →</button>
                </form>

                <?php if (in_array($user['role'], ['vendor', 'rider'], true) && !$settlementTestMode): ?>
                    <form id="withdrawForm" class="panel stack">
                        <div class="panel-title">
                            <span class="panel-icon">↗</span>
                            <div>
                                <h2>Withdraw to your account</h2>
                                <p>Move your available earnings</p>
                            </div>
                        </div>
                        <label for="withdrawInstitutions">Bank or e-wallet
                            <select id="withdrawInstitutions" required><option value="">Loading available accounts…</option></select>
                        </label>
                        <label for="withdrawAccountName">Account holder's name
                            <input id="withdrawAccountName" name="account_name" maxlength="160" autocomplete="name" required>
                        </label>
                        <label for="withdrawAccountNumber">Account number / mobile number
                            <input id="withdrawAccountNumber" name="account_number" maxlength="96" autocomplete="off" required>
                        </label>
                        <label for="withdrawAmount">Amount (₱)
                            <input id="withdrawAmount" name="amount" type="number" inputmode="decimal" min="500" step="0.01" required placeholder="500.00">
                        </label>
                        <label for="withdrawPassword">Confirm AYOO password
                            <input id="withdrawPassword" name="password" type="password" autocomplete="current-password" required>
                        </label>
                        <p class="muted wallet-fineprint">The amount is reserved until AYOO reviews and sends your withdrawal through payment provider. AYOO pays the transfer fee.</p>
                        <button class="primary" type="submit" id="withdrawButton" disabled>Request withdrawal →</button>
                    </form>
                <?php elseif (in_array($user['role'], ['vendor', 'rider'], true)): ?>
                    <section class="panel wallet-pay-panel">
                        <div class="panel-title">
                            <span class="panel-icon">₱</span>
                            <div><h2>Earnings and payouts</h2><p>Managed in your <?= walletH((string)$user['role']) ?> portal</p></div>
                        </div>
                        <p class="muted">Your wallet remains available for balance and transaction history. In TEST settlement mode, payout requests stay in the portal so they cannot be mistaken for a real transfer.</p>
                        <a class="secondary wallet-explore" href="<?= walletH($backUrl) ?>">Return to <?= walletH(ucfirst((string)$user['role'])) ?> portal →</a>
                    </section>
                <?php else: ?>
                    <section class="panel wallet-pay-panel">
                        <div class="panel-title">
                            <span class="panel-icon">✓</span>
                            <div><h2>Pay with AYOO Pay</h2><p>Simple, secure checkout</p></div>
                        </div>
                        <p class="muted">Choose AYOO Pay at checkout. Your wallet balance pays for your order, and cancelled wallet orders are refunded here.</p>
                        <a class="secondary wallet-explore" href="../">Explore AYOO →</a>
                    </section>
                <?php endif; ?>
            </div>

            <section class="panel wallet-history-panel">
                <div class="panel-title"><div><h2>Wallet activity</h2><p>Your recent wallet transactions</p></div></div>
                <div id="walletActivity" class="table-wrap" aria-live="polite"><p class="muted">Loading activity…</p></div>
            </section>
            <section class="panel wallet-history-panel">
                <div class="panel-title"><div><h2>Top-ups</h2><p>Recent deposits and payment status</p></div></div>
                <div id="walletTopups" class="table-wrap" aria-live="polite"><p class="muted">Loading top-ups…</p></div>
            </section>
            <?php if (in_array($user['role'], ['vendor', 'rider'], true) && !$settlementTestMode): ?>
                <section class="panel wallet-history-panel">
                    <div class="panel-title"><div><h2>Withdrawals</h2><p>Withdrawal requests and transfer status</p></div></div>
                    <div id="walletWithdrawals" class="table-wrap" aria-live="polite"><p class="muted">Loading withdrawals…</p></div>
                </section>
            <?php endif; ?>
            <script>
                window.AYOO_WALLET = <?= json_encode([
                    'csrf' => $_SESSION['wallet_csrf'],
                    'environment' => ayooEnvironmentMode(),
                    'role' => $user['role'],
                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                <?php if (is_string($walletScript) && $walletScript !== ''): ?>
                    <?= str_ireplace('</script', '<\/script', $walletScript) ?>
                <?php else: ?>
                    document.getElementById('walletNotice').hidden = false;
                    document.getElementById('walletNotice').textContent = 'Wallet script missing. Please redeploy the wallet patch files.';
                    document.getElementById('walletBalance').textContent = 'Unavailable';
                <?php endif; ?>
            </script>
        <?php endif; ?>
        <footer class="wallet-footer">AYOO Pay · Secure payments powered by payment provider</footer>
    </main>
</body>
</html>
