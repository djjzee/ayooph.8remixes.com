<?php
declare(strict_types=1);

/**
 * Read-only Smart Pabili dispatch risk gate. Never settles orders or mutates COD.
 *
 * An already-collected COD order may legitimately remain partially outstanding.
 * That balance is reserved against the rider's COD capacity in ayooP5Summary,
 * and ayooP5CheckOffer independently enforces the available capacity,
 * overdue-remittance holds and explicit restrictions when accepting a NEW job.
 * Do not treat an unsettled shopping settlement timestamp as an extra
 * all-or-nothing COD lock.
 *
 * Unproved purchases, unconfirmed cash collections, missing obligations,
 * disputes, unpaid prepaid orders and legacy unresolved advances still block.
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
        // A legacy 'operational' purchase can include physical purchase advances,
        // which are NOT part of the COD capacity balance. Keep it held until
        // confirmed by its dedicated settlement/funding flow.
        if($old['execution_mode']!=='secure_v3')return true;

        // Even with plenty of COD room, an unpaid store, missing capture,
        // disputed package or unconfirmed COD collection is NOT safe to ignore.
        if($old['actual_cents']===null || (int)$old['actual_cents']<0
           ||$old['final_total_cents']===null || (int)$old['final_total_cents']<=0
           ||(int)$old['collected_cents']-(int)$old['refunded_cents']!==(int)$old['final_total_cents']
           ||!ayooSpV2StorePaid($pdo,$id))return true;

        foreach(['receipt','pickup_items','dropoff_package'] as $kind)
            if(!ayooSpV3HasProof($pdo,$id,$kind))return true;

        $dispute=$pdo->prepare("SELECT 1 FROM ayoo_order_receipts
                                WHERE order_id=? AND status='not_received' LIMIT 1");
        $dispute->execute([$id]);
        if($dispute->fetchColumn())return true;
        $incident=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_incidents
                                 WHERE order_id=? AND status<>'closed' LIMIT 1");
        $incident->execute([$id]);
        if($incident->fetchColumn())return true;
        // Prepaid funds have no COD liability, but must be verifiably paid.
        // Their eventual earnings settlement remains a separate accounting task.
        if($old['payment_method']!=='cod') {
            if($old['payment_status']!=='paid')return true;
            continue;
        }
        if($old['rider_cod_confirmed_at_utc']===null)return true;
        $cod=$pdo->prepare("SELECT state,outstanding_amount
                            FROM ayoo_phase5_cod_obligations
                            WHERE service='order' AND service_id=? AND rider_id=?
                            ORDER BY id DESC LIMIT 1");
        $cod->execute([$id,$riderId]);
        $ob=$cod->fetch(PDO::FETCH_ASSOC);
        if(!$ob)return true; // No ledger = cannot safely account for exposure.
        $state=(string)$ob['state'];
        $amount=(int)round((float)$ob['outstanding_amount']*100);
        if(!is_finite((float)$ob['outstanding_amount']) || $amount<0
           ||!in_array($state,['collected','partial','settled'],true)
           ||($state==='settled' && $amount!==0)
           ||($state!=='settled' && $amount<=0))return true;
        // Existing confirmed/partial COD exposure stays in the Phase 5 ledger.
        // New COD offers must still pass ayooP5CheckOffer (capacity + overdue).
    }
    return false;
}
