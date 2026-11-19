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
