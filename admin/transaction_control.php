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
// Read-only counts: switching must never delete or archive either history.
$historyByMode=['test'=>0,'live'=>0,'unclassified'=>0];
foreach(['orders','pabili_requests','pharmacy_requests'] as $table){
    try{
        $q=$pdo->query("SELECT financial_livemode mode_key,COUNT(*) total FROM `$table` GROUP BY financial_livemode");
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $record){
            $key=$record['mode_key']===null?'unclassified':((int)$record['mode_key']===1?'live':'test');
            $historyByMode[$key]+=(int)$record['total'];
        }
    }catch(Throwable $ignored){$historyByMode['unclassified']++;}
}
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
<button type="button" class="tc-mode-btn <?=$mode==='test'?'selected':''?>" data-set-mode="test" aria-pressed="<?=$mode==='test'?'true':'false'?>" <?=$mode==='test'?'disabled':''?>>
<span>Sandbox Mode</span><small>TEST payments only</small>
</button>
<button type="button" class="tc-mode-btn <?=$mode==='live'?'selected':''?>" data-set-mode="live" aria-pressed="<?=$mode==='live'?'true':'false'?>" <?=$mode==='live'?'disabled':''?>>
<span>Live Mode</span><small>Real customer payments</small>
</button>
</div>
<p class="tc-mode-state">Currently active: <strong><?=$mode==='test'?'SANDBOX (TEST)':'LIVE (REAL MONEY)'?></strong></p>
<p class="muted">Saved records (never deleted by switching): TEST <strong><?=number_format($historyByMode['test'])?></strong> transaction(s) · LIVE <strong><?=number_format($historyByMode['live'])?></strong> transaction(s).</p>
<?php if($historyByMode['unclassified']>0):?><p class="muted" role="alert">There are <?=number_format($historyByMode['unclassified'])?> legacy or unreadable financial-mode records. Finance must classify them before they can be shown in either environment.</p><?php endif;?>
<p class="muted">Switching changes which payment environment is active and which transaction history is visible. The other environment is preserved unchanged. LIVE starts with zero orders when no LIVE orders have ever been created, and returning to LIVE restores previous LIVE records. Switching does not run Reset Sandbox Data or bypass PayMongo verification. Unfinished LIVE money transfers still require reconciliation before returning to TEST.</p>
</section>
<section class="panel tc-simple-fund">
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
<section class="panel tc-simple-reset">
<h2>Reset Sandbox Data</h2>
<p>Clear TEST orders, earnings, payments and balances, with an automatic database-table backup. Accounts, stores and products stay. LIVE transactions are never intentionally selected for deletion.</p>
<button type="button" class="btn danger" data-open-reset="test">Reset Sandbox Data</button>
</section>
<section class="panel tc-progress" id="progressPanel" hidden>
<div class="tc-progress-head"><h2 id="progressTitle">Preparing sandbox reset</h2><strong id="progressNumber">0%</strong></div>
<div class="tc-bar"><i id="progressBar"></i></div>
<ol id="progressSteps">
<li>Safety checks / maintenance lock</li>
<li>Back up TEST orders</li>
<li>Back up financial records</li>
<li>Clear TEST settlements and COD</li>
<li>Clear TEST payments</li>
<li>Clear TEST delivery history</li>
<li>Clear TEST orders</li>
<li>Reset TEST COD allocation</li>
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
<h2 id="dialogTitle">Reset Sandbox Data?</h2>
<p id="dialogText">Delete TEST transactions, orders, earnings and balances only. Any pending PayMongo TEST payment intent will be checked and cancelled only if the provider confirms that cancellation is safe. Processing or LIVE payments will block the reset. This cannot be undone without restoring the database backup.</p>
<label class="tc-ack"><input id="resetAck" type="checkbox"> I understand this deletes TEST transaction data.</label>
<label>Admin password <input id="resetPassword" type="password" autocomplete="current-password" required></label>
<div class="tc-countdown" id="countdownText"></div>
<button type="button" class="btn danger" id="startReset" disabled>Confirm sandbox reset</button>
</form>
</dialog>
</main></div>
<script src="assets/admin.js?v=24"></script>
<script src="assets/transaction-control.js?v=5"></script>
</body></html>
