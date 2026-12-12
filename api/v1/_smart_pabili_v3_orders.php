<?php
declare(strict_types=1);
function ayooSpV3WalletCoverage(PDO $pdo,int $customer,int $extra=0):void {
 $q=$pdo->prepare("SELECT COALESCE(SUM(amount_cents),0) FROM ayoo_wallet_topups WHERE user_id=? AND livemode=? AND status='paid' AND payment_id IS NOT NULL");$q->execute([$customer,ayooFinancialLivemode()]);$verified=(int)$q->fetchColumn();
 $q=$pdo->prepare('SELECT COALESCE(SUM(-e.amount_cents),0) FROM ayoo_wallet_entries e JOIN ayoo_wallet_accounts a ON a.id=e.account_id JOIN ayoo_wallet_events v ON v.id=e.event_id WHERE a.user_id=? AND v.livemode=? AND e.amount_cents<0');$q->execute([$customer,ayooFinancialLivemode()]);$spent=(int)$q->fetchColumn();
 if($verified<$spent+$extra)throw new RuntimeException('verified_prepaid_required: Top up AYOO Pay through verified PayMongo payment acceptance before ordering or approving additional payment. Earnings/COD allocation alone do not prove customer prepayment.');
}
/** Company QR per-purchase ceiling in centavos; lower configured caps still apply. */
function ayooSpV3CompanyAmountAllowed(int $amount,int $fee,int $cap):bool {
 return $cap>=1&&$cap<=200000&&$amount>=1&&$amount<=$cap&&$fee>=0&&$fee<=$cap-$amount;
}
function ayooSpV3CompanyConfiguredCap():int {
 return (int)ayooEnv('AYOO_V3_LIVE_COD_PILOT_MAX_CENTS',ayooSpV3LiveCodBookingScope()?'0':'200000');
}

function ayooSpV3LiveCodBookingScope():bool {
 return ayooIpLiveSelected()&&ayooEnv('AYOO_V3_LIVE_COD_BOOKING_SCOPE','0')==='1';
}

/** A company-funded reservation requires a branch with a usable seller binding. */
function ayooSpV3LiveCodSellerReady(PDO $pdo,int $vendor):bool {
 if($vendor<1)return false;
 $q=$pdo->prepare("SELECT * FROM ayoo_sp_v3_recipients
  WHERE vendor_id=? AND kind='personal_gcash' AND status='approved'");
 $q->execute([$vendor]);
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $recipient){
  if(!ayooIpLiveRecipientEligible($pdo,$recipient))continue;
  try{ayooIpVerifiedSeller($pdo,$vendor,(string)$recipient['fingerprint']);return true;}
  catch(RuntimeException $e){continue;}
 }
 return false;
}
/**
 * LIVE COD funding eligibility. Booking scope uses the store on the order and
 * leaves rider selection to normal dispatch. The payment context and worker
 * still verify assignment before an authenticated rider can spend funds.
 */
function ayooSpV3LiveCodPilot(PDO $pdo,array $o):bool {
  if(($o['payment_method']??'')!=='cod'||ayooFinancialLivemode()!==1
     ||ayooEnv('AYOO_V3_LIVE_COD_PILOT_ENABLED','0')!=='1')return false;
  $cap=ayooSpV3CompanyConfiguredCap();
  $items=ayooSpCents($o['subtotal']??'0');
  if(!ayooSpV3CompanyAmountAllowed($items,0,$cap)||(int)($o['financial_livemode']??-1)!==1)return false;
  if(ayooSpV3LiveCodBookingScope()){
   if(!ayooSpV3CanCheckout($pdo))return false;
   $settings=ayooSpV3Settings($pdo);
   $fee=(int)($settings['fee_reserve']??0);
   if(!ayooSpV3CompanyAmountAllowed($items,$fee,min($cap,(int)($settings['personal_cap']??0))))return false;
   $vendor=(int)($o['vendor_id']??0);
   $q=$pdo->prepare('SELECT enabled,frozen,pilot_area FROM ayoo_sp_v3_stores WHERE vendor_id=?');
   $q->execute([$vendor]);
   $store=$q->fetch(PDO::FETCH_ASSOC);
   return $store&&!empty($store['enabled'])&&empty($store['frozen'])
      &&in_array($store['pilot_area'],array_map('trim',explode(',',(string)($settings['pilot_areas']??''))),true)
      &&ayooSpV3LiveCodSellerReady($pdo,$vendor);
  }
  $vendor=(int)ayooEnv('AYOO_V3_LIVE_COD_PILOT_VENDOR_ID','0');
  $rider=(int)ayooEnv('AYOO_V3_LIVE_COD_PILOT_RIDER_ID','0');
  if($vendor<1||$rider<1||(int)($o['vendor_id']??0)!==$vendor)return false;
  // Checkout has no assigned rider yet. Once assigned, only the explicitly
  // vetted test rider may authorize the merchant payment.
  if((int)($o['rider_id']??0)>0&&(int)$o['rider_id']!==$rider)return false;
  return ayooSpV3CanCheckout($pdo);
}

