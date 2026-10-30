<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_bootstrap.php';
require_once dirname(__DIR__).'/_customer_push.php';
header('Cache-Control: private, no-store');
$db=ayooDb();$user=ayooAuthUser($db);
if($user['role']!=='customer')ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
$uid=(int)$user['id'];$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!in_array($method,['GET','POST'],true))ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$in=$method==='POST'?ayooInput():$_GET;$action=(string)($in['action']??'history');
try {
 // Customer notification history is intentionally ephemeral. Remove this
 // customer's events after 24 hours and never return stale rows/counts.
 $db->prepare('DELETE FROM customer_push_events WHERE customer_id=? AND created_at<UTC_TIMESTAMP()-INTERVAL 1 DAY')->execute([$uid]);
 if($method==='POST'&&$action==='register') {
    $token=trim((string)($in['fcm_token']??''));$install=(string)($in['installation_id']??'');
    if(strlen($token)<30||strlen($token)>512||!preg_match('/^[a-zA-Z0-9-]{16,80}$/',$install))ayooJson(['success'=>false,'message'=>'Invalid device registration.'],422);
    $permission=filter_var($in['permission_granted']??false,FILTER_VALIDATE_BOOLEAN)?1:0;
    $db->beginTransaction();
    // Global token uniqueness prevents an installation from remaining bound to a previous account.
    $db->prepare('DELETE FROM customer_push_devices WHERE token_hash=? AND installation_id<>?')->execute([hash('sha256',$token),$install]);
    $db->prepare('INSERT INTO customer_push_devices(customer_id,installation_id,fcm_token,token_hash,api_token_id,permission_granted) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE customer_id=VALUES(customer_id),fcm_token=VALUES(fcm_token),token_hash=VALUES(token_hash),api_token_id=VALUES(api_token_id),permission_granted=VALUES(permission_granted),active=1,updated_at=UTC_TIMESTAMP()')->execute([$uid,$install,$token,hash('sha256',$token),(int)$user['token_id'],$permission]);
    $db->commit();$data=['registered'=>true];
 } elseif($method==='POST'&&$action==='unregister') {
    $db->prepare('UPDATE customer_push_devices SET active=0 WHERE customer_id=? AND installation_id=?')->execute([$uid,(string)($in['installation_id']??'')]);$data=['unregistered'=>true];
 } elseif($action==='preferences') {
    if($method==='POST') {
        $preferences=ayooPushPreferences($db,$uid);
        foreach(ayooPushCategories() as $key=>$default)if(array_key_exists($key,$in)) {
            $value=filter_var($in[$key],FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);
            if($value===null)ayooJson(['success'=>false,'message'=>'Invalid preference.'],422);
            $preferences[$key]=$value?1:0;
        }
        $keys=array_keys(ayooPushCategories());$updates=implode(',',array_map(static fn($k)=>"$k=VALUES($k)",$keys));
        $db->prepare('INSERT INTO customer_notification_preferences(customer_id,'.implode(',',$keys).') VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE '.$updates)->execute(array_merge([$uid],array_values($preferences)));
        ayooPushAudit($db,$uid,null,'preferences_changed',$preferences);
    }
    $data=['preferences'=>ayooPushPreferences($db,$uid)];
 } elseif($method==='POST'&&$action==='read') {
    $db->prepare('UPDATE customer_push_events SET read_at=COALESCE(read_at,UTC_TIMESTAMP()) WHERE id=? AND customer_id=?')->execute([(int)($in['notification_id']??0),$uid]);$data=['read'=>true];
 } elseif($method==='GET'&&$action==='resolve') {
    $s=$db->prepare('SELECT * FROM customer_push_events WHERE id=? AND customer_id=? AND created_at>=UTC_TIMESTAMP()-INTERVAL 1 DAY');$s->execute([(int)($in['notification_id']??0),$uid]);$e=$s->fetch(PDO::FETCH_ASSOC);
    $route=$e?ayooPushResolve($db,$uid,$e,!empty($in['delivery'])):null;
    if(!$route)ayooJson(['success'=>false,'message'=>'This notification or content is no longer available.'],404);
    $data=['route'=>$route,'title'=>$e['title'],'message'=>$e['message'],'category'=>$e['category']];
 } elseif($method==='GET'&&$action==='history') {
    $before=max(0,(int)($in['before_id']??0));
    $s=$db->prepare('SELECT id,event_type,title,message,created_at,read_at FROM customer_push_events WHERE customer_id=? AND created_at>=UTC_TIMESTAMP()-INTERVAL 1 DAY AND (?=0 OR id<?) ORDER BY id DESC LIMIT 40');$s->execute([$uid,$before,$before]);
    $items=$s->fetchAll(PDO::FETCH_ASSOC);$s=$db->prepare('SELECT COUNT(*) FROM customer_push_events WHERE customer_id=? AND created_at>=UTC_TIMESTAMP()-INTERVAL 1 DAY AND read_at IS NULL');$s->execute([$uid]);
    $data=['notifications'=>$items,'unread_count'=>(int)$s->fetchColumn(),'next_before_id'=>count($items)===40?(int)end($items)['id']:null];
 } else ayooJson(['success'=>false,'message'=>'Unsupported action.'],400);
 ayooJson(['success'=>true,'data'=>$data]);
} catch(Throwable $e) {
 if($db->inTransaction())$db->rollBack();
 error_log('[AYOO push API] '.get_class($e));ayooJson(['success'=>false,'message'=>'Notifications are temporarily unavailable.'],503);
}
