<?php
declare(strict_types=1);
require_once __DIR__.'/_admin.php';
require_once dirname(__DIR__).'/config/private_calls.php';
$actor=requireAdmin();
if(($actor['admin_level']??'')!=='master'){http_response_code(403);exit('Master Admin is required to change internet call settings.');}
header('Cache-Control: no-store');
$db=adminDb();$error=null;$notice=null;
$required=['ayoo_calls','ayoo_call_locks','ayoo_call_signals','ayoo_call_qa_bookings','ayoo_private_contact_audit'];$missing=[];
foreach($required as $table)if(!adminTableExists($db,$table))$missing[]=$table;
if(!adminRbacReady($db))$missing[]='Admin RBAC';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    verifyCsrf();
    try{
        $enabled=isset($_POST['enabled']);$qa=($_POST['mode']??'qa')==='qa';
        $ids=is_array($_POST['qa_ids']??null)?array_values(array_unique(array_map('intval',$_POST['qa_ids']))):[];
        // Include the saving Master Admin so they can create and call the QA pair.
        if($qa)$ids[]=(int)$actor['id'];
        if($enabled && $missing)throw new RuntimeException('Import the original AYOO online calling SQL patch first. Missing: '.implode(', ',$missing));
        if(count($ids)>100)throw new RuntimeException('Select at most 100 test accounts.');
        foreach($ids as $id){$q=$db->prepare("SELECT role FROM users WHERE id=? AND status='active' AND role IN ('admin','customer','rider')");$q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeException('A selected test account is no longer active. Refresh and select again.');}
        if($enabled && $qa && count(array_unique($ids))<2)throw new RuntimeException('Select a Customer or Rider test account. Your Master Admin is included automatically.');
        ayooSaveCallSettings($enabled,$qa,$ids,(int)$actor['id']);$notice='Internet call settings saved. Reopen the call screen in the website or app.';
    }catch(Throwable $e){$error=$e instanceof RuntimeException?$e->getMessage():'Unable to save call settings.';}
}
$enabled=ayooCallSetting('AYOO_CALLS_ENABLED','0')==='1';$qa=ayooCallSetting('AYOO_CALLS_QA_ONLY','1')==='1';
$selected=array_map('intval',explode(',',ayooCallSetting('AYOO_CALLS_QA_USER_IDS','')));
$search=trim(substr((string)($_GET['q']??''),0,80));
$q=$db->prepare("SELECT id,name,role FROM users WHERE status='active' AND role IN ('customer','rider','admin') AND (name LIKE ? OR CAST(id AS CHAR)=?) ORDER BY role,name LIMIT 100");$q->execute(['%'.$search.'%',$search]);$accounts=$q->fetchAll(PDO::FETCH_ASSOC);
// Preserve selected accounts not present in the current search page.
$shown=array_map('intval',array_column($accounts,'id'));$extra=array_diff(array_filter($selected),$shown);
if($extra){$marks=implode(',',array_fill(0,count($extra),'?'));$q=$db->prepare("SELECT id,name,role FROM users WHERE id IN ({$marks}) AND status='active' AND role IN ('customer','rider','admin')");$q->execute(array_values($extra));$accounts=array_merge($accounts,$q->fetchAll(PDO::FETCH_ASSOC));}
$turnReady=ayooEnv('AYOO_TURN_URLS','')!=='' && ayooEnv('AYOO_TURN_SECRET','')!=='';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AYOO Internet Call Setup</title><link rel="stylesheet" href="assets/admin.css"><style>main{max-width:820px;margin:30px auto;padding:24px}label{display:block;margin:16px 0}input,select,button{font:inherit;padding:10px}select{width:100%}.accounts{max-height:340px;overflow:auto;border:1px solid #ddd;padding:12px}.accounts label{margin:0;padding:10px}.notice{padding:12px;margin:16px 0}.error{background:#fee;color:#74242b}.ok{background:#e8f7ef;color:#16583c}</style></head><body><main class="panel"><a href="calls.php">← AYOO Internet Call</a><h1>Internet Call Setup</h1><p>Master Admin controls for Customer/Rider and outgoing Admin internet calls.</p><p><strong>Current status: <?=$enabled?'Enabled':'Disabled'?></strong> · <?=$qa?'Private QA accounts only':'Eligible active accounts'?></p>
<?php if($notice):?><p class="notice ok" role="status"><?=e($notice)?></p><?php endif;?><?php if($error):?><p class="notice error" role="alert"><?=e($error)?></p><?php endif;?>
<?php if($missing):?><p class="notice error">Apply the original calling SQL migration before enabling calls. Missing: <?=e(implode(', ',$missing))?>.</p><?php endif;?>
<p>TURN relay: <?=$turnReady?'Configured; real-device connectivity still needs testing.':'Not configured — direct-connection testing only.'?> Firebase sending uses the existing <a href="push_setup.php">Push Setup</a>.</p>
<form method="get"><label>Find test accounts by name or internal user ID <input name="q" value="<?=e($search)?>"></label><button type="submit">Search accounts</button></form>
<form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><label><input type="checkbox" name="enabled" <?=$enabled?'checked':''?>> Enable internet calling</label><label>Who may use calling?<select name="mode"><option value="qa" <?=$qa?'selected':''?>>Private QA — selected accounts only</option><option value="eligible" <?=!$qa?'selected':''?>>Eligible active accounts — normal booking rules apply</option></select></label><p>For private testing, select the Customer and Rider below. Your Master Admin account is included automatically. Only names, roles and internal IDs are shown.</p><div class="accounts"><?php foreach($accounts as $account):?><label><input type="checkbox" name="qa_ids[]" value="<?=(int)$account['id']?>" <?=in_array((int)$account['id'],$selected,true)?'checked':''?>> <?=e($account['name'])?> · <?=e(ucfirst($account['role']))?> · User ID <?=(int)$account['id']?></label><?php endforeach;?></div><p>Save first, then open <a href="calls.php">AYOO Internet Call</a> to create a two-hour private QA context or call a selected recipient.</p><button class="btn primary" type="submit">Save call settings</button></form><p>Calling activation is separate from payment provider TEST/LIVE. This page does not change payment settings or create financial transactions. Customer/Rider → Admin calls remain prohibited in both modes.</p><p>Settings are saved privately on this server and take precedence over the three matching call activation/QA environment values. TURN secrets remain in the server environment.</p></main></body></html>
