<?php
declare(strict_types=1);
require_once __DIR__.'/_smart_pabili_prepaid_adjustment.php';
/**
 * A verified prepaid payment remains verified when a FINAL store-receipt
 * adjustment creates an outstanding delivery balance. Do not mistake the
 * post-purchase 'unpaid' marker for a missing original gateway payment.
 * Proof, GPS, rider device and collection checks are still required.
 */
function ayooSpV3VerifiedPrepaidWithAdjustment(array $o):bool {
 $net=(int)($o['collected_cents']??0)-(int)($o['refunded_cents']??0);
 $final=$o['final_total_cents']??null;
 return in_array((string)($o['status']??''),['picked_up','on_the_way'],true)
    && in_array((string)($o['payment_method']??''),['wallet','gcash','maya','shopeepay','qrph','card','bpi','ubp'],true)
    && !empty($o['prepaid_verified_at_utc'])
    && trim((string)($o['prepaid_provider_reference']??''))!==''
    && $final!==null && (int)$final>0 && $net>0 && $net<(int)$final
    && (string)($o['payment_status']??'')==='unpaid';
}
function ayooSpV3Context(PDO $pdo,int $order,int $actor,string $device,bool $geo=true,bool $cashOnly=false):array {
 $q=$pdo->prepare("SELECT o.*,s.version shopping_version,s.secure_state,s.prepaid_verified_at_utc,s.purchase_authorized_total_cents,s.handling_cents,s.original_total_cents,s.estimated_cents,s.collected_cents,s.refunded_cents,s.final_total_cents,s.prepaid_provider_reference FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE o.id=? AND s.execution_mode='secure_v3' FOR UPDATE");$q->execute([$order]);$o=$q->fetch(PDO::FETCH_ASSOC);
 if(!$o||(int)$o['financial_livemode']!==ayooFinancialLivemode())throw new RuntimeException('order_not_found: Active-mode secure shopping order required.');
 $q=$pdo->prepare("SELECT r.*,r.id rider_id,u.status account_status,TIMESTAMPDIFF(SECOND,r.last_location_at,NOW()) gps_age FROM riders r JOIN users u ON u.id=r.user_id WHERE r.id=? AND r.user_id=? AND u.role='rider' FOR UPDATE");$q->execute([(int)$o['rider_id'],$actor]);$r=$q->fetch(PDO::FETCH_ASSOC);
 if(!$r||$r['account_status']!=='active'||!in_array($r['online_status'],['online','busy'],true))throw new RuntimeException('rider_not_eligible: Assigned active online rider required.');
 if(ayooSpSandboxOrder($pdo,$order))ayooSpSandboxScope($pdo,$o,(int)$o['rider_id']);
 $sandboxCod=ayooSpSandboxCodOrder($pdo,$order);
 if(!$sandboxCod&&!ayooSpV3LiveCodPilot($pdo,$o)&&!ayooSpV3LiveCashCodOrder($o)
    &&(!$o['prepaid_verified_at_utc']||($o['payment_status']!=='paid'&&!ayooSpV3VerifiedPrepaidWithAdjustment($o))))
    throw new RuntimeException('prepaid_required: Verified prepayment or separately authorized single-store live COD pilot is required.');
 if(ayooSpCatalogTestOrder($pdo,$order))ayooSpCatalogTestDevice($pdo,$o,$device);
 else{
  $q=$pdo->prepare("SELECT device_hash,status FROM ayoo_sp_v3_devices WHERE rider_id=?");$q->execute([(int)$o['rider_id']]);$bound=$q->fetch(PDO::FETCH_ASSOC);
  $ordinaryCash=$cashOnly&&ayooSpV3LiveCashCodOrder($o)&&!$bound;
  if(!preg_match('/^[a-f0-9]{64}$/D',$device)||(!$ordinaryCash&&(!$bound||$bound['status']!=='approved'||!hash_equals((string)$bound['device_hash'],$device))))throw new RuntimeException('device_review_required: Approved rider-device binding required.');
 }
 require_once __DIR__.'/rider/_identity.php';$identity=ayooRiderIdentityState($pdo,(int)$o['rider_id']);if($identity['enabled']&&(!$identity['enrolled']||!$identity['verified_today']))throw new RuntimeException('identity_required: Complete the existing daily identity verification.');
 if($geo){
  require_once __DIR__.'/_phase4_handover.php';$q=$pdo->prepare('SELECT latitude,longitude FROM vendors WHERE id=?');$q->execute([(int)$o['vendor_id']]);$v=$q->fetch(PDO::FETCH_ASSOC);
  if($r['gps_age']===null||(int)$r['gps_age']<0||(int)$r['gps_age']>60||$v['latitude']===null||$v['longitude']===null||$r['current_latitude']===null||$r['current_longitude']===null||ayooPhase4DistanceMeters((float)$r['current_latitude'],(float)$r['current_longitude'],(float)$v['latitude'],(float)$v['longitude'])>150)throw new RuntimeException('pickup_location_required: Fresh GPS within 150 meters of the branch is required. Request location review if GPS is unavailable; financial controls remain in place.');
 }
 return $o;
}
function ayooSpV3Risk(PDO $pdo,array $o,array $recipient,int $amount,int $fee):void {
 if(ayooSpV3LiveCashCodOrder($o))throw new RuntimeException('rider_cash_purchase_required: This COD order uses rider cash, not an AYOO-funded transfer.');
 if(ayooSpCatalogTestOrder($pdo,(int)$o['id'])){
  if(!ayooSpCatalogTestCheckout($pdo,(int)$o['vendor_id'])||(int)$o['financial_livemode']!==0||$recipient['kind']!=='sandbox_fixture'||$recipient['status']!=='approved'||(int)$recipient['vendor_id']!==(int)$o['vendor_id'])throw new RuntimeException('Active TEST catalog and TEST QR required.');
  if($o['status']!=='rider_assigned'||($o['payment_method']!=='cod'&&(!$o['prepaid_verified_at_utc']||$o['payment_status']!=='paid')))throw new RuntimeException('Assigned order and completed customer payment required.');
  $q=$pdo->prepare('SELECT purchase_cap_cents FROM ayoo_sp_catalog_test_branches WHERE vendor_id=? AND enabled=1 FOR UPDATE');$q->execute([(int)$o['vendor_id']]);if($amount<1||$amount>(int)$q->fetchColumn()||$fee!==0)throw new RuntimeException('TEST purchase limit exceeded.');
  $q=$pdo->prepare('SELECT 1 FROM ayoo_sp_v3_attempts WHERE order_id=? LIMIT 1');$q->execute([(int)$o['id']]);if($q->fetchColumn())throw new RuntimeException('Reconcile the existing payment attempt first.');
  $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_incidents WHERE order_id=? AND status='open'");$q->execute([(int)$o['id']]);if($q->fetchColumn())throw new RuntimeException('Order is on incident hold.');
  return;
 }
 $s=ayooSpV3Settings($pdo,true);if(empty($s['model2_enabled']))throw new RuntimeException('model2_disabled: New purchase authorizations are paused.');
 if(ayooSpSandboxOrder($pdo,(int)$o['id'])){ayooSpSandboxScope($pdo,$o,(int)$o['rider_id']);if($amount!==2500||$recipient['kind']!=='sandbox_fixture')throw new RuntimeException('Published PHP25 TEST fixture recipient required.');}
 elseif(!ayooSpV3Simulator($pdo))ayooSpV3LiveGate($pdo);
 if($recipient['kind']==='sandbox_fixture'&&!ayooSpSandboxOrder($pdo,(int)$o['id']))throw new RuntimeException('TEST recipient cannot be used for ordinary or LIVE purchasing.');
 $sandboxCod=ayooSpSandboxCodOrder($pdo,(int)$o['id']);
 $livePilotCod=ayooSpV3LiveCodPilot($pdo,$o);
 if(ayooFinancialLivemode()===1&&(!$livePilotCod||!ayooSpV3CompanyRecipientMatches($recipient,ayooSpV3CompanyContract($pdo))))throw new RuntimeException('company_live_pilot_required: only the approved company-funded COD pilot and independently verified merchant may pay.');
 if($o['status']!=='rider_assigned'
    ||(!$sandboxCod&&!$livePilotCod&&($o['payment_method']==='cod'||!$o['prepaid_verified_at_utc'])))
    throw new RuntimeException('prepaid_only: Verified prepaid assignment or approved live COD pilot required.');
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_v3_stores WHERE vendor_id=? FOR UPDATE');$q->execute([(int)$o['vendor_id']]);$store=$q->fetch(PDO::FETCH_ASSOC);$areas=array_filter(array_map('trim',explode(',',$s['pilot_areas'])));
 if(!$store||!$store['enabled']||$store['frozen']||!in_array($store['pilot_area'],$areas,true))throw new RuntimeException('store_review_required: Branch is frozen, unverified or outside the configured pilot.');
 if($recipient['status']!=='approved'||(int)$recipient['vendor_id']!==(int)$o['vendor_id'])throw new RuntimeException('recipient_mismatch: Independently approved branch account required.');
 if($recipient['kind']==='personal_gcash'){
  if(!ayooPersonalQrApproved($pdo,(int)$o['vendor_id'],(string)$recipient['fingerprint']))
   throw new RuntimeException('personal_gcash_qr_binding_revoked_or_unverified');
  if(!ayooSpV3CompanyAmountAllowed($amount,$fee,5000))
   throw new RuntimeException('personal_gcash_pilot_max_50_php_including_fee');
  if(!$s['personal_enabled']||$store['classification']!=='verified_pabili_partner')throw new RuntimeException('personal_qr_disabled: Unknown personal accounts cannot be paid.');
  $q=$pdo->prepare("SELECT payload_json FROM ayoo_sp_v3_changes WHERE kind='personal_first_use' AND status='approved' AND livemode=? AND approved_at_utc>UTC_TIMESTAMP()-INTERVAL 1 DAY");$q->execute([ayooFinancialLivemode()]);$reviewed=false;foreach($q->fetchAll(PDO::FETCH_COLUMN) as $json){$p=json_decode($json,true);if((int)($p['recipient_id']??0)===(int)$recipient['id']&&(int)($p['order_id']??0)===(int)$o['id'])$reviewed=true;}if(!$reviewed)throw new RuntimeException('personal_enhanced_review_required: Order-specific independent first-use review required.');
 }
 if(ayooFinancialLivemode()===1&&!ayooSpV3CompanyAmountAllowed($amount,$fee,ayooSpV3CompanyConfiguredCap()))throw new RuntimeException('company_order_cap_exceeded: Store total plus reserved fee exceeds the configured company QR limit (maximum PHP 2,000).');
 $cap=$recipient['kind']==='personal_gcash'?(int)$s['personal_cap']:(int)$s['merchant_cap'];if($amount<1||$amount+$fee>$cap)throw new RuntimeException('order_cap_exceeded: Purchase and fees exceed the configured pilot limit.');
 $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_attempts WHERE order_id=? LIMIT 1");$q->execute([(int)$o['id']]);if($q->fetchColumn())throw new RuntimeException('existing_payment_attempt: Reconcile the existing attempt. Unknown or failed payments cannot be blindly resubmitted.');
 foreach([['rider_id',(int)$o['rider_id'],(int)$s['rider_day_cap']],['recipient_id',(int)$recipient['id'],(int)$s['recipient_day_cap']],['',0,(int)$s['global_day_cap']]] as [$field,$value,$limit]){
  $sql="SELECT COALESCE(SUM(amount_cents+fee_cents),0) FROM ayoo_sp_v3_attempts WHERE livemode=? AND created_at_utc>=UTC_TIMESTAMP()-INTERVAL 1 DAY AND status NOT IN('failed','blocked')".($field==='recipient_id'?' AND recipient_id IN(SELECT id FROM ayoo_sp_v3_recipients WHERE fingerprint=?)':($field!==''?' AND '.$field.'=?':''));$q=$pdo->prepare($sql);$q->execute($field!==''?[ayooFinancialLivemode(),$field==='recipient_id'?$recipient['fingerprint']:$value]:[ayooFinancialLivemode()]);if((int)$q->fetchColumn()+$amount+$fee>$limit)throw new RuntimeException('velocity_cap_exceeded: Rolling 24-hour pending and completed outgoing exposure exceeds a pilot limit.');
 }
 $q=$pdo->prepare("SELECT COUNT(*) FROM ayoo_sp_v3_attempts WHERE rider_id=? AND created_at_utc>UTC_TIMESTAMP()-INTERVAL 10 MINUTE");$q->execute([(int)$o['rider_id']]);if((int)$q->fetchColumn()>=10)throw new RuntimeException('split_payment_review: Repeated small payments require financial review.');
 $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_incidents WHERE order_id=? AND status='open'");$q->execute([(int)$o['id']]);if($q->fetchColumn())throw new RuntimeException('incident_hold: An open incident prevents new payment.');
}
/**
 * Read-only QR Ph scan inspection. No money transfer, reservation, authorization
 * or recipient enrollment happens here. QR display names are never identity proof.
 * Recognize valid QR Ph P2M directly, with no store-by-store Finance
 * pre-registration. This function never transfers or reserves money.
 */
