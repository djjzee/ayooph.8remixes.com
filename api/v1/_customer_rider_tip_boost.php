<?php
declare(strict_types=1);

/**
 * Customer-approved one-time rider-finding tip boost.
 * A tip is paid 100% to the rider. AYOO's separate tip service fee is charged
 * ON TOP of the selected tip, never silently deducted from rider earnings.
 * Existing order row + order_status_history provide locking and idempotency.
 */
function ayooCustomerTipBoostRate(PDO $pdo):float {
    $rate=10.0; // Existing Phase 3 rider commission default; configurable in system_settings.
    try {
        $q=$pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key='rider_commission_pct' LIMIT 1");
        $q->execute();$v=$q->fetchColumn();
        if($v!==false && is_numeric($v))$rate=(float)$v;
    }catch(Throwable $ignored){}
    return max(0.0,min(100.0,$rate));
}
function ayooCustomerTipBoostFeeCents(int $tipCents,float $rate):int {
    if($tipCents<0||$tipCents>500000||!is_finite($rate)||$rate<0||$rate>100)throw new InvalidArgumentException('Invalid tip or commission.');
    return (int)round($tipCents*$rate/100,0,PHP_ROUND_HALF_UP);
}
function ayooCustomerTipBoostWaitSeconds(PDO $pdo,array $o):int {
    try {
        $q=$pdo->prepare("SELECT TIMESTAMPDIFF(SECOND,COALESCE((SELECT MIN(h.created_at) FROM order_status_history h WHERE h.order_id=? AND h.status='ready_for_pickup'),?),NOW())");
        $q->execute([(int)$o['id'],(string)$o['created_at']]);
        return max(0,(int)$q->fetchColumn());
    }catch(Throwable $ignored){return 0;}
}
function ayooCustomerTipBoostAlreadyApplied(PDO $pdo,int $orderId):bool {
    $q=$pdo->prepare("SELECT 1 FROM order_status_history WHERE order_id=? AND note LIKE 'AYOO dispatch tip boost:%' LIMIT 1");
    $q->execute([$orderId]);return (bool)$q->fetchColumn();
}
function ayooCustomerTipBoostAllowed(PDO $pdo,array $o):bool {
    if((string)($o['status']??'')!=='ready_for_pickup'||$o['rider_id']!==null||($o['fulfillment_method']??'delivery')!=='delivery')return false;
    if(!in_array((string)($o['payment_method']??''),['cod','wallet'],true))return false;
    if((int)($o['financial_livemode']??-1)!==ayooFinancialLivemode())return false;
    if(ayooCustomerTipBoostAlreadyApplied($pdo,(int)$o['id']))return false;
    if(ayooCustomerTipBoostWaitSeconds($pdo,$o)<60)return false;
    // Smart Pabili secure_v3 has its own immutable approved amount: do not
    // mutate that separate payment workflow; operational flow uses existing escrow.
    if(($o['fulfillment_mode']??'')==='smart_pabili'){
        $q=$pdo->prepare("SELECT execution_mode,actual_cents,final_total_cents,settled_at_utc FROM ayoo_sp_orders WHERE order_id=? LIMIT 1");
        $q->execute([(int)$o['id']]);$sp=$q->fetch(PDO::FETCH_ASSOC);
        if(!$sp||$sp['execution_mode']!=='operational'||$sp['actual_cents']!==null||$sp['final_total_cents']!==null||$sp['settled_at_utc']!==null)return false;
    }
    if(($o['payment_method']??'')==='wallet'&&($o['payment_status']??'')!=='paid')return false;
    return true;
}