/** Live rider-funded retail checkout never authorizes an AYOO outgoing transfer. */
function ayooSpV3CashCheckoutBlock(PDO $pdo,int $vendorId,int $amount=0,bool $liveCod=false):?string {
 if(ayooFinancialLivemode()!==1)return 'pabili_live_mode_required';
 if(!ayooSpV3Ready($pdo)||!ayooSpV2Ready($pdo))return 'pabili_schema_required';
 if(!ayooSpCashReady($pdo))return 'pabili_cash_ledger_required';
 $s=ayooSpV3Settings($pdo);if(empty($s['model2_enabled'])&&(!$liveCod||empty($s['cash_enabled'])))return 'pabili_model2_disabled';
 // A freeze is an explicit branch hold; QR enrollment is not required for personal cash.
 $q=$pdo->prepare('SELECT frozen FROM ayoo_sp_v3_stores WHERE vendor_id=?');$q->execute([$vendorId]);
 if((bool)$q->fetchColumn())return 'pabili_branch_frozen';
 $cap=max(10000,min(1000000,(int)ayooEnv('AYOO_RIDER_CASH_ADVANCE_MAX_CENTS','300000')));
 return $amount>=0 && $amount<=$cap ? null : 'pabili_purchase_limit_exceeded';
}
function ayooSpV3CashCheckoutReady(PDO $pdo,int $vendorId,int $amount=0,bool $liveCod=false):bool {
 return ayooSpV3CashCheckoutBlock($pdo,$vendorId,$amount,$liveCod)===null;
}
function ayooSpV3DispatchBlockMessage(string $reason):string {
 return match($reason){
  'pabili_live_mode_required'=>'The rider-funded purchase route requires LIVE mode.',
  'pabili_schema_required'=>'Smart Pabili database setup is incomplete. Contact AYOO Admin.',
  'pabili_cash_ledger_required'=>'Cash Advance Ledger is not installed. Contact AYOO Admin.',
  'pabili_model2_disabled'=>'Store cash purchase is disabled. Ask AYOO Admin to enable rider-funded COD.',
  'pabili_branch_frozen'=>'This store is temporarily on hold. Contact AYOO Admin.',
  'pabili_purchase_limit_exceeded'=>'The store purchase exceeds the allowed cash advance limit.',
  'pabili_funding_record_missing'=>'The order has no purchase funding record. Contact AYOO Admin.',
  'pabili_funding_state_unready'=>'The order purchase funding is not ready. Contact AYOO Admin.',
  'approved_purchase_device_required'=>'Your shopping device needs AYOO Admin approval.',
  'verified_customer_payment_or_test_cod_and_purchase_fund_required'=>'Store purchase funding is not ready. Contact AYOO Admin.',
  default=>$reason
 };
}
function ayooSpV3LiveCashCodOrder(array $o):bool {
 return (int)($o['financial_livemode']??-1)===1
   && ($o['payment_method']??'')==='cod'
   && ($o['prepaid_provider_reference']??'')==='live-cod-rider-cash:no-customer-prepayment';
}

