<?php
declare(strict_types=1);

function ayooSpV2Ready(PDO $pdo):bool {
 static $ready=[];$key=spl_object_id($pdo);if(array_key_exists($key,$ready))return $ready[$key];
 try{$q=$pdo->query("SHOW TABLES LIKE 'ayoo_sp_v2_cashier_totals'");return $ready[$key]=(bool)$q->fetchColumn();}catch(Throwable $e){return $ready[$key]=false;}
}
function ayooSpV2Settings(PDO $pdo,bool $lock=false):array {
 if(!ayooSpV2Ready($pdo))return ['markup_basis_points'=>2000,'absorb_variance_cents'=>0,'major_variance_cents'=>5000,'purchase_float_enabled'=>0];
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_v2_settings WHERE livemode=?'.($lock?' FOR UPDATE':''));$q->execute([ayooFinancialLivemode()]);
 return $q->fetch(PDO::FETCH_ASSOC)?:['markup_basis_points'=>2000,'absorb_variance_cents'=>0,'major_variance_cents'=>5000,'purchase_float_enabled'=>0];
}
/**
 * The customer's checkout (original_total_cents) is the sole authority for
 * AYOO Service fee. V2 markup_basis_points is an ADMIN fallback setting, not
 * permission to add a second or higher service fee at rider cashier time.
 *
 * Recover the initial fee from immutable checkout fields. This also repairs
 * in-progress orders whose mutable handling_cents was overwritten by old V2.
 */
