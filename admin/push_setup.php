<?php
declare(strict_types=1);
require_once __DIR__.'/_admin.php';
require_once dirname(__DIR__).'/config/customer_push_fcm.php';
$admin=requireAdmin();
if(($admin['admin_level']??'')!=='master'){http_response_code(403);exit('Only the Master Admin can configure Firebase server credentials and database setup.');}
header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
$db=adminDb();$error=null;$notice=null;$firebaseProject=ayooEnv('FIREBASE_PROJECT_ID','ayoo-8b9b7');
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    verifyCsrf();$action=(string)($_POST['action']??'');
    try {
        if($action==='install') {
            ayooPushInstallSchema($db);$notice='Push database installed and verified. Existing orders and payments were preserved.';
        } elseif($action==='credential') {
            throw new RuntimeException('Manage Firebase credentials in the API & Integration Center. This setup page keeps notification database, authentication checks and worker controls.');
        } elseif($action==='verify') {
            ayooPushAccessToken();$notice='Google accepted the service-account signature and issued an OAuth access token. Send a test push next to verify FCM delivery permission and the device.';
        } elseif($action==='cron') {
            if(!ayooPushSchemaStatus($db)['ready'])throw new RuntimeException('Install the notification database first.');
            ayooPushCredentials();ayooPushInstallCron();
            $notice='Background worker installed once per minute. Existing hosting cron jobs were preserved. Refresh after the first minute to check its heartbeat.';
        } else throw new InvalidArgumentException('Unknown setup action.');
    } catch(Throwable $e) {
        error_log('[AYOO push setup] '.get_class($e));
        $error=$e instanceof PDOException?'Database installation could not finish. Check hosting CREATE/TRIGGER permissions and earlier AYOO migrations. You can retry this additive installer after resolving the error.':$e->getMessage();
    }
}
$schema=ayooPushSchemaStatus($db);$keyReady=false;$keyMessage='Server service-account key is not configured.';
try{ayooPushCredentials();$keyReady=true;$keyMessage='Valid service-account credential for the configured Firebase project is available.';}catch(Throwable $e){$keyMessage=$e->getMessage();}
$requirements=[];foreach(['pdo_mysql','curl','openssl','mbstring','json'] as $extension)$requirements[$extension]=extension_loaded($extension);
$settings=[];$devices=[];$riderDevices=[];
if($schema['ready']) {
    $settings=$db->query('SELECT setting_key,setting_value FROM push_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    $devices=$db->query("SELECT d.customer_id,COUNT(*) AS devices,SUM(d.permission_granted) AS permission_enabled FROM customer_push_devices d JOIN api_tokens t ON t.id=d.api_token_id AND t.user_id=d.customer_id WHERE d.active=1 AND t.expires_at>NOW() GROUP BY d.customer_id ORDER BY d.customer_id DESC LIMIT 20")->fetchAll();
    $riderDevices=$db->query("SELECT d.rider_user_id,COUNT(*) AS devices,SUM(d.permission_granted) AS permission_enabled FROM rider_push_devices d JOIN api_tokens t ON t.id=d.api_token_id AND t.user_id=d.rider_user_id WHERE d.active=1 AND t.expires_at>NOW() GROUP BY d.rider_user_id ORDER BY d.rider_user_id DESC LIMIT 20")->fetchAll();
}
$cron=ayooPushCronCommand();
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Push Setup · AYOO</title><link rel="stylesheet" href="assets/admin.css?v=7"><style>.setup{max-width:960px;margin:auto;padding:24px}.setup article{border:1px solid #ddd;border-radius:12px;padding:20px;margin:18px 0}.setup p{line-height:1.6}.setup code{display:block;white-space:pre-wrap;overflow-wrap:anywhere;padding:14px;background:#f4f4f8;color:#202134}.setup button{padding:12px;margin:8px 0}.setup input{padding:12px;max-width:100%}.setup .alert{padding:14px;border:1px solid #c000c8}</style></head><body><main class="setup"><a href="command_center.php">← Command Center</a><h1>AYOO Customer & Rider Push Setup</h1><p>Project <strong><?=e($firebaseProject)?></strong> · Rider package <strong>com.jcdevstudio.ayooriderapp.ui</strong> · Environment <strong><?=e(ayooEnvironmentMode())?></strong></p>
<?php if($error):?><p class="alert" role="alert"><?=e($error)?></p><?php endif;?><?php if($notice):?><p class="alert" role="status"><?=e($notice)?></p><?php endif;?>
<article><h2>1. Install notification database</h2><p><?=$schema['ready']?'Ready: all notification tables and both order/chat event triggers are installed.':'Hindi pa kumpleto ang push database. Pindutin ang Install para awtomatikong idagdag ang notification tables at triggers.'?></p><p>Selected database: <strong><?=e((string)$db->query('SELECT DATABASE()')->fetchColumn())?></strong>. Additive installation ito; hindi nito nire-reset ang existing orders, customers, wallets, o payments. Magtago ng database backup bago mag-install ng website updates.</p>
<form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><button name="action" value="install"><?=$schema['ready']?'Verify database setup':'Install / repair notification database'?></button></form>
<?php foreach($requirements as $extension=>$ready):?><p><?=e($extension)?>: <?=$ready?'available':'MISSING — enable this PHP extension in hosting'?></p><?php endforeach;?></article>
<article><h2>2. Connect Firebase server sending</h2><p><?=e($keyMessage)?></p><p>Ang <strong>google-services.json</strong> ay para sa Android app. Kailangan ng ibang JSON para makapag-send ang PHP server.</p><ol><li>Open <a href="https://console.firebase.google.com/project/<?=e(rawurlencode($firebaseProject))?>/settings/serviceaccounts/adminsdk" target="_blank" rel="noopener noreferrer">AYOO Firebase → Service accounts</a> and sign in to the account that owns the project.</li><li>Click <strong>Generate new private key</strong>, then download the JSON. Keep this file private.</li><li>Open Integration Center and paste the complete JSON into Firebase Admin service-account JSON. The encrypted store validates the key and project.</li></ol>
<p><a class="btn primary" href="integrations.php">Manage Firebase keys in Integration Center</a></p>
<form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><button name="action" value="verify" <?=$keyReady?'':'disabled'?>>Check Google authentication</button></form>
<p>Private keys are never shown on this page or included in the downloadable website patch. Existing environment-configured credentials continue to work.</p></article>
<article><h2>3. Enable the background worker</h2><form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><button name="action" value="cron" <?=($schema['ready']&&$keyReady)?'':'disabled'?>>Install background worker automatically</button></form><p>Kung hindi pinapayagan ng hosting ang automatic setup: sa cPanel, open <strong>Cron Jobs</strong>. Choose <strong>Once per minute (* * * * *)</strong> and paste this exact generated command:</p><code><?=e($cron)?></code><p>The worker automatically follows the Admin-selected TEST/LIVE environment and uses this website's hosting configuration. Scheduled publications and delivery retries run here, separately from normal page requests.</p><p>Last worker completion (UTC): <strong><?=e($settings['last_worker_at']??'Not detected yet')?></strong> · Status: <strong><?=e($settings['worker_status']??'not detected')?></strong></p><p>Refresh this page after the first minute to confirm the worker is running.</p></article>
<article><h2>4. Verify Customer and Rider devices</h2><p>Install the correct APK, sign in, and allow Android notifications. Open <a href="news_push.php">News & Push Notifications</a>, choose Customer or Rider in the test form, and verify one device before enabling that app's delivery switch.</p>
<?php if(!$devices):?><p>No active customer devices registered yet.</p><?php endif;?><?php foreach($devices as $device):?><p>Customer ID <strong><?=(int)$device['customer_id']?></strong> · active devices <?=(int)$device['devices']?> · notifications permitted <?=(int)$device['permission_enabled']?></p><?php endforeach;?><?php if(!$riderDevices):?><p>No active Rider devices registered yet.</p><?php endif;?><?php foreach($riderDevices as $device):?><p>Rider user ID <strong><?=(int)$device['rider_user_id']?></strong> · active devices <?=(int)$device['devices']?> · notifications permitted <?=(int)$device['permission_enabled']?></p><?php endforeach;?></article>
<article><h2>Rider arrival alerts</h2><p>The customer/backend supports 500m and 100m threshold alerts. The current Rider Android app sends coordinates without GPS accuracy and fix time, so proximity pushes remain safely disabled for those uploads. Rider and Vendor Android files were not changed in this customer-only patch.</p></article>
</main></body></html>