/** A cash booking can opt into AYOO Funds before either side pays the store. */
function ayooSpV3CashCodCanSwitchToInstapay(PDO $pdo,array $o):bool {
 if(!ayooSpV3LiveCodBookingScope()||!ayooSpV3LiveCashCodOrder($o)
    ||($o['status']??'')!=='rider_assigned'||($o['payment_status']??'')!=='unpaid'
    ||(int)($o['rider_id']??0)<1||!ayooSpV3LiveCodPilot($pdo,$o))return false;
 $id=(int)$o['id'];
 $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_orders s JOIN ayoo_sp_purchase_funding f ON f.order_id=s.order_id
  WHERE s.order_id=? AND s.state='shopping' AND s.actual_cents IS NULL AND COALESCE(s.receipt_path,'')=''
    AND f.state='awaiting_advance'
    AND NOT EXISTS (SELECT 1 FROM ayoo_sp_v3_attempts a WHERE a.order_id=s.order_id)
    AND NOT EXISTS (SELECT 1 FROM ayoo_sp_requests r WHERE r.order_id=s.order_id AND r.status='pending')");
 $q->execute([$id]);
 return (bool)$q->fetchColumn()&&!ayooSpCashClaimed($pdo,$id)&&!ayooSpV2PaidByFloat($pdo,$id);
}

