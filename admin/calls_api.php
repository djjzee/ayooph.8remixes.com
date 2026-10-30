<?php
declare(strict_types=1);
require_once __DIR__.'/_admin.php';
require_once dirname(__DIR__).'/api/v1/_bootstrap.php';
require_once dirname(__DIR__).'/api/v1/calls/_calls.php';
header('Cache-Control: no-store');
$db=adminDb();
try {
    $actor=adminUser();
    if(!$actor) callFail('Admin authentication required.',401);
    // Fail closed if RBAC has not been installed.
    if(!adminRbacReady($db) || !adminHasPermission('calls.initiate',$actor))callFail('Call permission required.');
    $actor['role']='admin';
    $in=$_SERVER['REQUEST_METHOD']==='POST'?ayooInput():$_GET;
    if($_SERVER['REQUEST_METHOD']==='POST' && (!isset($in['csrf']) || !hash_equals(csrfToken(),(string)$in['csrf']))) callFail('Invalid request token.',419);
    session_write_close();
    if(($in['action']??'')==='qa_create') {
        if($_SERVER['REQUEST_METHOD']!=='POST')callFail('POST required.',405);
        callEnabled($actor);
        if(ayooCallSetting('AYOO_CALLS_QA_ONLY','1')!=='1')callFail('Private QA mode is required.');
        $customer=callAccount($db,(int)($in['customer_id']??0));$rider=callAccount($db,(int)($in['rider_user_id']??0));
        if(!$customer || $customer['role']!=='customer' || !$rider || $rider['role']!=='rider')callFail('Choose an active Customer and Rider account.',422);
        callEnabled($actor,(int)$customer['id']);callEnabled($actor,(int)$rider['id']);
        $db->prepare('INSERT INTO ayoo_call_qa_bookings(customer_id,rider_user_id,created_by,created_at,expires_at) VALUES(?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP()+INTERVAL 2 HOUR)')->execute([$customer['id'],$rider['id'],$actor['id']]);
        ayooJson(['success'=>true,'qa_booking'=>(string)$db->lastInsertId()]);
    }
    if(($in['action']??'')==='booking_recipients') {
        $b=callBooking($db,(string)($in['service']??'order'),(string)($in['booking']??''));
        $q=$db->prepare("SELECT id,name,role FROM users WHERE id IN (?,?) AND status='active' AND role IN ('customer','rider')");$q->execute([$b['customer_id'],$b['rider_user_id']]);
        ayooJson(['success'=>true,'recipients'=>$q->fetchAll(PDO::FETCH_ASSOC)]);
    }
    if(($in['action']??'')==='recipients') {
        if(!empty($in['recipient_id'])){$q=$db->prepare("SELECT id,name,role FROM users WHERE id=? AND role IN ('customer','rider') AND status='active'");$q->execute([(int)$in['recipient_id']]);}
        else {$q=$db->prepare("SELECT id,name,role FROM users WHERE role IN ('customer','rider') AND status='active' AND name LIKE ? ORDER BY name LIMIT 40");$q->execute(['%'.substr((string)($in['q']??''),0,80).'%']);}
        ayooJson(['success'=>true,'recipients'=>$q->fetchAll(PDO::FETCH_ASSOC)]);
    }
    $out=callAction($db,$actor,$in,$_SERVER['REQUEST_METHOD']);
    if(($in['action']??'')==='create') {try{$out['push_accepted']=callPush($db,$out['call']['id']);}catch(Throwable $e){$out['push_accepted']=false;}}
    ayooJson(['success'=>true]+$out);
} catch(Throwable $e) {
    if($db->inTransaction())$db->rollBack();
    ayooJson(['success'=>false,'message'=>$e instanceof DomainException?$e->getMessage():'Calling is temporarily unavailable. Check server setup.'],$e instanceof DomainException?max(400,min(599,$e->getCode())):503);
}
