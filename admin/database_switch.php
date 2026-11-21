<?php
declare(strict_types=1);
/**
 * Read-only environment NAVIGATOR, not a connection switch.
 * Each website must keep independent server-side DB/provider credentials.
 */
require_once __DIR__.'/_stage2.php';
require_once __DIR__.'/_sidebar.php';
$admin=requireAdmin();
if(($admin['admin_level']??'')!=='master'){http_response_code(403);exit('Master Admin only.');}
if(!$isHttps&&!in_array((string)($_SERVER['REMOTE_ADDR']??''),['127.0.0.1','::1'],true)){http_response_code(403);exit('HTTPS required.');}
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
function ayooEnvironmentSwitchUrl(string $raw):?string {
 $raw=trim($raw);if($raw===''||!filter_var($raw,FILTER_VALIDATE_URL))return null;
 $p=parse_url($raw);if(!is_array($p)||strtolower((string)($p['scheme']??''))!=='https')return null;
 foreach(['port','user','pass','query','fragment'] as $part)if(isset($p[$part]))return null;
 $host=strtolower(rtrim((string)($p['host']??''),'.'));
 if($host!=='8remixes.com'&&!str_ends_with($host,'.8remixes.com'))return null;
 if(rtrim((string)($p['path']??''),'/')!=='')return null;
 return 'https://'.$host;
}
$liveBase=ayooEnvironmentSwitchUrl(ayooEnv('AYOO_LIVE_APP_URL','https://ayooph.8remixes.com'))??'https://ayooph.8remixes.com';
$stagingBase=ayooEnvironmentSwitchUrl(ayooEnv('AYOO_STAGING_APP_URL',''));
if($stagingBase===$liveBase)$stagingBase=null;
$currentHost=strtolower((string)parse_url('https://'.(string)($_SERVER['HTTP_HOST']??''),PHP_URL_HOST));
$isLiveHost=$currentHost===parse_url($liveBase,PHP_URL_HOST);
$isStageHost=$stagingBase!==null&&$currentHost===parse_url($stagingBase,PHP_URL_HOST);
$siteRole=$isLiveHost?'LIVE WEBSITE':($isStageHost?'STAGING WEBSITE':'UNVERIFIED WEBSITE');
$paymentMode=ayooPaymentMode();
$productionLocked=ayooEnv('AYOO_PRODUCTION_LOCK','0')==='1';
$accounts=['customer'=>0,'rider'=>0,'vendor'=>0];
$history=['test'=>0,'live'=>0,'unclassified'=>0];
$dbStatus='Unavailable';$issues=[];
$pdo=adminDb();
try {
 $database=(string)($pdo->query('SELECT DATABASE()')->fetchColumn()?:'');
 $dbStatus=$database!==''?'Connected':'No database selected';
 foreach(['orders','pabili_requests','pharmacy_requests'] as $table) {
  if(!adminTableExists($pdo,$table)){$issues[]='Missing financial table: '.$table;continue;}
  // Static table whitelist; no values from HTTP or environment in SQL.
  $q=$pdo->query('SELECT financial_livemode,COUNT(*) n FROM '.$table.' GROUP BY financial_livemode');
  foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
   $k=$r['financial_livemode']===null?'unclassified':((int)$r['financial_livemode']===1?'live':'test');
   $history[$k]+=(int)$r['n'];
  }
 }
 $q=$pdo->query("SELECT role,COUNT(*) n FROM users WHERE role IN('customer','rider','vendor') GROUP BY role");
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)if(isset($accounts[$r['role']]))$accounts[$r['role']]=(int)$r['n'];
} catch(Throwable $exception) {$issues[]='Read-only database summary failed. Review schema before launch.';}
if($history['unclassified']>0)$issues[]='Some financial records have no TEST/LIVE mode tag.';
if($isLiveHost&&$paymentMode!=='live')$issues[]='Incoming PayMongo acceptance is not in LIVE mode.';
if($isLiveHost&&!$productionLocked)$issues[]='Production-only lock is not set on this server.';
if(!$isLiveHost&&!$isStageHost)$issues[]='Website hostname does not match configured environments.';
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Database Environments · AYOO Admin</title><link rel="stylesheet" href="assets/admin.css?v=28">
<style>
.env-shell{max-width:1050px;margin:0 auto;padding-bottom:40px}
.env-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(265px,1fr));gap:18px}
.env-card{border:1px solid #b6bdc755;border-radius:16px;padding:20px}
.env-card p{line-height:1.6}.env-controls{display:flex;gap:12px;margin-top:18px;align-items:center}
.env-status{font-weight:700}.env-stats{display:flex;gap:25px;flex-wrap:wrap}
.env-stats strong{font-size:1.35rem;display:block}.env-stats span{min-width:90px}
.env-list{line-height:1.8;padding-left:22px}.env-muted{opacity:.75}
</style></head><body><div class="app-shell">
<?=adminSidebar($admin,'database_switch',[],adminRbacReady($pdo))?>
<div class="sidebar-scrim" data-menu-close></div>
<main class="main ayoo-main env-shell">
<header class="panel-head"><div><span class="eyebrow">MASTER ADMIN</span>
<h1>Switch Database</h1><p>Open the LIVE or future TEST Admin without changing the database used by customers or riders.</p></div>
<a class="btn ghost" href="index.php">Dashboard</a></header>
<section class="panel"><h2>Current server</h2>
<p class="env-status"><?=e($siteRole)?> · <?=e($dbStatus)?> · PayMongo mode <?=e(strtoupper($paymentMode))?></p>
<div class="env-stats">
<span><small>Customers</small><strong><?=number_format($accounts['customer'])?></strong></span>
<span><small>Riders</small><strong><?=number_format($accounts['rider'])?></strong></span>
<span><small>Vendors</small><strong><?=number_format($accounts['vendor'])?></strong></span>
<span><small>TEST orders</small><strong><?=number_format($history['test'])?></strong></span>
<span><small>LIVE orders</small><strong><?=number_format($history['live'])?></strong></span>
</div>
<?php if($issues):?><h3>Launch checks</h3><ul class="env-list"><?php foreach($issues as $issue):?><li><?=e($issue)?></li><?php endforeach;?></ul><?php endif;?>
</section>
<div class="env-grid">
<section class="env-card"><h2>AYOO LIVE</h2><p>Production database: existing registered customers, riders, vendors and products. Real payments are enabled only after provider verification and financial cleanup.</p>
<p class="env-muted"><?=e($liveBase)?></p><div class="env-controls">
<?php if($isLiveHost):?><strong>Current LIVE website</strong><?php else:?>
<a class="btn primary" href="<?=e($liveBase.'/admin/database_switch.php')?>" rel="noopener noreferrer">Open LIVE Admin</a><?php endif;?></div></section>
<section class="env-card"><h2>AYOO TEST — Later</h2><p>Separate staging website, database and TEST PayMongo keys. Never use the real production database for experiments.</p>
<p class="env-muted"><?=e($stagingBase??'No staging website configured')?></p><div class="env-controls">
<?php if($stagingBase===null):?><span class="env-muted">Not available yet</span>
<?php elseif($isStageHost):?><strong>Current TEST website</strong>
<?php else:?><a class="btn ghost" href="<?=e($stagingBase.'/admin/database_switch.php')?>" rel="noopener noreferrer">Open TEST Admin</a><?php endif;?></div>
</section></div>
<section class="panel"><h2>Important: safe database switching</h2>
<ul class="env-list">
<li>These buttons navigate between separate websites. They do NOT rewrite production MySQL credentials, copy SQL data or move real money.</li>
<li>Keep production account registrations and products. Demo orders, virtual wallet funds and COD records must be independently checked and backed up before any financial reset.</li>
<li>When TEST is created later, configure <code>AYOO_STAGING_APP_URL</code> and a separate server-side database configuration. Sanitize copied personal data and remove live payment keys and sessions.</li>
<li>Once LIVE payment acceptance has been verified, set <code>AYOO_PRODUCTION_LOCK=1</code> on the LIVE server to block returning the payment gateway to TEST.</li>
<li>Actual merchant QR payouts stay disabled until PayMongo outgoing transfer verification is complete.</li>
</ul></section></main></div><script src="assets/admin.js?v=24"></script></body></html>