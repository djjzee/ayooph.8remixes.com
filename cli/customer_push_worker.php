<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/api/v1/_customer_push.php';
require_once dirname(__DIR__).'/config/customer_push_fcm.php';
function ayooCustomerPushWorker(PDO $db,bool $check=false,?callable $transport=null): void {
$lock='ayoo_customer_push_v2_'.(string)$db->query('SELECT DATABASE()')->fetchColumn();
$s=$db->prepare('SELECT GET_LOCK(?,0)');$s->execute([$lock]);if(!(int)$s->fetchColumn()){echo "Worker already running.\n";return;}
$deadline=microtime(true)+45;
$failed=false;
try {
    $s=$db->query("SELECT setting_key,setting_value FROM push_settings");$settings=$s->fetchAll(PDO::FETCH_KEY_PAIR);
    if($check) {
        echo 'Database: '.$db->query('SELECT DATABASE()')->fetchColumn()."\nSending enabled: ".($settings['sending_enabled']??'0')."\n";
        ayooPushCredentials();echo "Service account path and project validated.\n";return;
    }
    // Discover existing food-product deal publications without changing Vendor Android.
    $products=$db->query("SELECT p.*,v.business_name,v.latitude,v.longitude FROM products p JOIN vendors v ON v.id=p.vendor_id JOIN users u ON u.id=v.user_id LEFT JOIN customer_push_content c ON c.product_id=p.id WHERE c.id IS NULL AND p.is_limited_deal=1 AND p.is_available=1 AND p.promo_price>0 AND p.promo_price<p.price AND v.business_type='food' AND u.status='active' ORDER BY p.id LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
    foreach($products as $p) {
        $city=$p['latitude']!==null&&$p['longitude']!==null?ayooFindServiceCityByPoint($db,(float)$p['latitude'],(float)$p['longitude'],'customer'):null;
        $auto=$p['updated_at']>=($settings['installed_at']??'9999')&&$city&&ayooPushVendorAllowed($db,(int)$p['vendor_id']);
        $db->beginTransaction();
        $db->prepare("INSERT IGNORE INTO customer_push_content(kind,title,push_message,body_html,cover_image,vendor_id,product_id,approved,push_enabled,audience,service_city_ids,expires_at) VALUES('vendor_deal',?,?,?,?,?,?,?,?, 'areas',?,UTC_TIMESTAMP()+INTERVAL 7 DAY)")->execute([
            mb_substr((string)$p['name'],0,180),mb_substr($p['business_name'].': '.$p['name'].' — '.strip_tags((string)($p['description']??'')),0,300),ayooPushCleanHtml('<p>'.htmlspecialchars((string)($p['description']??''),ENT_QUOTES,'UTF-8').'</p>'),$p['image_url'],$p['vendor_id'],$p['id'],$auto?1:0,$auto?1:0,json_encode($city?[(int)$city['id']]:[])]);
        $new=(int)$db->lastInsertId();if($new){ayooPushAudit($db,null,$new,'vendor_deal_imported',['product_id'=>$p['id'],'automatic'=>(bool)$auto]);if($auto){try{ayooPushPublish($db,$new,0);}catch(InvalidArgumentException $e){ayooPushAudit($db,null,$new,'vendor_deal_needs_review');$db->prepare("UPDATE customer_push_content SET status='draft',published_at=NULL WHERE id=?")->execute([$new]);}}}
        $db->commit();
    }
    foreach($db->query("SELECT id,updated_by FROM customer_push_content WHERE status='scheduled' AND scheduled_at<=UTC_TIMESTAMP() ORDER BY id LIMIT 20")->fetchAll(PDO::FETCH_ASSOC) as $c) {
        try{$db->beginTransaction();ayooPushPublish($db,(int)$c['id'],(int)$c['updated_by']);$db->commit();}
        catch(InvalidArgumentException $e){if($db->inTransaction())$db->rollBack();$db->prepare("UPDATE customer_push_content SET status='draft' WHERE id=? AND status='scheduled'")->execute([$c['id']]);ayooPushAudit($db,null,(int)$c['id'],'schedule_failed',['reason'=>$e->getMessage()]);}
    }
    // Each job advances in bounded batches and resumes at a durable customer cursor.
    foreach($db->query("SELECT * FROM customer_push_broadcast_jobs WHERE status='pending' ORDER BY id LIMIT 5")->fetchAll(PDO::FETCH_ASSOC) as $job) {
        if(microtime(true)>$deadline)break;
        $c=ayooPushContent($db,(int)$job['content_id']);
        if(!$c||!ayooPushContentAvailable($db,$c)||!(int)$c['push_enabled']||!in_array((string)($c['target_audience']??'customers'),['customers','all'],true)||($c['kind']==='vendor_deal'&&!ayooPushVendorAllowed($db,(int)$c['vendor_id']))) {
            $db->prepare("UPDATE customer_push_broadcast_jobs SET status='cancelled',completed_at=UTC_TIMESTAMP() WHERE id=?")->execute([$job['id']]);continue;
        }
        $kind=$c['kind'];$category=match($kind){'vendor_deal'=>'vendor_deals','promo'=>'ayoo_promotions',default=>'ayoo_news'};
        $type=match($kind){'vendor_deal'=>'VENDOR_DEAL','promo'=>'AYOO_PROMO',default=>'AYOO_NEWS'};
        $s=$db->prepare("SELECT id FROM users WHERE role='customer' AND status='active' AND id>? ORDER BY id LIMIT 200");$s->execute([$job['cursor_customer_id']]);$customers=$s->fetchAll(PDO::FETCH_COLUMN);
        $db->beginTransaction();$cursor=(int)$job['cursor_customer_id'];
        foreach($customers as $uid) {
            $uid=(int)$uid;$cursor=$uid;
            if(!(int)ayooPushPreferences($db,$uid)[$category]||!ayooPushAudience($db,$c,$uid))continue;
            // One worker lock serializes marketing quota reservations across all publications.
            $s=$db->prepare("SELECT COUNT(*) FROM customer_push_events WHERE customer_id=? AND category IN ('vendor_deals','ayoo_promotions','ayoo_news') AND created_at>UTC_TIMESTAMP()-INTERVAL 1 DAY");$s->execute([$uid]);
            if((int)$s->fetchColumn()>=3)continue;
            $title=$kind==='vendor_deal'?mb_substr(($c['vendor_name']??'AYOO').': '.$c['title'],0,180):$c['title'];
            ayooPushEvent($db,$uid,$job['publication_key'],$type,$title,$c['push_message'],$category,null,null,(int)$c['id']);
        }
        $db->prepare("UPDATE customer_push_broadcast_jobs SET cursor_customer_id=?,status=?,completed_at=IF(?='completed',UTC_TIMESTAMP(),NULL) WHERE id=?")->execute([$cursor,count($customers)<200?'completed':'pending',count($customers)<200?'completed':'pending',$job['id']]);$db->commit();
    }
    // Freeze the eligible device set once per event. A new installation does not receive old pushes.
    $events=$db->query('SELECT * FROM customer_push_events WHERE expanded_at IS NULL ORDER BY id LIMIT 300')->fetchAll(PDO::FETCH_ASSOC);
    foreach($events as $event) {
        $db->beginTransaction();
        if(ayooPushResolve($db,(int)$event['customer_id'],$event,true)) {
            $db->prepare("INSERT IGNORE INTO customer_push_deliveries(event_id,device_id,next_attempt_at) SELECT ?,d.id,UTC_TIMESTAMP() FROM customer_push_devices d JOIN api_tokens t ON t.id=d.api_token_id AND t.user_id=d.customer_id JOIN users u ON u.id=d.customer_id WHERE d.customer_id=? AND d.active=1 AND d.permission_granted=1 AND t.expires_at>NOW() AND u.status='active'")->execute([$event['id'],$event['customer_id']]);
        }
        $db->prepare('UPDATE customer_push_events SET expanded_at=UTC_TIMESTAMP() WHERE id=?')->execute([$event['id']]);$db->commit();
    }
    if(($settings['sending_enabled']??'0')!=='1'){echo "Queue prepared; sending disabled.\n";return;}
    if($transport===null)ayooPushCredentials();
    // Recover only after acquiring the singleton DB lock; no other worker may own these sends.
    $db->exec("UPDATE customer_push_deliveries SET status='pending' WHERE status='sending'");
    for($batch=0;$batch<10&&microtime(true)<$deadline;$batch++) {
        $rows=$db->query("SELECT q.id AS delivery_id,q.attempts,q.device_id,e.*,d.fcm_token,d.customer_id AS device_customer,d.active,d.permission_granted,(t.expires_at>NOW()) AS session_valid,u.status AS user_status FROM customer_push_deliveries q JOIN customer_push_events e ON e.id=q.event_id JOIN customer_push_devices d ON d.id=q.device_id LEFT JOIN api_tokens t ON t.id=d.api_token_id AND t.user_id=d.customer_id LEFT JOIN users u ON u.id=d.customer_id WHERE q.status='pending' AND q.next_attempt_at<=UTC_TIMESTAMP() ORDER BY q.id LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
        if(!$rows)break;$messages=[];$lookup=[];
        foreach($rows as $e) {
            $id=(int)$e['delivery_id'];$route=ayooPushResolve($db,(int)$e['customer_id'],$e,true);
            if(!$route||$e['device_customer']!==$e['customer_id']||!(int)$e['active']||!(int)$e['permission_granted']||!(int)$e['session_valid']||$e['user_status']!=='active') {
                $db->prepare("UPDATE customer_push_deliveries SET status='skipped',last_error='INELIGIBLE' WHERE id=?")->execute([$id]);continue;
            }
            $ttl=str_starts_with($e['event_type'],'RIDER_')?'180s':'3600s';
            // Data-only: the app revalidates ownership/preferences before showing anything.
            $messages[$id]=['token'=>$e['fcm_token'],'data'=>['notification_id'=>(string)$e['id']]+$route,'android'=>['priority'=>in_array($e['category'],['vendor_deals','ayoo_promotions','ayoo_news'],true)?'NORMAL':'HIGH','ttl'=>$ttl]];
            $lookup[$id]=$e;$db->prepare("UPDATE customer_push_deliveries SET status='sending',attempts=attempts+1 WHERE id=?")->execute([$id]);
        }
        if(!$messages)continue;
        $results=($transport??'ayooPushFcmBatch')($messages);
        foreach($results as $id=>$result) {
            $attempt=(int)$lookup[$id]['attempts']+1;$http=$result['http'];$code=$result['code'];
            $policy=ayooPushDeliveryPolicy($http,$code,$attempt);$status=$policy['status'];$delay=$policy['delay'];
            $db->beginTransaction();
            $db->prepare('INSERT INTO customer_push_attempts(delivery_id,http_status,result_code,attempted_at) VALUES(?,?,?,UTC_TIMESTAMP())')->execute([$id,$http,substr($code,0,120)]);
            $db->prepare("UPDATE customer_push_deliveries SET status=?,last_error=?,sent_at=IF(?='sent',UTC_TIMESTAMP(),NULL),next_attempt_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? SECOND) WHERE id=?")->execute([$status,$http===200?null:substr($code,0,120),$status,$delay,$id]);
            if($policy['disable_token'])$db->prepare('UPDATE customer_push_devices SET active=0 WHERE id=?')->execute([$lookup[$id]['device_id']]);
            $db->commit();
        }
    }
    echo "Push worker completed.\n";
} catch(Throwable $e) {
    $failed=true;
    if($db->inTransaction())$db->rollBack();
    // Do not log FCM tokens, JWTs, account keys, or raw Google responses.
    throw $e;
} finally {
    if(!$check)try{$db->prepare("INSERT INTO push_settings(setting_key,setting_value) VALUES('last_worker_at',UTC_TIMESTAMP()),('worker_status',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")->execute([$failed?'failed':'completed']);}catch(Throwable $ignored){}
    $s=$db->prepare('SELECT RELEASE_LOCK(?)');$s->execute([$lock]);
}
}
if(realpath((string)($_SERVER['SCRIPT_FILENAME']??''))!==__FILE__)return;
// Explicit environment; never infer a live database from a cron HTTP host.
if(!in_array('--environment=live',$argv,true)&&!in_array('--environment=test',$argv,true)&&!in_array('--environment=current',$argv,true))exit("Pass --environment=test, --environment=live, or --environment=current.\n");
$expected=in_array('--environment=current',$argv,true)?ayooEnvironmentMode():(in_array('--environment=live',$argv,true)?'live':'test');
if(ayooEnvironmentMode()!==$expected)exit("Environment differs from Admin selection; worker stopped safely.\n");
foreach($argv as $arg)if(str_starts_with($arg,'--host=')){$host=substr($arg,7);if(!preg_match('/^[a-zA-Z0-9.-]+(?::[0-9]+)?$/',$host))exit("Invalid hosting domain.\n");$_SERVER['HTTP_HOST']=$host;}
try {
    $db=require dirname(__DIR__).'/config/database.php';
    ayooCustomerPushWorker($db,in_array('--check',$argv,true));
    require_once __DIR__.'/rider_push_worker.php';
    ayooRiderPushWorker($db,in_array('--check',$argv,true));
} catch(Throwable $e){fwrite(STDERR,'Push worker stopped: '.get_class($e).': '.$e->getMessage()."\n");exit(1);}
