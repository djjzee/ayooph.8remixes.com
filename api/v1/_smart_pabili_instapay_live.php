<?php
declare(strict_types=1);
/**
 * AYOO LIVE InstaPay seller transfer route, opt-in and OFF by default.
 * Existing Rider camera scans registered seller QR; PayMongo receives only the
 * independently verified seller account. No raw QR, Rider-supplied number, or
 * display name is ever allowed to select the outgoing beneficiary.
 *
 * Transfer is attempted at most once per durable AYIP reference. An unreadable
 * POST or GET leads to PAYMENT_UNKNOWN_HOLD, never an automatic second send.
 */
require_once __DIR__.'/_smart_pabili_instapay.php';

function ayooIpLiveSelected():bool {
    return ayooEnv('AYOO_INSTAPAY_LIVE_ENABLED','0')==='1';
}

/** Eligibility never grants owner authorization by itself. */
function ayooIpLiveGate(PDO $pdo):void {
    if (!ayooIpLiveSelected() || ayooFinancialLivemode()!==1
        || ayooEnv('AYOO_MODEL2_OUTBOUND_KILL_SWITCH','1')!=='0'
        || ayooEnv('AYOO_MODEL2_OWNER_LIVE_AUTHORIZED','0')!=='1')
        throw new RuntimeException('instapay_live_disabled: Owner LIVE authorization and emergency-switch release required.');
    $s=ayooSpV3Settings($pdo);
    if (empty($s['model2_enabled']) || empty($s['personal_enabled'])
        || empty($s['fee_verified']) || (int)($s['fee_reserve']??0)<1000
        || (int)($s['fee_reserve']??0)>2500)
        throw new RuntimeException('instapay_finance_settings_required: Personal payments and a verified PHP10-25 fee reserve must be approved.');
    if ((int)($s['personal_cap']??0)<1100 || (int)($s['rider_day_cap']??0)<1100
        || (int)($s['recipient_day_cap']??0)<1100 || (int)($s['global_day_cap']??0)<1100)
        throw new RuntimeException('instapay_finance_limits_required: Purchase and daily caps must include the provider fee.');
    $specifiedWallet=trim((string)ayooEnv('AYOO_INSTAPAY_LIVE_WALLET_ID'));
    if ($specifiedWallet!=='' && !preg_match('/^wallet_[A-Za-z0-9_-]{6,120}$/D',$specifiedWallet))
        throw new RuntimeException('instapay_wallet_id_invalid: Configured LIVE Wallet ID has invalid format.');
    require_once __DIR__.'/browser/payments/_paymongo.php';
    $cfg=ayooPaymongoSettings(true);
    if (($cfg['livemode']??null)!==true)throw new RuntimeException('instapay_mode_mismatch');
    ayooPaymongoAssertConfigured($cfg);
}

/** Real-time read-only LIVE Wallet balance, not a 5-minute manual snapshot. */
function ayooIpLiveSpendable(int $available,int $liabilities,int $buffer,int $reserved):int {
    if(min($available,$liabilities,$buffer,$reserved)<0)
        throw new RuntimeException('instapay_live_fund_values_invalid');
    return $available-$liabilities-$buffer-$reserved;
}
function ayooIpLiveFund(PDO $pdo):array {
    if(!ayooIpLiveSelected()||ayooFinancialLivemode()!==1)
        throw new RuntimeException('instapay_live_fund_mode_invalid');
    // This GET cannot transfer money. Only the LIVE PayMongo Wallet's real
    // available balance is used; no user-entered Fund snapshot is trusted.
    $http=ayooSpV3CompanyHttp();
    $wallet=ayooIpLiveWallet($http('GET','/v2/wallets/?fields=account&fields=balance',null,null),
        (string)ayooEnv('AYOO_INSTAPAY_LIVE_WALLET_ID'));
    $s=ayooSpV3Settings($pdo,true);
    $q=$pdo->prepare("SELECT COALESCE(SUM(amount_cents+fee_cents),0) FROM ayoo_sp_v3_reservations WHERE livemode=1 AND state IN('held','submitted')");
    $q->execute();$reserved=(int)$q->fetchColumn();
    $q=$pdo->prepare("SELECT COALESCE(SUM(b.amount),0) FROM (SELECT a.account_key,SUM(e.amount_cents) amount FROM ayoo_wallet_accounts a JOIN ayoo_wallet_entries e ON e.account_id=a.id JOIN ayoo_wallet_events v ON v.id=e.event_id WHERE v.livemode=1 AND (a.user_id IS NOT NULL OR a.account_key='system:escrow') GROUP BY a.id HAVING amount>0) b");
    $q->execute();$liabilities=(int)$q->fetchColumn();
    $buffer=(int)($s['safety_buffer']??0);
    $left=ayooIpLiveSpendable($wallet['available_cents'],$liabilities,$buffer,$reserved);
    return ['available_cents'=>max(0,$left),'shortfall_cents'=>max(0,-$left),
        'pending_cents'=>0,'restricted_cents'=>$liabilities+$buffer,
        'reserved_cents'=>$reserved,'unreflected_outgoing_cents'=>0,
        'spent_cents'=>0,'snapshot_id'=>0,
        'fund_source_label'=>'LIVE PayMongo available wallet balance minus AYOO liabilities, buffer and pending reservations'];
}