function ayooSpV3Initialize(PDO $pdo,array $o,array $verifiedPayment=[]):void {
 if(ayooSpCatalogTestCheckout($pdo,(int)$o['vendor_id'])){ayooSpCatalogTestInitialize($pdo,$o,$verifiedPayment);return;}
 $id=(int)$o['id'];if(ayooSpSandboxEnabled($pdo)){ayooSpSandboxScope($pdo,$o);if(ayooSpCents($o['subtotal'])!==2500)throw new RuntimeException('The published PayMongo sandbox QR is exactly PHP25. Order one TEST item only.');$pdo->prepare('UPDATE ayoo_sp_orders SET sandbox=1 WHERE order_id=?')->execute([$id]);}
 $sandboxCod=$o['payment_method']==='cod'&&ayooSpSandboxCodCheckout($pdo,(int)$o['vendor_id'])&&(int)$o['financial_livemode']===0;
 $livePilotCod=ayooSpV3LiveCodPilot($pdo,$o);
 // Customer checkout records incoming funds independently of store funding.
 // Only the separately configured COD pilot retains its explicit reservation.
 // All other live orders wait for an eligible purchase route at dispatch.
 $cashRoute=!$sandboxCod&&!$livePilotCod && (int)$o['financial_livemode']===1 && ayooFinancialLivemode()===1;
 $cashCod=$cashRoute && $o['payment_method']==='cod';
 if($cashCod){require_once __DIR__.'/_phase5_cod.php';if(!ayooP5Enabled())throw new RuntimeException('COD collection is currently unavailable.');}
 if(!$sandboxCod&&!$livePilotCod&&!$cashCod&&($o['payment_method']==='cod'||$o['payment_status']!=='paid'))
   throw new RuntimeException('Verified customer payment or an available cash COD route is required.');
 if($sandboxCod){$reference='sandbox-cod-verified-customer';}
 elseif($livePilotCod){$reference='live-cod-pilot:no-customer-prepayment';}
 elseif($cashCod){$reference='live-cod-rider-cash:no-customer-prepayment';}
 elseif($o['payment_method']==='wallet'){ayooSpV3WalletCoverage($pdo,(int)$o['customer_id']);$reference='verified-wallet-topups';}
 else{
  if(empty($verifiedPayment['server_verified'])||(int)($verifiedPayment['livemode']??-1)!==ayooFinancialLivemode()||trim((string)($verifiedPayment['reference']??''))==='')throw new RuntimeException('provider_payment_unverified: Server-verified payment acceptance required.');
  $reference=$verifiedPayment['reference'];ayooWalletPost($pdo,'sp:v3:prepaid:'.$id,['system:sp_customer_provider_pending'=>-ayooSpCents($o['total']),'system:escrow'=>ayooSpCents($o['total'])],'Verified prepaid acceptance, not cleared Purchase Fund cash');
 }
 if(!$cashRoute){
  $s=ayooSpV3Settings($pdo,true);$q=$pdo->prepare('SELECT * FROM ayoo_sp_v3_stores WHERE vendor_id=?');$q->execute([(int)$o['vendor_id']]);$store=$q->fetch(PDO::FETCH_ASSOC);$areas=array_filter(array_map('trim',explode(',',(string)($s['pilot_areas']??''))));
  if(!$store||!$store['enabled']||$store['frozen']||!in_array($store['pilot_area'],$areas,true))throw new RuntimeException('pilot_branch_unavailable: Branch setup and independently approved recipient required before checkout.');
 }
 $contract=ayooSpOperationalSettings($pdo);
 if($sandboxCod||$livePilotCod||$cashCod)
   $pdo->prepare("UPDATE ayoo_sp_orders SET execution_mode='secure_v3',secure_state=?,prepaid_provider_reference=?,prepaid_verified_at_utc=NULL,collected_cents=0,developer_share_bp=?,financial_state='purchase_reserved' WHERE order_id=?")->execute([$sandboxCod?'TEST_COD_AUTHORIZED':($cashCod?'LIVE_COD_CASH_READY':'LIVE_COD_PILOT_RESERVED'),$reference,(int)($contract['developer_share_bp']??0),$id]);
 else $pdo->prepare("UPDATE ayoo_sp_orders SET execution_mode='secure_v3',secure_state='CUSTOMER_FUNDED',prepaid_provider_reference=?,prepaid_verified_at_utc=UTC_TIMESTAMP(6),collected_cents=?,developer_share_bp=?,financial_state='purchase_reserved' WHERE order_id=?")->execute([$reference,ayooSpCents($o['total']),(int)($contract['developer_share_bp']??0),$id]);
 if($cashRoute){
   $pdo->prepare("UPDATE ayoo_sp_orders SET financial_state='awaiting_purchase' WHERE order_id=?")->execute([$id]);
   // No outgoing money is reserved or claimed. Dispatch checks whether a
   // funded purchase route is available; unassigned orders can cancel/refund.
   $pdo->prepare("UPDATE ayoo_sp_purchase_funding SET state='awaiting_advance' WHERE order_id=?")->execute([$id]);
 }else{
   ayooSpV3Reserve($pdo,$id,ayooSpCents($o['subtotal']));$pdo->prepare("UPDATE ayoo_sp_purchase_funding SET state='company_fund_reserved' WHERE order_id=?")->execute([$id]);
 }
}
function ayooSpV3PaymentEvidence(PDO $pdo,array $session,?callable $fetch=null):array {
 require_once __DIR__.'/browser/payments/_paymongo.php';$cfg=ayooPaymongoSettings((bool)$session['livemode']);$id=(string)$session['paymongo_payment_intent_id'];
 $r=($fetch??'ayooPaymongoApi')('GET','/v1/payment_intents/'.rawurlencode($id),null,$cfg);$a=$r['data']['attributes']??[];
 if(!array_key_exists('livemode',$a)||($r['data']['id']??'')!==$id||($a['status']??'')!=='succeeded'||(int)($a['amount']??0)!==ayooSpCents($session['amount'])||(bool)($a['livemode']??false)!==(bool)$session['livemode'])throw new RuntimeException('provider_payment_unverified: Verified intent ID, exact amount, successful status and payment mode required.');
 return ['server_verified'=>true,'reference'=>$id,'livemode'=>(int)$session['livemode']];
}
function ayooSpV3Action(PDO $pdo,array $o,array $user,array $in):array {
 $id=(int)$o['id'];$action=(string)($in['action']??'');$rider=$user['role']==='rider';
 if($action==='cancel_review'&&$user['role']==='customer'&&(int)$o['customer_id']===(int)$user['id']){ayooPabiliCancel($pdo,$id,(int)$user['id'],(int)$user['id'],'Cancelled by customer.');return ayooSpPayload($pdo,$id);}
 if($rider){
  // A shortfall report happens at drop-off, not at the original pickup.
  // Keep approved-device and prepaid checks; omit only pickup GPS for reports.
  ayooSpV3Context($pdo,$id,(int)$user['id'],(string)($in['device_hash']??''),$action!=='report_shortfall',true);
  if($action==='complete_purchase'){ayooSpRequireRequestKey($in);$q=$pdo->prepare('SELECT version FROM ayoo_sp_orders WHERE order_id=? FOR UPDATE');$q->execute([$id]);if((int)$q->fetchColumn()!==(int)($in['version']??-1))throw new RuntimeException('Shopping list changed. Refresh before completing purchase.');ayooSpV3CompletePurchase($pdo,$o,(int)$user['id']);return ayooSpPayload($pdo,$id,'rider');}
  if($action==='report_shortfall'){
   ayooSpRequireRequestKey($in);
   if(!in_array((string)$o['status'],['picked_up','on_the_way'],true)
      ||!ayooSpV3HasProof($pdo,$id,'dropoff_package'))
     throw new RuntimeException('Capture the package drop-off photo before reporting nonpayment.');
   $q=$pdo->prepare('SELECT final_total_cents,collected_cents,refunded_cents FROM ayoo_sp_orders WHERE order_id=? FOR UPDATE');
   $q->execute([$id]);$shopping=$q->fetch(PDO::FETCH_ASSOC)?:[];
   $due=ayooSpV3CodDue($shopping,(int)($shopping['final_total_cents']??0));
   if($due<1)throw new RuntimeException('There is no remaining amount to report.');
   require_once __DIR__.'/_customer_credit.php';
   if(ayooCustomerCreditOfferEnabled($pdo)
       &&in_array((string)$o['payment_method'],['gcash','maya','shopeepay','qrph','card','bpi','ubp'],true)
       &&ayooCustomerCreditAllowedAmount($due)){
     ayooCustomerCreditOffer($pdo,$o,$due);
     require_once __DIR__.'/_customer_push.php';
     ayooPushEvent($pdo,(int)$o['customer_id'],'customer-credit:offer:'.$id,
       'CUSTOMER_CREDIT_OFFER','AYOO Customer Credit',
       'Your rider reported ₱'.number_format($due/100,2).' unpaid. Open AYOO Pay to approve a no-interest deduction from your next top-up. No debt is created without your consent.',
       'payment_alerts',$id,(int)$o['rider_id']);
   }else {
     ayooSpV3Incident($pdo,$id,(int)$user['id'],'customer_unable_to_pay',
       'Customer unable to pay PHP '.number_format($due/100,2).'. No cash receipt acknowledged. AYOO Finance review required.');
   }
   return ayooSpPayload($pdo,$id,'rider');
  }
  if(in_array($action,['receipt','confirm_advance','transfer_return'],true))throw new RuntimeException('secure_funding_required: V3 uses QR, Purchase Float or registered rider cash with order-bound camera proofs. Gallery receipts are not accepted.');
  if(in_array($action,['found','unavailable','replacement','price','cashier_total','prepare_purchase'],true)){
   $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_attempts WHERE order_id=? AND status NOT IN('failed','blocked')");$q->execute([$id]);if($q->fetchColumn())throw new RuntimeException('purchase_locked: A store payment is pending/paid. Changes require an incident and merchant resolution; do not silently change the purchase.');
   if(ayooSpV2PaidByFloat($pdo,$id))throw new RuntimeException('purchase_locked: Purchase Float already paid the store. Changes require Admin review.');
   if(ayooSpCashClaimed($pdo,$id))throw new RuntimeException('purchase_locked: Rider cash payment was declared. Ask Finance before adjusting item prices.');
  }
 }
 return ayooSpAction($pdo,$o,$user,$in,true);
}
function ayooSpV3Payload(PDO $pdo,int $id,string $audience):array {
 $q=$pdo->prepare('SELECT secure_state,prepaid_verified_at_utc,secure_fee_cents FROM ayoo_sp_orders WHERE order_id=?');$q->execute([$id]);$s=$q->fetch(PDO::FETCH_ASSOC)?:[];
 $q=$pdo->prepare('SELECT id,status,reference_number,amount_cents,fee_cents,simulated FROM ayoo_sp_v3_attempts WHERE order_id=? ORDER BY id DESC LIMIT 1');$q->execute([$id]);$s['payment']=$q->fetch(PDO::FETCH_ASSOC)?:null;
 if(!$s['payment']&&function_exists('ayooSpV2PaidByFloat')&&ayooSpV2PaidByFloat($pdo,$id)){$q=$pdo->prepare("SELECT id,reference,amount_cents,status FROM ayoo_sp_purchase_float_transactions WHERE order_id=? AND type='purchase' ORDER BY id DESC LIMIT 1");$q->execute([$id]);$f=$q->fetch(PDO::FETCH_ASSOC);$s['payment']=$f?['id'=>$f['id'],'reference_number'=>$f['reference'],'amount_cents'=>$f['amount_cents'],'fee_cents'=>0,'status'=>'succeeded','source'=>'purchase_float','simulated'=>ayooFinancialLivemode()===0]:null;}
 $cash=ayooSpCashClaimRow($pdo,$id);
 $s['cash_advance']=$cash?ayooSpCashPublicRow($cash):null;
 $s['cash_advance_enabled']=ayooSpCashReady($pdo);
 if($cash)$s['payment']=['id'=>$cash['id'],'status'=>$cash['status']==='rejected'?'cash_rejected':'cash_declared','source'=>'rider_cash','funding_source'=>ayooSpPersonalWalletSource($cash),'amount_cents'=>(int)$cash['amount_cents'],'reference_number'=>'CASH-'.$id,'simulated'=>(int)$cash['livemode']===0];
 $q=$pdo->prepare('SELECT id,kind,state,uploaded_at_utc FROM ayoo_sp_v3_proofs WHERE order_id=? ORDER BY id');$q->execute([$id]);$s['proofs']=$q->fetchAll(PDO::FETCH_ASSOC);$s['simulated']=ayooSpV3Simulator($pdo);$s['protocol']=3;$s['model2_cod_enabled']=ayooSpSandboxCodOrder($pdo,$id);
 $q=$pdo->prepare('SELECT o.id,o.vendor_id,o.rider_id,o.subtotal,o.payment_method,o.financial_livemode,o.payment_status,o.status,s.prepaid_verified_at_utc,s.prepaid_provider_reference FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE o.id=?');$q->execute([$id]);$paymentOrder=$q->fetch(PDO::FETCH_ASSOC)?:[];
 if(ayooSpV3LiveCashCodOrder($paymentOrder))$s['model2_cod_enabled']=true;
 if($audience==='rider'){
  $cashCod=ayooSpV3LiveCashCodOrder($paymentOrder);
  $companyQr=$cashCod?ayooSpV3CashCodCanSwitchToInstapay($pdo,$paymentOrder):ayooSpV3LiveCodPilot($pdo,$paymentOrder);
  $s['store_payment_sources']=['personal_cash'=>$s['cash_advance_enabled'],'personal_ewallet'=>ayooSpPersonalWalletOrderEligible($paymentOrder)&&ayooSpPersonalWalletEnabled($pdo),'ayoo_pay'=>false,'rider_earnings'=>false,'company_qr_route'=>!$cashCod||$companyQr,'company_qr_live'=>$companyQr,'rider_funded_cod'=>$cashCod];
 }
 $s['sandbox']=ayooSpSandboxOrder($pdo,$id);$s['catalog_test']=ayooSpCatalogTestOrder($pdo,$id);if($s['catalog_test'])$s['simulated']=true;
 $s['funding_instructions']='AYOO QR and Purchase Float are available. Riders may alternatively declare their own cash purchase and submit camera proofs for separate Finance reimbursement. Personal cash is never rider earnings or COD capacity; no automatic payout is created.';
 require_once __DIR__.'/_customer_credit.php';
 $credit=ayooCustomerCreditOrder($pdo,$id);
 $s['customer_credit']=$credit?['state'=>(string)$credit['state'],
  'amount_cents'=>(int)$credit['amount_cents'],'remaining_cents'=>(int)$credit['remaining_cents']]:null;
 $s['disclosure']='AYOO Smart Pabili — Admin-Managed Catalog. This is an assisted retail purchase; official merchant partnership is not implied. Prices are estimates. Any approved reduction is returned to AYOO Pay.';
 if($s['sandbox']){$s['disclosure']='PAYMONGO TEST ONLY — no real merchant is paid and no real goods should be collected.';$s['funding_instructions']='PayMongo sandbox account and published PHP25 TEST MERCHANT QR only. Customer payment, store payment and earnings are TEST entries. Never use a real merchant QR or personal cash.';}
 if($s['catalog_test']){$s['disclosure']='CATALOG TEST — no real merchant is paid. Do not collect real goods.';$s['funding_instructions']='Scan the TEST QR from Admin Payment Test. Store payment is simulated at the approved catalog total. Customer e-wallet uses PayMongo TEST payments; COD requires account verification.';}
 return $s;
}
