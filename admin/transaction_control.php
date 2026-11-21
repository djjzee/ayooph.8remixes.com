<?php
declare(strict_types=1);
/**
 * AYOO production-only status, no live control surface for mode switching,
 * virtual funds, sandbox transactions or data resets.
 *
 * Payment activation and lock configuration are performed separately during
 * reviewed launch operations, never from this public web route.
 */
require_once __DIR__.'/_stage2.php';
require_once __DIR__.'/_sidebar.php';
$admin=requireAdmin();
if(($admin['admin_level']??'')!=='master'){http_response_code(403);exit('Master Admin access required.');}
$pdo=adminDb();
$activeLive=ayooPaymentMode()==='live';
$productionLocked=ayooEnv('AYOO_PRODUCTION_LOCK','0')==='1';
$hasPublic=str_starts_with(ayooEnv('PAYMONGO_LIVE_PUBLIC_KEY'), 'pk_live_');
$hasSecret=str_starts_with(ayooEnv('PAYMONGO_LIVE_SECRET_KEY'), 'sk_live_');
$hasWebhook=ayooEnv('PAYMONGO_LIVE_WEBHOOK_SECRET')!=='';
$gatewayConfigured=$hasPublic&&$hasSecret&&$hasWebhook;
header('Cache-Control: no-store, private');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Production Status · AYOO Admin</title><link rel="stylesheet" href="assets/admin.css?v=28">
<style>.prod-shell{max-width:960px;margin:0 auto;padding-bottom:40px}.prod-card{border:1px solid #98a2b355;border-radius:16px;padding:22px;margin-top:16px}.prod-card h2{margin:0 0 14px}.prod-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px}.prod-stat{padding:16px;border-radius:12px;background:#f3f4f6;color:#202939}.prod-stat strong{display:block;font-size:17px;margin-top:8px}.prod-ok{color:#087443}.prod-alert{color:#b42318}.prod-warning{padding:16px;border-left:4px solid #d92d20;margin-top:18px;background:#fff4ed;color:#7a271a}.prod-note{line-height:1.6;color:#667085}</style></head><body><div class="app-shell">
<?=adminSidebar($admin,'transactioncontrol',[],adminRbacReady($pdo))?>
<div class="sidebar-scrim" data-menu-close></div>
<main class="main ayoo-main prod-shell"><header class="panel-head">
<div><span class="eyebrow">MASTER ADMIN</span><h1>AYOO LIVE PRODUCTION</h1>
<p>Production payment configuration is read-only here. Orders, financial records, COD and accounts are never reset from this page.</p></div>
<a class="btn ghost" href="index.php">Dashboard</a></header>
<section class="panel prod-card"><h2>Live readiness</h2>
<div class="prod-grid">
<div class="prod-stat"><small>Payment acceptance</small><strong class="<?=$activeLive?'prod-ok':'prod-alert'?>"><?=$activeLive?'LIVE ENABLED':'ACTIVATION REQUIRED'?></strong></div>
<div class="prod-stat"><small>PayMongo credentials</small><strong class="<?=$gatewayConfigured?'prod-ok':'prod-alert'?>"><?=$gatewayConfigured?'CONFIGURED':'INCOMPLETE'?></strong></div>
<div class="prod-stat"><small>Production lock</small><strong class="<?=$productionLocked?'prod-ok':'prod-alert'?>"><?=$productionLocked?'ON':'NOT ENABLED'?></strong></div>
</div>
<?php if(!$activeLive||!$gatewayConfigured||!$productionLocked):?>
<p class="prod-warning" role="alert"><strong>Not fully activated.</strong> Do not accept real-money orders until the existing financial ledger is reconciled, the PayMongo live webhook has been verified and the server-side production lock is enabled. This screen cannot enable payments.</p>
<?php else:?>
<p class="prod-note"><strong>Configuration checks passed.</strong> Confirm payment webhooks, refunds, COD settlements and merchant payout restrictions with a controlled real-money transaction before public rollout.</p>
<?php endif;?>
<p class="prod-note">Live transactions, wallet balances and remittance histories remain under their existing security and reconciliation policies. No reset, fake-money or payment-environment switch is available on this production Admin.</p>
</section>
</main></div><script src="assets/admin.js?v=24"></script></body></html>
