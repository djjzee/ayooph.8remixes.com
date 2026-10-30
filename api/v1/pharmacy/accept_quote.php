<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_wallet.php';
require_once __DIR__ . '/_pharmacy.php';
require_once dirname(__DIR__) . '/_pricing.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$user=ayooPharmacyCustomer($pdo);$id=(int)(ayooInput()['id']??0);
try{$pdo->beginTransaction();$st=$pdo->prepare("SELECT id,status,quoted_subtotal,delivery_fee,promo_code,vendor_id,payment_method FROM pharmacy_requests WHERE id=? AND customer_id=? FOR UPDATE");$st->execute([$id,(int)$user['id']]);$r=$st->fetch();if(!$r)throw new RuntimeException('Prescription request not found.');if($r['status']!=='quoted'||$r['quoted_subtotal']===null)throw new RuntimeException('This final amount is not ready for acceptance.');
 $promo=ayooPromoValidate($pdo,(string)($r['promo_code']??''),'pharmacy',(float)$r['quoted_subtotal'],(float)$r['delivery_fee'],(int)$r['vendor_id'],(int)$user['id'],true,true);$discount=(float)($promo['discount']??0);$total=round(max(0,(float)$r['quoted_subtotal']+(float)$r['delivery_fee']-$discount),2);
 if($r['payment_method']==='wallet'){ayooWalletCharge($pdo,(int)$user['id'],'pharmacy',$id,(int)round($total*100));$pdo->prepare("UPDATE pharmacy_requests SET payment_status='paid' WHERE id=?")->execute([$id]);}
 $pdo->prepare("UPDATE pharmacy_requests SET status='ready_for_rider',discount_amount=?,total=?,customer_accepted_at=NOW() WHERE id=?")->execute([$discount,$total,$id]);ayooPromoRedeem($pdo,$promo,(int)$user['id'],'pharmacy',$id);ayooPharmacyHistory($pdo,$id,'ready_for_rider',(int)$user['id'],'Customer accepted the pharmacy final amount.'.($promo?' Promo '.$promo['code'].' applied.':'').' Finding a rider.');$pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e->getMessage()],409);}ayooJson(['success'=>true,'message'=>'Final amount accepted. AYOO is finding a rider.','data'=>['discount_amount'=>$discount??0,'total'=>$total??0]]);
