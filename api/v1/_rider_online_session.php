<?php
declare(strict_types=1);

function ayooLifecycleTable(PDO $db,string $name):bool {
    static $tables=[];$key=spl_object_id($db).':'.$name;
    if(!array_key_exists($key,$tables)){$q=$db->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$name]);$tables[$key]=(bool)$q->fetchColumn();}
    return $tables[$key];
}
/** Called while holding the rider row, also on GPS/status/claim mutations. */
function ayooRiderSessionFence(PDO $db,int $rid,?int $tokenId=null,bool $takeover=false):int {
    if(!ayooLifecycleTable($db,'ayoo_rider_online_sessions'))return 0;
    $raw=ayooBearerToken();if($tokenId===null&&$raw===null)return 0; // CLI/dispatch automation has no device identity.
    $q=$db->prepare('SELECT user_id FROM riders WHERE id=? FOR UPDATE');$q->execute([$rid]);$uid=(int)$q->fetchColumn();
    $q=$db->prepare('SELECT id FROM api_tokens WHERE user_id=? AND '.($tokenId!==null?'id=?':'token_hash=?').' AND expires_at>NOW() FOR UPDATE');$q->execute([$uid,$tokenId??hash('sha256',(string)$raw)]);$id=(int)$q->fetchColumn();
    if(!$id)throw new RuntimeException('Your rider session was replaced. Please sign in again.',401);
    $q=$db->prepare('SELECT token_id FROM ayoo_rider_online_sessions WHERE rider_id=? FOR UPDATE');$q->execute([$rid]);$owner=(int)$q->fetchColumn();
    if(!$takeover&&$owner&&$owner!==$id)throw new RuntimeException('This rider is online on another device. Go online here to switch devices.',409);
    return $id;
}
function ayooRiderActivateSession(PDO $db,int $rid,int $tokenId,bool $capable):void {
    if(!ayooLifecycleTable($db,'ayoo_rider_online_sessions'))throw new RuntimeException('Apply SQL 057 before enabling rider sessions.');
    $id=ayooRiderSessionFence($db,$rid,$tokenId,true);
    if(!$capable&&ayooLifecycleTable($db,'ayoo_shared_trips')){$trip=$db->prepare("SELECT id FROM ayoo_shared_trips WHERE rider_id=? AND state IN('active','exception') LIMIT 1");$trip->execute([$rid]);if($trip->fetchColumn())throw new RuntimeException('Update the Rider app before activating a phone while two deliveries are active.');}
    $q=$db->prepare('SELECT user_id FROM riders WHERE id=?');$q->execute([$rid]);$uid=(int)$q->fetchColumn();
    $db->prepare('UPDATE api_tokens SET expires_at=NOW() WHERE user_id=? AND id<>? AND expires_at>NOW()')->execute([$uid,$id]);
    if(ayooLifecycleTable($db,'rider_push_devices'))$db->prepare('UPDATE rider_push_devices SET active=0 WHERE rider_id=? AND api_token_id<>?')->execute([$rid,$id]);
    $db->prepare('INSERT INTO ayoo_rider_online_sessions(rider_id,token_id,shared_trip_capable,activated_at_utc) VALUES(?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE token_id=VALUES(token_id),shared_trip_capable=VALUES(shared_trip_capable),activated_at_utc=UTC_TIMESTAMP()')->execute([$rid,$id,(int)$capable]);
}
function ayooRiderRegisterCapabilities(PDO $db,int $tokenId):void {
    if(!ayooLifecycleTable($db,'ayoo_rider_client_capabilities'))return;
    if(!array_key_exists('HTTP_X_AYOO_SHARED_TRIP',$_SERVER))return;
    $capable=$_SERVER['HTTP_X_AYOO_SHARED_TRIP']==='1';
    $db->prepare('INSERT INTO ayoo_rider_client_capabilities(token_id,shared_trip_capable,seen_at_utc) VALUES(?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE shared_trip_capable=VALUES(shared_trip_capable),seen_at_utc=UTC_TIMESTAMP()')->execute([$tokenId,(int)$capable]);
}
