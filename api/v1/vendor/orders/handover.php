<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_vendor.php';
require_once dirname(__DIR__,2).'/_phase4_handover.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
$pdo=ayooDb(); $ctx=ayooVendorContext($pdo); $in=ayooInput();
$id=(int)($in['order_id']??0);$expected=(int)($in['expected_rider_id']??0);$bags=(int)($in['bag_count']??0);
if($id<=0||$expected<=0||$bags<1||$bags>99) ayooJson(['success'=>false,'message'=>'Valid order, assigned rider and bag count (1-99) required.'],422);
if(!ayooPhase4Enabled()&&!ayooSharedRequiresHandover($pdo,$id))ayooJson(['success'=>false,'message'=>'This booking does not use shared-delivery handover.'],403);
try {
    $pdo->beginTransaction();
    ayooSpAssertVendorOrder($pdo,(int)($in['order_id']??0));
    $result=ayooPhase4RequestHandover($pdo,$id,(int)$ctx['vendor']['vendor_id'],(int)$ctx['user']['id'],$expected,$bags);
    $pdo->commit();
    ayooJson(['success'=>true,'message'=>'Order marked HANDED TO RIDER. The assigned rider can now tap ORDER PICKUP.','data'=>$result]);
 } catch(Throwable $e) {
    if($pdo->inTransaction())$pdo->rollBack();
    $business=($e instanceof RuntimeException||$e instanceof InvalidArgumentException)&&!($e instanceof PDOException);
    if(!$business)error_log('[AYOO vendor order] '.$e->getMessage());
    $status=$e instanceof OutOfBoundsException?404:($e instanceof InvalidArgumentException?422:($business?409:500));
    ayooJson(['success'=>false,'message'=>$business?$e->getMessage():'Unable to complete vendor handover.'],$status);
}