/** Existing QR route remains unchanged unless the explicit LIVE selection is enabled. */
function ayooSpV3OutgoingGate(PDO $pdo):void {
    if (ayooIpLiveSelected()) ayooIpLiveGate($pdo);
    else ayooSpV3LiveGate($pdo);
}

function ayooIpLiveRecipientEligible(PDO $pdo,array $r):bool {
    return ($r['kind']??'')==='personal_gcash'
        && ($r['status']??'')==='approved'
        && (int)($r['approved_by']??0)>0
        && (int)($r['vendor_id']??0)>0
        && preg_match('/^[a-f0-9]{64}$/D',(string)($r['fingerprint']??''))===1
        && ayooPersonalQrApproved($pdo,(int)$r['vendor_id'],(string)$r['fingerprint']);
}

/** Normalizes only a LIVE, activated, uniquely selected real PayMongo Wallet. */
function ayooIpLiveWallet(array $response,string $expectedWalletId):array {
    $data=$response['data']??null;
    if(!is_array($data))throw new RuntimeException('instapay_live_wallet_response_invalid');
    if(!array_is_list($data))$data=[$data];
    $matches=[];
    foreach($data as $w){
        if(!is_array($w))continue;
        $a=is_array($w['attributes']??null)?$w['attributes']:$w;
        $id=(string)($w['id']??$a['id']??'');
        if(($expectedWalletId!=='' && $id!==$expectedWalletId) || ($a['livemode']??$w['livemode']??null)!==true
            || ($a['status']??$w['status']??null)!=='activated')continue;
        $acct=$a['account']??$w['account']??$a['source_account']??[];
        if(!is_array($acct))$acct=[];
        $number=(string)($acct['account_number']??$acct['number']??$a['account_number']??'');
        $name=trim((string)($acct['account_name']??$acct['name']??$a['account_name']??''));
        $bal=$a['balance']['available']??$w['balance']['available']??$a['available_balance']??null;
        $merchant=(string)($a['merchant_id']??$w['merchant_id']??'');
        $expectedMerchant=trim((string)ayooEnv('AYOO_INSTAPAY_LIVE_MERCHANT_ID'));
        if($expectedMerchant!=='' && $merchant!=='' && !hash_equals($expectedMerchant,$merchant))
            throw new RuntimeException('instapay_live_merchant_mismatch');
        if($merchant==='')$merchant=$expectedMerchant;
        if(!preg_match('/^[0-9A-Za-z]{4,64}$/D',$number)
            || $name==='' || !is_int($bal) || $bal<0
            || !preg_match('/^(?:org|merch|merchant)_[A-Za-z0-9_-]{6,120}$/D',$merchant))
            throw new RuntimeException('instapay_live_source_account_unverified');
        $matches[]=['id'=>$id,'number'=>$number,'name'=>$name,
            'bic'=>'PAEYPHM2XXX','available_cents'=>$bal,'merchant_id'=>$merchant];
    }
    if(count($matches)!==1)throw new RuntimeException('instapay_live_wallet_not_activated_or_not_found');
    return $matches[0];
}

