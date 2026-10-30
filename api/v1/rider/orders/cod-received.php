<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_rider.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
require_once dirname(__DIR__,2).'/_phase6_settlement.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
if(!ayooP5Enabled())ayooJson(['success'=>false,'message'=>'COD confirmation is not enabled for this environment.'],503);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$riderId=(int)$ctx['rider']['rider_id'];$userId=(int)$ctx['user']['id'];
$input=ayooInput();$orderId=(int)($input['order_id']??0);
try{$confirmed=ayooP5Money($input['amount']??'');}catch(Throwable $e){ayooJson(['success'=>false,'message'=>'Enter the exact COD amount received.'],422);}
if($orderId<1||$confirmed<1)ayooJson(['success'=>false,'message'=>'Order and COD amount are required.'],422);
try{
 $pdo->beginTransaction();
 $q=$pdo->prepare("SELECT id,rider_id,customer_id,status,payment_method,payment_status,total FROM orders WHERE id=? AND rider_id=? FOR UPDATE");$q->execute([$orderId,$riderId]);$order=$q->fetch(PDO::FETCH_ASSOC);
 if(!$order||$order['status']!=='delivered')throw new RuntimeException('Only your delivered COD order can be confirmed.');
 if(ayooSpIsOrder($pdo,$orderId)){ayooSpTestCodConfirm($pdo,$orderId,'rider',$userId,$confirmed);$pdo->commit();ayooJson(['success'=>true,'message'=>'TEST COD confirmation recorded. No actual settlement was posted.']);}
 $q=$pdo->prepare("SELECT o.id,b.approved_amount,b.state FROM orders o LEFT JOIN ayoo_phase5_cod_obligations b ON b.service='order' AND b.service_id=o.id AND b.rider_id=? WHERE (o.id=? OR o.delivery_parent_order_id=?) AND o.rider_id=? AND o.status='delivered' AND o.payment_method='cod' ORDER BY o.id FOR UPDATE");$q->execute([$riderId,$orderId,$orderId,$riderId]);$obligations=$q->fetchAll(PDO::FETCH_ASSOC);
 if(!$obligations)throw new RuntimeException('COD reservation is missing. Ask AYOO support to investigate.');
 $expected=0;
 foreach($obligations as $ob){if($ob['approved_amount']===null)throw new RuntimeException('COD reservation is missing. Ask AYOO support to investigate.');$expected+=ayooP5Money($ob['approved_amount']);}
 if($confirmed!==$expected)throw new RuntimeException('COD amount does not match the order. Contact AYOO support.');
 foreach($obligations as $ob){
  $id=(int)$ob['id'];
  if($ob['state']==='reserved'){
   ayooP5Collect($pdo,'order',$id,$riderId,$userId,$ob['approved_amount']);
   $pdo->prepare("UPDATE orders SET payment_status='paid' WHERE id=? AND rider_id=? AND payment_status='unpaid'")->execute([$id,$riderId]);
  }elseif(!in_array($ob['state'],['collected','partial','settled'],true))throw new RuntimeException('COD requires Admin investigation.');
 }
 $pdo->commit();
 // Financial accrual requires both independent confirmations. A repeat click is safe.
 if(ayooP6Enabled()){
  foreach($obligations as $ob){$id=(int)$ob['id'];try{$receipt=ayooOrderReceipt($pdo,$id);if(($receipt['status']??'')==='received')ayooP6AccrueOrder($pdo,$id,$userId);}catch(Throwable $e){error_log('[AYOO COD settlement accrual '.$id.'] '.$e->getMessage());}}
 }
 ayooJson(['success'=>true,'message'=>'COD received recorded. Financial settlement awaits customer confirmation and reconciliation.','data'=>['order_id'=>$orderId,'amount'=>ayooP5Php($expected)]]);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e instanceof RuntimeException?$e->getMessage():'COD confirmation failed.'],409);}
