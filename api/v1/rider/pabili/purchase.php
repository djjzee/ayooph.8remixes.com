<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/_wallet.php';
require_once __DIR__ . '/_pabili.php';
require_once dirname(__DIR__,2) . '/_pricing.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$rid=(int)$ctx['rider']['rider_id'];$uid=(int)$ctx['user']['id'];$in=ayooInput();$id=(int)($in['id']??0);$amount=(float)($in['actual_amount']??0);if($amount<=0||$amount>1000000)ayooJson(['success'=>false,'message'=>'Enter the actual purchase amount.'],422);
$receipt=ayooPabiliSaveImage(isset($in['receipt_image_base64'])?(string)$in['receipt_image_base64']:null,'receipt');if($receipt===null)ayooJson(['success'=>false,'message'=>'Upload the actual store receipt before confirming the purchase.'],422);
try{$pdo->beginTransaction();$st=$pdo->prepare("SELECT id,customer_id,delivery_fee,promo_code,platform_commission_rate,payment_method,estimated_budget,total FROM pabili_requests WHERE id=? AND rider_id=? AND status='arrived_at_shop' FOR UPDATE");$st->execute([$id,$rid]);$r=$st->fetch();if(!$r)throw new RuntimeException('Pabili request is not ready for purchase confirmation.');
 $promo=null;$discount=0.0;if(!empty($r['promo_code'])){$promo=ayooPromoValidate($pdo,(string)$r['promo_code'],'pabili',$amount,(float)$r['delivery_fee'],null,(int)$r['customer_id'],false);$discount=(float)($promo['discount']??0);}
 $commission=round($amount*(float)$r['platform_commission_rate']/100,2);$total=round(max(0,$amount+(float)$r['delivery_fee']-$discount),2);
 if(ayooP5Enabled() && $r['payment_method']==='cod')ayooP5AdjustReserved($pdo,'pabili',$id,$rid,$total,$uid);
 if($r['payment_method']==='wallet'){if($amount>(float)$r['estimated_budget'])throw new RuntimeException('Actual purchase exceeds the customer-authorized wallet budget. Contact the customer before buying.');ayooWalletAdjustCharge($pdo,(int)$r['customer_id'],$id,(int)round(($total-(float)$r['total'])*100),'pabili');}
 $pdo->prepare("UPDATE pabili_requests SET status='purchased',actual_purchase_amount=?,discount_amount=?,platform_commission=?,total=?,receipt_image_url=?,purchased_at=NOW() WHERE id=?")->execute([$amount,$discount,$commission,$total,$receipt,$id]);$pdo->prepare("UPDATE promotion_redemptions SET discount_amount=? WHERE service_type='pabili' AND transaction_id=?")->execute([$discount,$id]);$pdo->prepare("INSERT INTO pabili_status_history (pabili_id,status,actor_user_id,note) VALUES (?,'purchased',?,?)")->execute([$id,$uid,'Actual purchase amount: ₱'.number_format($amount,2)]);$pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e->getMessage()],409);}ayooJson(['success'=>true,'message'=>'Purchase and receipt saved.','data'=>['actual_amount'=>$amount,'discount_amount'=>$discount,'total'=>$total,'receipt_image_url'=>$receipt]]);
