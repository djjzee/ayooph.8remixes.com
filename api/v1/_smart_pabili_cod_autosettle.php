<?php
declare(strict_types=1);
require_once __DIR__.'/_phase5_cod.php';

/**
 * Deliberately OFF until TEST-mode reconciliation and accounting review pass.
 * Never infer cash receipt from a screenshot, an order status, or a rider button.
 */
function ayooSpV3AutoCodEnabled(): bool
{
    return ayooEnv('AYOO_AUTO_VERIFIED_COD_EARNINGS', '0') === '1';
}

/** Pure gate used by tests and by the database-backed COD readiness check. */
function ayooSpV3AutoCodFactsReady(array $facts): bool
{
    return !empty($facts['enabled'])
        && ($facts['payment_method']??'')==='cod'
        && ($facts['order_status']??'')==='delivered'
        && ($facts['payment_status']??'')==='paid'
        && !empty($facts['cash_verified'])
        && !empty($facts['purchase_paid'])
        && !empty($facts['proofs_uploaded'])
        && empty($facts['disputed'])
        && !empty($facts['total_balanced'])
        && !empty($facts['mode_matches'])
        && empty($facts['already_settled']);
}

/**
 * Auto-release readiness: independently VERIFIED remittance allocated to this
 * order, complete drop-off/purchase evidence, and no open delivery complaint.
 * A rating/positive customer response is deliberately NOT a prerequisite.
 */
function ayooSpV3AutoCodReady(PDO $pdo,int $id,array $o):bool
{
    if(!ayooSpV3AutoCodEnabled()||($o['payment_method']??'')!=='cod')return false;
    // A PayMongo-verified remittance allocation must be fully confirmed; do not use the
    // rider's overall displayed COD capacity as proof of THIS order's cash.
    $q=$pdo->prepare("SELECT b.id,b.approved_amount,b.outstanding_amount,b.state
          FROM ayoo_phase5_cod_obligations b
          WHERE b.service='order' AND b.service_id=? AND b.rider_id=? LIMIT 1");
    $q->execute([$id,(int)$o['rider_id']]);$ob=$q->fetch(PDO::FETCH_ASSOC);
    $cashVerified=false;
    if($ob && $ob['state']==='settled' && ayooP5Money($ob['outstanding_amount'])===0) {
        $q=$pdo->prepare("SELECT COALESCE(SUM(a.allocated_amount),0)
           FROM ayoo_phase5_cod_allocations a
           JOIN ayoo_phase5_cod_remittances r ON r.id=a.remittance_id
           WHERE a.obligation_id=? AND r.rider_id=? AND r.status='confirmed' AND r.request_key LIKE 'gateway-%'");
        $q->execute([(int)$ob['id'],(int)$o['rider_id']]);
        $cashVerified=ayooP5Money($q->fetchColumn()?:'0')===ayooP5Money($ob['approved_amount']);
    }
    $q=$pdo->prepare("SELECT 1 FROM ayoo_order_receipts WHERE order_id=? AND status='not_received' LIMIT 1");$q->execute([$id]);
    $disputed=(bool)$q->fetchColumn();
    $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_incidents WHERE order_id=? AND status<>'closed' LIMIT 1");$q->execute([$id]);$disputed=$disputed||(bool)$q->fetchColumn();
    $q=$pdo->prepare("SELECT 1 FROM order_issues WHERE order_id=? AND status='open' LIMIT 1");$q->execute([$id]);$disputed=$disputed||(bool)$q->fetchColumn();
    $proofs=ayooSpV3HasProof($pdo,$id,'receipt')
        && ayooSpV3HasProof($pdo,$id,'pickup_items')
        && ayooSpV3HasProof($pdo,$id,'dropoff_package');
    $actual=$o['actual_cents']??null;
    $final=$o['final_total_cents']??null;
    $totalBalanced=$actual!==null && $final!==null
        && (int)$actual>=0 && (int)$final>0
        && (int)$final===(int)$actual+(int)$o['handling_cents']
           +ayooSpCents($o['delivery_fee'])+ayooSpCents($o['tip_amount'])
        && (int)$o['collected_cents']-(int)$o['refunded_cents']===(int)$final;
    return ayooSpV3AutoCodFactsReady([
       'enabled'=>true,'payment_method'=>$o['payment_method'],'order_status'=>$o['status'],
       'payment_status'=>$o['payment_status'],'cash_verified'=>$cashVerified,
       'purchase_paid'=>ayooSpV2StorePaid($pdo,$id),'proofs_uploaded'=>$proofs,
       'disputed'=>$disputed,'total_balanced'=>$totalBalanced,
       'mode_matches'=>(int)$o['financial_livemode']===ayooFinancialLivemode(),
       'already_settled'=>!empty($o['settled_at_utc'])
    ]);
}

/**
 * Called AFTER a PayMongo COD payment is committed, not from the untrusted
 * rider callback. Do not roll back a successful gateway remittance if the
 * financial allocation cannot settle; log it for controlled reconciliation.
 */
function ayooSpV3TryAutoSettleConfirmedRemittance(PDO $pdo,int $remittanceId):void
{
    if(!ayooSpV3AutoCodEnabled()||$remittanceId<1||$pdo->inTransaction())return;
    $q=$pdo->prepare("SELECT DISTINCT b.service_id AS order_id
         FROM ayoo_phase5_cod_allocations a
         JOIN ayoo_phase5_cod_obligations b ON b.id=a.obligation_id
         JOIN ayoo_phase5_cod_remittances r ON r.id=a.remittance_id
         WHERE a.remittance_id=? AND b.service='order' AND r.status='confirmed'");
    $q->execute([$remittanceId]);
    foreach($q->fetchAll(PDO::FETCH_COLUMN) as $orderId) {
        try {
            $pdo->beginTransaction();
            if(!ayooSpV3Order($pdo,(int)$orderId)){$pdo->commit();continue;}
            // ayooSpV3Settle holds the order row FOR UPDATE and checks
            // every invariant again, making webhook retries idempotent.
            ayooSpTrySettle($pdo,(int)$orderId);
            $pdo->commit();
        } catch(Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            error_log('[AYOO verified COD auto-settlement order '.(int)$orderId.'] '.$e->getMessage());
        }
    }
}