/** Explicit one-transfer payload only; never a list of Rider-supplied destinations. */
function ayooIpLivePayload(array $wallet,array $seller,int $amount,string $reference):array {
    if(!preg_match('/^AYIP[A-F0-9]{20}$/D',$reference)
        || $amount<100 || $amount>200000
        || !preg_match('/^09[0-9]{9}$/D',(string)($seller['number']??''))
        || ($seller['bic']??'')!=='GXCHPHM2XXX'
        || (int)($seller['vendor_id']??0)<1
        || !preg_match('/^wallet_[A-Za-z0-9_-]{6,120}$/D',(string)($wallet['id']??'')))
        throw new RuntimeException('instapay_live_transfer_request_invalid');
    return ['transfers'=>[[
        'provider'=>'instapay','purpose'=>'Disbursement',
        'description'=>'AYOO approved Pabili store purchase',
        'reference_number'=>$reference,'amount'=>$amount,'currency'=>'PHP',
        'source_account'=>['number'=>$wallet['number'],'name'=>$wallet['name'],'bic'=>'PAEYPHM2XXX'],
        'destination_account'=>['number'=>$seller['number'],'name'=>$seller['name'],'bic'=>'GXCHPHM2XXX'],
    ]]];
}

/** Extract exactly one transfer resource; multi-result ambiguity is a HOLD. */
function ayooIpLiveResource(array $response):array {
    $data=$response['data']??$response;
    if(!is_array($data))throw new RuntimeException('instapay_live_transfer_body_invalid');
    if(array_key_exists('transfers',$data)){
        $rows=$data['transfers'];
        if(!is_array($rows)||!array_is_list($rows)||count($rows)!==1||!is_array($rows[0]))
            throw new RuntimeException('instapay_live_transfer_count_ambiguous');
        $data=$rows[0];
    }
    if(array_is_list($data)){
        if(count($data)!==1||!is_array($data[0]))throw new RuntimeException('instapay_live_transfer_count_ambiguous');
        $data=$data[0];
    }
    $a=is_array($data['attributes']??null)?$data['attributes']:$data;
    $id=$data['id']??$a['id']??null;
    if(!is_array($a)||!is_string($id)||!preg_match('/^tr_[A-Za-z0-9_-]{6,120}$/D',$id))
        throw new RuntimeException('instapay_live_transfer_identity_missing');
    return ['id'=>$id,'attributes'=>$a];
}

/** Never credit QR label or a POST acknowledgement. GET must match everything. */
function ayooIpLiveNormalize(array $response,array $attempt,array $wallet,array $seller):array {
    $t=ayooIpLiveResource($response);$a=$t['attributes'];
    $src=$a['source_account']??null;$dest=$a['destination_account']??null;
    $feeRaw=$a['fee']??null;
    if(is_int($feeRaw))$fee=$feeRaw;
    elseif(is_string($feeRaw)&&preg_match('/^[0-9]{1,8}$/D',$feeRaw))$fee=(int)$feeRaw;
    else throw new RuntimeException('instapay_live_fee_format_unverified');
    if(($a['livemode']??null)!==true || ($a['provider']??null)!=='instapay'
        || ($a['currency']??null)!=='PHP'
        || ($a['merchant_id']??null)!==$wallet['merchant_id']
        || ($a['reference_number']??null)!==($attempt['reference_number']??null)
        || !is_int($a['amount']??null)||$a['amount']!==(int)$attempt['amount_cents']
        || !is_array($src)||!is_array($dest)
        || ($src['number']??null)!==$wallet['number']||($src['bic']??null)!=='PAEYPHM2XXX'
        || ($dest['number']??null)!==$seller['number']||($dest['bic']??null)!=='GXCHPHM2XXX'
        || $fee<0||$fee>(int)$attempt['fee_cents'])
        throw new RuntimeException('instapay_live_transfer_binding_mismatch_hold');
    $status=(string)($a['status']??'');
    if(!in_array($status,['pending','succeeded','failed'],true))
        throw new RuntimeException('instapay_live_status_unknown_hold');
    return ['provider_id'=>$t['id'],'reference_number'=>(string)$attempt['reference_number'],
        'amount_cents'=>(int)$a['amount'],'fee_cents'=>$fee,'status'=>$status,
        'recipient_id'=>(int)$attempt['recipient_id'],'livemode'=>1,
        'outgoing'=>true,'simulated'=>false,'sandbox'=>false];
}

