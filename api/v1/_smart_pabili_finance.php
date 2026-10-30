<?php
declare(strict_types=1);

/** Operational purchase advances are recorded bank/e-wallet transfers, never rider earnings. */
function ayooSpOperationalReady(PDO $pdo):bool {
 try{return (bool)$pdo->query('SELECT 1 FROM ayoo_sp_schema_versions WHERE schema_version=2')->fetchColumn();}
 catch(Throwable $e){return false;}
}
function ayooSpOperationalSettings(PDO $pdo):array {
 if(!ayooSpOperationalReady($pdo))return [];
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_operational_settings WHERE livemode=?');$q->execute([ayooFinancialLivemode()]);return $q->fetch(PDO::FETCH_ASSOC)?:[];
}
function ayooSpOperationalEnabled(PDO $pdo):bool {
 $s=ayooSpOperationalSettings($pdo);
 return (int)($s['enabled']??0)===1&&($s['funding_method']??'')==='manual_transfer';
}
function ayooSpPurchasingEnabled(PDO $pdo):bool {if(ayooSpV3Ready($pdo))return ayooSpV3CanCheckout($pdo);return ayooSpTestEnabled($pdo)||ayooSpOperationalEnabled($pdo);}
function ayooSpOperationalOrder(PDO $pdo,int $id):bool {
 if(!ayooSpOperationalReady($pdo))return false;
 $q=$pdo->prepare('SELECT execution_mode FROM ayoo_sp_orders WHERE order_id=?');$q->execute([$id]);return in_array($q->fetchColumn(),['operational','secure_v3'],true);
}
function ayooSpMoneyContext(PDO $pdo,int $id):array {
 if(!$pdo->inTransaction())throw new LogicException('Purchase finance requires a locked transaction.');
 $q=$pdo->prepare("SELECT o.*,s.state shopping_state,s.execution_mode,s.actual_cents,s.final_total_cents,s.handling_cents,s.collected_cents,s.refunded_cents,s.settled_at_utc,s.customer_received_at_utc,s.rider_cod_confirmed_at_utc,s.developer_share_bp,s.receipt_path FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE o.id=? AND o.fulfillment_mode='smart_pabili' FOR UPDATE");$q->execute([$id]);$o=$q->fetch(PDO::FETCH_ASSOC);
 if(!$o||$o['execution_mode']!=='operational'||(int)$o['financial_livemode']!==ayooFinancialLivemode())throw new RuntimeException('Operational shopping order from the active payment mode required.');
 require_once __DIR__.'/_wallet.php';ayooWalletAssertReady($pdo);return $o;
}
function ayooSpTransferred(PDO $pdo,int $id,string $direction):int {
 $q=$pdo->prepare("SELECT COALESCE(SUM(amount_cents),0) FROM ayoo_sp_fund_transfers WHERE order_id=? AND direction=? AND state='confirmed'");$q->execute([$id,$direction]);return (int)$q->fetchColumn();
}
function ayooSpTransferRecord(PDO $pdo,int $id,string $direction,int $cents,string $channel,string $reference,int $actor,bool $admin):int {
 $o=ayooSpMoneyContext($pdo,$id);$reference=trim($reference);
 if(!in_array($direction,['advance','return','cod_remittance'],true)||$cents<1||$cents>100000000||!in_array($channel,['bank','gcash','maya','cash'],true)||!preg_match('/^[A-Za-z0-9][A-Za-z0-9 .:_\/-]{5,119}$/D',$reference))throw new RuntimeException('Enter a positive amount, transfer channel and valid unique reference (6–120 characters).');
 if(empty($o['rider_id']))throw new RuntimeException('Assign a rider before recording purchase transfers.');
 $q=$pdo->prepare('SELECT user_id FROM riders WHERE id=?');$q->execute([(int)$o['rider_id']]);$riderUser=(int)$q->fetchColumn();
 if($direction==='advance'&&!$admin)throw new RuntimeException('Only AYOO Finance can record an actual outgoing advance.');
 if(!$admin&&$actor!==$riderUser)throw new RuntimeException('Assigned rider required.');
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_fund_transfers WHERE livemode=? AND channel=? AND external_reference=? FOR UPDATE');$q->execute([ayooFinancialLivemode(),$channel,$reference]);$prior=$q->fetch(PDO::FETCH_ASSOC);
 if($prior){if((int)$prior['order_id']!==$id||$prior['direction']!==$direction||(int)$prior['amount_cents']!==$cents||(int)$prior['recorded_by']!==$actor)throw new RuntimeException('Transfer reference is already used for another transaction.');return (int)$prior['id'];}
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_purchase_funding WHERE order_id=? FOR UPDATE');$q->execute([$id]);$fund=$q->fetch(PDO::FETCH_ASSOC);
 $pending=$pdo->prepare("SELECT COALESCE(SUM(amount_cents),0) FROM ayoo_sp_fund_transfers WHERE order_id=? AND direction=? AND state='recorded'");$pending->execute([$id,$direction]);$pendingAmount=(int)$pending->fetchColumn();
 if($direction==='advance'){
  if($o['status']!=='rider_assigned'||$fund['actual_cents']!==null||$o['shopping_state']==='cancellation_review')throw new RuntimeException('Advances require an active, unpurchased assigned order.');
  $q=$pdo->prepare('SELECT limit_cents,enabled FROM ayoo_sp_operational_rider_limits WHERE rider_id=? AND livemode=? FOR UPDATE');$q->execute([(int)$o['rider_id'],ayooFinancialLivemode()]);$capacity=$q->fetch(PDO::FETCH_ASSOC);
  if(!$capacity||(int)$capacity['enabled']!==1||(int)$fund['authorized_cents']+$pendingAmount+$cents>(int)$capacity['limit_cents'])throw new RuntimeException('Transfer exceeds the rider purchase limit.');
 }elseif($direction==='return'){
  if($fund['actual_cents']===null&&$o['shopping_state']!=='cancellation_review'&&$o['status']!=='cancelled')throw new RuntimeException('Reconcile the purchase or request cancellation before returning funds.');
  $expected=(int)$fund['authorized_cents']-(int)($fund['actual_cents']??0);
  if(ayooSpTransferred($pdo,$id,'return')+$pendingAmount+$cents>$expected)throw new RuntimeException('Return exceeds the unused purchase funds.');
 }else{
  if($o['payment_method']!=='cod'||$o['status']!=='delivered'||$o['rider_cod_confirmed_at_utc']===null)throw new RuntimeException('Confirm the delivered COD collection first.');
  if(ayooSpTransferred($pdo,$id,'cod_remittance')+$pendingAmount+$cents>(int)$o['final_total_cents'])throw new RuntimeException('Remittance exceeds the final COD collected.');
 }
 $pdo->prepare('INSERT INTO ayoo_sp_fund_transfers(order_id,rider_id,livemode,direction,amount_cents,channel,external_reference,recorded_by) VALUES(?,?,?,?,?,?,?,?)')->execute([$id,(int)$o['rider_id'],ayooFinancialLivemode(),$direction,$cents,$channel,$reference,$actor]);return (int)$pdo->lastInsertId();
}
function ayooSpTransferConfirm(PDO $pdo,int $id,int $transferId,int $cents,int $actor,bool $admin):void {
 $o=ayooSpMoneyContext($pdo,$id);
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_fund_transfers WHERE id=? AND order_id=? FOR UPDATE');$q->execute([$transferId,$id]);$t=$q->fetch(PDO::FETCH_ASSOC);
 if(!$t||(int)$t['amount_cents']!==$cents||(int)$t['rider_id']!==(int)$o['rider_id'])throw new RuntimeException('Transfer amount or assigned rider does not match.');
 $advance=$t['direction']==='advance';
 $q=$pdo->prepare('SELECT user_id FROM riders WHERE id=?');$q->execute([(int)$o['rider_id']]);$riderUser=(int)$q->fetchColumn();
 if($advance?($admin||$actor!==$riderUser):!$admin)throw new RuntimeException('The receiving party must verify this actual transfer.');
 if($actor===(int)$t['recorded_by'])throw new RuntimeException('A different receiving party must independently verify the transfer.');
 if($t['state']==='confirmed')return;
 if($t['state']!=='recorded')throw new RuntimeException('Transfer is not awaiting confirmation.');
 if($advance&&$o['status']!=='rider_assigned')throw new RuntimeException('Finance must investigate advances for orders without an active assigned rider.');
 $account='system:sp_purchase_rider:'.$o['rider_id'];
 if($advance){
  ayooWalletPost($pdo,'sp:transfer:'.$transferId,[$account=>$cents,'system:sp_external_bank'=>-$cents],'Verified physical purchase advance · order #'.$id);
  $pdo->prepare("UPDATE ayoo_sp_purchase_funding SET authorized_cents=authorized_cents+?,state='funds_received',external_reference=?,authorized_by=?,authorized_at_utc=UTC_TIMESTAMP(6) WHERE order_id=?")->execute([$cents,$t['external_reference'],(int)$t['recorded_by'],$id]);
 }elseif($t['direction']==='return'){
  ayooWalletPost($pdo,'sp:transfer:'.$transferId,[$account=>-$cents,'system:sp_external_bank'=>$cents],'Verified unused purchase funds returned · order #'.$id);
 }else{
  ayooWalletPost($pdo,'sp:transfer:'.$transferId,['system:sp_cod_rider:'.$o['rider_id']=>-$cents,'system:sp_external_bank'=>$cents],'Verified physical COD remittance · order #'.$id);
 }
 $pdo->prepare("UPDATE ayoo_sp_fund_transfers SET state='confirmed',confirmed_by=?,confirmed_at_utc=UTC_TIMESTAMP(6) WHERE id=?")->execute([$actor,$transferId]);
 ayooSpTrySettle($pdo,$id);
}
/** Deterministic charge keys, explicit approval before any increase, exact unused refund. */
function ayooSpReconcileCustomer(PDO $pdo,array $o,int $final):void {
 $id=(int)$o['id'];$q=$pdo->prepare('SELECT collected_cents,refunded_cents FROM ayoo_sp_orders WHERE order_id=? FOR UPDATE');$q->execute([$id]);$s=$q->fetch(PDO::FETCH_ASSOC);
 if($o['payment_method']==='cod')return;
 if($o['payment_method']!=='wallet')throw new RuntimeException('Use AYOO Pay for cashless assisted purchases. Top up through the existing PayMongo flow.');
 $net=(int)$s['collected_cents']-(int)$s['refunded_cents'];$delta=$final-$net;if($delta===0)return;
 $q=$pdo->prepare('SELECT id FROM ayoo_wallet_events WHERE event_key=? AND livemode=?');$q->execute(['charge:order:'.$id,ayooFinancialLivemode()]);if(!$q->fetchColumn())throw new RuntimeException('Original verified AYOO Pay charge is missing.');
 if($delta>0){
  $q=$pdo->prepare("SELECT proposal_json FROM ayoo_sp_requests WHERE order_id=? AND kind='payment' AND status='approved' ORDER BY id DESC LIMIT 1");$q->execute([$id]);$approved=json_decode((string)$q->fetchColumn(),true);
  if((int)($approved['final_total_cents']??-1)!==$final)throw new RuntimeException('Customer must explicitly approve and pay the additional AYOO Pay amount.');
 }
 $key='sp:customer:'.$id.':'.(int)$s['collected_cents'].':'.(int)$s['refunded_cents'].':'.$final;
 ayooWalletPost($pdo,$key,['user:'.$o['customer_id']=>-$delta,'system:escrow'=>$delta],$delta>0?'Customer-approved additional purchase payment':'Receipt-backed purchase reduction returned to AYOO Pay');
 $pdo->prepare('UPDATE ayoo_sp_orders SET collected_cents=collected_cents+?,refunded_cents=refunded_cents+? WHERE order_id=?')->execute([max(0,$delta),max(0,-$delta),$id]);
}
function ayooSpSettlementAllocation(int $actual,int $handling,int $delivery,int $tip,int $rider,int $incentive,int $shareBp):array {
 if(min($actual,$handling,$delivery,$tip,$rider,$incentive,$shareBp)<0||$shareBp>10000||$rider<$tip+$incentive||$rider-$tip-$incentive>$delivery)throw new RuntimeException('Shopping earnings do not reconcile with delivery, tips and pickup incentive.');
 $commission=$delivery-($rider-$tip-$incentive);$gross=$handling+$commission;$share=intdiv($gross*$shareBp,10000);
 return ['retail_cents'=>$actual,'handling_cents'=>$handling,'delivery_commission_cents'=>$commission,'tip_cents'=>$tip,'pickup_expense_cents'=>$incentive,'rider_earning_cents'=>$rider,'ayoo_gross_cents'=>$gross,'developer_share_cents'=>$share,'platform_net_cents'=>$gross-$incentive-$share,'vendor_payout_cents'=>0];
}
/** Only cleared funds enter spendable rider earnings. COD liability is separate from purchase advances. */
function ayooSpTrySettle(PDO $pdo,int $id):bool {
 if(ayooSpV3Order($pdo,$id))return ayooSpV3Settle($pdo,$id);
 $o=ayooSpMoneyContext($pdo,$id);if($o['settled_at_utc']!==null)return true;
 if($o['status']!=='delivered'||$o['customer_received_at_utc']===null||$o['actual_cents']===null||$o['final_total_cents']===null)return false;
 $q=$pdo->prepare('SELECT receipt_sha256,receipt_verified_sha256,receipt_verified_cents FROM ayoo_sp_orders WHERE order_id=?');$q->execute([$id]);$receipt=$q->fetch(PDO::FETCH_ASSOC);
 if(!$receipt['receipt_sha256']||$receipt['receipt_sha256']!==$receipt['receipt_verified_sha256']||(int)$receipt['receipt_verified_cents']!==(int)$o['actual_cents'])return false;
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_purchase_funding WHERE order_id=? FOR UPDATE');$q->execute([$id]);$f=$q->fetch(PDO::FETCH_ASSOC);
 if($f['actual_cents']===null||(int)$f['actual_cents']!==(int)$o['actual_cents']||(int)$f['authorized_cents']<(int)$f['actual_cents'])throw new RuntimeException('Receipt and funding amounts do not reconcile.');
 if(ayooSpTransferred($pdo,$id,'return')!==(int)$f['authorized_cents']-(int)$f['actual_cents'])return false;
 if($o['payment_method']==='cod'){
  if($o['rider_cod_confirmed_at_utc']===null||ayooSpTransferred($pdo,$id,'cod_remittance')!==(int)$o['final_total_cents'])return false;
 }elseif($o['payment_method']==='wallet'){
  if((int)$o['collected_cents']-(int)$o['refunded_cents']!==(int)$o['final_total_cents'])return false;
 }else return false;
 $q=$pdo->prepare('SELECT user_id FROM riders WHERE id=?');$q->execute([(int)$o['rider_id']]);$riderUser=(int)$q->fetchColumn();
 $incentive=0;$has=$pdo->query("SHOW TABLES LIKE 'ayoo_phase2_operating_expenses'")->fetchColumn();
 if($has){$q=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM ayoo_phase2_operating_expenses WHERE order_id=?');$q->execute([$id]);$incentive=ayooSpCents($q->fetchColumn());}
 $a=ayooSpSettlementAllocation((int)$o['actual_cents'],(int)$o['handling_cents'],ayooSpCents($o['delivery_fee']),ayooSpCents($o['tip_amount']),ayooSpCents($o['rider_earning']),$incentive,(int)$o['developer_share_bp']);
 $final=$a['retail_cents']+$a['handling_cents']+ayooSpCents($o['delivery_fee'])+$a['tip_cents'];
 if($final!==(int)$o['final_total_cents'])throw new RuntimeException('Final purchase settlement does not balance.');
 $source=$o['payment_method']==='wallet'?'system:escrow':'system:sp_external_bank';
 $deltas=[$source=>-$final,'system:sp_retail_recovery'=>$a['retail_cents'],'user:'.$riderUser=>$a['rider_earning_cents'],'system:platform'=>$a['platform_net_cents'],'system:developer_payable'=>$a['developer_share_cents']];
 ayooWalletInit($pdo,$riderUser);
 ayooWalletPost($pdo,'sp:settlement:'.$id,$deltas,'Receipt-backed Smart Pabili settlement; no vendor payout');
 $pdo->prepare("UPDATE ayoo_sp_orders SET state='completed',financial_state='settled',settled_at_utc=UTC_TIMESTAMP(6),settlement_json=? WHERE order_id=?")->execute([json_encode($a,JSON_THROW_ON_ERROR),$id]);
 $pdo->prepare("UPDATE orders SET payment_status='paid' WHERE id=?")->execute([$id]);
 $pdo->prepare("UPDATE ayoo_sp_purchase_funding SET state='settled',unused_cents=authorized_cents-actual_cents WHERE order_id=?")->execute([$id]);return true;
}
function ayooSpOperationalConfirm(PDO $pdo,int $id,string $party,int $actor,?int $amount=null):void {
 $o=ayooSpMoneyContext($pdo,$id);
 if($o['status']!=='delivered'||$o['actual_cents']===null)throw new RuntimeException('Receipt-backed purchase and delivery required.');
 if($party==='customer'){
  if((int)$o['customer_id']!==$actor)throw new RuntimeException('Owning customer required.');
  $pdo->prepare('UPDATE ayoo_sp_orders SET customer_received_at_utc=COALESCE(customer_received_at_utc,UTC_TIMESTAMP(6)) WHERE order_id=?')->execute([$id]);
 }elseif($party==='rider'){
  $q=$pdo->prepare('SELECT user_id FROM riders WHERE id=?');$q->execute([(int)$o['rider_id']]);
  if((int)$q->fetchColumn()!==$actor||$o['payment_method']!=='cod'||$amount!==(int)$o['final_total_cents'])throw new RuntimeException('Assigned rider and exact final COD amount required.');
  if($o['rider_cod_confirmed_at_utc']===null){
   ayooWalletPost($pdo,'sp:cod-collected:'.$id,['system:sp_cod_rider:'.$o['rider_id']=>$amount,'system:sp_customer_collections'=>-$amount],'Rider confirmed physical COD collection · order #'.$id);
   $pdo->prepare('UPDATE ayoo_sp_orders SET rider_cod_confirmed_at_utc=UTC_TIMESTAMP(6),collected_cents=? WHERE order_id=?')->execute([$amount,$id]);
  }
 }else throw new RuntimeException('Invalid confirmation party.');
 ayooSpTrySettle($pdo,$id);
}
function ayooSpCancelOperational(PDO $pdo,int $id,int $actor,string $reason):void {
 if(ayooSpV3Order($pdo,$id)){$q=$pdo->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');$q->execute([$id]);$o=$q->fetch(PDO::FETCH_ASSOC);if($o)ayooSpV3Cancel($pdo,$o,$actor);return;}
 $o=ayooSpMoneyContext($pdo,$id);if($o['status']==='cancelled')return;
 if(in_array($o['status'],['picked_up','on_the_way','delivered'],true)||$o['actual_cents']!==null||$o['receipt_path'])throw new RuntimeException('Purchased or receipted orders require a receipt/return investigation; cancellation cannot erase the purchase.');
 $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_fund_transfers WHERE order_id=? AND state='recorded'");$q->execute([$id]);if($q->fetchColumn())throw new RuntimeException('Resolve pending transfers with the receiving party before cancellation.');
 $q=$pdo->prepare('SELECT authorized_cents FROM ayoo_sp_purchase_funding WHERE order_id=? FOR UPDATE');$q->execute([$id]);$advance=(int)$q->fetchColumn();
 if(ayooSpTransferred($pdo,$id,'return')!==$advance)throw new RuntimeException('Verify the return of all purchase advances before cancellation.');
 if($o['payment_method']==='wallet'){
  $net=(int)$o['collected_cents']-(int)$o['refunded_cents'];
  if($net>0){ayooWalletPost($pdo,'sp:cancel-refund:'.$id,['user:'.$o['customer_id']=>$net,'system:escrow'=>-$net],'Unpurchased Smart Pabili cancellation refund');$pdo->prepare('UPDATE ayoo_sp_orders SET refunded_cents=refunded_cents+? WHERE order_id=?')->execute([$net,$id]);}
 }
 require_once __DIR__.'/_catalog.php';require_once __DIR__.'/_smart_dispatch.php';
 if(ayooCatalogReady($pdo))ayooCatalogRestoreOrderStock($pdo,$id,'sp-cancel:'.$id);
 else{$q=$pdo->prepare('SELECT product_id,quantity FROM order_items WHERE order_id=?');$q->execute([$id]);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $i)$pdo->prepare('UPDATE products SET stock_quantity=stock_quantity+?,is_available=1 WHERE id=? AND vendor_id=? AND stock_quantity IS NOT NULL')->execute([(int)$i['quantity'],(int)$i['product_id'],(int)$o['vendor_id']]);}
 if(!empty($o['rider_id'])){
  ayooSmartDispatchHandleActiveFailure($pdo,'order',$id,(int)$o['rider_id'],$actor);
  ayooPabiliRiderAvailable($pdo,(int)$o['rider_id']);
 }
 $pdo->prepare("UPDATE orders SET status='cancelled',payment_status=? WHERE id=?")->execute([$o['payment_method']==='wallet'?'refunded':'unpaid',$id]);
 $pdo->prepare("UPDATE ayoo_sp_orders SET state='cancelled',financial_state='cancelled_reconciled',version=version+1,updated_at_utc=UTC_TIMESTAMP(6) WHERE order_id=?")->execute([$id]);
 $pdo->prepare("UPDATE ayoo_sp_purchase_funding SET state='cancelled_reconciled',actual_cents=0,unused_cents=authorized_cents WHERE order_id=?")->execute([$id]);
 $pdo->prepare("UPDATE ayoo_sp_requests SET status='cancelled' WHERE order_id=? AND status='pending'")->execute([$id]);
 $pdo->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'cancelled',?,?)")->execute([$id,$actor?:null,mb_substr($reason,0,500)]);
 ayooSpNotify($pdo,$o,'cancelled','AYOO cancelled this unpurchased order. Any AYOO Pay payment has been returned.');
}
