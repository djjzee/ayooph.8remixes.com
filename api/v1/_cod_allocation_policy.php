<?php
declare(strict_types=1);
/** COD allocation is a credit exposure ceiling, never a spendable wallet deposit. */
function ayooCodCreditPolicy(PDO $pdo):array {
 try{$q=$pdo->query("SELECT allocation_mode,default_limit,jobs_radius_km FROM ayoo_rider_cod_policy WHERE id=1");$row=$q->fetch(PDO::FETCH_ASSOC);return $row?:[];}catch(PDOException $e){return [];}
}
function ayooCodCreditMode(PDO $pdo):bool {return (ayooCodCreditPolicy($pdo)['allocation_mode']??'')==='credit_limit';}
function ayooCodLegacyActivationBlock(?string $reason):bool {return $reason==='COD disabled after initial approval; separate Admin activation required.';}
function ayooCodAllocationError(int $available,int $required):string {return 'Your COD allocation balance is not enough. Available: PHP '.number_format($available/100,2,'.',',').'; required: PHP '.number_format($required/100,2,'.',',').'.';}
/**
 * A COD rider retains at most the ride earning from money physically collected.
 * The remaining COD obligation is the only amount owed back to AYOO.
 * Positive prepaid balances are handled separately and never claimed as cash.
 */
function ayooCodNetCollectedCents(int $customerCodCents,int $earningCents):int {
 if($customerCodCents<0||$earningCents<0)throw new InvalidArgumentException('Negative COD or rider earning.');
 return max(0,$customerCodCents-min($customerCodCents,$earningCents));
}
/** Only an unreimbursed, receipt-matched advance or the exact COD-retained
 * reimbursement marker may reduce retail cash owed to AYOO. */
function ayooCodRetailRetainable(array $claim,int $orderId,int $actual,int $riderId):bool {
    return $actual>0&&$riderId>0&&(int)($claim['rider_id']??0)===$riderId
      &&(int)($claim['amount_cents']??-1)===$actual
      &&(($claim['status']??'')==='declared'
        ||(($claim['status']??'')==='reimbursed'
          &&($claim['reimbursement_reference']??'')==='COD-RETAINED-'.$orderId));
}
/** Net cash the rider must return after retaining the posted ride earning. */
function ayooCodNetExposure(PDO $pdo,string $service,int $id,mixed $fallback):string {
 $table=match($service){'order'=>'orders','pabili'=>'pabili_requests','pharmacy'=>'pharmacy_requests',default=>null};
 if($table===null||$id<1)return number_format(max(0,(int)round((float)$fallback*100))/100,2,'.','');
 // Preserve legacy schema compatibility for COD pricing checks, including
 // older tests that only expose total + rider_earning columns.
 $q=$pdo->prepare("SELECT total,rider_earning FROM {$table} WHERE id=?");
 $q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC)?:[];
 // The fallback is the order-specific COD amount, which may be less than the
 // customer's full total following an independently verified prepayment.
 $due=(int)round((float)$fallback*100);
 $earning=(int)round((float)($row['rider_earning']??0)*100);
 $retailRetained=0;
 if($service==='order'&&function_exists('ayooSpCashClaimRow')){
   $q=$pdo->prepare("SELECT payment_method,fulfillment_mode,rider_id FROM orders WHERE id=?");
   $q->execute([$id]);$payment=$q->fetch(PDO::FETCH_ASSOC)?:[];
   if(($payment['payment_method']??'')==='cod'
      &&($payment['fulfillment_mode']??'')==='smart_pabili'){
   // Never reduce a COD exposure merely on a rider's unverified declaration.
   // The itemized receipt + pickup proof must already have completed purchase.
   $q=$pdo->prepare("SELECT state,actual_cents FROM ayoo_sp_orders WHERE order_id=?");
   $q->execute([$id]);$shop=$q->fetch(PDO::FETCH_ASSOC)?:[];
   if(in_array((string)($shop['state']??''),['purchase_completed','completed'],true)){
     $claim=ayooSpCashClaimRow($pdo,$id);
     if($claim && ayooCodRetailRetainable($claim,$id,(int)($shop['actual_cents']??-1),(int)($payment['rider_id']??0))){
       $retailRetained=(int)$claim['amount_cents'];
     }
   }
   }
 }
 // Cash-to-cash: the rider already owns the purchased goods cost and physically
 // keeps their delivery earning. Only AYOO net commission is remittable.
 // Prepaid purchases/QR-funded stores keep the existing COD net calculation.
 $net=$retailRetained>0
   ? ayooSpCashCodSplit($due,$retailRetained,$earning)['ayoo_net_remittance_cents']
   : ayooCodNetCollectedCents($due,$earning);
 return number_format($net/100,2,'.','');
}
/** A group must fit as a whole; its individual obligations are still reserved atomically. */
function ayooCodBookingAmount(PDO $pdo,array $booking):mixed {
 if(($booking['service']??'')!=='order'||!ayooCodCreditMode($pdo))return $booking['total'];
 $q=$pdo->prepare("SELECT COALESCE(SUM(GREATEST(total-rider_earning,0)),0) FROM orders WHERE (id=? OR delivery_parent_order_id=?) AND payment_method='cod' AND rider_id IS NULL AND status='ready_for_pickup'");$q->execute([(int)$booking['id'],(int)$booking['id']]);return $q->fetchColumn();
}