/** Pure reconciliation when an attempt is pending/unknown; safe even if sending is disabled. */
function ayooIpLivePoll(PDO $pdo,array $attempt):array {
    if((int)($attempt['livemode']??-1)!==1 || !empty($attempt['simulated'])||!empty($attempt['sandbox'])
        || !preg_match('/^AYIP[A-F0-9]{20}$/D',(string)($attempt['reference_number']??'')))
        throw new RuntimeException('instapay_live_poll_mode_invalid');
    $q=$pdo->prepare('SELECT r.*,o.vendor_id order_vendor FROM ayoo_sp_v3_recipients r JOIN orders o ON o.id=? WHERE r.id=? AND o.financial_livemode=1');
    $q->execute([(int)$attempt['order_id'],(int)$attempt['recipient_id']]);$r=$q->fetch(PDO::FETCH_ASSOC)?:[];
    if((int)($r['vendor_id']??0)!==(int)($r['order_vendor']??-1)
        || !ayooIpLiveRecipientEligible($pdo,$r))throw new RuntimeException('instapay_live_seller_binding_changed_hold');
    $seller=ayooIpVerifiedSeller($pdo,(int)$r['vendor_id'],(string)$r['fingerprint']);
    $http=ayooSpV3CompanyHttp();
    $wallet=ayooIpLiveWallet($http('GET','/v2/wallets/?fields=account&fields=balance',null,null),
        (string)ayooEnv('AYOO_INSTAPAY_LIVE_WALLET_ID'));
    $id=(string)($attempt['provider_id']??'');
    if($id!==''&&preg_match('/^tr_[A-Za-z0-9_-]{6,120}$/D',$id)){
        $resource=$http('GET','/v2/transfers/'.rawurlencode($id),null,null);
        $result=ayooIpLiveNormalize($resource,$attempt,$wallet,$seller);
        if(!hash_equals($id,$result['provider_id']))throw new RuntimeException('instapay_live_transfer_id_conflict_hold');
        return $result;
    }
    // A timed-out POST may have succeeded. Do not POST again; lookup the exact
    // canonical reference. Fail closed on zero or multiple matching transfers.
    $resource=$http('GET','/v2/transfers?limit=100&reference_number='.rawurlencode((string)$attempt['reference_number']),null,null);
    $raw=$resource['data']??null;
    if(!is_array($raw))throw new RuntimeException('instapay_live_reference_lookup_unreadable');
    $list=array_is_list($raw)?$raw:($raw['transfers']??null);
    if(!is_array($list)||!array_is_list($list))throw new RuntimeException('instapay_live_reference_lookup_unreadable');
    $matches=[];
    foreach($list as $candidate){
        if(!is_array($candidate))continue;
        $a=is_array($candidate['attributes']??null)?$candidate['attributes']:$candidate;
        if(($a['reference_number']??null)===(string)$attempt['reference_number'])$matches[]=$candidate;
    }
    if(count($matches)!==1)throw new RuntimeException('instapay_live_reference_lookup_ambiguous_or_missing');
    return ayooIpLiveNormalize(['data'=>$matches[0]],$attempt,$wallet,$seller);
}

