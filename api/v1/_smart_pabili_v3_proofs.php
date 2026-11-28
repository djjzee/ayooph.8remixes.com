<?php
declare(strict_types=1);
function ayooSpV3Incident(PDO $pdo,int $order,int $actor,string $kind,string $note):int {
 $q=$pdo->prepare("SELECT id FROM ayoo_sp_v3_incidents WHERE order_id=? AND kind=? AND status='open' LIMIT 1");$q->execute([$order,$kind]);if($id=$q->fetchColumn())return (int)$id;
 $pdo->prepare('INSERT INTO ayoo_sp_v3_incidents(order_id,kind,note,opened_by) VALUES(?,?,?,?)')->execute([$order,mb_substr($kind,0,48),mb_substr($note,0,1000),$actor?:null]);return (int)$pdo->lastInsertId();
}
function ayooSpV3ProofChallenge(PDO $pdo,int $order,int $actor,string $device,string $kind):array {
 if(!in_array($kind,['receipt','pickup_items','dropoff_package'],true))throw new RuntimeException('Unsupported proof type.');
 $o=ayooSpV3Context($pdo,$order,$actor,$device,$kind!=='dropoff_package',true);
 if(!ayooSpV2StorePaid($pdo,$order))throw new RuntimeException('store_not_paid: Confirmed store payment is required before purchase evidence.');
 if($kind==='dropoff_package'){
  if(!in_array($o['status'],['picked_up','on_the_way'],true))throw new RuntimeException('Start delivery before capturing the drop-off package.');ayooSpV3DropoffGps($pdo,$o);
 }elseif($o['status']!=='rider_assigned')throw new RuntimeException('Pickup proof is only available before departure.');
 $token=bin2hex(random_bytes(32));$pdo->prepare('INSERT INTO ayoo_sp_v3_proof_challenges(token_hash,order_id,rider_id,kind,expires_at_utc) VALUES(?,?,?,?,UTC_TIMESTAMP(6)+INTERVAL 180 SECOND)')->execute([hash('sha256',$token),$order,(int)$o['rider_id'],$kind]);return ['challenge'=>$token,'kind'=>$kind,'expires_in'=>180,'capture'=>'camera_only','guidance'=>'Photograph the receipt or package only. Avoid faces, IDs, children and private interiors.'];
}
function ayooSpV3DropoffGps(PDO $pdo,array $o):void {
 require_once __DIR__.'/_phase4_handover.php';$q=$pdo->prepare('SELECT current_latitude,current_longitude,TIMESTAMPDIFF(SECOND,last_location_at,NOW()) age FROM riders WHERE id=?');$q->execute([(int)$o['rider_id']]);$r=$q->fetch(PDO::FETCH_ASSOC);
 $liveGpsValid=$r&&$r['age']!==null&&(int)$r['age']>=0&&(int)$r['age']<=60&&$r['current_latitude']!==null&&$r['current_longitude']!==null&&$o['delivery_latitude']!==null&&$o['delivery_longitude']!==null&&ayooPhase4DistanceMeters((float)$r['current_latitude'],(float)$r['current_longitude'],(float)$o['delivery_latitude'],(float)$o['delivery_longitude'])<=100;
 if($liveGpsValid)return;
 // A successful order-bound drop-off upload already passed the live 100 m GPS check.
 // Reuse that trusted result when completing delivery so a briefly stale GPS update
 // cannot block the rider after the package photo has already been accepted.
 if(!empty($o['id'])&&!empty($o['rider_id'])){$q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_proofs WHERE order_id=? AND rider_id=? AND kind='dropoff_package' AND state IN('uploaded','reviewed') LIMIT 1");$q->execute([(int)$o['id'],(int)$o['rider_id']]);if($q->fetchColumn())return;}
 throw new RuntimeException('dropoff_location_required: Move closer to the customer location, then take the drop-off photo.');
}
function ayooSpV3Upload(PDO $pdo,int $order,int $actor,string $device,array $in):array {
 $kind=(string)($in['kind']??'');$o=ayooSpV3Context($pdo,$order,$actor,$device,$kind!=='dropoff_package',true);$token=(string)($in['challenge']??'');$hash=hash('sha256',$token);
 $q=$pdo->prepare('SELECT *,expires_at_utc>UTC_TIMESTAMP(6) valid FROM ayoo_sp_v3_proof_challenges WHERE token_hash=? AND order_id=? AND rider_id=? FOR UPDATE');$q->execute([$hash,$order,(int)$o['rider_id']]);$c=$q->fetch(PDO::FETCH_ASSOC);
 if(!$c||$c['kind']!==$kind||!$c['valid']||($in['source']??'')!=='camera')throw new RuntimeException('camera_challenge_required: Capture a new camera image using this order-bound challenge. Gallery substitution needs separate review.');
 if($c['used_at_utc']!==null){$q=$pdo->prepare('SELECT id,state FROM ayoo_sp_v3_proofs WHERE challenge_hash=?');$q->execute([$hash]);return $q->fetch(PDO::FETCH_ASSOC)?:[];}
 if($kind==='dropoff_package'){if(!in_array($o['status'],['picked_up','on_the_way'],true))throw new RuntimeException('Delivery state changed. Capture a new drop-off photo after review.');ayooSpV3DropoffGps($pdo,$o);}
 elseif($o['status']!=='rider_assigned')throw new RuntimeException('Pickup state changed. Refresh before uploading.');
 if(!ayooSpV2StorePaid($pdo,$order))throw new RuntimeException('Confirmed store payment required.');
 $text=(string)($in['image_base64']??'');if(strlen($text)>8000000)throw new RuntimeException('proof_too_large: Choose a camera image below 6 MB.');$bytes=base64_decode($text,true);$info=$bytes?@getimagesizefromstring($bytes):false;
 if(!$info||!in_array($info['mime'],['image/jpeg','image/png','image/webp'],true)||min($info[0],$info[1])<128||$info[0]*$info[1]>20000000)throw new RuntimeException('proof_invalid: Valid camera photo dimensions and image bytes required.');
 $originalHash=hash('sha256',$bytes);$q=$pdo->prepare('SELECT id FROM ayoo_sp_v3_proofs WHERE original_sha256=? LIMIT 1');$q->execute([$originalHash]);if($q->fetchColumn())throw new RuntimeException('proof_reused: This image has already been submitted. Capture a new package/receipt photo or request review.');
 $image=@imagecreatefromstring($bytes);if(!$image)throw new RuntimeException('Unreadable proof image.');ob_start();$ok=imagewebp($image,null,85);$webp=ob_get_clean();imagedestroy($image);if(!$ok)throw new RuntimeException('Unable to optimize proof.');
 $dir=dirname(__DIR__,2).'/storage/private/model2-proofs';if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('Private proof storage unavailable.');file_put_contents($dir.'/.htaccess',"Require all denied\n");$stem=$order.'-'.$kind.'-'.bin2hex(random_bytes(12));$original=$stem.'-original.enc';$optimized=$stem.'.enc';
 if(file_put_contents($dir.'/'.$original,ayooSpV3Encrypt($pdo,$bytes),LOCK_EX)===false||file_put_contents($dir.'/'.$optimized,ayooSpV3Encrypt($pdo,$webp),LOCK_EX)===false)throw new RuntimeException('Unable to save protected evidence.');
 $q=$pdo->prepare('SELECT current_latitude,current_longitude FROM riders WHERE id=?');$q->execute([(int)$o['rider_id']]);$gps=$q->fetch(PDO::FETCH_ASSOC);
 $pdo->prepare('INSERT INTO ayoo_sp_v3_proofs(order_id,rider_id,kind,original_path,optimized_path,original_sha256,sha256,challenge_hash,latitude,longitude) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$order,(int)$o['rider_id'],$kind,$original,$optimized,$originalHash,hash('sha256',$webp),$hash,round((float)$gps['current_latitude'],6),round((float)$gps['current_longitude'],6)]);$id=(int)$pdo->lastInsertId();
 $pdo->prepare('UPDATE ayoo_sp_v3_proof_challenges SET used_at_utc=UTC_TIMESTAMP(6) WHERE token_hash=?')->execute([$hash]);
 if($kind==='dropoff_package')$pdo->prepare("UPDATE ayoo_sp_orders SET secure_state='DROPOFF_PROVED' WHERE order_id=?")->execute([$order]);return ['id'=>$id,'kind'=>$kind,'state'=>'uploaded','privacy'=>'private_encrypted','simulated'=>ayooSpV3Simulator($pdo)];
}
function ayooSpV3HasProof(PDO $pdo,int $order,string $kind,bool $reviewed=false):bool {
 $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_proofs WHERE order_id=? AND kind=? AND state IN(".($reviewed?"'reviewed'":"'uploaded','reviewed'").") LIMIT 1");$q->execute([$order,$kind]);return (bool)$q->fetchColumn();
}
function ayooSpV3CodDue(array $shopping,int $final):int {
 return max(0,$final-max(0,(int)($shopping['collected_cents']??0)-(int)($shopping['refunded_cents']??0)));
}
function ayooSpV3SyncCodReservation(PDO $pdo,int $order,int $rider,int $actor,int $due):void {
 require_once __DIR__.'/_phase5_cod.php';
 $q=$pdo->prepare("SELECT * FROM ayoo_phase5_cod_obligations WHERE service='order' AND service_id=? FOR UPDATE");$q->execute([$order]);$ob=$q->fetch(PDO::FETCH_ASSOC);
 if($due<=0){if($ob&&$ob['state']==='reserved'){$pdo->prepare("UPDATE ayoo_phase5_cod_obligations SET outstanding_amount=0,state='released',released_at_utc=UTC_TIMESTAMP(6) WHERE id=?")->execute([(int)$ob['id']]);ayooP5Audit($pdo,$rider,'cod.released',(int)$ob['id'],null,'rider',$actor,['service'=>'order','service_id'=>$order,'reason'=>'fully prepaid']);}return;}
 if(!ayooP5Enabled())throw new RuntimeException('COD collection is unavailable. Ask AYOO support to review this delivery.');
 if(!$ob||$ob['state']==='released'){ayooP5Reserve($pdo,'order',$order,$rider,ayooP5Php($due),$actor);return;}
 if((int)$ob['rider_id']!==$rider)throw new RuntimeException('COD reservation belongs to a different rider.');
 $current=ayooP5Money($ob['approved_amount']);
 $net=ayooP5Money(ayooCodNetExposure($pdo,'order',$order,ayooP5Php($due)));
 $previousNet=ayooP5Money($ob['outstanding_amount']);
 if($ob['state']==='reserved'&&($current!==$due||$previousNet!==$net)){
    if($net>$previousNet){
        $summary=ayooP5Summary($pdo,$rider);
        if($net-$previousNet>ayooP5Money($summary['available_cod_capacity']))
            throw new RuntimeException('Final net COD exceeds rider capacity. Ask AYOO support to review.');
    }
    $pdo->prepare('UPDATE ayoo_phase5_cod_obligations SET approved_amount=?,outstanding_amount=? WHERE id=?')
        ->execute([ayooP5Php($due),ayooP5Php($net),(int)$ob['id']]);
    ayooP5Audit($pdo,$rider,'cod.net_reservation_repriced',(int)$ob['id'],null,'system',$actor,
        ['gross_before'=>ayooP5Php($current),'gross_after'=>ayooP5Php($due),
         'net_before'=>ayooP5Php($previousNet),'net_after'=>ayooP5Php($net)]);
    return;
 }
 if($current!==$due)throw new RuntimeException('COD balance is already financially locked. Ask AYOO support to review.');
}
function ayooSpV3CompletePurchase(PDO $pdo,array $o,int $actor):void {
 $id=(int)$o['id'];$q=$pdo->prepare("SELECT * FROM ayoo_sp_v3_attempts WHERE order_id=? AND status='succeeded'");$q->execute([$id]);$paid=$q->fetch(PDO::FETCH_ASSOC);
 if(!$paid&&ayooSpV2PaidByFloat($pdo,$id)){$q=$pdo->prepare("SELECT amount_cents FROM ayoo_sp_purchase_float_transactions WHERE order_id=? AND type='purchase' AND status='recorded'");$q->execute([$id]);$paid=['amount_cents'=>(int)$q->fetchColumn()];}
 // Rider cash is a self-declared out-of-pocket payment; only Finance may approve
 // its liability after verifying receipt, packed items and delivery proofs.
 $cash=ayooSpCashClaimRow($pdo,$id);
 if(!$paid&&$cash&&$cash['status']!=='rejected')$paid=['amount_cents'=>(int)$cash['amount_cents']];
 if(!$paid)throw new RuntimeException('store_not_paid: QR/Float payment or a rider cash declaration is required. Pending QR/unknown status is never treated as paid.');
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_items WHERE order_id=?');$q->execute([$id]);$items=$q->fetchAll(PDO::FETCH_ASSOC);$actual=ayooSpV2Actual($pdo,$id,$items);
 if($actual!==(int)$paid['amount_cents'])throw new RuntimeException('purchase_discrepancy: Cashier total differs from the paid amount. Request an investigated merchant refund/recovery.');
 $receipt=ayooSpV3HasProof($pdo,$id,'receipt');
 if(!$receipt){$q=$pdo->prepare("SELECT payload_json FROM ayoo_sp_v3_changes WHERE kind='receiptless' AND status='approved' AND livemode=?");$q->execute([ayooFinancialLivemode()]);foreach($q->fetchAll(PDO::FETCH_COLUMN) as $json){$p=json_decode($json,true);if((int)($p['order_id']??0)===$id&&(int)($p['actual_cents']??-1)===$actual)$receipt=true;}}
 if(!$receipt||!ayooSpV3HasProof($pdo,$id,'pickup_items'))throw new RuntimeException('pickup_evidence_required: Receipt or independently approved itemized exception plus packed-items photo required.');
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_orders WHERE order_id=?');$q->execute([$id]);$s=$q->fetch(PDO::FETCH_ASSOC);$handling=ayooSpV2CheckoutHandling($o,$s);$final=$actual+$handling+ayooSpCents($o['delivery_fee'])+ayooSpCents($o['tip_amount']);
 if(!ayooSpSandboxCodOrder($pdo,$id))ayooSpV3CustomerReconcile($pdo,$o,$final,false);
 $q=$pdo->prepare('SELECT collected_cents,refunded_cents FROM ayoo_sp_orders WHERE order_id=? FOR UPDATE');$q->execute([$id]);$money=$q->fetch(PDO::FETCH_ASSOC)?:[];$codDue=ayooSpV3CodDue($money,$final);
 // A customer choosing AYOO Pay must not silently be converted into COD.
 // Any additional AYOO Pay debit must be supported by the customer's exact
 // payment-approval event and sufficient verified wallet balance first.
 if($o['payment_method']==='wallet' && $codDue>0)
   throw new RuntimeException('Additional AYOO Pay balance requires customer approval and sufficient verified wallet funds. Never collect it as COD.');
 // A rider-funded COD purchase can lower the reserve only AFTER the receipt
 // and pickup proof have finalized the purchase. Other payments reprice here.
 $riderCashCod=$cash && $cash['status']!=='rejected' && $o['payment_method']==='cod';
 // Online purchase adjustment is NOT cash-on-delivery and should not consume rider COD capacity.
 if(!$riderCashCod)ayooSpV3SyncCodReservation($pdo,$id,(int)$o['rider_id'],$actor,
    (string)$o['payment_method']==='cod'?$codDue:0);
 $pdo->prepare("UPDATE ayoo_sp_orders SET state='purchase_completed',secure_state='PICKUP_PROVED',actual_cents=?,handling_cents=?,final_total_cents=?,adjustment_cents=?-original_total_cents,financial_state='awaiting_clearance',version=version+1 WHERE order_id=?")->execute([$actual,$handling,$final,$final,$id]);
 $pdo->prepare("UPDATE ayoo_sp_purchase_funding SET actual_cents=?,unused_cents=0,state='purchase_reconciled' WHERE order_id=?")->execute([$actual,$id]);$pdo->prepare("UPDATE ayoo_sp_items SET status='purchased' WHERE order_id=? AND status<>'removed'")->execute([$id]);
 $pdo->prepare("UPDATE orders SET total=?,payment_status=?,status='picked_up' WHERE id=? AND status='rider_assigned'")->execute([number_format($final/100,2,'.',''),$codDue>0?'unpaid':'paid',$id]);$pdo->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'picked_up',?,'Model 2: confirmed store payment and private pickup evidence; no vendor handover.')")->execute([$id,$actor]);
 // At this point the cash purchase is finalized; net COD now excludes retail
 // paid from the rider's own pocket as well as their cash-retained ride earning.
 if($riderCashCod)ayooSpV3SyncCodReservation($pdo,$id,(int)$o['rider_id'],$actor,$codDue);
 if($codDue>0 && $o['payment_method']!=='cod'){
   // Exact amount is based on the reconciled store receipt, not an estimate.
   // Notify the customer; this does not debit them or manufacture a payment.
   try{
     require_once __DIR__.'/_customer_push.php';
     ayooPushEvent($pdo,(int)$o['customer_id'],'sp:adjustment-due:'.$id,'PAYMENT_ADJUSTMENT_DUE',
       'Online payment adjustment needed',
       'Your final store receipt requires an additional ₱'.number_format($codDue/100,2).'. Settle the verified difference online through AYOO Pay or contact AYOO Support. Do not pay cash to the rider.',
       'payment_alerts',$id,(int)$o['rider_id']);
   }catch(Throwable $pushError){error_log('[AYOO shortfall notification] '.$pushError->getMessage());}
 }
}
function ayooSpV3CustomerReconcile(PDO $pdo,array $o,int $final,bool $explicitApproval):void {
 $id=(int)$o['id'];$q=$pdo->prepare('SELECT collected_cents,refunded_cents,original_total_cents FROM ayoo_sp_orders WHERE order_id=? FOR UPDATE');$q->execute([$id]);$s=$q->fetch(PDO::FETCH_ASSOC);$delta=$final-((int)$s['collected_cents']-(int)$s['refunded_cents']);if(!$delta)return;
 if($delta>0){
   // Customer-owned funds may only be debited with an order-specific approved
   // payment change. Rider's cashier entry alone is NOT a payment authorization.
   // For all prepaid methods, any extra amount comes from AYOO Pay only
   // after explicit customer approval and verified top-up coverage.
   // Never silently convert an online-paid order to rider COD.
   if(!in_array((string)$o['payment_method'],['wallet','gcash','maya','shopeepay','qrph','card','bpi','ubp'],true))return;
   if(!$explicitApproval)return;
   $q=$pdo->prepare("SELECT proposal_json,decided_by FROM ayoo_sp_requests WHERE order_id=? AND kind='payment' AND status='approved' ORDER BY id DESC LIMIT 10");
   $q->execute([$id]);$approved=false;
   foreach($q->fetchAll(PDO::FETCH_ASSOC) as $request) {
     $proposal=json_decode((string)$request['proposal_json'],true);
     if((int)($proposal['final_total_cents']??-1)===$final
        &&(int)$request['decided_by']===(int)$o['customer_id']){$approved=true;break;}
   }
   if(!$approved)throw new RuntimeException('Customer approval for the additional AYOO Pay amount is required.');
   ayooSpV3WalletCoverage($pdo,(int)$o['customer_id'],$delta);
   ayooWalletInit($pdo,(int)$o['customer_id']);
   if(ayooWalletBalance($pdo,(int)$o['customer_id'])<$delta)
     throw new RuntimeException('Customer AYOO Pay balance is insufficient for the approved extra amount. Ask the customer to top up.');
 }
 // Refund ALL prepaid overpayments to AYOO Pay, including GCash/Maya sources,
 // using balanced idempotent ledger entries, not a rider cash transaction.
 ayooWalletInit($pdo,(int)$o['customer_id']);
 ayooWalletPost($pdo,'sp:v3:customer:'.$id.':'.$s['collected_cents'].':'.$s['refunded_cents'].':'.$final,
   ['user:'.$o['customer_id']=>-$delta,'system:escrow'=>$delta],
   $delta>0?'Customer-approved AYOO Pay additional purchase payment':'Actual store receipt surplus refunded to AYOO Pay');
 $pdo->prepare('UPDATE ayoo_sp_orders SET collected_cents=collected_cents+?,refunded_cents=refunded_cents+? WHERE order_id=?')->execute([max(0,$delta),max(0,-$delta),$id]);
}
function ayooSpV3Settle(PDO $pdo,int $id):bool {
 require_once __DIR__.'/_smart_pabili_cod_readiness.php';
 $q=$pdo->prepare('SELECT o.*,s.actual_cents,s.final_total_cents,s.handling_cents,s.customer_received_at_utc,s.settled_at_utc,s.collected_cents,s.refunded_cents,s.rider_cod_confirmed_at_utc,s.developer_share_bp,s.secure_fee_cents FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE o.id=? FOR UPDATE');$q->execute([$id]);$o=$q->fetch(PDO::FETCH_ASSOC);
 if(!$o||(int)$o['financial_livemode']!==ayooFinancialLivemode())throw new RuntimeException('Active payment mode required.');if($o['settled_at_utc'])return true;
 // For rider-paid store + customer COD, confirmed net remittance is the
 // only company cash AYOO receives. Do not demand gross retail a second time.
 $cashCodRemitted=ayooSpCashCodRemittanceReady($pdo,$o);
 $fundedCodRemitted=ayooSpV3FundedCodRemittanceReady($pdo,$o);
 $verifiedCod=ayooSpAutoCodReady($pdo,$o)||$cashCodRemitted||$fundedCodRemitted;
 // An incoming customer cash confirmation NEVER means AYOO has been paid.
 // LIVE COD income requires a verified *net* remittance and cannot release
 // rider wallet earnings a second time, regardless of photo/receipt status.
 if($o['payment_method']==='cod'&&ayooFinancialLivemode()===1
    &&!$cashCodRemitted&&!$fundedCodRemitted)return false;
 // In the opt-in TEST pilot, COD must NEVER fall back to the legacy escrow
 // settlement using only a customer receipt or reviewed photos. Provider-
 // verified order-specific remittance is mandatory for recognizing income.
 if(ayooSpAutoCodTestEnabled() && $o['payment_method']==='cod' && !$verifiedCod)return false;
 if($o['status']!=='delivered'||(!$verifiedCod&&!$o['customer_received_at_utc'])||!ayooSpV3HasProof($pdo,$id,'pickup_items',!$verifiedCod)||!ayooSpV3HasProof($pdo,$id,'dropoff_package',!$verifiedCod))return false;
 $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_incidents WHERE order_id=? AND status<>'closed'");$q->execute([$id]);if($q->fetchColumn())return false;
 if(!ayooSpV3HasProof($pdo,$id,'receipt',!$verifiedCod)){ $q=$pdo->prepare("SELECT payload_json FROM ayoo_sp_v3_changes WHERE kind='receiptless' AND status='approved'");$q->execute();$receiptless=false;foreach($q->fetchAll(PDO::FETCH_COLUMN) as $j){$p=json_decode($j,true);if((int)($p['order_id']??0)===$id)$receiptless=true;}if(!$receiptless)return false; }
 require_once __DIR__.'/_customer_credit.php';
 $creditCents=ayooCustomerCreditIssued($pdo,$id);
 $prepaidNet=(int)$o['collected_cents']-(int)$o['refunded_cents'];
 if($prepaidNet+$creditCents!==(int)$o['final_total_cents'])return false;
 if($creditCents>0 && ($verifiedCod||$o['payment_method']==='cod'))return false;
 $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_attempts WHERE order_id=? AND status='succeeded' AND amount_cents=?");$q->execute([$id,(int)$o['actual_cents']]);
  $cash=ayooSpCashClaimRow($pdo,$id);
  $cashReviewed=$cash&&in_array((string)$cash['status'],['approved','reimbursed'],true)
    &&(int)$cash['amount_cents']===(int)$o['actual_cents'];
  if(!$q->fetchColumn()&&!ayooSpV2PaidByFloat($pdo,$id)&&!$cashReviewed)return false;
 $q=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM ayoo_phase2_operating_expenses WHERE order_id=?');$q->execute([$id]);$incentive=ayooSpCents($q->fetchColumn());
 $a=ayooSpSettlementAllocation((int)$o['actual_cents'],(int)$o['handling_cents'],ayooSpCents($o['delivery_fee']),ayooSpCents($o['tip_amount']),ayooSpCents($o['rider_earning']),$incentive,(int)$o['developer_share_bp']);$fee=(int)$o['secure_fee_cents'];$a['disbursement_fee_cents']=$fee;$a['platform_net_cents']-=$fee;
 if($cashCodRemitted){
   $netDue=ayooSpCashCodSplit((int)$o['final_total_cents'],$a['retail_cents'],$a['rider_earning_cents'])['ayoo_net_remittance_cents'];
   if($netDue<0 || $netDue!==$a['platform_net_cents']+$a['developer_share_cents']+$fee)
     throw new RuntimeException('Cash-to-cash COD settlement cannot balance; Finance review required.');
   // Rider already kept retail reimbursement and their delivery earning from
   // customer's physical COD. DO NOT call ayooWalletCreditRiderSettlement:
   // that would make the same cash earning withdrawable a second time.
   $a['rider_earning_cash_retained_cents']=$a['rider_earning_cents'];
   $a['retail_advance_recovered_from_cod_cents']=$a['retail_cents'];
   $a['net_ayoo_remittance_cents']=$netDue;
   $a['rider_earnings_cashout_cents']=0;
   $entries=[
     'system:cod-receivable'=>-$netDue,
     'system:sp_fee_recovery'=>$fee,
     'system:platform'=>$a['platform_net_cents'],
     'system:developer_payable'=>$a['developer_share_cents']
   ];
   if(array_sum($entries)!==0)throw new RuntimeException('Unbalanced cash-to-cash COD journal.');
   ayooWalletPost($pdo,'sp:v3:settlement:'.$id,$entries,
      'Cash-funded retail and rider earning retained from customer COD; only verified AYOO net remitted');
   $pdo->prepare("UPDATE ayoo_sp_orders SET state='completed',secure_state='RECONCILED',financial_state='settled',settled_at_utc=UTC_TIMESTAMP(6),settlement_json=? WHERE order_id=?")
      ->execute([json_encode($a,JSON_THROW_ON_ERROR),$id]);
   return true;
 }
 if($fundedCodRemitted){
   // The AYOO Wallet, not the rider, paid the retail. Customer handed all
   // COD to rider. Rider retains ONLY their ride earning in physical cash.
   // Recover retail + AYOO service and delivery share via verified net COD.
   $split=ayooSpV3FundedCodSplit((int)$o['final_total_cents'],
      $a['retail_cents'],$a['rider_earning_cents']);
   $netDue=$split['net_ayoo_remittance_cents'];
   if($netDue!==$a['retail_cents']+$a['platform_net_cents']+
       $a['developer_share_cents']+$fee)
       throw new RuntimeException('QR-funded COD net remittance and ledger cannot balance.');
   $a['retail_advanced_by_ayoo_cents']=$a['retail_cents'];
   $a['rider_earning_cash_retained_cents']=$a['rider_earning_cents'];
   $a['rider_earnings_cashout_cents']=0;
   $a['net_ayoo_remittance_cents']=$netDue;
   $entries=[
      'system:cod-receivable'=>-$netDue,
      'system:sp_retail_recovery'=>$a['retail_cents'],
      'system:sp_fee_recovery'=>$fee,
      'system:platform'=>$a['platform_net_cents'],
      'system:developer_payable'=>$a['developer_share_cents']
   ];
   if(array_sum($entries)!==0)
      throw new RuntimeException('Unbalanced QR-funded COD settlement journal.');
   ayooWalletPost($pdo,'sp:v3:settlement:'.$id,$entries,
      'Verified net COD recovered AYOO-funded retail and platform share; rider earnings retained in customer cash');
   $pdo->prepare("UPDATE ayoo_sp_orders SET state='completed',secure_state='RECONCILED',
      financial_state='settled',settled_at_utc=UTC_TIMESTAMP(6),settlement_json=? WHERE order_id=?")
      ->execute([json_encode($a,JSON_THROW_ON_ERROR),$id]);
   return true;
 }
 $q=$pdo->prepare('SELECT user_id FROM riders WHERE id=?');$q->execute([(int)$o['rider_id']]);$uid=(int)$q->fetchColumn();
 // QR-paid or prepaid orders retain their existing cash-backed rider wallet
 // earnings and separate Finance-approved personal cash reimbursement.
 ayooWalletInit($pdo,$uid);ayooWalletCreditRiderSettlement($pdo,(int)$o['rider_id'],$a['rider_earning_cents'],'order',$id);
 $funding=[($verifiedCod?'system:cod-receivable':'system:escrow')=>-($verifiedCod?(int)$o['final_total_cents']:$prepaidNet)];
 if($creditCents>0)$funding['system:customer-credit-receivable']=-$creditCents;
 $funding+=['system:sp_retail_recovery'=>$a['retail_cents'],'system:sp_fee_recovery'=>$fee,'system:rider-earnings'=>$a['rider_earning_cents'],'system:platform'=>$a['platform_net_cents'],'system:developer_payable'=>$a['developer_share_cents']];
 ayooWalletPost($pdo,'sp:v3:settlement:'.$id,$funding,'Reconciled Model 2 receipt with separately identified Customer Credit receivable; no vendor payout');
 $pdo->prepare("UPDATE ayoo_sp_orders SET state='completed',secure_state='RECONCILED',financial_state='settled',settled_at_utc=UTC_TIMESTAMP(6),settlement_json=? WHERE order_id=?")->execute([json_encode($a,JSON_THROW_ON_ERROR),$id]);return true;
}
function ayooSpV3Cancel(PDO $pdo,array $o,int $actor):void {
 $id=(int)$o['id'];if($o['status']==='cancelled')return;$q=$pdo->prepare("SELECT status FROM ayoo_sp_v3_attempts WHERE order_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE");$q->execute([$id]);$status=$q->fetchColumn();
 if(ayooSpCashClaimed($pdo,$id)){ayooSpV3Incident($pdo,$id,$actor,'cancel_after_rider_cash','Rider claims personal cash was paid at store. Preserve customer funds and disputed cash liability for Finance review.');$pdo->prepare("UPDATE ayoo_sp_orders SET secure_state='CANCELLED_AFTER_PURCHASE_REVIEW',state='cancellation_review' WHERE order_id=?")->execute([$id]);return;}
  if(ayooSpV2PaidByFloat($pdo,$id)){ayooSpV3Incident($pdo,$id,$actor,'cancel_after_float_purchase','Cancellation requested after Purchase Float paid the store. Preserve evidence and recover/refund only after review.');$pdo->prepare("UPDATE ayoo_sp_orders SET secure_state='CANCELLED_AFTER_PURCHASE_REVIEW',state='cancellation_review' WHERE order_id=?")->execute([$id]);return;}
 if($status&&!in_array($status,['failed','blocked'],true)){
  ayooSpV3Incident($pdo,$id,$actor,'cancel_after_payment_request','Cancellation after submitted/pending/confirmed store payment. Preserve outflow and recover/refund only on verified evidence.');$pdo->prepare("UPDATE ayoo_sp_orders SET secure_state='CANCELLED_AFTER_PURCHASE_REVIEW',state='cancellation_review' WHERE order_id=?")->execute([$id]);return;
 }
 $q=$pdo->prepare('SELECT collected_cents,refunded_cents FROM ayoo_sp_orders WHERE order_id=?');$q->execute([$id]);$s=$q->fetch(PDO::FETCH_ASSOC);$net=(int)$s['collected_cents']-(int)$s['refunded_cents'];
 if($net>0){ayooWalletInit($pdo,(int)$o['customer_id']);ayooWalletPost($pdo,'sp:v3:cancel:'.$id,['user:'.$o['customer_id']=>$net,'system:escrow'=>-$net],'Unpurchased prepaid cancellation returned to AYOO Pay');$pdo->prepare('UPDATE ayoo_sp_orders SET refunded_cents=refunded_cents+? WHERE order_id=?')->execute([$net,$id]);}
 $pdo->prepare("UPDATE ayoo_sp_v3_authorizations SET state='revoked' WHERE order_id=? AND state='authorized'")->execute([$id]);$pdo->prepare("UPDATE ayoo_sp_v3_reservations SET state='released' WHERE order_id=?")->execute([$id]);
 if($o['payment_method']==='cod'&&!empty($o['rider_id'])){require_once __DIR__.'/_phase5_cod.php';$q=$pdo->prepare("SELECT state FROM ayoo_phase5_cod_obligations WHERE service='order' AND service_id=? AND rider_id=? FOR UPDATE");$q->execute([$id,(int)$o['rider_id']]);if($q->fetchColumn()==='reserved')ayooP5Release($pdo,'order',$id,(int)$o['rider_id'],$actor);}
 $pdo->prepare("UPDATE orders SET status='cancelled',payment_status=? WHERE id=?")->execute([$o['payment_method']==='cod'?'unpaid':($net>0?'refunded':$o['payment_status']),$id]);$pdo->prepare("UPDATE ayoo_sp_orders SET state='cancelled',secure_state='REFUNDED',financial_state='cancelled_reconciled',version=version+1 WHERE order_id=?")->execute([$id]);
 require_once __DIR__.'/_catalog.php';if(ayooCatalogReady($pdo))ayooCatalogRestoreOrderStock($pdo,$id,'sp:v3:cancel:'.$id);
 else{$q=$pdo->prepare('SELECT product_id,quantity FROM order_items WHERE order_id=?');$q->execute([$id]);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $i)$pdo->prepare('UPDATE products SET stock_quantity=stock_quantity+?,is_available=1 WHERE id=? AND vendor_id=? AND stock_quantity IS NOT NULL')->execute([(int)$i['quantity'],(int)$i['product_id'],(int)$o['vendor_id']]);}
 $pdo->prepare("UPDATE ayoo_sp_requests SET status='cancelled' WHERE order_id=? AND status='pending'")->execute([$id]);
 $pdo->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'cancelled',?,'Unpurchased Model 2 cancellation refunded to AYOO Pay.')")->execute([$id,$actor?:null]);
 if(!empty($o['rider_id'])){require_once __DIR__.'/_smart_dispatch.php';ayooSmartDispatchHandleActiveFailure($pdo,'order',$id,(int)$o['rider_id'],$actor);ayooPabiliRiderAvailable($pdo,(int)$o['rider_id']);}
}