function ayooSpV3InspectQr(PDO $pdo,int $id,int $actor,string $device,string $qr):array {
  if(!$pdo->inTransaction())throw new LogicException('Locked inspection transaction required.');
  if(ayooSpCashClaimed($pdo,$id))throw new RuntimeException('cash_already_paid: QR checkout is locked after rider personal cash payment.');
  $o=ayooSpV3Context($pdo,$id,$actor,$device);
  $decoded=ayooSpV3Qr($qr); // Strict QR Ph TLV, CRC, currency and country.
  $merchantQr=(bool)$decoded['merchant_p2m_candidate'];
  $personalQr=!empty($decoded['personal_p2p_candidate']);
  $q=$pdo->prepare("SELECT r.id,r.kind,r.label,r.status,r.vendor_id,r.fingerprint,r.approved_by
       FROM ayoo_sp_v3_recipients r
       WHERE r.vendor_id=? AND r.fingerprint=? LIMIT 1");
  $q->execute([(int)$o['vendor_id'],$decoded['fingerprint']]);
  $recipient=$q->fetch(PDO::FETCH_ASSOC)?:null;
  $q=$pdo->prepare("SELECT classification,enabled,frozen,pilot_area
       FROM ayoo_sp_v3_stores WHERE vendor_id=?");
  $q->execute([(int)$o['vendor_id']]);$store=$q->fetch(PDO::FETCH_ASSOC)?:null;
  $partner=$store&&$store['classification']==='verified_pabili_partner';
  $settings=ayooSpV3Settings($pdo);
  $areas=array_map('trim',explode(',',(string)($settings['pilot_areas']??'')));
  $storeReady=$store && (int)$store['enabled']===1 && (int)$store['frozen']===0
       && in_array((string)$store['pilot_area'],$areas,true);
  $cashier=ayooSpV2Cashier($pdo,$id);
  $amount=(int)($cashier['amount_cents']??0);
  $qrAmount=$decoded['amount_cents'];
  $amountMatches=$amount>0&&($qrAmount===null||$qrAmount===$amount);
  $attempt=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_attempts WHERE order_id=? LIMIT 1");
  $attempt->execute([$id]);$paymentLocked=(bool)$attempt->fetchColumn()||ayooSpV2PaidByFloat($pdo,$id);
  // A physical merchant P2M QR does not require prior enrollment. Existing
  // recipients that were REVOKED cannot be silently reactivated. The rider
  // will explicitly confirm the cashier/merchant before any authorization.
  $recipientRevoked=$recipient!==null && $recipient['status']!=='approved';
  $merchantRecipient=$merchantQr&&!$recipientRevoked &&
      ($recipient===null || ayooSpV3MerchantQrKindAllowed((string)$recipient['kind']));
  $personalRecipient=$personalQr&&!$recipientRevoked&&$recipient!==null
      &&($recipient['kind']??'')==='personal_gcash'
      &&ayooPersonalQrApproved($pdo,(int)$o['vendor_id'],$decoded['fingerprint']);
  $recognizedRecipient=$merchantRecipient||$personalRecipient;
  // Even an APPROVED personal QR cannot authorize any outgoing money while
  // wallet entitlement, provider status contract or company pilot is off.
  $providerReady=ayooSpV3CanCheckout($pdo);
  if(ayooFinancialLivemode()===1){
   $providerReady=$providerReady&&ayooSpV3LiveCodPilot($pdo,$o);
   $recognizedRecipient=$recognizedRecipient&&$recipient!==null&&$providerReady
       &&ayooSpV3CompanyRecipientMatches($recipient,ayooSpV3CompanyContract($pdo));
  }
  $sandboxTest=ayooSpSandboxOrder($pdo,$id)||ayooSpCatalogTestOrder($pdo,$id);
  $ready=$recognizedRecipient&&$storeReady&&$amountMatches&&!$paymentLocked
      &&$providerReady&&!ayooSpV3LiveCashCodOrder($o);
  $reason=match(true){
    $recipientRevoked=>'recipient_revoked',
    $personalQr&&!$personalRecipient=>'personal_gcash_account_not_bound',
    !$merchantQr&&!$personalQr=>'qrph_merchant_or_verified_personal_required',
    !$recognizedRecipient&&$providerReady=>'verified_recipient_not_eligible_for_pilot',
    !$storeReady=>'store_approval_required',
    !$amountMatches=>'cashier_or_dynamic_amount_mismatch',
    $paymentLocked=>'payment_already_attempted_hold',
    ayooSpV3LiveCashCodOrder($o)=>'rider_cash_purchase_required',
    !$providerReady=>'outgoing_provider_not_authorized',
    default=>$personalQr?'verified_personal_qr_ready_for_rider_confirmation':'merchant_qr_ready_for_rider_confirmation'
  };
  return [
    'recognized_format'=>'QR Ph',
    'qr_mode'=>$decoded['dynamic']?'dynamic':'static',
    'qr_amount_cents'=>$qrAmount,
    'cashier_amount_cents'=>$amount,
    'recipient_approved'=>$recipient!==null&&!$recipientRevoked,
    'merchant_recipient_verified'=>$recipient!==null && $merchantRecipient&&!$recipientRevoked,
    'personal_qr_detected'=>$personalQr,
    'personal_recipient_verified'=>$personalRecipient,
    'merchant_qr_detected'=>$merchantQr,
    'merchant_label_unverified'=>$recipient===null,
    // QR labels are untrusted until the assigned rider checks the shop
    // counter and confirms the intended recipient in the app.
    'recipient_label'=>$recipient?(string)$recipient['label']:(string)$decoded['untrusted_display_name'],
    'recipient_kind'=>$recipient?(string)$recipient['kind']:null,
    'partner_registered_only'=>(bool)$partner,
    'scan_only'=>true,
    'payment_sent'=>false,
    'payment_allowed'=>(bool)$ready,
    'reason'=>$reason,
    'test_fixture'=>(bool)$sandboxTest
  ];
}

function ayooSpV3Authorize(PDO $pdo,int $id,int $actor,string $device,string $qr,bool $merchantConfirmed=false):array {
 if(ayooSpCashClaimed($pdo,$id))throw new RuntimeException('Cash payment already recorded for this store. QR checkout is disabled to prevent double payment.');
 $o=ayooSpV3Context($pdo,$id,$actor,$device);if(ayooSpSandboxOrder($pdo,$id))ayooSpSandboxFixture($qr);$decoded=ayooSpV3Qr($qr);
 $catalogTest=ayooSpCatalogTestOrder($pdo,$id);
 if(!$catalogTest && !ayooSpSandboxOrder($pdo,$id)) {
  $merchant=(bool)$decoded['merchant_p2m_candidate'];
  $personal=!empty($decoded['personal_p2p_candidate']);
  if(!$merchant&&!$personal)throw new RuntimeException('qr_ph_required: Use verified merchant QR or an independently approved personal GCash QR Ph.');
  if($personal&&!ayooPersonalQrApproved($pdo,(int)$o['vendor_id'],$decoded['fingerprint']))
   throw new RuntimeException('personal_gcash_account_not_bound: Finance must independently verify the seller and exact QR before payment.');
  if(!$merchantConfirmed)throw new RuntimeException('recipient_confirmation_required: Confirm the verified beneficiary and exact store amount before paying.');
 }
 if($catalogTest){
  // Catalog simulation still encrypts the scanned fixture and camera evidence.
  // Generate the same server-private TEST key used by the isolated sandbox;
  // it is never returned to Android or stored in the database.
  ayooSpSandboxEnsureDataKey();ayooSpV3Key($pdo);
  ayooSpSandboxFixture($qr);
  $pdo->prepare("INSERT INTO ayoo_sp_v3_recipients(vendor_id,kind,fingerprint,label,association_evidence,ownership_evidence,status,proposed_by,verified_at_utc) VALUES(?,'sandbox_fixture',?,'TEST SIMULATION - NO MERCHANT PAYMENT','TEST fixture only; no merchant association asserted','TEST only; no merchant ownership asserted','approved',?,UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE fingerprint=VALUES(fingerprint)")->execute([(int)$o['vendor_id'],$decoded['fingerprint'],$actor]);
 }
 $q=$pdo->prepare("SELECT * FROM ayoo_sp_v3_recipients WHERE vendor_id=? AND fingerprint=? FOR UPDATE");
 $q->execute([(int)$o['vendor_id'],$decoded['fingerprint']]);$recipient=$q->fetch(PDO::FETCH_ASSOC);
 if($recipient && $recipient['status']!=='approved')
    throw new RuntimeException('recipient_revoked: This previously blocked recipient cannot be paid. Contact AYOO support.');
 if(ayooFinancialLivemode()===1&&(!$recipient||!ayooSpV3CompanyRecipientMatches($recipient,ayooSpV3CompanyContract($pdo))))throw new RuntimeException('company_recipient_not_approved: the exact merchant QR must be independently approved for this pilot.');
 if(!$recipient&&!$catalogTest&&!ayooSpSandboxOrder($pdo,$id)&&!empty($decoded['merchant_p2m_candidate'])){
  // Audit the FIRST P2M QR scanned at the real counter; do not demand a
  // Finance-admin registration for every chain branch. Rider must attest
  // to the cashier's presented merchant name and approved locked amount.
  // This is a rider-attested counter association, NOT provider KYC proof.
  $label=trim((string)$decoded['untrusted_display_name']);
  if($label==='')throw new RuntimeException('merchant_name_missing: Ask cashier for a Merchant QR with a visible account name.');
  $pdo->prepare("INSERT INTO ayoo_sp_v3_recipients
   (vendor_id,kind,fingerprint,label,association_evidence,ownership_evidence,status,proposed_by,verified_at_utc)
   VALUES (?,'merchant_qr',?,?,?,?,'approved',?,UTC_TIMESTAMP(6))")
   ->execute([(int)$o['vendor_id'],$decoded['fingerprint'],mb_substr($label,0,120),
     'Assigned rider confirmed merchant QR at store for order '.$id,
     'P2M format + in-person rider attestation; provider account ownership not established by QR label',
     $actor]);
  $q->execute([(int)$o['vendor_id'],$decoded['fingerprint']]);$recipient=$q->fetch(PDO::FETCH_ASSOC);
 }
 if(!$recipient)throw new RuntimeException('verified_qr_recipient_required: Exact registered recipient not found.');
 if(!$catalogTest&&!ayooSpSandboxOrder($pdo,$id)){
  $personalOk=!empty($decoded['personal_p2p_candidate'])
      &&($recipient['kind']??'')==='personal_gcash'
      &&ayooPersonalQrApproved($pdo,(int)$o['vendor_id'],$decoded['fingerprint']);
  if(!ayooSpV3MerchantQrKindAllowed((string)$recipient['kind'])&&!$personalOk)
    throw new RuntimeException('verified_qr_recipient_required: Unknown or revoked personal QR cannot be paid.');
 }
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_items WHERE order_id=?');$q->execute([$id]);$items=$q->fetchAll(PDO::FETCH_ASSOC);$amount=function_exists('ayooSpV2Actual')?ayooSpV2Actual($pdo,$id,$items):ayooSpAssertResolved($items);
 $final=$amount+ayooSpV2CheckoutHandling($o,$o)+ayooSpCents($o['delivery_fee'])+ayooSpCents($o['tip_amount']);if($o['purchase_authorized_total_cents']===null||$final>(int)$o['purchase_authorized_total_cents'])throw new RuntimeException('customer_approval_required: Review the final cashier total before requesting store payment.');
 if(!$catalogTest&&$decoded['amount_cents']!==null&&$decoded['amount_cents']!==$amount)throw new RuntimeException('dynamic_amount_mismatch: QR amount does not match the approved retail amount.');
 // Cashier entry alone can populate purchase_authorized_total_cents. It is
 // NOT customer consent for an additional purchase payment. Block store QR
 // authorization until the exact extra has been approved and paid online.
 $onlineExtra=ayooSpV3PrepaidShortfallCents(
     (string)$o['payment_method'],(int)$o['collected_cents'],
     (int)$o['refunded_cents'],$final);
 if($onlineExtra>0)throw new RuntimeException('prepaid_adjustment_pending: Customer must approve and pay the exact additional amount through AYOO Pay before merchant QR authorization. Never collect cash from the rider.');
 $s=ayooSpV3Settings($pdo,true);$fee=$catalogTest?0:(int)$s['fee_reserve'];ayooSpV3Risk($pdo,$o,$recipient,$amount,$fee);ayooSpV3Reserve($pdo,$id,$amount);
 $pdo->prepare("UPDATE ayoo_sp_v3_authorizations SET state='revoked' WHERE order_id=? AND state='authorized'")->execute([$id]);$authorization=bin2hex(random_bytes(16));$token=bin2hex(random_bytes(32));
 $pdo->prepare("INSERT INTO ayoo_sp_v3_authorizations(id,order_id,rider_id,recipient_id,amount_cents,fee_cents,quote_version,device_hash,token_hash,qr_hash,qr_encrypted,expires_at_utc) VALUES(?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(6)+INTERVAL 120 SECOND)")->execute([$authorization,$id,(int)$o['rider_id'],(int)$recipient['id'],$amount,$fee,(int)$o['shopping_version'],$device,hash('sha256',$token),hash('sha256',$qr),ayooSpV3Encrypt($pdo,$qr)]);
 if(ayooSpSandboxOrder($pdo,$id))$pdo->prepare('UPDATE ayoo_sp_v3_authorizations SET sandbox=1 WHERE id=?')->execute([$authorization]);
 $pdo->prepare("UPDATE ayoo_sp_orders SET secure_state='PURCHASE_AUTHORIZED' WHERE order_id=?")->execute([$id]);
 return [
  'authorization_id'=>$authorization,
  'authorization_token'=>$token,
  'amount_cents'=>$amount,
  'fee_reserve_cents'=>$fee,
  'recipient_label'=>$recipient['label'],
  'store_association_verified'=>!$catalogTest && $merchantConfirmed,
  'provider_identity_verified'=>false,
  'qr_mode'=>$decoded['dynamic']?'dynamic':'static',
  'qr_amount_cents'=>$decoded['amount_cents'],
  'amount_source'=>$decoded['amount_cents']!==null?'qr_verified':'ayoo_locked_actual_total',
  'sandbox'=>ayooSpSandboxOrder($pdo,$id),
  'simulated'=>$catalogTest||ayooSpV3Simulator($pdo),
  'expires_in'=>120
 ];
}
function ayooSpV3Confirm(PDO $pdo,int $id,int $actor,string $device,string $authorization,string $token):array {
 if(ayooSpCashClaimed($pdo,$id))throw new RuntimeException('Cash payment already recorded for this store. QR checkout is disabled to prevent double payment.');
 $o=ayooSpV3Context($pdo,$id,$actor,$device);$s=ayooSpV3Settings($pdo,true);
 $q=$pdo->prepare('SELECT *,expires_at_utc>UTC_TIMESTAMP(6) valid FROM ayoo_sp_v3_authorizations WHERE id=? AND order_id=? FOR UPDATE');$q->execute([$authorization,$id]);$a=$q->fetch(PDO::FETCH_ASSOC);
 if(!$a||!hash_equals($a['token_hash'],hash('sha256',$token))||!hash_equals($a['device_hash'],$device)||(int)$a['rider_id']!==(int)$o['rider_id'])throw new RuntimeException('authorization_invalid: Order-bound payment authorization required.');
 $q=$pdo->prepare('SELECT id,status,reference_number FROM ayoo_sp_v3_attempts WHERE authorization_id=?');$q->execute([$authorization]);if($prior=$q->fetch(PDO::FETCH_ASSOC))return $prior;
 if(!$a['valid']||$a['state']!=='authorized'||(int)$a['quote_version']!==(int)$o['shopping_version'])throw new RuntimeException('authorization_stale: Quote changed or payment authorization expired. Scan and review again.');
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_v3_recipients WHERE id=? FOR UPDATE');$q->execute([(int)$a['recipient_id']]);$recipient=$q->fetch(PDO::FETCH_ASSOC);ayooSpV3Risk($pdo,$o,$recipient,(int)$a['amount_cents'],(int)$a['fee_cents']);
 $reference='AYM2'.strtoupper(bin2hex(random_bytes(10)));
 $pdo->prepare('INSERT INTO ayoo_sp_v3_attempts(order_id,authorization_id,recipient_id,rider_id,livemode,reference_number,amount_cents,fee_cents,simulated) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$id,$authorization,(int)$a['recipient_id'],(int)$o['rider_id'],ayooFinancialLivemode(),$reference,(int)$a['amount_cents'],(int)$a['fee_cents'],(ayooSpCatalogTestOrder($pdo,$id)||ayooSpV3Simulator($pdo))?1:0]);$attempt=(int)$pdo->lastInsertId();if(!empty($a['sandbox']))$pdo->prepare('UPDATE ayoo_sp_v3_attempts SET sandbox=1 WHERE id=?')->execute([$attempt]);
 $pdo->prepare("UPDATE ayoo_sp_v3_authorizations SET state='consumed' WHERE id=?")->execute([$authorization]);$pdo->prepare("UPDATE ayoo_sp_v3_reservations SET state='submitted',updated_at_utc=UTC_TIMESTAMP(6) WHERE order_id=?")->execute([$id]);$pdo->prepare("UPDATE ayoo_sp_orders SET secure_state='PAYMENT_PENDING' WHERE order_id=?")->execute([$id]);return ['id'=>$attempt,'status'=>'queued','reference_number'=>$reference];
}
/** Company-funded pilot adapter. No rider wallet or earnings balance is spent.
 * Only the separately reviewed, bound merchant/recipient may be used.
 */
function ayooSpV3CompanyAdapterVersion():string {
 return hash('sha256','ayoo-company-qr-v1:live-reference-source-destination-amount-fee-status');
}
function ayooSpV3CompanyContract(PDO $pdo):array {
 $s=ayooSpV3Settings($pdo);$c=json_decode($s['provider_contract_json']??'null',true);
 if(!is_array($c)||($c['reviewed_response_schema_sha256']??'')!==ayooSpV3CompanyAdapterVersion()
    ||(int)($c['approved_change_id']??0)<1)throw new RuntimeException('outgoing_provider_adapter_unverified: independently approved company QR adapter contract required.');
 foreach(['source_account_sha256','recipient_account_sha256','recipient_fingerprint'] as $k)
  if(!preg_match('/^[a-f0-9]{64}$/D',(string)($c[$k]??'')))throw new RuntimeException('company_qr_contract_invalid: account and recipient binding missing.');
 if(!preg_match('/^wallet_[A-Za-z0-9_-]{6,120}$/D',(string)($c['wallet_id']??''))
    ||!preg_match('/^(?:org|merch|merchant)_[A-Za-z0-9_-]{6,120}$/D',(string)($c['merchant_id']??''))
    ||!preg_match('/^[A-Z0-9]{8}(?:[A-Z0-9]{3})?$/D',(string)($c['recipient_bic']??''))
    ||(int)($c['recipient_id']??0)<1)throw new RuntimeException('company_qr_contract_invalid: wallet or beneficiary binding missing.');
 return $c;
}
function ayooSpV3CompanyRecipientMatches(array $r,array $c):bool {
 $kind=(string)($r['kind']??'');
 return ($r['status']??'')==='approved'&&(int)($r['approved_by']??0)>0
    &&(int)($r['id']??0)===(int)$c['recipient_id']
    &&hash_equals((string)$c['recipient_fingerprint'],(string)($r['fingerprint']??''))
    &&(ayooSpV3MerchantQrKindAllowed($kind)||$kind==='personal_gcash');
}
function ayooSpV3CompanyTransferNormalize(array $resource,array $attempt,array $c):array {
 $r=$resource['data']??$resource;
 if(!is_array($r))throw new RuntimeException('company_transfer_shape_unknown');
 $a=$r['attributes']??$r;
 if(!is_array($a))throw new RuntimeException('company_transfer_shape_unknown');
 $id=(string)($r['id']??$a['id']??'');
 $src=$a['source_account']??null;$dst=$a['destination_account']??null;
 if(!is_array($src)||!is_array($dst)
    ||!preg_match('/^tr_[A-Za-z0-9_-]{6,120}$/D',$id)
    ||($a['livemode']??null)!==true||($a['currency']??null)!=='PHP'
    ||($a['merchant_id']??null)!==$c['merchant_id']
    ||($a['reference_number']??null)!==$attempt['reference_number']
    ||!is_int($a['amount']??null)||$a['amount']!==(int)$attempt['amount_cents']
    ||(int)$attempt['recipient_id']!==(int)$c['recipient_id']
    ||($src['bic']??null)!=='PAEYPHM2XXX'
    ||!is_string($src['number']??null)||!hash_equals($c['source_account_sha256'],hash('sha256',$src['number']))
    ||($dst['bic']??null)!==$c['recipient_bic']
    ||!is_string($dst['number']??null)||!hash_equals($c['recipient_account_sha256'],hash('sha256',$dst['number'])))
  throw new RuntimeException('company_transfer_binding_mismatch: do not retry or mark paid.');
 $fee=$a['fee']??null;
 if(!is_int($fee)||$fee<0||$fee>(int)$attempt['fee_cents']
    ||!in_array($a['status']??null,['pending','succeeded','failed'],true))throw new RuntimeException('company_transfer_status_or_fee_unknown');
 return ['provider_id'=>$id,'reference_number'=>$attempt['reference_number'],'amount_cents'=>$a['amount'],'fee_cents'=>$fee,
    'status'=>$a['status'],'recipient_id'=>(int)$attempt['recipient_id'],'livemode'=>1,'outgoing'=>true,'simulated'=>false,'sandbox'=>false];
}
function ayooSpV3CompanyTransferLookup(array $attempt,array $c,callable $http):array {
 // Recover even if the original POST response was lost. Never repeat POST.
 $reference=(string)$attempt['reference_number'];
 if(!preg_match('/^AYM2[A-F0-9]{20}$/D',$reference))throw new RuntimeException('company_transfer_reference_invalid');
 $known=(string)($attempt['provider_id']??'');
 if(preg_match('/^tr_[A-Za-z0-9_-]{6,120}$/D',$known)){
  $result=ayooSpV3CompanyTransferNormalize($http('GET','/v2/transfers/'.rawurlencode($known),null,null),$attempt,$c);
  if($result['provider_id']!==$known)throw new RuntimeException('company_transfer_id_mismatch');
  return $result;
 }
 $list=$http('GET','/v2/transfers?limit=10&reference_number='.rawurlencode($reference),null,null);
 $rows=$list['data']['transfers']??$list['data']??null;
 if(!is_array($rows)||!array_is_list($rows))throw new RuntimeException('company_transfer_list_shape_unknown');
 $matches=[];
 foreach($rows as $row){if(!is_array($row))continue;$a=$row['attributes']??$row;if(($a['reference_number']??null)===$reference)$matches[]=$row;}
 if(count($matches)!==1)throw new RuntimeException('company_transfer_lookup_pending_or_ambiguous: do not resend.');
 $id=(string)($matches[0]['id']??'');
 if(!preg_match('/^tr_[A-Za-z0-9_-]{6,120}$/D',$id))throw new RuntimeException('company_transfer_id_unknown');
 $result=ayooSpV3CompanyTransferNormalize($http('GET','/v2/transfers/'.rawurlencode($id),null,null),$attempt,$c);
 if($result['provider_id']!==$id)throw new RuntimeException('company_transfer_id_mismatch');
 return $result;
}
function ayooSpV3CompanyHttp():callable {
 require_once __DIR__.'/browser/payments/_paymongo.php';
 $cfg=ayooPaymongoSettings(true);ayooPaymongoAssertConfigured($cfg);
 return static function(string $method,string $path,?array $body,?string $key)use($cfg):array {
  try{return ayooPaymongoApi($method,$path,$body,$cfg,$key);}
  catch(RuntimeException $ex){
   // Only GET may be retried at the canonical slash variant.
   if($method!=='GET'||$ex->getMessage()!=='payment provider returned an unreadable response.')throw $ex;
   $parts=explode('?',$path,2);if(str_ends_with($parts[0],'/'))throw $ex;
   return ayooPaymongoApi('GET',$parts[0].'/'.(isset($parts[1])?'?'.$parts[1]:''),null,$cfg);
  }
 };
}
/** Called only after a durable submitting record has committed. Never auto-retries POST. */
function ayooSpV3ProviderExecute(PDO $pdo,array $attempt,string $qr):array {
 if(!empty($attempt['sandbox']))return ayooSpSandboxExecute($pdo,$attempt,$qr);
 if((ayooSpV3Simulator($pdo)||ayooSpCatalogTestOrder($pdo,(int)$attempt['order_id']))&&(int)$attempt['livemode']===0&&$attempt['simulated']){
  $scenario=ayooEnv('AYOO_MODEL2_SIMULATOR_SCENARIO','success');$status=match($scenario){'pending'=>'pending','failure'=>'failed',default=>'succeeded'};
  $pdo->prepare('INSERT IGNORE INTO ayoo_sp_v3_simulated_provider(reference_number,provider_id,amount_cents,fee_cents,status) VALUES(?,?,?,?,?)')->execute([$attempt['reference_number'],'sim_'.bin2hex(random_bytes(10)),(int)$attempt['amount_cents'],ayooSpCatalogTestOrder($pdo,(int)$attempt['order_id'])?0:max(0,(int)ayooEnv('AYOO_MODEL2_SIMULATOR_FEE_CENTS','0')),$status]);
  if($scenario==='timeout_success')throw new RuntimeException('Simulated response lost after provider success.');return ayooSpV3ProviderPoll($pdo,$attempt);
 }
 ayooSpV3LiveGate($pdo);$c=ayooSpV3CompanyContract($pdo);
 $q=$pdo->prepare("SELECT status FROM ayoo_sp_v3_attempts WHERE id=? AND livemode=1 AND simulated=0 AND sandbox=0");$q->execute([(int)$attempt['id']]);
 if($q->fetchColumn()!=='submitting'||(int)$attempt['livemode']!==1||!empty($attempt['simulated'])||!empty($attempt['sandbox']))throw new RuntimeException('company_transfer_not_durably_claimed');
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_v3_recipients WHERE id=?');$q->execute([(int)$attempt['recipient_id']]);$recipient=$q->fetch(PDO::FETCH_ASSOC)?:[];
 $decoded=ayooSpV3Qr($qr);$amount=(int)$attempt['amount_cents'];$reference=(string)$attempt['reference_number'];
 $personalQr=!empty($decoded['personal_p2p_candidate']);
 $accountAllowed=(bool)$decoded['merchant_p2m_candidate']
     ||($personalQr&&($recipient['kind']??'')==='personal_gcash'
         &&ayooPersonalQrApproved($pdo,(int)$recipient['vendor_id'],$decoded['fingerprint'])
         &&ayooSpV3CompanyAmountAllowed($amount,(int)$attempt['fee_cents'],5000));
 if(!ayooSpV3CompanyRecipientMatches($recipient,$c)||!$accountAllowed
    ||!hash_equals($c['recipient_fingerprint'],$decoded['fingerprint'])
    ||!ayooSpV3CompanyAmountAllowed($amount,(int)$attempt['fee_cents'],ayooSpV3CompanyConfiguredCap())||($decoded['amount_cents']!==null&&$decoded['amount_cents']!==$amount)
    ||!preg_match('/^AYM2[A-F0-9]{20}$/D',$reference))throw new RuntimeException('company_transfer_recipient_or_pilot_amount_invalid');
 $http=ayooSpV3CompanyHttp();
 $wallets=$http('GET','/v2/wallets/?fields=balance',null,null);$rows=$wallets['data']??null;$available=null;
 if(is_array($rows)&&array_is_list($rows))foreach($rows as $row){
  $w=$row['attributes']??$row;
  if(($row['id']??$w['id']??null)===$c['wallet_id']&&($w['merchant_id']??null)===$c['merchant_id']
     &&($w['livemode']??null)===true&&($w['status']??null)==='activated'&&($w['is_default']??null)===true)
    $available=$w['balance']['available']??null;
 }
 if(!is_int($available)||$available<$amount+(int)$attempt['fee_cents'])throw new RuntimeException('company_transfer_wallet_balance_unverified');
 // A committed attempt and a stable idempotency key precede the only POST.
 // The acknowledgement is NOT proof of success; reconcile by exact reference.
 $http('POST','/v3/qr/mpm/execute',['qr_string'=>$qr,'amount'=>$amount,'reference_number'=>$reference],'ayoo-model2-qr-'.$reference);
 return ayooSpV3CompanyTransferLookup($attempt,$c,$http);
}
function ayooSpV3ProviderPoll(PDO $pdo,array $attempt):array {
 if(!empty($attempt['sandbox']))return ayooSpSandboxPoll($pdo,$attempt);
 if((ayooSpV3Simulator($pdo)||ayooSpCatalogTestOrder($pdo,(int)$attempt['order_id']))&&(int)$attempt['livemode']===0&&$attempt['simulated']){
  $q=$pdo->prepare('SELECT * FROM ayoo_sp_v3_simulated_provider WHERE reference_number=?');$q->execute([$attempt['reference_number']]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)throw new RuntimeException('Simulated provider has no authoritative result.');
  return [...$r,'outgoing'=>true,'simulated'=>true,'livemode'=>0,'recipient_id'=>(int)$attempt['recipient_id']];
 }
 if(ayooFinancialLivemode()!==1||(int)$attempt['livemode']!==1||!empty($attempt['simulated'])||!empty($attempt['sandbox']))throw new RuntimeException('company_transfer_poll_mode_invalid');
 // Reconciliation is read-only and remains possible even when new sends are paused.
 return ayooSpV3CompanyTransferLookup($attempt,ayooSpV3CompanyContract($pdo),ayooSpV3CompanyHttp());
}
function ayooSpV3Result(PDO $pdo,int $attemptId,array $result):void {
 if(!$pdo->inTransaction())throw new LogicException('Locked result transaction required.');$q=$pdo->prepare('SELECT * FROM ayoo_sp_v3_attempts WHERE id=? FOR UPDATE');$q->execute([$attemptId]);$a=$q->fetch(PDO::FETCH_ASSOC);if(!$a)throw new RuntimeException('Attempt not found.');
 if((bool)($result['sandbox']??false)!==(bool)($a['sandbox']??false))throw new RuntimeException('Sandbox/ordinary outgoing result mismatch.');
 if(empty($result['outgoing'])||$result['reference_number']!==$a['reference_number']||(int)$result['amount_cents']!==(int)$a['amount_cents']||(int)$result['recipient_id']!==(int)$a['recipient_id']||(int)$result['livemode']!==(int)$a['livemode']||(bool)($result['simulated']??false)!==(bool)$a['simulated']||($a['simulated']&&!ayooSpV3Simulator($pdo)&&!ayooSpCatalogTestOrder($pdo,(int)$a['order_id'])))throw new RuntimeException('outgoing_result_mismatch: No payment was credited.');
 $status=(string)$result['status'];if(!in_array($status,['pending','succeeded','failed'],true))throw new RuntimeException('unknown_outgoing_status: Reconciliation hold required.');
 if(in_array($a['status'],['succeeded','failed'],true)){if($a['status']!==$status)throw new RuntimeException('terminal_status_conflict: Investigate the authoritative provider history.');return;}
 $fee=(int)$result['fee_cents'];if($fee<0||$fee>(int)$a['fee_cents'])throw new RuntimeException('unexpected_transfer_fee: Hold for provider fee reconciliation.');
 $pdo->prepare('UPDATE ayoo_sp_v3_attempts SET status=?,provider_id=?,provider_status=?,fee_cents=CASE WHEN ?=\'pending\' THEN fee_cents ELSE ? END,updated_at_utc=UTC_TIMESTAMP(6) WHERE id=?')->execute([$status,mb_substr($result['provider_id'],0,100),$status,$status,$fee,$attemptId]);
 if($status==='succeeded'){
  $amount=(int)$a['amount_cents'];ayooWalletPost($pdo,'sp:v3:merchant:'.$a['order_id'],['system:sp_purchase_fund_cash'=>-($amount+$fee),'system:sp_retail_expense'=>$amount,'system:sp_disbursement_fees'=>$fee],(!empty($a['sandbox'])?'PAYMONGO TEST ONLY · NO REAL STORE PAYMENT · ':($a['simulated']?'SIMULATED ':'')).'Verified outgoing retail payment · order #'.$a['order_id']);
  $pdo->prepare("UPDATE ayoo_sp_v3_reservations SET state='spent',updated_at_utc=UTC_TIMESTAMP(6) WHERE order_id=?")->execute([(int)$a['order_id']]);$pdo->prepare("UPDATE ayoo_sp_orders SET secure_state='STORE_PAID',secure_fee_cents=? WHERE order_id=?")->execute([$fee,(int)$a['order_id']]);
  $pdo->prepare("UPDATE ayoo_sp_purchase_funding SET authorized_cents=?,state='provider_paid',external_reference=? WHERE order_id=?")->execute([$amount,$a['reference_number'],(int)$a['order_id']]);
 }elseif($status==='failed'){$pdo->prepare("UPDATE ayoo_sp_orders SET secure_state='PAYMENT_FAILED' WHERE order_id=?")->execute([(int)$a['order_id']]);$pdo->prepare("UPDATE ayoo_sp_v3_reservations SET state='held' WHERE order_id=?")->execute([(int)$a['order_id']]);}
}
function ayooSpV3Work(PDO $pdo,int $attemptId):void {
 $pdo->beginTransaction();try{$q=$pdo->prepare('SELECT * FROM ayoo_sp_v3_attempts WHERE id=? FOR UPDATE');$q->execute([$attemptId]);$a=$q->fetch(PDO::FETCH_ASSOC);if(!$a||$a['status']!=='queued'){$pdo->commit();return;}
  $s=ayooSpV3Settings($pdo,true);$catalogTest=ayooSpCatalogTestOrder($pdo,(int)$a['order_id']);if($catalogTest){$q=$pdo->prepare('SELECT vendor_id FROM orders WHERE id=?');$q->execute([(int)$a['order_id']]);if(!ayooSpCatalogTestCheckout($pdo,(int)$q->fetchColumn()))throw new RuntimeException('Catalog testing is paused.');}elseif(!$s['model2_enabled'])throw new RuntimeException('Purchase kill switch is active.');if(!$a['simulated']){if(!empty($a['sandbox'])){if(!ayooSpSandboxEnabled($pdo))throw new RuntimeException('Online sandbox paused.');}else ayooSpV3LiveGate($pdo);}if(!$catalogTest&&ayooSpV3Fund($pdo)['shortfall_cents']>0)throw new RuntimeException('Purchase Fund became underfunded before submission.');
  $q=$pdo->prepare("SELECT x.*,s.version current_version,o.status order_status,r.status recipient_status FROM ayoo_sp_v3_authorizations x JOIN ayoo_sp_orders s ON s.order_id=x.order_id JOIN orders o ON o.id=x.order_id JOIN ayoo_sp_v3_recipients r ON r.id=x.recipient_id WHERE x.id=? FOR UPDATE");$q->execute([$a['authorization_id']]);$auth=$q->fetch(PDO::FETCH_ASSOC);
  if(!$auth||$auth['state']!=='consumed'||(int)$auth['quote_version']!==(int)$auth['current_version']||$auth['order_status']!=='rider_assigned'||$auth['recipient_status']!=='approved')throw new RuntimeException('Consumed purchase authorization no longer matches the active order/recipient.');
  $q=$pdo->prepare('SELECT u.id FROM riders r JOIN users u ON u.id=r.user_id WHERE r.id=?');$q->execute([(int)$a['rider_id']]);$workerOrder=ayooSpV3Context($pdo,(int)$a['order_id'],(int)$q->fetchColumn(),$auth['device_hash']);
  if((int)$a['livemode']===1&&!ayooSpV3LiveCodPilot($pdo,$workerOrder))throw new RuntimeException('company_live_pilot_required: pilot scope no longer matches.');
  $q=$pdo->prepare('SELECT enabled,frozen,pilot_area FROM ayoo_sp_v3_stores WHERE vendor_id=? FOR UPDATE');$q->execute([(int)$workerOrder['vendor_id']]);$branch=$q->fetch(PDO::FETCH_ASSOC);
  if(!$catalogTest&&(!$branch||!$branch['enabled']||$branch['frozen']||!in_array($branch['pilot_area'],array_map('trim',explode(',',$s['pilot_areas'])),true)))throw new RuntimeException('Branch was frozen before submission.');
  if((int)$auth['amount_cents']!==(int)$a['amount_cents']||(int)$auth['fee_cents']!==(int)$a['fee_cents']||$workerOrder['purchase_authorized_total_cents']===null)throw new RuntimeException('Payment authorization amount changed.');
  $qr=ayooSpV3Decrypt($pdo,$auth['qr_encrypted']);$pdo->prepare("UPDATE ayoo_sp_v3_attempts SET status='submitting',updated_at_utc=UTC_TIMESTAMP(6) WHERE id=?")->execute([$attemptId]);$pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 try{$result=ayooSpV3ProviderExecute($pdo,$a,$qr);$pdo->beginTransaction();ayooSpV3Result($pdo,$attemptId,$result);$pdo->commit();}
 catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$pdo->prepare("UPDATE ayoo_sp_v3_attempts SET status='unknown_status',provider_status='reconcile_required',updated_at_utc=UTC_TIMESTAMP(6) WHERE id=? AND status IN('submitting','pending')")->execute([$attemptId]);$pdo->prepare("UPDATE ayoo_sp_orders SET secure_state='PAYMENT_UNKNOWN_HOLD' WHERE order_id=? AND secure_state<>'STORE_PAID'")->execute([(int)$a['order_id']]);}
}
