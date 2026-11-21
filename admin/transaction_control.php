<?php
declare(strict_types=1);
require_once __DIR__.'/_stage2.php';
require_once __DIR__.'/_sidebar.php';
require_once dirname(__DIR__).'/api/v1/_smart_pabili_test_fund.php';
$admin=requireAdmin();
if(($admin['admin_level']??'')!=='master'){http_response_code(403);exit('Master Admin access required.');}
$pdo=adminDb();
$csrf=csrfToken();
$mode=ayooPaymentMode();
$productionLocked=ayooEnv('AYOO_PRODUCTION_LOCK','0')==='1';
$fundError='';
try {$fund=ayooSpTestFundStatus($pdo);}
catch(Throwable $e){
    $fund=['total_cents'=>0,'spent_cents'=>0,'reserved_cents'=>0,
        'available_cents'=>0,'configured'=>false,'ready'=>false];
    $fundError='Unable to load virtual fund status. Check the database migration.';
}
$fundPhp=static fn(int $cents):string=>'₱'.number_format($cents/100,2,'.',',');
$resumeJob='';
if(adminTableExists($pdo,'ayoo_transaction_reset_jobs')){
    $q=$pdo->prepare("SELECT public_id FROM ayoo_transaction_reset_jobs WHERE actor_user_id=? AND status IN ('queued','running') ORDER BY id DESC LIMIT 1");
    $q->execute([(int)$admin['id']]);
    $resumeJob=(string)($q->fetchColumn()?:'');
}
header('Cache-Control: no-store, private');
header('X-Frame-Options: DENY');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Sandbox / Live · AYOO Admin</title>
<link rel="stylesheet" href="assets/admin.css?v=28">
<link rel="stylesheet" href="assets/transaction-control.css?v=5">
</head>
<body><div class="app-shell">
<?=adminSidebar($admin,'transactioncontrol',[],adminRbacReady($pdo))?>
<div class="sidebar-scrim" data-menu-close></div>
<main class="main ayoo-main tc-shell" data-api="transaction_control_api.php" data-csrf="<?=e($csrf)?>" data-resume-job="<?=e($resumeJob)?>">
<header class="tc-header">
<button class="menu-btn" type="button" data-menu>☰</button>
<div><span class="eyebrow">SUPER ADMIN</span><h1>Sandbox / Live</h1><p>Choose which payment environment AYOO uses for new transactions.</p></div>
<a class="btn ghost" href="index.php">Dashboard</a>
</header>
<section class="panel tc-simple-mode">
<h2>Payment Mode</h2>
<div class="tc-mode-buttons" role="group" aria-label="AYOO payment mode">
<?php if(!$productionLocked):?>
<button type="button" class="tc-mode-btn <?=$mode==='test'?'selected':''?>" data-set-mode="test" aria-pressed="<?=$mode==='test'?'true':'false'?>" <?=$mode==='test'?'disabled':''?>>
<span>Sandbox Mode</span><small>TEST payments only</small>
</button>
<?php endif;?>
<button type="button" class="tc-mode-btn <?=$mode==='live'?'selected':''?>" data-set-mode="live" aria-pressed="<?=$mode==='live'?'true':'false'?>" <?=$mode==='live'?'disabled':''?>>
<span>Live Mode</span><small>Real customer payments</small>
</button>
</div>
<p class="tc-mode-state">Currently active: <strong><?=$mode==='test'?'SANDBOX (TEST)':'LIVE (REAL MONEY)'?></strong></p>
<?php if($productionLocked):?><p class="muted"><strong>LIVE-only production lock is on.</strong> Switching to Sandbox and resetting financial test records are disabled here. Use the separate staging workspace for future feature testing. <a href="database_switch.php">Switch Database</a></p><?php endif;?>
<p class="muted">Switching changes PayMongo payment acceptance for new transactions. It does not erase past orders or bypass payment verification. Live activation needs valid LIVE credentials and server safety checks.</p>
</section>
<section class="panel tc-simple-fund" <?=$productionLocked?'style="display:none"':''?>>
<div class="tc-fund-title"><div><h2>Sandbox Purchase Fund</h2>
<p>Virtual TEST money only — no actual PayMongo deposit.</p></div>
<span class="tc-fund-pill">SANDBOX ONLY</span></div>
<div class="tc-fund-stats">
<div><small>Available</small><strong id="fundAvailable"><?=e($fundPhp((int)$fund['available_cents']))?></strong></div>
<div><small>Reserved</small><strong id="fundReserved"><?=e($fundPhp((int)$fund['reserved_cents']))?></strong></div>
<div><small>Spent</small><strong id="fundSpent"><?=e($fundPhp((int)$fund['spent_cents']))?></strong></div>
</div>
<form id="sandboxFundForm" class="tc-fund-form" autocomplete="off">
<label for="sandboxFundAmount">Virtual starting fund / budget (PHP)</label>
<div class="tc-fund-controls"><input type="text" inputmode="decimal" name="amount"
 id="sandboxFundAmount" placeholder="50000.00"
 value="<?=e($fund['configured']?number_format((int)$fund['total_cents']/100,2,'.',''):'')?>" required
 <?=$mode==='live'||$fundError!==''?'disabled':''?>>