/** Called ONLY for a durable, explicit rider-confirmed AYIP attempt. */
function ayooIpLiveExecute(PDO $pdo,array $attempt,string $qr):array {
    ayooIpLiveGate($pdo);
    if((int)($attempt['livemode']??-1)!==1 || !empty($attempt['simulated'])||!empty($attempt['sandbox'])
       || !preg_match('/^AYIP[A-F0-9]{20}$/D',(string)($attempt['reference_number']??'')))
        throw new RuntimeException('instapay_live_execute_mode_invalid');
    $q=$pdo->prepare("SELECT * FROM ayoo_sp_v3_attempts WHERE id=? AND status='submitting' AND livemode=1 AND simulated=0");
    $q->execute([(int)$attempt['id']]);$claimed=$q->fetch(PDO::FETCH_ASSOC);
    if(!$claimed||!empty($claimed['sandbox']))
        throw new RuntimeException('instapay_live_attempt_not_durable');
    // Recheck the assigned rider against the CURRENT booking before the provider call.
    // Do not trust a Rider ID supplied by the app or an earlier authorization.
    $assignedQ=$pdo->prepare("SELECT a.authorized_rider_id,a.assignment_access,a.order_status
       FROM ayoo_sp_assigned_rider_payment_access a
       WHERE a.order_id=? LIMIT 1");
    $assignedQ->execute([(int)$attempt['order_id']]);
    $assignment=$assignedQ->fetch(PDO::FETCH_ASSOC)?:[];
    if(($assignment['assignment_access']??'')!=='ASSIGNED_RIDER'
       || ($assignment['order_status']??'')!=='rider_assigned'
       || (int)($assignment['authorized_rider_id']??0)<1
       || (int)$assignment['authorized_rider_id']!==(int)($attempt['rider_id']??0))
       throw new RuntimeException('instapay_live_assigned_rider_mismatch_hold');
    $q=$pdo->prepare('SELECT r.*,o.vendor_id order_vendor FROM ayoo_sp_v3_recipients r JOIN orders o ON o.id=? WHERE r.id=? AND o.financial_livemode=1');
    $q->execute([(int)$attempt['order_id'],(int)$attempt['recipient_id']]);$r=$q->fetch(PDO::FETCH_ASSOC)?:[];
    $decoded=ayooSpV3Qr($qr);
    if((int)($r['vendor_id']??0)!==(int)($r['order_vendor']??-1)
       || ($r['fingerprint']??null)!==$decoded['fingerprint']
       || empty($decoded['personal_p2p_candidate']) || !empty($decoded['merchant_p2m_candidate'])
       || ($decoded['amount_cents']!==null && $decoded['amount_cents']!==(int)$attempt['amount_cents'])
       || !ayooIpLiveRecipientEligible($pdo,$r))
        throw new RuntimeException('instapay_live_seller_or_qr_mismatch_hold');
    $seller=ayooIpVerifiedSeller($pdo,(int)$r['vendor_id'],(string)$r['fingerprint']);
    $amount=(int)$attempt['amount_cents'];$reserve=(int)$attempt['fee_cents'];
    $settings=ayooSpV3Settings($pdo);
    if($reserve<1000||$reserve>2500||!ayooSpV3CompanyAmountAllowed($amount,$reserve,
        min((int)$settings['personal_cap'],ayooSpV3CompanyConfiguredCap())))
        throw new RuntimeException('instapay_live_fee_or_limit_exceeded');
    $http=ayooSpV3CompanyHttp();
    $wallet=ayooIpLiveWallet($http('GET','/v2/wallets/?fields=account&fields=balance',null,null),
        (string)ayooEnv('AYOO_INSTAPAY_LIVE_WALLET_ID'));
    if($wallet['available_cents']<$amount+$reserve)
        throw new RuntimeException('instapay_live_wallet_balance_insufficient');
    $payload=ayooIpLivePayload($wallet,$seller,$amount,(string)$attempt['reference_number']);
    // One and only one POST. A timeout is UNKNOWN, not an invitation to retry.
    $created=$http('POST','/v2/batch_transfers',$payload,'ayoo-instapay-live-'.$attempt['reference_number']);
    $id=ayooIpBatchTransferId($created,(string)$attempt['reference_number']);
    $resource=$http('GET','/v2/transfers/'.rawurlencode($id),null,null);
    $result=ayooIpLiveNormalize($resource,$attempt,$wallet,$seller);
    if(!hash_equals($id,$result['provider_id']))throw new RuntimeException('instapay_live_transfer_id_conflict_hold');
    return $result;
}
