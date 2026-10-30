<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_rider.php';
require_once dirname(__DIR__) . '/_identity.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$riderId=(int)$ctx['rider']['rider_id'];
try{
    $state=ayooRiderIdentityState($pdo,$riderId);
    $mode=$state['enrolled']?'verify':'enroll';$steps=['up','down'];$challenge=bin2hex(random_bytes(16));
    $pdo->prepare('INSERT INTO rider_identity_challenges(challenge_id,rider_id,challenge_mode,challenge_steps,expires_at,created_at) VALUES(?,?,?, ?,UTC_TIMESTAMP(6)+INTERVAL 5 MINUTE,UTC_TIMESTAMP(6))')->execute([$challenge,$riderId,$mode,implode(',',$steps)]);
    ayooJson(['success'=>true,'data'=>['challenge_id'=>$challenge,'mode'=>$mode,'steps'=>$steps,'expires_in_seconds'=>300,'identity'=>$state]]);
}catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}
