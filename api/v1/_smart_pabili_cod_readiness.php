<?php
declare(strict_types=1);

/**
 * Guarded TEST pilot: only independently provider-verified COD can be used to
 * release an existing V3 settlement. LIVE stays disabled regardless of env.
 */
function ayooSpAutoCodTestEnabled(): bool
{
    return ayooFinancialLivemode() === 0
        && ayooEnv('AYOO_V3_AUTO_COD_TEST_ENABLED', '0') === '1';
}

/** Pure testable predicates; never treat a proof upload as money evidence. */
function ayooSpAutoCodFactsReady(array $f): bool
{
    return !empty($f['feature_enabled'])
        && !empty($f['correct_mode'])
        && ($f['order_status'] ?? '') === 'delivered'
        && ($f['payment_status'] ?? '') === 'paid'
        && ($f['payment_method'] ?? '') === 'cod'
        && !empty($f['store_paid'])
        && !empty($f['uploaded_photos'])
        && !empty($f['cod_payment_verified'])
        && !empty($f['amounts_match'])
        && empty($f['open_dispute'])
        && !empty($f['rider_collected'])
        && empty($f['already_settled']);
}

/**
 * Read only checks. Returns false on missing evidence without changing a
 * wallet, ledger, or COD obligation.
 */
function ayooSpAutoCodReady(PDO $pdo, array $o): bool
{
    if(!ayooSpAutoCodTestEnabled())return false;
    // Some direct settlement/cron entrypoints do not bootstrap Phase 5.
    if(!function_exists('ayooP5Money'))require_once __DIR__.'/_phase5_cod.php';
    $id=(int)($o['id']??0);$rider=(int)($o['rider_id']??0);
    if($id<1||$rider<1||($o['payment_method']??'')!=='cod')return false;

    $q=$pdo->prepare("SELECT id,approved_amount,outstanding_amount,state
       FROM ayoo_phase5_cod_obligations
       WHERE service='order' AND service_id=? AND rider_id=? LIMIT 1");
    $q->execute([$id,$rider]);
    $ob=$q->fetch(PDO::FETCH_ASSOC);
    $cashVerified=false;
    if($ob && $ob['state']==='settled' && ayooP5Money($ob['outstanding_amount'])===0) {
        // Only the PayMongo verified gateway path, not a screenshot or manual
        // pending submission. Sum must match the full order COD.
        $q=$pdo->prepare("SELECT COALESCE(SUM(a.allocated_amount),0)
          FROM ayoo_phase5_cod_allocations a
          JOIN ayoo_phase5_cod_remittances r ON r.id=a.remittance_id
          JOIN ayoo_wallet_topups t ON r.request_key=CONCAT('gateway-',t.reference)
              AND t.payment_id=r.transaction_reference
              AND t.status='paid' AND t.livemode=0
              AND SUBSTR(t.request_key,1,CHAR_LENGTH(CONCAT('codremit_',r.rider_id,'_')))
                  =CONCAT('codremit_',r.rider_id,'_')
          WHERE a.obligation_id=? AND r.rider_id=? AND r.status='confirmed'
            AND r.request_key LIKE 'gateway-%'");
        $q->execute([(int)$ob['id'],$rider]);
        $cashVerified=ayooP5Money($q->fetchColumn()?:'0')===ayooP5Money($ob['approved_amount'])
            && ayooP5Money($ob['approved_amount'])>0;
    }
    $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_incidents WHERE order_id=? AND status<>'closed' LIMIT 1");
    $q->execute([$id]);$disputed=(bool)$q->fetchColumn();
    $q=$pdo->prepare("SELECT 1 FROM ayoo_order_receipts WHERE order_id=? AND status='not_received' LIMIT 1");
    $q->execute([$id]);$disputed=$disputed||(bool)$q->fetchColumn();
    $q=$pdo->prepare("SELECT 1 FROM order_issues WHERE order_id=? AND status='open' LIMIT 1");
    $q->execute([$id]);$disputed=$disputed||(bool)$q->fetchColumn();
    // Proofs are already server-encrypted, challenge-bound, GPS checked and
    // hash-stored at upload time; routine reviewer clicks are unnecessary.
    $photos=ayooSpV3HasProof($pdo,$id,'receipt')
        && ayooSpV3HasProof($pdo,$id,'pickup_items')
        && ayooSpV3HasProof($pdo,$id,'dropoff_package');

    $actual=$o['actual_cents']??null;
    $final=$o['final_total_cents']??null;
    $balanced=$actual!==null&&$final!==null&&(int)$actual>=0&&(int)$final>0
        && (int)$final===(int)$actual+(int)$o['handling_cents']
            +ayooSpCents($o['delivery_fee'])+ayooSpCents($o['tip_amount'])
        && (int)$o['collected_cents']-(int)$o['refunded_cents']===(int)$final
        && $ob && ayooP5Money($ob['approved_amount'])===(int)$final;
    return ayooSpAutoCodFactsReady([
      'feature_enabled'=>true,
      'correct_mode'=>(int)$o['financial_livemode']===0,
      'order_status'=>$o['status'],'payment_status'=>$o['payment_status'],
      'payment_method'=>$o['payment_method'],'store_paid'=>ayooSpV2StorePaid($pdo,$id),
      'uploaded_photos'=>$photos,'cod_payment_verified'=>$cashVerified,
      'amounts_match'=>$balanced,'open_dispute'=>$disputed,
      'rider_collected'=>!empty($o['rider_cod_confirmed_at_utc']),
      'already_settled'=>!empty($o['settled_at_utc'])
    ]);
}

/**
 * Rider collects CASH from the customer after an independently confirmed
 * AYOO QR-funded store payment. AYOO must recover its store advance PLUS
 * its fees, while the rider keeps their already-cash-paid ride earning.
 *
 * This read-only check is separate from rider-funded cash and legacy TEST
 * full-gross COD flows. No screenshot or client flag is payment evidence.
 */
/** Integer centavos only. AYOO-funded goods are NEVER rider reimbursement. */
function ayooSpV3FundedCodSplit(int $customerCod,int $retail,int $riderEarned):array {
    if(min($customerCod,$retail,$riderEarned)<0
       ||$retail<1||$retail+$riderEarned>$customerCod)
       throw new InvalidArgumentException('QR-funded COD amounts cannot balance.');
    $due=$customerCod-$riderEarned;
    return [
        'retail_ayoo_advanced_cents'=>$retail,
        'rider_earning_cash_retained_cents'=>$riderEarned,
        'net_ayoo_remittance_cents'=>$due,
        'ayoo_commission_before_outgoing_fees_cents'=>$due-$retail
    ];
}

function ayooSpV3FundedCodRemittanceReady(PDO $pdo,array $o):bool
{
    $id=(int)($o['id']??0);$rider=(int)($o['rider_id']??0);
    if($id<1||$rider<1||($o['payment_method']??'')!=='cod'
       ||($o['status']??'')!=='delivered'||empty($o['rider_cod_confirmed_at_utc'])
       ||!function_exists('ayooSpCashClaimed')||ayooSpCashClaimed($pdo,$id))return false;
    if(!function_exists('ayooP5Money'))require_once __DIR__.'/_phase5_cod.php';
    $actual=(int)($o['actual_cents']??0);
    $final=(int)($o['final_total_cents']??0);
    $earning=ayooSpCents($o['rider_earning']??'0');
    try{$net=ayooSpV3FundedCodSplit($final,$actual,$earning)['net_ayoo_remittance_cents'];}
    catch(InvalidArgumentException $e){return false;}
    if((int)($o['collected_cents']??0)-(int)($o['refunded_cents']??0)!==$final)return false;

    // A complete, provider-confirmed QR transfer — not a rider-reported
    // screenshot, pending transfer or 'payment received' customer status.
    $q=$pdo->prepare("SELECT a.amount_cents,a.provider_id,a.simulated,a.livemode,
            f.state funding_state
        FROM ayoo_sp_v3_attempts a
        JOIN ayoo_sp_purchase_funding f ON f.order_id=a.order_id
        WHERE a.order_id=? AND a.status='succeeded'
          AND a.amount_cents=? LIMIT 1");
    $q->execute([$id,$actual]);$paid=$q->fetch(PDO::FETCH_ASSOC)?:[];
    if(!$paid||trim((string)$paid['provider_id'])===''
       ||(int)$paid['livemode']!==ayooFinancialLivemode()
       ||(ayooFinancialLivemode()===1&&(int)$paid['simulated']!==0)
       ||!in_array((string)$paid['funding_state'],['provider_paid','purchase_reconciled'],true))return false;

    $q=$pdo->prepare("SELECT id,state,approved_amount,outstanding_amount
        FROM ayoo_phase5_cod_obligations
        WHERE service='order' AND service_id=? AND rider_id=?");
    $q->execute([$id,$rider]);$ob=$q->fetch(PDO::FETCH_ASSOC)?:[];
    if(($ob['state']??'')!=='settled'
       ||ayooP5Money($ob['outstanding_amount']??'0')!==0
       ||ayooP5Money($ob['approved_amount']??'0')!==$final)return false;
    $q=$pdo->prepare("SELECT COALESCE(SUM(a.allocated_amount),0)
        FROM ayoo_phase5_cod_allocations a
        JOIN ayoo_phase5_cod_remittances r ON r.id=a.remittance_id
        WHERE a.obligation_id=? AND r.rider_id=? AND r.status='confirmed'");
    $q->execute([(int)$ob['id'],$rider]);
    return ayooP5Money($q->fetchColumn()?:'0')===$net;
}

/**
 * A verified Finance/PayMongo COD remittance must commit FIRST. Only then
 * reconcile financially complete QR-funded COD orders. Never reverse the
 * already received remittance if order accounting needs further review.
 */
function ayooSpV3AfterFundedCodRemittance(PDO $pdo,int $remittanceId):void
{
    if($remittanceId<1||$pdo->inTransaction())return;
    try{
        $q=$pdo->prepare("SELECT DISTINCT b.service_id
            FROM ayoo_phase5_cod_allocations a
            JOIN ayoo_phase5_cod_obligations b ON b.id=a.obligation_id
            JOIN ayoo_phase5_cod_remittances r ON r.id=a.remittance_id
            JOIN ayoo_sp_v3_attempts p ON p.order_id=b.service_id
            WHERE a.remittance_id=? AND b.service='order' AND b.state='settled'
              AND r.status='confirmed' AND p.status='succeeded'
              AND p.livemode=? AND p.simulated=?");
        $q->execute([$remittanceId,ayooFinancialLivemode(),0]);
        $ids=$q->fetchAll(PDO::FETCH_COLUMN);
    }catch(Throwable $e){
        error_log('[AYOO funded COD remittance lookup] '.$e->getMessage());return;
    }
    require_once __DIR__.'/_smart_pabili.php';
    foreach($ids as $id){
        try{
            $pdo->beginTransaction();
            if(ayooSpV3Order($pdo,(int)$id))ayooSpV3Settle($pdo,(int)$id);
            $pdo->commit();
        }catch(Throwable $e){
            if($pdo->inTransaction())$pdo->rollBack();
            error_log('[AYOO funded COD settle #'.(int)$id.'] '.$e->getMessage());
        }
    }
}

/**
 * This runs AFTER the PayMongo COD top-up transaction commits. A settlement
 * failure must never undo a confirmed remittance. Cron retries unresolved
 * delivered TEST orders, so a lost PHP request is recoverable.
 */
function ayooSpAutoCodAfterGatewayRemittance(PDO $pdo,int $remittanceId):void
{
    if($remittanceId<1||$pdo->inTransaction())return;
    // Preserve the older verified TEST gateway path, and additionally
    // reconcile rider-funded COD net remittances in either payment mode.
    require_once __DIR__.'/_smart_pabili_rider_cash.php';
    ayooSpCashAfterVerifiedCodRemittance($pdo,$remittanceId);
    ayooSpV3AfterFundedCodRemittance($pdo,$remittanceId);
    if(!ayooSpAutoCodTestEnabled())return;
    try {
        $q=$pdo->prepare("SELECT DISTINCT b.service_id
             FROM ayoo_phase5_cod_allocations a
             JOIN ayoo_phase5_cod_obligations b ON b.id=a.obligation_id
             JOIN ayoo_phase5_cod_remittances r ON r.id=a.remittance_id
             JOIN ayoo_wallet_topups t ON r.request_key=CONCAT('gateway-',t.reference)
               AND t.payment_id=r.transaction_reference
               AND t.status='paid' AND t.livemode=0
               AND SUBSTR(t.request_key,1,CHAR_LENGTH(CONCAT('codremit_',r.rider_id,'_')))
                   =CONCAT('codremit_',r.rider_id,'_')
             WHERE a.remittance_id=? AND b.service='order'
               AND r.status='confirmed' AND r.request_key LIKE 'gateway-%'");
        $q->execute([$remittanceId]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        error_log('[AYOO COD auto-earnings remittance '.$remittanceId.'] '.$e->getMessage());
        return;
    }
    require_once __DIR__.'/_smart_pabili.php';
    foreach($ids as $id) {
        $id=(int)$id;
        try {
            $pdo->beginTransaction();
            if(ayooSpV3Order($pdo,$id))ayooSpTrySettle($pdo,$id);
            $pdo->commit();
        } catch(Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            error_log('[AYOO COD auto-earnings order '.$id.'] '.$e->getMessage());
        }
    }
}
