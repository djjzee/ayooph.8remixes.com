<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_bootstrap.php';require_once dirname(__DIR__).'/_smart_pabili_shopping.php';
$pdo=ayooDb();$user=ayooAuthUser($pdo);if($user['role']!=='rider')ayooJson(['success'=>false,'message'=>'Assigned rider required.'],403);
$method=$_SERVER['REQUEST_METHOD']??'';if(!in_array($method,['GET','POST'],true))ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$in=$method==='POST'?ayooInput():$_GET;$id=(int)($in['order_id']??0);$actor=(int)$user['id'];
try{
 if(!ayooSpV3Ready($pdo))throw new RuntimeException('Secure Model 2 migration is not installed.');
 if(!ayooSpV3Simulator($pdo)&&($_SERVER['HTTPS']??'')!=='on'&&(int)($_SERVER['SERVER_PORT']??0)!==443)throw new RuntimeException('Secure HTTPS connection required.');
 $pdo->beginTransaction();$q=$pdo->prepare("SELECT o.* FROM orders o JOIN riders r ON r.id=o.rider_id JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE o.id=? AND r.user_id=? AND o.financial_livemode=? AND s.execution_mode='secure_v3' FOR UPDATE");$q->execute([$id,$actor,ayooFinancialLivemode()]);$order=$q->fetch(PDO::FETCH_ASSOC);if(!$order)throw new RuntimeException('Order not found.');
 $action=(string)($in['action']??'status');$data=[];$device=(string)($in['device_hash']??'');
 // Read-only scan preview for an assigned LIVE order. No authorization, reserve,
 // ledger change, or outgoing transfer is performed by this action.
 if($method==='POST'&&$action==='funding_qr_preview'){
  if((int)$order['financial_livemode']!==1||$order['status']!=='rider_assigned'||ayooSpSandboxOrder($pdo,$id)||ayooSpCatalogTestOrder($pdo,$id))throw new RuntimeException('Assigned LIVE shopping order required for funding preview.');
  $source=(string)($in['funding_source']??'');if(!in_array($source,['ayoo_pay','rider_earnings','company_funds'],true))throw new RuntimeException('Select a funding source.');
  $amount=$in['amount_cents']??null;if(!is_int($amount)||$amount<1||$amount>200000)throw new RuntimeException('Store amount must be within the PHP 2,000 pilot limit.');
  $context=ayooSpV3Context($pdo,$id,$actor,$device);$raw=(string)($in['qr_string']??'');$decoded=ayooSpV3Qr($raw);
  $q=$pdo->prepare("SELECT r.id,r.kind,r.label,r.status,r.vendor_id,r.fingerprint,r.approved_by FROM ayoo_sp_v3_recipients r WHERE r.vendor_id=? AND r.fingerprint=? LIMIT 1");
  $q->execute([(int)$context['vendor_id'],$decoded['fingerprint']]);$recipient=$q->fetch(PDO::FETCH_ASSOC)?:null;
  $q=$pdo->prepare("SELECT classification,enabled,frozen,pilot_area FROM ayoo_sp_v3_stores WHERE vendor_id=?");$q->execute([(int)$context['vendor_id']]);$store=$q->fetch(PDO::FETCH_ASSOC)?:null;
  $settings=ayooSpV3Settings($pdo);$areas=array_filter(array_map('trim',explode(',',(string)($settings['pilot_areas']??''))));
  $storeReady=$store&&(int)$store['enabled']===1&&(int)$store['frozen']===0&&in_array((string)$store['pilot_area'],$areas,true);
  $personalQr=(bool)($decoded['personal_p2p_candidate']??false);$merchantQr=(bool)$decoded['merchant_p2m_candidate'];
  $kindMatches=$recipient&&(($personalQr&&$recipient['kind']==='personal_gcash')||($merchantQr&&in_array($recipient['kind'],['merchant_qr','business_gcash'],true)));
  $recipientApproved=$recipient&&$recipient['status']==='approved'&&(int)$recipient['approved_by']>0&&$kindMatches;
  $personalEligible=$personalQr&&$recipientApproved&&!empty($settings['personal_enabled'])&&($store['classification']??'')==='verified_pabili_partner';
  $merchantEligible=$merchantQr&&$recipientApproved;
  $cashier=ayooSpV2Cashier($pdo,$id);$cashierAmount=(int)($cashier['amount_cents']??0);$qrAmount=$decoded['amount_cents'];
  $amountMatches=$cashierAmount>0&&$amount===$cashierAmount&&($qrAmount===null||$qrAmount===$cashierAmount);
  $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_attempts WHERE order_id=? LIMIT 1");$q->execute([$id]);$paymentLocked=(bool)$q->fetchColumn()||ayooSpV2PaidByFloat($pdo,$id)||ayooSpCashClaimed($pdo,$id);
  $liveOrderEligible=ayooSpV3LiveCodPilot($pdo,$context)||(!empty($context['prepaid_verified_at_utc'])&&($context['payment_status']==='paid'||ayooSpV3VerifiedPrepaidWithAdjustment($context)));
  $providerReady=ayooSpV3CanCheckout($pdo)&&$liveOrderEligible;
  $fee=(int)$settings['fee_reserve'];$cap=$personalQr?(int)$settings['personal_cap']:(int)$settings['merchant_cap'];
  $fund=['available_cents'=>0,'shortfall_cents'=>PHP_INT_MAX];
  try{$fund=ayooSpV3Fund($pdo);}catch(Throwable $e){$providerReady=false;}
  try{$walletSources=ayooSpV3WalletSourceBalances($pdo,(int)$context['rider_id']);}catch(Throwable $e){$walletSources=['ayoo_pay_cents'=>0,'rider_earnings_cents'=>0];$providerReady=false;}
  $sourceAvailable=match($source){'ayoo_pay'=>(int)$walletSources['ayoo_pay_cents'],'rider_earnings'=>(int)$walletSources['rider_earnings_cents'],default=>(int)$fund['available_cents']};
  // Wallet-backed rider sources release the same amount of rider wallet
  // liability when reserved; preview that exact release before confirming.
  $effectiveCompanyAvailable=(int)$fund['available_cents']+($source==='company_funds'?0:$amount);
  $effectiveShortfall=max(0,(int)$fund['shortfall_cents']-($source==='company_funds'?0:$amount));
  $companyReady=$effectiveShortfall===0&&$effectiveCompanyAvailable>=$amount+$fee;
  $sourceReady=$source==='company_funds'?$sourceAvailable>=$amount+$fee:$sourceAvailable>=$amount;
  $recipientReady=$personalEligible||$merchantEligible;
  $cashRouteBlocked=ayooSpV3LiveCashCodOrder($context)&&!ayooSpV3LiveCodPilot($pdo,$context);
  $paymentAllowed=$recipientReady&&$storeReady&&$amountMatches&&!$paymentLocked&&$providerReady&&$companyReady&&$sourceReady&&!$cashRouteBlocked
      &&$amount+$fee<=$cap&&ayooSpV3CompanyAmountAllowed($amount,$fee,ayooSpV3CompanyConfiguredCap());
  $reason=match(true){
    $personalQr&&!$personalEligible=>'personal_gcash_recipient_not_approved',
    !$personalQr&&!$merchantQr=>'unsupported_qr_type',
    !$recipientReady=>'exact_seller_qr_not_approved',
    !$storeReady=>'pabili_partner_store_not_active',
    !$amountMatches=>'store_amount_mismatch',
    $paymentLocked=>'payment_already_attempted',
    !$providerReady=>'live_provider_or_order_gate_not_ready',
    !$sourceReady=>'selected_funding_balance_insufficient',
    !$companyReady=>'company_purchase_fund_or_fee_insufficient',
    $cashRouteBlocked=>'cash_cod_not_eligible_for_company_funding',
    $amount+$fee>$cap=>'recipient_purchase_cap_exceeded',
    default=>'ready_to_confirm_payment'
  };
  $preview=['funding_source'=>$source,'scan_only'=>true,'payment_sent'=>false,'payment_allowed'=>(bool)$paymentAllowed,
    'qr_mode'=>$decoded['dynamic']?'dynamic':'static','qr_amount_cents'=>$qrAmount,'entered_amount_cents'=>$amount,
    'cashier_amount_cents'=>$cashierAmount,'amount_matches'=>$amountMatches,'merchant_qr_detected'=>$merchantQr,
    'personal_qr_detected'=>$personalQr,'recipient_kind'=>$recipient['kind']??null,'recipient_label'=>(string)($recipient['label']??$decoded['untrusted_display_name']),
    'recipient_approved'=>(bool)$recipientApproved,'personal_recipient_verified'=>(bool)$personalEligible,
    'provider_identity_verified'=>false,'provider_decode'=>'not_checked','source_available_cents'=>$sourceAvailable,
    'company_available_after_source_reservation_cents'=>$effectiveCompanyAvailable,'reason'=>$reason];
  $pdo->commit();
  try{
   require_once dirname(__DIR__).'/browser/payments/_paymongo.php';$cfg=ayooPaymongoSettings(true);
   $response=ayooPaymongoApi('POST','/v3/qr/mpm/dry/decode',['nation'=>'ph','qr_string'=>$raw],$cfg);
   $preview['provider_decode']=!empty($response)&&empty($response['errors'])?'response_received':'unrecognized_response';
  }catch(Throwable $ex){$code=(int)$ex->getCode();$preview['provider_decode']=$code>=400&&$code<=599?'http_'.$code:'unverified';}
  ayooJson(['success'=>true,'data'=>$preview]);
 }
 if($method==='GET'||in_array($action,['status','refresh'],true))$data=ayooSpV3Payload($pdo,$id,'rider');
 elseif($action==='inspect_qr')$data=ayooSpV3InspectQr($pdo,$id,$actor,$device,(string)($in['qr_string']??''));
 elseif($action==='authorize')$data=ayooSpV3Authorize($pdo,$id,$actor,$device,(string)($in['qr_string']??''),!empty($in['merchant_confirmed']),(string)($in['funding_source']??'company_funds'));
 elseif($action==='confirm')$data=ayooSpV3Confirm($pdo,$id,$actor,$device,(string)($in['authorization_id']??''),(string)($in['authorization_token']??''));
 elseif($action==='proof_challenge')$data=ayooSpV3ProofChallenge($pdo,$id,$actor,$device,(string)($in['kind']??''));
 elseif($action==='proof_upload')$data=ayooSpV3Upload($pdo,$id,$actor,$device,$in);
 elseif($action==='purchase_float'){ayooSpRequireRequestKey($in);$data=ayooSpV2UseFloat($pdo,$order,$actor,(string)$in['request_key']);}
 elseif($action==='rider_ewallet_paid'){ayooSpRequireRequestKey($in);if(!in_array($in['provider']??'', ['gcash','maya'],true))throw new RuntimeException('Select a valid personal e-wallet.');$data=ayooSpCashDeclare($pdo,$id,$actor,$device,(string)$in['request_key'],(string)($in['provider']??''),(string)($in['payment_reference']??''));}
 elseif($action==='rider_cash_paid'){ayooSpRequireRequestKey($in);$data=ayooSpCashDeclare($pdo,$id,$actor,$device,(string)$in['request_key']);}
 elseif($action==='incident')$data=['incident_id'=>ayooSpV3Incident($pdo,$id,$actor,(string)($in['kind']??'purchase_problem'),(string)($in['note']??'Rider requests controlled review.'))];
 else throw new RuntimeException('Unknown purchase action.');
 $pdo->commit();
 if($method==='POST'&&in_array($action,['confirm','refresh'],true)&&ayooFinancialLivemode()===1){
  $q=$pdo->prepare("SELECT * FROM ayoo_sp_v3_attempts WHERE order_id=? AND livemode=1 AND simulated=0 AND sandbox=0 ORDER BY id DESC LIMIT 1");$q->execute([$id]);$a=$q->fetch(PDO::FETCH_ASSOC);
  if($a){
   if($a['status']==='queued')ayooSpV3Work($pdo,(int)$a['id']);
   elseif(in_array($a['status'],['submitting','pending','unknown_status'],true)){try{$r=ayooSpV3ProviderPoll($pdo,$a);$pdo->beginTransaction();ayooSpV3Result($pdo,(int)$a['id'],$r);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();}}
   $data=ayooSpV3Payload($pdo,$id,'rider');
  }
 }
 if($method==='POST'&&($action==='refresh'||($action==='confirm'&&(ayooSpSandboxOrder($pdo,$id)||ayooSpCatalogTestOrder($pdo,$id))))&&(ayooSpV3Simulator($pdo)||ayooSpSandboxOrder($pdo,$id)||ayooSpCatalogTestOrder($pdo,$id))){
  $q=$pdo->prepare('SELECT * FROM ayoo_sp_v3_attempts WHERE order_id=? ORDER BY id DESC LIMIT 1');$q->execute([$id]);$a=$q->fetch(PDO::FETCH_ASSOC);
  if($a){if($a['status']==='queued')ayooSpV3Work($pdo,(int)$a['id']);else{try{$r=ayooSpV3ProviderPoll($pdo,$a);$pdo->beginTransaction();ayooSpV3Result($pdo,(int)$a['id'],$r);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();}}}
  $data=ayooSpV3Payload($pdo,$id,'rider');
 }
 ayooJson(['success'=>true,'data'=>$data]);
}catch(Throwable $e){
 if($pdo->inTransaction())$pdo->rollBack();$business=$e instanceof RuntimeException&&!($e instanceof PDOException);
 if(ayooSpV3Ready($pdo))try{$pdo->prepare('INSERT INTO ayoo_sp_v3_risk_events(order_id,actor_id,rule_key,severity,details_json) VALUES(?,?,?,?,?)')->execute([$id?:null,$actor,mb_substr(explode(':',$business?$e->getMessage():'internal_error')[0],0,64),'review',json_encode(['action'=>$in['action']??'status'],JSON_THROW_ON_ERROR)]);}catch(Throwable $ignored){}
 if(!$business)error_log('[AYOO secure purchase] '.$e->getMessage());ayooJson(['success'=>false,'message'=>$business?$e->getMessage():'Purchase is held for safe review.'],409);
}
