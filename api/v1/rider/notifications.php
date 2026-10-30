<?php
declare(strict_types=1);
require_once __DIR__.'/_rider.php';
require_once dirname(__DIR__).'/_rider_push.php';
header('Cache-Control: no-store, private');
$db=ayooDb();$user=ayooRiderPushAuth($db);$uid=(int)$user['id'];$rid=(int)$user['rider_id'];$method=$_SERVER['REQUEST_METHOD']??'GET';$input=ayooInput();$action=(string)($input['action']??($_GET['action']??'history'));
try{
 require_once dirname(__DIR__).'/_booking_cleanup.php';ayooBookingCleanupSweep($db,50);
 if($method==='POST'&&$action==='register'){
  if($user['status']!=='active')throw new RuntimeException('Only an active rider session can register notifications.');
  $installation=trim((string)($input['installation_id']??''));$token=trim((string)($input['fcm_token']??''));$permission=!empty($input['permission_granted'])?1:0;
  if(!preg_match('/^[a-f0-9-]{36}$/i',$installation)||strlen($token)<40||strlen($token)>4096)throw new InvalidArgumentException('Invalid notification device registration.');
  $db->beginTransaction();$db->prepare('DELETE FROM rider_push_devices WHERE token_hash=? AND installation_id<>?')->execute([hash('sha256',$token),$installation]);
  $db->prepare('INSERT INTO rider_push_devices(rider_user_id,rider_id,installation_id,fcm_token,token_hash,api_token_id,permission_granted) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE rider_user_id=VALUES(rider_user_id),rider_id=VALUES(rider_id),fcm_token=VALUES(fcm_token),token_hash=VALUES(token_hash),api_token_id=VALUES(api_token_id),permission_granted=VALUES(permission_granted),active=1,updated_at=UTC_TIMESTAMP()')->execute([$uid,$rid,$installation,$token,hash('sha256',$token),(int)$user['token_id'],$permission]);
  $db->prepare('INSERT IGNORE INTO rider_notification_preferences(rider_user_id) VALUES(?)')->execute([$uid]);$db->commit();$data=['registered'=>true];
 }elseif($method==='POST'&&$action==='unregister'){$db->prepare('UPDATE rider_push_devices SET active=0 WHERE rider_user_id=? AND installation_id=?')->execute([$uid,(string)($input['installation_id']??'')]);$data=['unregistered'=>true];
 }elseif($method==='POST'&&$action==='read'){$db->prepare('UPDATE rider_push_events SET read_at=COALESCE(read_at,UTC_TIMESTAMP()) WHERE id=? AND rider_user_id=?')->execute([(int)($input['notification_id']??0),$uid]);$data=['read'=>true];
 }elseif($method==='POST'&&$action==='read_all'){$db->prepare('UPDATE rider_push_events SET read_at=COALESCE(read_at,UTC_TIMESTAMP()) WHERE rider_user_id=?')->execute([$uid]);$data=['read'=>true];
 }elseif($method==='GET'&&$action==='resolve'){$s=$db->prepare('SELECT * FROM rider_push_events WHERE id=? AND rider_user_id=?');$s->execute([(int)($_GET['notification_id']??0),$uid]);$event=$s->fetch(PDO::FETCH_ASSOC);$data=$event?ayooRiderPushResolve($db,$uid,$event,false):null;if(!$data)ayooJson(['success'=>false,'message'=>'This notification is no longer available.'],410);
 }elseif($method==='GET'&&$action==='active_ids'){$s=$db->prepare('SELECT id FROM rider_push_events WHERE rider_user_id=?');$s->execute([$uid]);$data=['ids'=>array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN))];
 }elseif($method==='GET'&&$action==='preferences'){$data=['preferences'=>ayooRiderPushPreferences($db,$uid)];
 }elseif($method==='POST'&&$action==='preferences'){$allowed=ayooRiderPushCategories();$set=[];$values=[];foreach($allowed as $key=>$default)if(array_key_exists($key,$input)){$set[]="$key=?";$values[]=!empty($input[$key])?1:0;}if($set){$db->prepare('INSERT IGNORE INTO rider_notification_preferences(rider_user_id) VALUES(?)')->execute([$uid]);$values[]=$uid;$db->prepare('UPDATE rider_notification_preferences SET '.implode(',',$set).' WHERE rider_user_id=?')->execute($values);}$data=['preferences'=>ayooRiderPushPreferences($db,$uid)];
 }else{$before=max(0,(int)($_GET['before_id']??0));$s=$db->prepare('SELECT id,event_type,title,message,category,created_at,read_at FROM rider_push_events WHERE rider_user_id=? AND (?=0 OR id<?) ORDER BY id DESC LIMIT 40');$s->execute([$uid,$before,$before]);$items=$s->fetchAll(PDO::FETCH_ASSOC);$s=$db->prepare('SELECT COUNT(*) FROM rider_push_events WHERE rider_user_id=? AND read_at IS NULL');$s->execute([$uid]);$data=['notifications'=>$items,'unread_count'=>(int)$s->fetchColumn(),'next_before_id'=>count($items)===40?(int)end($items)['id']:null];}
 ayooJson(['success'=>true,'data'=>$data]);
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('[AYOO rider push API] '.get_class($e));ayooJson(['success'=>false,'message'=>$e instanceof InvalidArgumentException?$e->getMessage():'Rider notifications are temporarily unavailable.'],503);}
