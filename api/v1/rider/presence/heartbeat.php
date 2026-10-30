<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_rider.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();
$ctx=ayooRiderContext($pdo);
$riderId=(int)$ctx['rider']['rider_id'];
$in=ayooInput();
$active=filter_var($in['active']??true,FILTER_VALIDATE_BOOL,FILTER_NULL_ON_FAILURE);
if($active===null)ayooJson(['success'=>false,'message'=>'Invalid presence state.'],422);
try{
    $pdo->beginTransaction();ayooRiderSessionFence($pdo,$riderId);
    if($active){
        $st=$pdo->prepare('INSERT INTO rider_presence(rider_id,last_seen_at) VALUES(?,NOW()) ON DUPLICATE KEY UPDATE last_seen_at=NOW()');
        $st->execute([$riderId]);
    }else{
        $st=$pdo->prepare('DELETE FROM rider_presence WHERE rider_id=?');
        $st->execute([$riderId]);
    }
    $pdo->commit();
}catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();
    if((int)$e->getCode()===401)ayooJson(['success'=>false,'message'=>$e->getMessage()],401);
    ayooJson(['success'=>false,'message'=>'Rider app presence storage is not installed.'],503);
}
ayooJson(['success'=>true,'data'=>['active'=>$active,'rider_id'=>$riderId]]);
