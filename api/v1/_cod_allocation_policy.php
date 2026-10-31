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
/** Net cash the rider must return after retaining the posted ride earning. */
function ayooCodNetExposure(PDO $pdo,string $service,int $id,mixed $fallback):string {
 $table=match($service){'order'=>'orders','pabili'=>'pabili_requests','pharmacy'=>'pharmacy_requests',default=>null};
 if($table===null||$id<1)return number_format(max(0,(int)round((float)$fallback*100))/100,2,'.','');
 $q=$pdo->prepare("SELECT total,rider_earning FROM {$table} WHERE id=?");$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
 // The fallback is the approved order-specific COD DUE, which can be
 // lower than the full order total when a verified GCash prepayment exists.
 $due=(int)round((float)$fallback*100);
 $earning=(int)round((float)($row['rider_earning']??0)*100);
 return number_format(ayooCodNetCollectedCents($due,$earning)/100,2,'.','');
}
/** A group must fit as a whole; its individual obligations are still reserved atomically. */
function ayooCodBookingAmount(PDO $pdo,array $booking):mixed {
 if(($booking['service']??'')!=='order'||!ayooCodCreditMode($pdo))return $booking['total'];
 $q=$pdo->prepare("SELECT COALESCE(SUM(GREATEST(total-rider_earning,0)),0) FROM orders WHERE (id=? OR delivery_parent_order_id=?) AND payment_method='cod' AND rider_id IS NULL AND status='ready_for_pickup'");$q->execute([(int)$booking['id'],(int)$booking['id']]);return $q->fetchColumn();
}
