<?php
declare(strict_types=1);

/**
 * Read-only rider eligibility gate. It does NOT settle an order or credit any funds.
 *
 * Customer rating / receipt acknowledgement is optional for eligibility once COD cash
 * has actually been remitted and the purchase + delivery evidence is intact.
 * Unresolved money, disputed delivery or unverified purchase still blocks dispatch.
 */
function ayooSmartDispatchHasShoppingRisk(PDO $pdo,int $riderId,string $service,int $serviceId):bool {
    $q=$pdo->prepare("SELECT o.id,o.payment_method,o.payment_status,
                            s.execution_mode,s.actual_cents,s.final_total_cents,
                            s.collected_cents,s.refunded_cents,s.rider_cod_confirmed_at_utc
                      FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id
                      WHERE o.rider_id=? AND o.id<>? AND o.financial_livemode=?
                        AND s.execution_mode IN ('operational','secure_v3')
                        AND s.settled_at_utc IS NULL AND o.status='delivered'");
    $q->execute([$riderId,$service==='order'?$serviceId:0,ayooFinancialLivemode()]);
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $old) {
        $id=(int)$old['id'];
        // The exception is intentionally narrow: only fully remitted Secure V3 COD.
        if($old['execution_mode']!=='secure_v3'||$old['payment_method']!=='cod'
           ||$old['payment_status']!=='paid'||$old['rider_cod_confirmed_at_utc']===null
           ||$old['actual_cents']===null||$old['final_total_cents']===null
           ||(int)$old['final_total_cents']<=0
           ||(int)$old['collected_cents']-(int)$old['refunded_cents']!==(int)$old['final_total_cents'])return true;
        // Verified COD remittance must have extinguished THIS order's obligation.
        // A zero wallet display or a rider's credit limit alone is never enough.
        $cod=$pdo->prepare("SELECT 1 FROM ayoo_phase5_cod_obligations
                            WHERE service='order' AND service_id=? AND rider_id=?
                              AND state='settled' AND outstanding_amount=0 LIMIT 1");
        $cod->execute([$id,$riderId]);
        if(!$cod->fetchColumn())return true;
        if(!ayooSpV2StorePaid($pdo,$id))return true;
        foreach(['receipt','pickup_items','dropoff_package'] as $kind)
            if(!ayooSpV3HasProof($pdo,$id,$kind))return true;
        // An unconfirmed receipt is not a dispute. An actual complaint is.
        $dispute=$pdo->prepare("SELECT 1 FROM ayoo_order_receipts
                                WHERE order_id=? AND status='not_received' LIMIT 1");
        $dispute->execute([$id]);
        if($dispute->fetchColumn())return true;
        $incident=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_incidents
                                 WHERE order_id=? AND status<>'closed' LIMIT 1");
        $incident->execute([$id]);
        if($incident->fetchColumn())return true;
    }
    return false;
}

