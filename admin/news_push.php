<?php
declare(strict_types=1);
require_once __DIR__.'/_admin.php';
require_once __DIR__.'/_sidebar.php';
require_once dirname(__DIR__).'/api/v1/_customer_push.php';
require_once dirname(__DIR__).'/api/v1/_rider_push.php';
$admin=requireAdmin();
header('Cache-Control: private, no-store');
if(!in_array($admin['admin_level']??'',['master','ceo'],true)&&!adminHasPermission('news.publish',$admin)){http_response_code(403);exit('Publishing permission required.');}
$db=adminDb();$error=null;$notice=null;
if(!adminTableExists($db,'customer_push_content')){header('Location: push_setup.php');exit;}
$id=max(0,(int)($_GET['id']??$_POST['id']??0));
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
 verifyCsrf();$action=(string)($_POST['action']??'save');
 try {
    $db->beginTransaction();
    if($action==='vendor_permission') {
        $vid=(int)($_POST['vendor_id']??0);$s=$db->prepare("SELECT v.id FROM vendors v JOIN users u ON u.id=v.user_id WHERE v.id=? AND v.business_type='food' AND u.status='active'");$s->execute([$vid]);if(!$s->fetchColumn())throw new InvalidArgumentException('Active food vendor required.');
        $db->prepare('INSERT INTO customer_push_vendor_permissions(vendor_id,broadcast_allowed,changed_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE broadcast_allowed=VALUES(broadcast_allowed),changed_by=VALUES(changed_by),updated_at=UTC_TIMESTAMP()')->execute([$vid,isset($_POST['allowed'])?1:0,$admin['id']]);
        ayooPushAudit($db,(int)$admin['id'],null,'vendor_permission',['vendor_id'=>$vid,'allowed'=>isset($_POST['allowed'])]);
    } elseif($action==='sending') {
        if(($admin['admin_level']??'')!=='master')throw new InvalidArgumentException('Only the Master Admin can enable delivery.');
        $db->prepare("UPDATE push_settings SET setting_value=? WHERE setting_key='sending_enabled'")->execute([isset($_POST['enabled'])?'1':'0']);ayooPushAudit($db,(int)$admin['id'],null,'sending_changed',['enabled'=>isset($_POST['enabled'])]);
    } elseif($action==='rider_sending') {
        if(($admin['admin_level']??'')!=='master')throw new InvalidArgumentException('Only the Master Admin can enable delivery.');
        $db->prepare("UPDATE push_settings SET setting_value=? WHERE setting_key='rider_sending_enabled'")->execute([isset($_POST['enabled'])?'1':'0']);ayooPushAudit($db,(int)$admin['id'],null,'rider_sending_changed',['enabled'=>isset($_POST['enabled'])]);
    } elseif($action==='test') {
        $c=ayooPushContent($db,$id);if(!$c)throw new InvalidArgumentException('Save the content before testing.');
        $role=(string)($_POST['test_role']??'customer');$uid=(int)($_POST['test_user_id']??0);$s=$db->prepare("SELECT u.id,r.id rider_id FROM users u LEFT JOIN riders r ON r.user_id=u.id WHERE u.id=? AND u.role=? AND u.status='active'");$s->execute([$uid,$role]);$testUser=$s->fetch(PDO::FETCH_ASSOC);if(!$testUser)throw new InvalidArgumentException('Choose an active test user ID.');
        $s=$db->prepare("SELECT COUNT(*) FROM customer_push_audit WHERE actor_user_id=? AND action='test_queued' AND created_at>UTC_TIMESTAMP()-INTERVAL 1 HOUR");$s->execute([$admin['id']]);if((int)$s->fetchColumn()>=5)throw new InvalidArgumentException('Test push limit: 5 per hour.');
        if($role==='rider')ayooRiderPushEvent($db,$uid,(int)$testUser['rider_id'],'rider-test:'.bin2hex(random_bytes(12)),'TEST_PUSH','[Test] '.$c['title'],$c['push_message'],'announcements');
        else ayooPushEvent($db,$uid,'test:'.bin2hex(random_bytes(12)),'TEST_PUSH','[Test] '.$c['title'],$c['push_message'],'order_updates');
        ayooPushAudit($db,(int)$admin['id'],$id,'test_queued',['role'=>$role,'user_id'=>$uid]);
    } elseif(in_array($action,['unpublish','archive'],true)) {
        $db->prepare('UPDATE customer_push_content SET status=?,updated_by=? WHERE id=?')->execute([$action==='archive'?'archived':'draft',$admin['id'],$id]);
        $db->prepare("UPDATE customer_push_broadcast_jobs SET status='cancelled',completed_at=UTC_TIMESTAMP() WHERE content_id=? AND status='pending'")->execute([$id]);ayooPushAudit($db,(int)$admin['id'],$id,$action);
        $db->prepare("UPDATE rider_push_broadcast_jobs SET status='cancelled',completed_at=UTC_TIMESTAMP() WHERE content_id=? AND status='pending'")->execute([$id]);
    } else {
        $old=$id?ayooPushContent($db,$id):null;if($id&&!$old)throw new InvalidArgumentException('Content not found.');
        $kind=(string)($_POST['kind']??'news');$title=trim((string)($_POST['title']??''));$message=trim((string)($_POST['push_message']??''));$body=ayooPushCleanHtml((string)($_POST['body_html']??''));
        if(!in_array($kind,['news','promo','announcement','vendor_deal'],true)||$title===''||mb_strlen($title)>180||$message===''||mb_strlen($message)>300||strlen($body)>200000)throw new InvalidArgumentException('Enter a title (180 max), short message (300 max), and valid content.');
        $target=(string)($_POST['target_audience']??'customers');if(!in_array($target,['customers','riders','vendors','all'],true))throw new InvalidArgumentException('Invalid target audience.');if(in_array($target,['riders','all'],true)&&$kind!=='announcement')throw new InvalidArgumentException('Rider broadcasts must use Announcement.');
        $audience=($_POST['audience']??'all')==='areas'?'areas':'all';$areas=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['city_ids']??[])),static fn($x)=>$x>0)));
        if($audience==='areas'&&!$areas)throw new InvalidArgumentException('Select at least one service area.');
        foreach($areas as $city){$s=$db->prepare('SELECT id FROM service_cities WHERE id=? AND is_active=1 AND allow_customers=1');$s->execute([$city]);if(!$s->fetchColumn())throw new InvalidArgumentException('Invalid service area.');}
        $dates=[];foreach(['starts_at','expires_at','scheduled_at'] as $key){$raw=trim((string)($_POST[$key]??''));$date=$raw!==''?DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,new DateTimeZone('Asia/Manila')):null;if($raw!==''&&(!$date||$date->format('Y-m-d\TH:i')!==$raw))throw new InvalidArgumentException('Invalid publication date.');$dates[$key]=$date?$date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'):null;}
        if($dates['expires_at']&&$dates['starts_at']&&$dates['expires_at']<=$dates['starts_at'])throw new InvalidArgumentException('Expiration must be after the start.');
        $vid=null;$pid=null;
        if($kind==='vendor_deal') {
            $pid=(int)($_POST['product_id']??0);$s=$db->prepare("SELECT p.id,p.vendor_id FROM products p JOIN vendors v ON v.id=p.vendor_id JOIN users u ON u.id=v.user_id WHERE p.id=? AND v.business_type='food' AND u.status='active'");$s->execute([$pid]);$p=$s->fetch(PDO::FETCH_ASSOC);if(!$p)throw new InvalidArgumentException('Select a product from an approved food vendor.');$vid=(int)$p['vendor_id'];
            if(!$dates['expires_at'])throw new InvalidArgumentException('Vendor deals require an expiration date.');
        }
        $image=$old['cover_image']??null;
        if(($_FILES['cover']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) {
            if(($_FILES['cover']['error']??1)!==UPLOAD_ERR_OK||(int)$_FILES['cover']['size']>5*1024*1024)throw new InvalidArgumentException('Image upload must be under 5 MB.');
            require_once dirname(__DIR__).'/api/v1/_image.php';$bytes=file_get_contents($_FILES['cover']['tmp_name']);$info=@getimagesizefromstring($bytes?:'');if(!$info||(int)$info[0]*(int)$info[1]>20000000)throw new InvalidArgumentException('Invalid or oversized image.');
            $name=ayooSaveWebpImage($bytes,dirname(__DIR__).'/uploads/news','news',1440,80,'News cover');$image='/uploads/news/'.$name;
        }
        $values=[$kind,$title,$message,$body,$image,$vid,$pid,isset($_POST['approved'])?1:0,isset($_POST['push_enabled'])?1:0,$audience,$target,json_encode($areas),$dates['starts_at'],$dates['expires_at'],$dates['scheduled_at'],$admin['id']];
        if($id){$values[]=$id;$db->prepare('UPDATE customer_push_content SET kind=?,title=?,push_message=?,body_html=?,cover_image=?,vendor_id=?,product_id=?,approved=?,push_enabled=?,audience=?,target_audience=?,service_city_ids=?,starts_at=?,expires_at=?,scheduled_at=?,updated_by=? WHERE id=?')->execute($values);}
        else{$values[]=$admin['id'];$db->prepare('INSERT INTO customer_push_content(kind,title,push_message,body_html,cover_image,vendor_id,product_id,approved,push_enabled,audience,target_audience,service_city_ids,starts_at,expires_at,scheduled_at,updated_by,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute($values);$id=(int)$db->lastInsertId();}
        ayooPushAudit($db,(int)$admin['id'],$id,'saved');
        if($action==='publish')ayooPushPublish($db,$id,(int)$admin['id']);
        elseif($action==='schedule') {
            if(!$dates['scheduled_at']||$dates['scheduled_at']<=gmdate('Y-m-d H:i:s')||!isset($_POST['approved']))throw new InvalidArgumentException('Approval and a future scheduled time are required.');
            if(($dates['starts_at']&&$dates['scheduled_at']<$dates['starts_at'])||($dates['expires_at']&&$dates['scheduled_at']>=$dates['expires_at']))throw new InvalidArgumentException('Scheduled publication must fall within the validity period.');
            $db->prepare("UPDATE customer_push_content SET status='scheduled' WHERE id=?")->execute([$id]);ayooPushAudit($db,(int)$admin['id'],$id,'scheduled',['at'=>$dates['scheduled_at']]);
        }
    }
    $db->commit();header('Location: news_push.php'.($id?'?id='.$id:''));exit;
 } catch(Throwable $e){if($db->inTransaction())$db->rollBack();$error=$e instanceof InvalidArgumentException?$e->getMessage():'Unable to save. Check for an existing deal for this product or review server logs.';error_log('[AYOO publishing] '.get_class($e));}
}
$c=$id?ayooPushContent($db,$id):null;
$list=$db->query('SELECT id,title,kind,status,published_at FROM customer_push_content ORDER BY id DESC LIMIT 80')->fetchAll();
$cities=$db->query('SELECT id,city_name FROM service_cities WHERE is_active=1 AND allow_customers=1 ORDER BY city_name')->fetchAll();
$vendors=$db->query("SELECT v.id,v.business_name,COALESCE(p.broadcast_allowed,0) AS allowed FROM vendors v JOIN users u ON u.id=v.user_id LEFT JOIN customer_push_vendor_permissions p ON p.vendor_id=v.id WHERE v.business_type='food' AND u.status='active' ORDER BY v.business_name")->fetchAll();
$audit=$db->prepare('SELECT a.*,u.name AS actor FROM customer_push_audit a LEFT JOIN users u ON u.id=a.actor_user_id WHERE (?=0 OR a.content_id=?) ORDER BY a.id DESC LIMIT 40');$audit->execute([$id,$id]);
$stats=$db->query('SELECT status,COUNT(*) AS total FROM customer_push_deliveries GROUP BY status')->fetchAll();
$jobs=$db->query('SELECT j.*,c.title FROM customer_push_broadcast_jobs j JOIN customer_push_content c ON c.id=j.content_id ORDER BY j.id DESC LIMIT 20')->fetchAll();
$attempts=$db->query('SELECT id,delivery_id,attempted_at,http_status,result_code FROM customer_push_attempts ORDER BY id DESC LIMIT 30')->fetchAll();
$dateInput=static function($v){return $v?(new DateTimeImmutable($v,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Manila'))->format('Y-m-d\TH:i'):'';};
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>News & Push Notifications · AYOO</title><link rel="stylesheet" href="assets/admin.css?v=7"><style>.push-main{padding:24px;max-width:1100px;margin:auto}.push-grid{display:grid;grid-template-columns:1fr 2fr;gap:24px}.push-main input:not([type=checkbox]),.push-main select,.push-main textarea{width:100%;margin:6px 0 14px;padding:10px}.push-main button{margin:6px;padding:10px}.push-main article{padding:16px;margin:12px 0;border:1px solid #ddd;border-radius:12px}.push-editor{min-height:200px;border:1px solid #bbb;padding:14px}.push-main label{display:block;margin-top:8px}@media(max-width:750px){.push-grid{grid-template-columns:1fr}}</style></head><body><main class="push-main"><a href="command_center.php">← Command Center</a><h1>News & Push Notifications</h1><p>Publish customer news, promotions, announcements and approved food vendor deals. Times below use Philippine time.</p>
<?php if($error):?><p role="alert"><?=e($error)?></p><?php endif;?>
<div class="push-grid"><section><a href="news_push.php">+ Create content</a><?php foreach($list as $row):?><article><a href="?id=<?=(int)$row['id']?>"><?=e($row['title'])?></a><p><?=e($row['kind'].' · '.$row['status'])?></p></article><?php endforeach;?></section><section>
<form method="post" enctype="multipart/form-data" id="content-form"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="id" value="<?=$id?>">
<label>Type<select name="kind"><?php foreach(['news'=>'AYOO News','promo'=>'AYOO Promotion','announcement'=>'Announcement','vendor_deal'=>'Vendor Deal'] as $k=>$v):?><option value="<?=$k?>" <?=($c['kind']??'news')===$k?'selected':''?>><?=$v?></option><?php endforeach;?></select></label>
<label>Target users<select name="target_audience"><?php foreach(['customers'=>'Customers','riders'=>'Riders','vendors'=>'Vendors','all'=>'All eligible users'] as $k=>$v):?><option value="<?=$k?>" <?=($c['target_audience']??'customers')===$k?'selected':''?>><?=$v?></option><?php endforeach;?></select></label><p>Rider push accepts Announcement content. Vendor targeting is stored for the future Vendor notification phase.</p>
<label>Title<input name="title" required maxlength="180" value="<?=e($c['title']??'')?>"></label><label>Short push message<textarea name="push_message" required maxlength="300"><?=e($c['push_message']??'')?></textarea></label>
<label>Full content</label><div class="editor-tools"><?php foreach(['bold'=>'Bold','italic'=>'Italic','insertUnorderedList'=>'Bullets'] as $cmd=>$label):?><button type="button" data-editor-command="<?=$cmd?>"><?=$label?></button><?php endforeach;?></div>
<div id="editor" class="push-editor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Article body"><?=ayooPushCleanHtml($c['body_html']??'')?></div><textarea name="body_html" id="body-html" hidden></textarea>
<label>Cover image (optional, max 5 MB)<input type="file" name="cover" accept="image/jpeg,image/png,image/webp"></label><?php if(!empty($c['cover_image'])):?><img src="<?=e($c['cover_image'])?>" alt="Cover" width="200"><?php endif;?>
<label>Promotional product ID (Vendor Deals)<input type="number" name="product_id" min="1" value="<?=e((string)($c['product_id']??''))?>"></label>
<label>Audience<select name="audience"><option value="all">All Customers</option><option value="areas" <?=($c['audience']??'')==='areas'?'selected':''?>>Selected Service Areas</option></select></label>
<?php $selected=json_decode($c['service_city_ids']??'[]',true)?:[];foreach($cities as $city):?><label><input type="checkbox" name="city_ids[]" value="<?=$city['id']?>" <?=in_array((int)$city['id'],$selected,true)?'checked':''?>><?=e($city['city_name'])?></label><?php endforeach;?>
<?php foreach(['starts_at'=>'Valid from','expires_at'=>'Expires at','scheduled_at'=>'Scheduled publication'] as $k=>$label):?><label><?=$label?><input type="datetime-local" name="<?=$k?>" value="<?=e($dateInput($c[$k]??null))?>"></label><?php endforeach;?>
<label><input type="checkbox" name="approved" <?=(int)($c['approved']??0)?'checked':''?>> Approved for publication</label><label><input type="checkbox" name="push_enabled" <?=(int)($c['push_enabled']??0)?'checked':''?>> Send push (consent and rate limits apply)</label>
<p>Status: <?=e($c['status']??'draft')?>. Each content record has one broadcast event; edits and republication do not send again.</p>
<button name="action" value="save">Save draft / edits</button><button type="button" id="preview-button">Preview</button><button name="action" value="publish">Publish now</button><button name="action" value="schedule">Schedule</button>
</form><dialog id="preview"><article id="preview-content"></article><button type="button" id="preview-close">Close preview</button></dialog>
<?php if($id):?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="id" value="<?=$id?>"><button name="action" value="unpublish">Unpublish</button><button name="action" value="archive">Archive</button><label>Test role<select name="test_role"><option value="customer">Customer</option><option value="rider">Rider</option></select></label><label>Test user ID<input type="number" name="test_user_id" min="1"></label><button name="action" value="test">Send test push</button></form><?php endif;?></section></div>
<h2>Vendor broadcast permissions</h2><p>New deals are discovered by the worker. Existing deals are imported as drafts. Authorized new deals receive a seven-day validity window and target their vendor's service city.</p>
<?php foreach($vendors as $v):?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="vendor_permission"><input type="hidden" name="vendor_id" value="<?=$v['id']?>"><label><input type="checkbox" name="allowed" <?=$v['allowed']?'checked':''?>><?=e($v['business_name'])?></label><button>Save permission</button></form><?php endforeach;?>
<?php if(($admin['admin_level']??'')==='master'):$enabled=$db->query("SELECT setting_value FROM push_settings WHERE setting_key='sending_enabled'")->fetchColumn();$riderEnabled=$db->query("SELECT setting_value FROM push_settings WHERE setting_key='rider_sending_enabled'")->fetchColumn();?><h2>Delivery control</h2><form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="sending"><label><input type="checkbox" name="enabled" <?=$enabled==='1'?'checked':''?>> Enable Customer FCM delivery</label><button>Save Customer setting</button></form><form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="rider_sending"><label><input type="checkbox" name="enabled" <?=$riderEnabled==='1'?'checked':''?>> Enable Rider FCM delivery after one-device test</label><button>Save Rider setting</button></form><?php endif;?>
<h2>Notification history</h2><?php foreach($stats as $stat):?><p><?=e($stat['status'])?>: <?=(int)$stat['total']?></p><?php endforeach;?>
<?php foreach($jobs as $job):?><p><?=e($job['title'].' · '.$job['status'])?> · customer cursor <?=(int)$job['cursor_customer_id']?></p><?php endforeach;?>
<h2>Delivery attempts</h2><?php foreach($attempts as $a):?><p><?=e($a['attempted_at'].' · '.$a['result_code'])?> · HTTP <?=(int)$a['http_status']?> · delivery <?=(int)$a['delivery_id']?></p><?php endforeach;?>
<h2>Publication audit</h2><?php foreach($audit->fetchAll() as $a):?><p><?=e($a['created_at'].' · '.($a['actor']??'Worker').' · '.$a['action'].' · '.$a['details'])?></p><?php endforeach;?>
</main><script src="assets/news-push.js" defer></script></body></html>
