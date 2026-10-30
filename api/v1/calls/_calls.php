<?php
declare(strict_types=1);
require_once dirname(__DIR__,3).'/config/private_calls.php';
// Authenticated HTTPS polling is the signaling transport. No Firebase database access is needed.
function callFail(string $message, int $status = 403): never { throw new DomainException($message, $status); }
function callRow(PDO $db, string $sql, array $args = []): ?array {
    $q=$db->prepare($sql); $q->execute($args); return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}
function callAccount(PDO $db,int $id): ?array {
    $u=callRow($db,"SELECT u.id,u.role,u.name,r.id rider_id FROM users u LEFT JOIN riders r ON r.user_id=u.id WHERE u.id=? AND u.status='active'",[$id]);
    if(!$u)return null;
    if($u['role']==='rider' && (!(int)$u['rider_id'] || ayooRecordIsDeleted($db,'rider',(int)$u['rider_id'])))return null;
    if($u['role']==='customer' && ayooRecordIsDeleted($db,'customer',$id))return null;
    return $u;
}
function callBooking(PDO $db, string $service, string $reference): array {
    if($service==='qa') {
        if(ayooCallSetting('AYOO_CALLS_QA_ONLY','1')!=='1')callFail('Private QA context is disabled.');
        $b=callRow($db,"SELECT q.id,q.customer_id,q.rider_user_id,r.id rider_id,'rider_assigned' status FROM ayoo_call_qa_bookings q JOIN riders r ON r.user_id=q.rider_user_id WHERE q.id=? AND q.expires_at>UTC_TIMESTAMP()",[(int)$reference]);
        if(!$b)callFail('Private QA context expired or was not found.');
        callEnabled(['id'=>$b['customer_id']],(int)$b['rider_user_id']);return $b;
    }
    $table=match($service){'order'=>'orders','pabili'=>'pabili_requests','pharmacy'=>'pharmacy_requests',default=>callFail('Invalid booking type.',422)};
    $ref=$service==='order'?'order_no':'request_no';
    $b=callRow($db,"SELECT b.id,b.customer_id,b.rider_id,b.status,r.user_id rider_user_id FROM {$table} b LEFT JOIN riders r ON r.id=b.rider_id WHERE (b.id=? OR b.{$ref}=?) LIMIT 1",[ctype_digit($reference)?(int)$reference:0,$reference]);
    if(!$b || ayooRecordIsDeleted($db,$service,(int)$b['id']) || !in_array($b['status'],['accepted','preparing','ready_for_pickup','ready_for_rider','rider_assigned','shopping','purchasing','arrived_at_shop','purchased','arrived_at_pharmacy','picked_up','on_the_way'],true) || !(int)$b['rider_user_id']) callFail('An active assigned booking is required.');
    return $b;
}
function callPairAllowed(string $caller, string $recipient, bool $sameBooking, bool $purpose): bool {
    return ($caller==='admin' && in_array($recipient,['customer','rider'],true) && $purpose)
        || ($sameBooking && (($caller==='customer' && $recipient==='rider') || ($caller==='rider' && $recipient==='customer')));
}
function callEnabled(array $actor, int $recipient=0): void {
    if(ayooCallSetting('AYOO_CALLS_ENABLED','0')!=='1') callFail('Internet calls are not enabled on this server.',503);
    if(ayooCallSetting('AYOO_CALLS_QA_ONLY','1')==='1') {
        $ids=array_map('intval',explode(',',ayooCallSetting('AYOO_CALLS_QA_USER_IDS','')));
        if(!in_array((int)$actor['id'],$ids,true) || ($recipient && !in_array($recipient,$ids,true))) callFail('Account is not enabled for private call testing.');
    }
}
function callFinish(PDO $db, array $c, string $state): void {
    $db->prepare("UPDATE ayoo_calls SET state=?,ended_at=UTC_TIMESTAMP(),duration_seconds=IF(answered_at IS NULL,0,GREATEST(0,TIMESTAMPDIFF(SECOND,answered_at,UTC_TIMESTAMP()))) WHERE id=? AND state IN ('ringing','accepted')")->execute([$state,$c['id']]);
    $db->prepare('UPDATE ayoo_call_locks SET call_id=NULL WHERE call_id=?')->execute([$c['id']]);
    $db->prepare('DELETE FROM ayoo_call_signals WHERE call_id=?')->execute([$c['id']]);
}
function callRevalidate(PDO $db, array $c): bool {
    foreach(['caller','recipient'] as $side) {
        $u=callAccount($db,(int)$c[$side.'_id']);
        if(!$u || $u['role']!==$c[$side.'_role']) return false;
    }
    if(!$c['booking_id']) return $c['caller_role']==='admin';
    try { $b=callBooking($db,$c['service'],(string)$c['booking_id']); } catch(DomainException $e) { return false; }
    if($c['caller_role']==='admin') return (int)$c['recipient_id']===(int)$b[$c['recipient_role']==='rider'?'rider_user_id':'customer_id'];
    return (int)$b['customer_id']===(int)$c[$c['caller_role']==='customer'?'caller_id':'recipient_id'] && (int)$b['rider_user_id']===(int)$c[$c['caller_role']==='rider'?'caller_id':'recipient_id'];
}
function callSweep(PDO $db): void {
    $rows=$db->query("SELECT * FROM ayoo_calls WHERE state IN ('ringing','accepted') ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_ASSOC);
    foreach($rows as $c) {
        if(!callRevalidate($db,$c)) { callFinish($db,$c,'booking_changed'); continue; }
        $now=time();
        if(strtotime($c['expires_at'].' UTC')<=$now) callFinish($db,$c,$c['state']==='ringing'?'missed':'ended');
        elseif($c['state']==='accepted' && min(strtotime($c['caller_seen'].' UTC'),strtotime($c['recipient_seen'].' UTC'))<$now-120) callFinish($db,$c,'disconnected');
    }
}
function callIce(): array {
    $servers=[['urls'=>['stun:stun.l.google.com:19302']]];
    $urls=array_values(array_filter(array_map('trim',explode(',',ayooEnv('AYOO_TURN_URLS','')))));
    $secret=ayooEnv('AYOO_TURN_SECRET','');
    if($urls && $secret!=='') {
        $user=(time()+7200).':'.bin2hex(random_bytes(8));
        $servers[]=['urls'=>$urls,'username'=>$user,'credential'=>base64_encode(hash_hmac('sha1',$user,$secret,true))];
    }
    return ['ice_servers'=>$servers,'direct_testing_only'=>count($servers)===1];
}
function callPayload(PDO $db,array $c,array $actor,int $after=0): array {
    $out=array_intersect_key($c,array_flip(['id','state','service','booking_id','created_at','answered_at','ended_at','duration_seconds']));
    $mine=(int)$actor['id']===(int)$c['caller_id'];
    $peer=callRow($db,'SELECT name FROM users WHERE id=?',[$c[$mine?'recipient_id':'caller_id']]);
    $out['peer_name']=(!$mine && $c['caller_role']==='admin')?'AYOO Support':($peer['name']??'AYOO');
    $out['peer_role']=$c[$mine?'recipient_role':'caller_role']; $out['outgoing']=$mine;
    $q=$db->prepare('SELECT id,kind,payload FROM ayoo_call_signals WHERE call_id=? AND sender_id<>? AND id>? ORDER BY id LIMIT 100');$q->execute([$c['id'],$actor['id'],max(0,$after)]);
    $out['signals']=array_map(static function($s){$s['payload']=json_decode($s['payload'],true);return $s;},$q->fetchAll(PDO::FETCH_ASSOC));
    return $out;
}
function callAction(PDO $db,array $actor,array $in,string $method): array {
    if(!in_array($actor['role'],['admin','customer','rider'],true)) callFail('This account cannot use calling.');
    callEnabled($actor);
    $action=(string)($in['action']??'inbox');
    if($method!=='POST' && !in_array($action,['inbox','status','history'],true)) callFail('POST required.',405);
    // All call mutations serialize against the same small mutex. Booking/finance data is never written.
    $db->beginTransaction();
    $db->exec('INSERT IGNORE INTO ayoo_call_locks(user_id) VALUES(0)');
    $db->query('SELECT user_id FROM ayoo_call_locks WHERE user_id=0 FOR UPDATE')->fetch();
    callSweep($db);
    if($action==='history') {
        $q=$db->prepare('SELECT id,state,created_at,answered_at,ended_at,duration_seconds FROM ayoo_calls WHERE caller_id=? OR recipient_id=? ORDER BY created_at DESC LIMIT 30');$q->execute([$actor['id'],$actor['id']]);$out=['history'=>$q->fetchAll(PDO::FETCH_ASSOC)];
    } elseif($action==='create') {
        $purpose=trim((string)($in['purpose']??''));$b=null;$service=(string)($in['service']??'order');
        if(isset($in['target_role']) && !in_array($in['target_role'],['customer','rider'],true)) callFail('Calling this role is prohibited.');
        if($actor['role']==='admin') {
            if(strlen($purpose)<8 || strlen($purpose)>240) callFail('Enter a support purpose (8–240 characters).',422);
            $target=(int)($in['recipient_id']??0);
            if(!empty($in['booking'])) $b=callBooking($db,$service,(string)$in['booking']);
        } else {
            $b=callBooking($db,$service,(string)($in['booking']??''));
            $field=$actor['role']==='customer'?'customer_id':'rider_user_id';
            if((int)$b[$field] !== (int)$actor['id']) callFail('Booking does not belong to this account.');
            $target=(int)$b[$actor['role']==='customer'?'rider_user_id':'customer_id'];
            if(isset($in['recipient_id']) && (int)$in['recipient_id']!==$target) callFail('Recipient does not match assigned booking.');
        }
        if($b&&$service!=='qa'){$table=match($service){'order'=>'orders','pabili'=>'pabili_requests','pharmacy'=>'pharmacy_requests'};$bookingLock=$db->prepare("SELECT status FROM $table WHERE id=? FOR UPDATE");$bookingLock->execute([(int)$b['id']]);if(in_array($bookingLock->fetchColumn(),['delivered','cancelled','rejected'],true))callFail('This delivery conversation is closed.',409);}
        $peer=callAccount($db,$target);
        if(!$peer || $target===(int)$actor['id'] || !callPairAllowed($actor['role'],$peer['role'],$b!==null,$purpose!=='')) callFail('Call is not permitted.');
        if($b && $actor['role']==='admin' && (int)$b[$peer['role']==='customer'?'customer_id':'rider_user_id']!==$target) callFail('Recipient does not match booking.');
        callEnabled($actor,$target);
        $recent=callRow($db,'SELECT COUNT(*) total FROM ayoo_calls WHERE caller_id=? AND created_at>UTC_TIMESTAMP()-INTERVAL 5 MINUTE',[$actor['id']]);
        if((int)$recent['total']>=6) callFail('Call limit reached. Please wait five minutes.',429);
        foreach([(int)$actor['id'],$target] as $id) {
            $db->prepare('INSERT IGNORE INTO ayoo_call_locks(user_id) VALUES(?)')->execute([$id]);
            if(callRow($db,'SELECT call_id FROM ayoo_call_locks WHERE user_id=?',[$id])['call_id']) callFail('An account is busy on another call.',409);
        }
        $id=bin2hex(random_bytes(16));
        $db->prepare("INSERT INTO ayoo_calls(id,caller_id,recipient_id,caller_role,recipient_role,service,booking_id,purpose,created_at,expires_at,caller_seen,recipient_seen) VALUES(?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP()+INTERVAL 45 SECOND,UTC_TIMESTAMP(),UTC_TIMESTAMP())")->execute([$id,$actor['id'],$target,$actor['role'],$peer['role'],$b?$service:null,$b?$b['id']:null,$actor['role']==='admin'?$purpose:null]);
        $db->prepare('UPDATE ayoo_call_locks SET call_id=? WHERE user_id IN (?,?)')->execute([$id,$actor['id'],$target]);
        $c=callRow($db,'SELECT * FROM ayoo_calls WHERE id=?',[$id]);$out=['call'=>callPayload($db,$c,$actor)]+callIce();
    } else {
        if($action==='inbox') $c=callRow($db,"SELECT * FROM ayoo_calls WHERE (caller_id=? OR recipient_id=?) AND state IN ('ringing','accepted') ORDER BY created_at DESC LIMIT 1",[$actor['id'],$actor['id']]);
        else $c=callRow($db,'SELECT * FROM ayoo_calls WHERE id=? AND (caller_id=? OR recipient_id=?)',[(string)($in['call_id']??''),$actor['id'],$actor['id']]);
        if(!$c && $action!=='inbox') callFail('Call not found.',404);
        if($c) {
            $mine=(int)$c['caller_id']===(int)$actor['id'];$live=in_array($c['state'],['ringing','accepted'],true);
            if(!in_array($action,['inbox','status'],true)) {
                if(!$live) callFail('Call has already ended.',409);
                if($action==='accept') {
                    if($mine || $c['state']!=='ringing') callFail('Only the ringing recipient can answer.',409);
                    $db->prepare("UPDATE ayoo_calls SET state='accepted',answered_at=UTC_TIMESTAMP(),expires_at=UTC_TIMESTAMP()+INTERVAL 1 HOUR,caller_seen=UTC_TIMESTAMP(),recipient_seen=UTC_TIMESTAMP() WHERE id=?")->execute([$c['id']]);
                } elseif(in_array($action,['decline','cancel','end'],true)) {
                    if(($action==='decline' && ($mine || $c['state']!=='ringing')) || ($action==='cancel' && (!$mine || $c['state']!=='ringing'))) callFail('Invalid call action.',409);
                    callFinish($db,$c,match($action){'decline'=>'declined','cancel'=>'cancelled',default=>'ended'});
                } elseif($action==='signal') {
                    if($c['state']!=='accepted') callFail('Answer the call before signaling.',409);
                    $kind=(string)($in['kind']??'');$p=$in['payload']??[];$nonce=(string)($in['nonce']??'');
                    if(!preg_match('/^[a-zA-Z0-9-]{8,64}$/',$nonce) || !is_array($p)) callFail('Invalid signal.',422);
                    if(($kind==='offer' && !$mine) || ($kind==='answer' && $mine) || !in_array($kind,['offer','answer','ice'],true)) callFail('Invalid signaling direction.');
                    if($kind==='ice') $p=array_intersect_key($p,array_flip(['candidate','sdpMid','sdpMLineIndex']));
                    else $p=['type'=>$kind,'sdp'=>(string)($p['sdp']??'')];
                    $payload=json_encode($p,JSON_THROW_ON_ERROR);
                    if(strlen($payload)>64000 || ($kind!=='ice' && (!str_starts_with($p['sdp'],'v=0') || preg_match('/^m=video/m',$p['sdp'])))) callFail('Only audio signaling is allowed.',422);
                    $count=callRow($db,'SELECT COUNT(*) total FROM ayoo_call_signals WHERE call_id=? AND sender_id=?',[$c['id'],$actor['id']]);
                    if((int)$count['total']>=300) callFail('Signal limit reached.',429);
                    $db->prepare('INSERT IGNORE INTO ayoo_call_signals(call_id,sender_id,kind,payload,nonce,created_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())')->execute([$c['id'],$actor['id'],$kind,$payload,$nonce]);
                } else callFail('Unknown call action.',422);
            }
            $column=$mine?'caller_seen':'recipient_seen';$db->prepare("UPDATE ayoo_calls SET {$column}=UTC_TIMESTAMP() WHERE id=?")->execute([$c['id']]);
            $c=callRow($db,'SELECT * FROM ayoo_calls WHERE id=?',[$c['id']]);
        }
        // Acknowledging ICE/SDP must not echo the other participant's SDP or regenerate TURN credentials.
        $after=in_array($action,['inbox','status'],true)?(int)($in['after']??0):PHP_INT_MAX;
        $out=['call'=>$c?callPayload($db,$c,$actor,$after):null];
        if($action==='inbox'||($action==='status'&&!array_key_exists('after',$in)))$out+=callIce();
        if($action==='inbox' && ayooCallSetting('AYOO_CALLS_QA_ONLY','1')==='1' && in_array($actor['role'],['customer','rider'],true)){
            $field=$actor['role']==='customer'?'customer_id':'rider_user_id';
            $qa=callRow($db,"SELECT id FROM ayoo_call_qa_bookings WHERE {$field}=? AND expires_at>UTC_TIMESTAMP() ORDER BY id DESC LIMIT 1",[$actor['id']]);
            $out['qa_booking']=$qa?(string)$qa['id']:null;
        }
    }
    $db->commit();return $out;
}
function callPush(PDO $db,string $id): bool {
    $c=callRow($db,"SELECT * FROM ayoo_calls WHERE id=? AND state='ringing' AND expires_at>UTC_TIMESTAMP()",[$id]);if(!$c)return false;
    $r=$c['recipient_role'];$table=$r==='rider'?'rider_push_devices':'customer_push_devices';$column=$r==='rider'?'rider_user_id':'customer_id';
    $q=$db->prepare("SELECT d.fcm_token FROM {$table} d JOIN api_tokens t ON t.id=d.api_token_id AND t.user_id=d.{$column} WHERE d.{$column}=? AND d.active=1 AND d.permission_granted=1 AND t.expires_at>NOW() LIMIT 10");$q->execute([$c['recipient_id']]);
    $messages=[];foreach($q->fetchAll(PDO::FETCH_COLUMN) as $token) $messages[]=['token'=>$token,'data'=>['type'=>'AYOO_CALL','call_id'=>$id],'android'=>['priority'=>'HIGH','ttl'=>'40s']];
    if(!$messages)return false;
    require_once dirname(__DIR__,3).'/config/customer_push_fcm.php';
    $results=ayooPushFcmBatch($messages);foreach($results as $result)if($result['http']===200)return true;return false;
}
