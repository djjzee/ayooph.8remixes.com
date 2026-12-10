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
  $amount=$in['amount_cents']??null;if(!is_int($amount)||$amount<1||$amount>5000000)throw new RuntimeException('Enter a valid cashier amount.');
  $raw=(string)($in['qr_string']??'');$decoded=ayooSpV3Qr($raw);
  $q=$pdo->prepare("SELECT kind,label,status,approved_by FROM ayoo_sp_v3_recipients WHERE vendor_id=? AND fingerprint=? LIMIT 1");$q->execute([(int)$order['vendor_id'],$decoded['fingerprint']]);$recipient=$q->fetch(PDO::FETCH_ASSOC)?:null;
  $qrKind=$decoded['merchant_p2m_candidate']?'merchant_p2m':(!empty($decoded['personal_p2p_candidate'])?'personal_p2p':'unsupported');
  $personalBound=$qrKind==='personal_p2p' && ($recipient['kind']??'')==='personal_gcash'
      && ($recipient['status']??'')==='approved' && ayooPersonalQrApproved($pdo,(int)$order['vendor_id'],$decoded['fingerprint']);
  // The SAME AYOO Rider App scanner supplies the QR, as before.
  // Only the independently approved account in the seller database can be used
  // as an eventual InstaPay beneficiary. Never trust QR display names/phone.
  $instapayBeneficiaryReady=false;
  if($source==='company_funds'&&$personalBound){
   require_once dirname(__DIR__).'/_smart_pabili_instapay.php';
   try{
    ayooIpVerifiedSeller($pdo,(int)$order['vendor_id'],(string)$decoded['fingerprint']);
    $instapayBeneficiaryReady=true;
   }catch(Throwable $ignored){$instapayBeneficiaryReady=false;}
  }
  $amountMatches=$decoded['amount_cents']===null||$decoded['amount_cents']===$amount;
  $scanReason=match(true){
   !$amountMatches=>'cashier_amount_mismatch',
   ($recipient['status']??'')==='revoked'=>'qr_recipient_revoked',
   $source!=='company_funds'=>'source_is_scan_only',
   $qrKind==='personal_p2p'&&!$personalBound=>'personal_gcash_account_not_bound',
   $qrKind==='personal_p2p'=>'personal_qr_recognized_outgoing_not_authorized',
   $recipient===null=>'qr_recipient_not_linked',
   default=>'company_outgoing_not_authorized_in_preview'
  };
  $preview=['funding_source'=>$source,'scan_only'=>true,'payment_sent'=>false,'payment_allowed'=>false,
    'qr_mode'=>$decoded['dynamic']?'dynamic':'static','qr_kind'=>$qrKind,'scan_reason'=>$scanReason,
    'qr_amount_cents'=>$decoded['amount_cents'],'entered_amount_cents'=>$amount,
    'amount_matches'=>$amountMatches,'merchant_qr_detected'=>(bool)$decoded['merchant_p2m_candidate'],
    'personal_recipient_verified'=>$personalBound,
    'recipient_label'=>(string)($recipient['label']??$decoded['untrusted_display_name']),
    'recipient_approved'=>($recipient['status']??'')==='approved'&&($qrKind!=='personal_p2p'||$personalBound),
    // Read-only hint to the same Rider APK; never expose account number.
    'provider_route'=>($source==='company_funds'&&$qrKind==='personal_p2p')?'instapay':'none',
    'instapay_beneficiary_verified'=>$instapayBeneficiaryReady,
    'instapay_test_only'=>true,
    'provider_identity_verified'=>false,'provider_decode'=>'not_checked'];
  // The QR is already parsed by strict local ayooSpV3Qr(); preview is never
  // a provider identity check, QR-execution attempt or outgoing payment.
  // Do NOT call an unverified live PayMongo dry/decode endpoint on every scan.
  $preview['provider_decode']='not_requested';
  $pdo->commit();
  ayooJson(['success'=>true,'data'=>$preview]);
 }
 if($method==='GET'||in_array($action,['status','refresh','reconcile'],true))$data=ayooSpV3Payload($pdo,$id,'rider');
 elseif($action==='inspect_qr')$data=ayooSpV3InspectQr($pdo,$id,$actor,$device,(string)($in['qr_string']??''));
 elseif($action==='authorize')$data=ayooSpV3Authorize($pdo,$id,$actor,$device,(string)($in['qr_string']??''),!empty($in['merchant_confirmed']));
 elseif($action==='confirm')$data=ayooSpV3Confirm($pdo,$id,$actor,$device,(string)($in['authorization_id']??''),(string)($in['authorization_token']??''));
 elseif($action==='proof_challenge')$data=ayooSpV3ProofChallenge($pdo,$id,$actor,$device,(string)($in['kind']??''));
 elseif($action==='proof_upload')$data=ayooSpV3Upload($pdo,$id,$actor,$device,$in);
 elseif($action==='purchase_float'){ayooSpRequireRequestKey($in);$data=ayooSpV2UseFloat($pdo,$order,$actor,(string)$in['request_key']);}
 elseif($action==='rider_ewallet_paid'){ayooSpRequireRequestKey($in);if(!in_array($in['provider']??'', ['gcash','maya'],true))throw new RuntimeException('Select a valid personal e-wallet.');$data=ayooSpCashDeclare($pdo,$id,$actor,$device,(string)$in['request_key'],(string)($in['provider']??''),(string)($in['payment_reference']??''));}
 elseif($action==='rider_cash_paid'){ayooSpRequireRequestKey($in);$data=ayooSpCashDeclare($pdo,$id,$actor,$device,(string)$in['request_key']);}
 elseif($action==='incident')$data=['incident_id'=>ayooSpV3Incident($pdo,$id,$actor,(string)($in['kind']??'purchase_problem'),(string)($in['note']??'Rider requests controlled review.'))];
 else throw new RuntimeException('Unknown purchase action.');
 $pdo->commit();
 if($method==='POST'&&in_array($action,['confirm','refresh','reconcile'],true)&&ayooFinancialLivemode()===1){
  // LIVE-only installs can omit the sandbox migration. If the column exists,
  // still reject a sandbox attempt even when it carries inconsistent mode flags.
  $q=$pdo->prepare("SELECT * FROM ayoo_sp_v3_attempts WHERE order_id=? AND livemode=1 AND simulated=0 ORDER BY id DESC LIMIT 1");$q->execute([$id]);$a=$q->fetch(PDO::FETCH_ASSOC);
  if($a&&empty($a['sandbox'])){
   if($a['status']==='queued'&&$action!=='reconcile'){
    ayooSpV3Work($pdo,(int)$a['id']);
    // Let the provider finish a fast transfer before returning the first
    // payment result. The work transaction is already committed.
    $q->execute([$id]);$a=$q->fetch(PDO::FETCH_ASSOC);
    if($a&&$a['status']==='pending')usleep(750000);
    else $a=null;
   }
   // Status checks can reconcile an existing transfer only. They never send.
   if($a&&empty($a['sandbox'])&&in_array($a['status'],['submitting','pending','unknown_status'],true)){
    try{$r=ayooSpV3ProviderPoll($pdo,$a);$pdo->beginTransaction();ayooSpV3Result($pdo,(int)$a['id'],$r);$pdo->commit();}
    catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();}
   }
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