function ayooSpV2CheckoutHandling(array $order,array $shopping):int {
 $delivery=ayooSpCents($order['delivery_fee']);$tip=ayooSpCents($order['tip_amount']);
 if(isset($shopping['original_total_cents'],$shopping['estimated_cents'])){
  $original=(int)$shopping['original_total_cents'];$estimated=(int)$shopping['estimated_cents'];
  $handling=$original-$estimated-$delivery-$tip;
  if($original<0||$estimated<0||$handling<0||$handling>$original)
   throw new RuntimeException('Original checkout Service fee cannot be reconciled. Ask AYOO Finance to review the order.');
  return $handling;
 }
 // Legacy snapshots without checkout fields remain on their *recorded* fee.
 // Never invent a fresh V2 percentage during rider collection.
 if(!array_key_exists('handling_cents',$shopping))
  throw new RuntimeException('Missing recorded checkout Service fee. Ask AYOO Finance to review the order.');
 $handling=(int)$shopping['handling_cents'];
 if($handling<0)throw new RuntimeException('Invalid recorded checkout Service fee.');
 return $handling;
}
function ayooSpV2Pricing(PDO $pdo,array $order,array $shopping,int $actual):array {
 if($actual<1)throw new RuntimeException('Invalid cashier merchandise amount.');
 $cfg=ayooSpV2Settings($pdo);
 $markup=ayooSpV2CheckoutHandling($order,$shopping);
 $estimate=(int)($shopping['estimated_cents']??0);
 $bp=$estimate>0?(int)round($markup*10000/$estimate):0; // informational, not another charge
 $fees=ayooSpCents($order['delivery_fee'])+ayooSpCents($order['tip_amount']);
 $proposed=$actual+$markup+$fees;
 $collected=max(0,(int)($shopping['collected_cents']??0)-(int)($shopping['refunded_cents']??0));
 $codDue=max(0,$proposed-$collected);$refund=max(0,$collected-$proposed);
 return ['actual_cents'=>$actual,'markup_basis_points'=>$bp,'markup_cents'=>$markup,'delivery_cents'=>ayooSpCents($order['delivery_fee']),'tip_cents'=>ayooSpCents($order['tip_amount']),'customer_total_cents'=>$proposed,'collected_cents'=>$collected,'prepaid_cents'=>min($collected,$proposed),'cod_due_cents'=>$codDue,'refund_to_ayoo_pay_cents'=>$refund,'payment_mode'=>$codDue>0?($collected>0?'mixed':'cod'):'prepaid','absorbed_cents'=>0,'additional_funding_required_cents'=>0,'major_variance'=>$codDue>(int)$cfg['major_variance_cents']];
}
function ayooSpV2Cashier(PDO $pdo,int $order):?array {
 if(!ayooSpV2Ready($pdo))return null;$q=$pdo->prepare('SELECT * FROM ayoo_sp_v2_cashier_totals WHERE order_id=?');$q->execute([$order]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function ayooSpV2Actual(PDO $pdo,int $order,array $items):int {
 $itemSum=ayooSpAssertResolved($items);$cashier=ayooSpV2Cashier($pdo,$order);return $cashier?(int)$cashier['amount_cents']:$itemSum;
}
function ayooSpV2SaveCashier(PDO $pdo,array $order,array $shopping,int $rider,int $amount):array {
 if(!ayooSpV2Ready($pdo))throw new RuntimeException('Apply the Shop & Deliver V2 database update first.');
 if($amount<1||$amount>100000000)throw new RuntimeException('Enter the exact cashier total.');
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_items WHERE order_id=?');$q->execute([(int)$order['id']]);$items=$q->fetchAll(PDO::FETCH_ASSOC);$itemSum=ayooSpAssertResolved($items);
 $pricing=ayooSpV2Pricing($pdo,$order,$shopping,$amount);
 $pdo->prepare('INSERT INTO ayoo_sp_v2_cashier_totals(order_id,rider_id,amount_cents,item_sum_cents,markup_cents,absorbed_cents,customer_total_cents) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE rider_id=VALUES(rider_id),amount_cents=VALUES(amount_cents),item_sum_cents=VALUES(item_sum_cents),markup_cents=VALUES(markup_cents),absorbed_cents=VALUES(absorbed_cents),customer_total_cents=VALUES(customer_total_cents),confirmed_at_utc=UTC_TIMESTAMP(6)')->execute([(int)$order['id'],$rider,$amount,$itemSum,$pricing['markup_cents'],$pricing['absorbed_cents'],$pricing['customer_total_cents']]);
 $pdo->prepare('UPDATE ayoo_sp_orders SET actual_cents=?,handling_cents=?,purchase_authorized_total_cents=?,updated_at_utc=UTC_TIMESTAMP(6) WHERE order_id=?')->execute([$amount,$pricing['markup_cents'],$pricing['customer_total_cents'],(int)$order['id']]);
 return $pricing;
}
function ayooSpV2InvalidateCashier(PDO $pdo,int $order):void {
 if(!ayooSpV2Ready($pdo))return;$pdo->prepare('DELETE FROM ayoo_sp_v2_cashier_totals WHERE order_id=?')->execute([$order]);$pdo->prepare('UPDATE ayoo_sp_orders SET purchase_authorized_total_cents=NULL WHERE order_id=?')->execute([$order]);
}
function ayooSpV2PaidByFloat(PDO $pdo,int $order):bool {
 if(!ayooSpV2Ready($pdo))return false;$q=$pdo->prepare("SELECT 1 FROM ayoo_sp_purchase_float_transactions WHERE order_id=? AND type='purchase' AND status='recorded'");$q->execute([$order]);return (bool)$q->fetchColumn();
}
function ayooSpV2StorePaid(PDO $pdo,int $order):bool {
 $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_attempts WHERE order_id=? AND status='succeeded'");
 $q->execute([$order]);
 $claim=function_exists('ayooSpCashClaimRow')?ayooSpCashClaimRow($pdo,$order):null;
 return (bool)$q->fetchColumn() || ayooSpV2PaidByFloat($pdo,$order)
     || ($claim!==null && $claim['status']!=='rejected');
}
function ayooSpV2UseFloat(PDO $pdo,array $order,int $actor,string $requestKey):array {
 if(($order['payment_method']??'')==='cod'&&ayooFinancialLivemode()===1){
   $q=$pdo->prepare('SELECT prepaid_provider_reference FROM ayoo_sp_orders WHERE order_id=?');$q->execute([(int)$order['id']]);
   if($q->fetchColumn()==='live-cod-rider-cash:no-customer-prepayment')throw new RuntimeException('This COD order requires rider cash, not company Purchase Float.');
 }
 if(!ayooSpV2Ready($pdo))throw new RuntimeException('Purchase Float is not installed.');$cfg=ayooSpV2Settings($pdo,true);
 if(empty($cfg['purchase_float_enabled']))throw new RuntimeException('Purchase Float is unavailable.');
 $id=(int)$order['id'];if(function_exists('ayooSpCashClaimed')&&ayooSpCashClaimed($pdo,$id))throw new RuntimeException('Cash advance already declared for this store. Purchase Float is locked.');$q=$pdo->prepare('SELECT * FROM ayoo_sp_v2_cashier_totals WHERE order_id=? FOR UPDATE');$q->execute([$id]);$cash=$q->fetch(PDO::FETCH_ASSOC);if(!$cash)throw new RuntimeException('Confirm the cashier total first.');$amount=(int)$cash['amount_cents'];
 $q=$pdo->prepare('SELECT purchase_authorized_total_cents,handling_cents,original_total_cents,estimated_cents,collected_cents,refunded_cents FROM ayoo_sp_orders WHERE order_id=? FOR UPDATE');$q->execute([$id]);$shopping=$q->fetch(PDO::FETCH_ASSOC);$final=$amount+ayooSpV2CheckoutHandling($order,$shopping)+ayooSpCents($order['delivery_fee'])+ayooSpCents($order['tip_amount']);
 if($shopping['purchase_authorized_total_cents']===null||$final>(int)$shopping['purchase_authorized_total_cents'])throw new RuntimeException('The final cashier total changed. Review it before paying the store.');
 $q=$pdo->prepare("SELECT status FROM ayoo_sp_v3_attempts WHERE order_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE");$q->execute([$id]);$qr=$q->fetchColumn();
 if($qr!==false&&!in_array($qr,['failed','blocked'],true))throw new RuntimeException('QR payment is pending, unknown, or already paid. Refresh it; Purchase Float is locked.');
 $q=$pdo->prepare('SELECT id,amount_cents,status FROM ayoo_sp_purchase_float_transactions WHERE request_key=? FOR UPDATE');$q->execute([$requestKey]);if($old=$q->fetch(PDO::FETCH_ASSOC))return ['transaction_id'=>(int)$old['id'],'amount_cents'=>(int)$old['amount_cents'],'status'=>(string)$old['status'],'idempotent'=>true];
 $q=$pdo->prepare("SELECT id,amount_cents,status FROM ayoo_sp_purchase_float_transactions WHERE order_id=? AND type='purchase' FOR UPDATE");$q->execute([$id]);if($old=$q->fetch(PDO::FETCH_ASSOC))return ['transaction_id'=>(int)$old['id'],'amount_cents'=>(int)$old['amount_cents'],'status'=>(string)$old['status'],'idempotent'=>true];
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_purchase_float_accounts WHERE rider_id=? AND livemode=? FOR UPDATE');$q->execute([(int)$order['rider_id'],ayooFinancialLivemode()]);$account=$q->fetch(PDO::FETCH_ASSOC);
 if(!$account||$account['status']!=='active'||$amount>(int)$account['balance_cents']||$amount>(int)$account['authorized_limit_cents'])throw new RuntimeException('Purchase Float balance or authorization is insufficient. Use QR or ask AYOO Admin.');
 $pdo->prepare('UPDATE ayoo_sp_purchase_float_accounts SET balance_cents=balance_cents-?,revision=revision+1 WHERE rider_id=? AND livemode=?')->execute([$amount,(int)$order['rider_id'],ayooFinancialLivemode()]);
 $pdo->prepare("INSERT INTO ayoo_sp_purchase_float_transactions(order_id,rider_id,livemode,amount_cents,type,status,request_key,reference,actor_user_id) VALUES(?,?,?,?, 'purchase','recorded',?,?,?)")->execute([$id,(int)$order['rider_id'],ayooFinancialLivemode(),$amount,$requestKey,'FLOAT-'.$id.'-'.bin2hex(random_bytes(4)),$actor]);$tx=(int)$pdo->lastInsertId();
 ayooWalletPost($pdo,'sp:v2:float:'.$id,['system:sp_purchase_float'=>-$amount,'system:sp_retail_expense'=>$amount],(ayooFinancialLivemode()===0?'TEST ':'').'Purchase Float retail payment · order #'.$id);
 $pdo->prepare("UPDATE ayoo_sp_orders SET secure_state='FLOAT_PAID',updated_at_utc=UTC_TIMESTAMP(6) WHERE order_id=?")->execute([$id]);
 $pdo->prepare("UPDATE ayoo_sp_purchase_funding SET authorized_cents=?,actual_cents=?,unused_cents=0,state='float_paid',external_reference=? WHERE order_id=?")->execute([$amount,$amount,'FLOAT-'.$tx,$id]);
 return ['transaction_id'=>$tx,'amount_cents'=>$amount,'status'=>'recorded','idempotent'=>false];
}
function ayooSpV2Payload(PDO $pdo,array $order,array $shopping):array {
 if(!ayooSpV2Ready($pdo))return ['v2_ready'=>false];$cash=ayooSpV2Cashier($pdo,(int)$order['id']);$pricing=$cash?ayooSpV2Pricing($pdo,$order,$shopping,(int)$cash['amount_cents']):null;
 $float=null;if(!empty($order['rider_id'])){$q=$pdo->prepare('SELECT balance_cents,authorized_limit_cents,status FROM ayoo_sp_purchase_float_accounts WHERE rider_id=? AND livemode=?');$q->execute([(int)$order['rider_id'],ayooFinancialLivemode()]);$float=$q->fetch(PDO::FETCH_ASSOC)?:null;}
 $q=$pdo->prepare("SELECT id,amount_cents,status,reference FROM ayoo_sp_purchase_float_transactions WHERE order_id=? AND type='purchase' ORDER BY id DESC LIMIT 1");$q->execute([(int)$order['id']]);$tx=$q->fetch(PDO::FETCH_ASSOC)?:null;
 return ['v2_ready'=>true,'cashier_total'=>$cash,'pricing'=>$pricing,'purchase_float'=>['enabled'=>(bool)(ayooSpV2Settings($pdo)['purchase_float_enabled']??false),'account'=>$float,'transaction'=>$tx]];
}