<button type="submit" class="btn primary"
 <?=$mode==='live'||$fundError!==''?'disabled':''?>>Set Sandbox Balance</button></div>
</form>
<?php if($fundError!==''):?><p role="alert" class="muted"><?=e($fundError)?></p><?php elseif(!$fund['ready']):?>
<p class="muted">Install Smart Pabili TEST tables to enable purchase reservations.</p>
<?php elseif(!$fund['configured']):?><p class="muted">No virtual balance set yet. Enter 50000.00 to begin TEST QR purchases.</p>
<?php else:?><p class="muted">Total Sandbox budget: <?=e($fundPhp((int)$fund['total_cents']))?>. Purchases deduct from available money; a page refresh never tops up the fund.</p><?php endif;?>
<?php if($mode==='live'):?><p class="muted">Switch to Sandbox Mode to change virtual funds. LIVE uses a separate verified real PayMongo balance.</p><?php endif;?>
</section>
<section class="panel tc-simple-reset" <?=$productionLocked?'style="display:none"':''?>>
<h2>Reset All TEST Activity</h2>
<p>One reset for TEST orders, rider jobs, COD debts, earnings, payouts, money transfers, top-ups, AYOO Pay balances, and the virtual purchase fund. Registered accounts, profiles, rider verification, vendors, branches and product catalogs stay. <strong>LIVE payments and unclassified money are protected: the reset will stop if they cannot be safely isolated.</strong></p>
<button type="button" class="btn danger" data-open-reset="test">Reset All TEST Activity</button>
</section>
<section class="panel tc-progress" id="progressPanel" hidden>
<div class="tc-progress-head"><h2 id="progressTitle">Preparing TEST financial reset</h2><strong id="progressNumber">0%</strong></div>
<div class="tc-bar"><i id="progressBar"></i></div>
<ol id="progressSteps">
<li>Safety checks / maintenance lock</li>
<li>Back up TEST orders</li>
<li>Back up financial records</li>
<li>Clear TEST earnings, transfers and COD</li>
<li>Clear TEST wallet balances and top-ups</li>
<li>Clear TEST delivery history</li>
<li>Clear TEST orders</li>
<li>Reset virtual TEST money; restore COD credit limit</li>
<li>Verify reset</li>
<li>Restore normal access</li>
</ol>
<p id="progressStatus" role="status"></p>
<p class="tc-backup" id="backupName"></p>
</section>
<dialog id="modeDialog">
<form method="dialog" class="tc-dialog">
<button class="tc-close" value="cancel" aria-label="Close">×</button>
<h2 id="modeDialogTitle">Switch payment mode</h2>
<p id="modeDialogMessage"></p>
<label>Admin password <input id="modePassword" type="password" autocomplete="current-password" required></label>
<div class="tc-dialog-actions">
<button type="button" class="btn ghost" id="cancelMode">Cancel</button>
<button type="button" class="btn primary" id="confirmMode">Confirm switch</button>
</div>
</form>
</dialog>
<dialog id="fundDialog">
<form method="dialog" class="tc-dialog">
<button class="tc-close" value="cancel" aria-label="Close">×</button>
<h2>Set Sandbox Purchase Fund?</h2>
<p id="fundConfirmText">No real money will be sent to PayMongo.</p>
<label>Admin password <input id="fundPassword" type="password" autocomplete="current-password" required></label>
<div class="tc-dialog-actions">
<button type="button" class="btn ghost" id="cancelFund">Cancel</button>
<button type="button" class="btn primary" id="confirmFund">Save virtual balance</button>
</div>
</form>
</dialog>
<dialog id="resetDialog">
<form method="dialog" class="tc-dialog">
<button class="tc-close" value="cancel" aria-label="Close">×</button>
<h2 id="dialogTitle">Reset All TEST Activity?</h2>
<p id="dialogText">Delete all eligible TEST orders, rider jobs, COD debts, earnings, transfers, top-ups, wallet balances and virtual funds. Customer/rider/vendor accounts, verification and products stay. LIVE or ambiguous money, pending store payments and unsafe provider transactions block the reset. Backup tables are created first; restoring deleted data requires a verified database backup.</p>
<label class="tc-ack"><input id="resetAck" type="checkbox"> I understand all eligible TEST transaction and balance data will be deleted, but LIVE money must be preserved.</label>
<label>Admin password <input id="resetPassword" type="password" autocomplete="current-password" required></label>
<div class="tc-countdown" id="countdownText"></div>
<button type="button" class="btn danger" id="startReset" disabled>Confirm TEST activity reset</button>
</form>
</dialog>
</main></div>
<script src="assets/admin.js?v=24"></script>
<script src="assets/transaction-control.js?v=5"></script>
</body></html>
