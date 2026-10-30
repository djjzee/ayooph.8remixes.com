<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_rider_push.php';
require_once dirname(__DIR__).'/config/customer_push_fcm.php';

function ayooRiderPushWorker(PDO $db,bool $check=false,?callable $transport=null): void {
$lock='ayoo_rider_push_v1_'.(string)$db->query('SELECT DATABASE()')->fetchColumn();$s=$db->prepare('SELECT GET_LOCK(?,0)');$s->execute([$lock]);if(!(int)$s->fetchColumn()){echo "Rider push worker already running.\n";return;}$failed=false;$deadline=microtime(true)+45;
try{
 if(!ayooRiderPushTable($db,'rider_push_events')){echo "Rider push migration not installed; skipped.\n";return;}
 $settings=$db->query("SELECT setting_key,setting_value FROM push_settings WHERE setting_key LIKE 'rider_%'")->fetchAll(PDO::FETCH_KEY_PAIR);
 if($check){echo 'Database: '.$db->query('SELECT DATABASE()')->fetchColumn()."\nRider sending enabled: ".($settings['rider_sending_enabled']??'0')."\n";ayooPushCredentials();echo "Service account path and project validated.\n";return;}

 // Time-based COD obligations are discovered once by a stable event key.
 if(ayooRiderPushTable($db,'ayoo_phase5_cod_obligations')){
  $rows=$db->query("SELECT o.id,o.rider_id,r.user_id,o.outstanding_amount FROM ayoo_phase5_cod_obligations o JOIN riders r ON r.id=o.rider_id WHERE o.outstanding_amount>0 AND o.due_at_utc IS NOT NULL AND o.due_at_utc<=UTC_TIMESTAMP() AND o.state IN ('collected','partial','disputed','investigation') ORDER BY o.id LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
  foreach($rows as $row)ayooRiderPushEvent($db,(int)$row['user_id'],(int)$row['rider_id'],'cod-overdue:'.$row['id'],'COD_ALLOCATION_ALERT','COD obligation requires action','A COD obligation is overdue. Open AYOO Pay → COD Allocation.','cod_alerts',null,null,null,null,null,['obligation_id'=>(int)$row['id']]);
 }

 // Rider announcements use the same reviewed content record but a separate durable audience cursor.
 foreach($db->query("SELECT j.* FROM rider_push_broadcast_jobs j WHERE j.status='pending' ORDER BY j.id LIMIT 5")->fetchAll(PDO::FETCH_ASSOC) as $job){
  if(microtime(true)>$deadline)break;$content=ayooPushContent($db,(int)$job['content_id']);
  if(!$content||!ayooPushContentAvailable($db,$content)||!(int)$content['push_enabled']||!in_array((string)($content['target_audience']??'customers'),['riders','all'],true)){$db->prepare("UPDATE rider_push_broadcast_jobs SET status='cancelled',completed_at=UTC_TIMESTAMP() WHERE id=?")->execute([$job['id']]);continue;}
  $s=$db->prepare("SELECT u.id,r.id rider_id FROM users u JOIN riders r ON r.user_id=u.id WHERE u.role='rider' AND u.status='active' AND u.id>? ORDER BY u.id LIMIT 200");$s->execute([$job['cursor_rider_user_id']]);$riders=$s->fetchAll(PDO::FETCH_ASSOC);$db->beginTransaction();$cursor=(int)$job['cursor_rider_user_id'];
  foreach($riders as $r){$cursor=(int)$r['id'];if(!(int)(ayooRiderPushPreferences($db,$cursor)['announcements']??1))continue;ayooRiderPushEvent($db,$cursor,(int)$r['rider_id'],$job['publication_key'].':'.$cursor,'AYOO_RIDER_ANNOUNCEMENT',(string)$content['title'],(string)$content['push_message'],'announcements',null,null,null,null,(int)$content['id'],[],604800);}
  $status=count($riders)<200?'completed':'pending';$db->prepare("UPDATE rider_push_broadcast_jobs SET cursor_rider_user_id=?,status=?,completed_at=IF(?='completed',UTC_TIMESTAMP(),NULL) WHERE id=?")->execute([$cursor,$status,$status,$job['id']]);$db->commit();
 }

 $events=$db->query('SELECT * FROM rider_push_events WHERE expanded_at IS NULL ORDER BY id LIMIT 300')->fetchAll(PDO::FETCH_ASSOC);
 foreach($events as $event){$db->beginTransaction();if(ayooRiderPushResolve($db,(int)$event['rider_user_id'],$event,true)){$db->prepare('INSERT IGNORE INTO rider_push_deliveries(event_id,device_id,next_attempt_at) SELECT ?,d.id,UTC_TIMESTAMP() FROM rider_push_devices d JOIN api_tokens t ON t.id=d.api_token_id AND t.user_id=d.rider_user_id WHERE d.rider_user_id=? AND d.rider_id=? AND d.active=1 AND d.permission_granted=1 AND t.expires_at>NOW()')->execute([$event['id'],$event['rider_user_id'],$event['rider_id']]);}$db->prepare('UPDATE rider_push_events SET expanded_at=UTC_TIMESTAMP() WHERE id=?')->execute([$event['id']]);$db->commit();}
 if(($settings['rider_sending_enabled']??'0')!=='1'){echo "Rider queue prepared; sending disabled.\n";return;}
 if($transport===null)ayooPushCredentials();$db->exec("UPDATE rider_push_deliveries SET status='pending' WHERE status='sending'");
 for($batch=0;$batch<10&&microtime(true)<$deadline;$batch++){
  $rows=$db->query("SELECT q.id delivery_id,q.device_id,q.attempts,e.*,d.fcm_token,d.rider_user_id device_user,d.rider_id device_rider,d.active,d.permission_granted,(t.expires_at>NOW()) session_valid,u.status user_status FROM rider_push_deliveries q JOIN rider_push_events e ON e.id=q.event_id JOIN rider_push_devices d ON d.id=q.device_id LEFT JOIN api_tokens t ON t.id=d.api_token_id AND t.user_id=d.rider_user_id LEFT JOIN users u ON u.id=d.rider_user_id WHERE q.status='pending' AND q.next_attempt_at<=UTC_TIMESTAMP() ORDER BY q.id LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);if(!$rows)break;$messages=[];$lookup=[];
  foreach($rows as $event){$id=(int)$event['delivery_id'];$route=ayooRiderPushResolve($db,(int)$event['rider_user_id'],$event,true);$accountAllowed=$event['user_status']==='active'||$event['event_type']==='ACCOUNT_WARNING_SUSPENSION';if(!$route||(int)$event['device_user']!==(int)$event['rider_user_id']||(int)$event['device_rider']!==(int)$event['rider_id']||!(int)$event['active']||!(int)$event['permission_granted']||!(int)$event['session_valid']||!$accountAllowed){$db->prepare("UPDATE rider_push_deliveries SET status='skipped',last_error='INELIGIBLE' WHERE id=?")->execute([$id]);continue;}
   $urgent=$event['event_type']==='NEW_BOOKING_OFFER';$high=$urgent||in_array($event['event_type'],['BOOKING_CANCELLED_REASSIGNED','ORDER_READY_PICKUP','COD_ALLOCATION_ALERT','ACCOUNT_VERIFICATION','ACCOUNT_WARNING_SUSPENSION'],true);$ttl=$urgent?max(30,min(300,strtotime((string)$event['expires_at'])-time())):3600;
   $messages[$id]=['token'=>$event['fcm_token'],'data'=>['notification_id'=>(string)$event['id'],'rider_user_id'=>(string)$event['rider_user_id'],'event_type'=>(string)$event['event_type']],'android'=>['priority'=>$high?'HIGH':'NORMAL','ttl'=>$ttl.'s']];$lookup[$id]=$event;$db->prepare('UPDATE rider_push_deliveries SET status=\'sending\',attempts=attempts+1 WHERE id=?')->execute([$id]);
  }
  if(!$messages)continue;$results=($transport??'ayooPushFcmBatch')($messages);
  foreach($results as $id=>$result){$attempt=(int)$lookup[$id]['attempts']+1;$policy=ayooPushDeliveryPolicy((int)$result['http'],(string)$result['code'],$attempt);$db->beginTransaction();$db->prepare('INSERT INTO rider_push_attempts(delivery_id,http_status,result_code,attempted_at) VALUES(?,?,?,UTC_TIMESTAMP())')->execute([$id,(int)$result['http'],substr((string)$result['code'],0,120)]);$db->prepare("UPDATE rider_push_deliveries SET status=?,last_error=?,sent_at=IF(?='sent',UTC_TIMESTAMP(),NULL),next_attempt_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? SECOND) WHERE id=?")->execute([$policy['status'],(int)$result['http']===200?null:substr((string)$result['code'],0,120),$policy['status'],$policy['delay'],$id]);if($policy['disable_token'])$db->prepare('UPDATE rider_push_devices SET active=0 WHERE id=?')->execute([$lookup[$id]['device_id']??0]);$db->commit();}
 }
 echo "Rider push worker completed.\n";
}catch(Throwable $e){$failed=true;if($db->inTransaction())$db->rollBack();throw $e;}finally{if(!$check)try{$db->prepare("INSERT INTO push_settings(setting_key,setting_value) VALUES('rider_last_worker_at',UTC_TIMESTAMP()),('rider_worker_status',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")->execute([$failed?'failed':'completed']);}catch(Throwable $ignored){}$s=$db->prepare('SELECT RELEASE_LOCK(?)');$s->execute([$lock]);}
}
if(realpath((string)($_SERVER['SCRIPT_FILENAME']??''))!==__FILE__)return;
if(!in_array('--environment=live',$argv,true)&&!in_array('--environment=test',$argv,true)&&!in_array('--environment=current',$argv,true))exit("Pass --environment=test, --environment=live, or --environment=current.\n");
$expected=in_array('--environment=current',$argv,true)?ayooEnvironmentMode():(in_array('--environment=live',$argv,true)?'live':'test');if(ayooEnvironmentMode()!==$expected)exit("Environment differs from Admin selection; worker stopped safely.\n");
foreach($argv as $arg)if(str_starts_with($arg,'--host=')){$host=substr($arg,7);if(!preg_match('/^[a-zA-Z0-9.-]+(?::[0-9]+)?$/',$host))exit("Invalid hosting domain.\n");$_SERVER['HTTP_HOST']=$host;}
try{$db=require dirname(__DIR__).'/config/database.php';ayooRiderPushWorker($db,in_array('--check',$argv,true));}catch(Throwable $e){fwrite(STDERR,'Rider push worker stopped: '.get_class($e).': '.$e->getMessage()."\n");exit(1);}
