<?php
declare(strict_types=1);

/**
 * Reconcile persisted order money in integer centavos; never silently
 * characterize an unexplained discrepancy as a legitimate AYOO charge.
 * A Smart Pabili handling fee is recognized only from its recorded
 * ayoo_sp_orders.handling_cents (not from vendor commission = 0).
 */
function ayooOrderPricingBreakdown(array $o,?int $recordedHandlingCents=null):array {
    $money=static fn(string $field):int=>(int)round((float)($o[$field]??0)*100);
    $subtotal=$money('subtotal');
    $delivery=$money('delivery_fee');
    $tip=$money('tip_amount');
    $discount=$money('discount_amount');
    $total=$money('total');
    if(min($subtotal,$delivery,$tip,$discount,$total)<0)
        throw new RuntimeException('Order contains a negative pricing component.');
    $knownFee=max(0,$recordedHandlingCents??0);
    $remaining=$total-($subtotal+$delivery+$tip+$knownFee-$discount);
    return ['subtotal_cents'=>$subtotal,'delivery_cents'=>$delivery,
        'service_fee_cents'=>$knownFee,'tip_cents'=>$tip,'discount_cents'=>$discount,
        'total_cents'=>$total,'difference_cents'=>$remaining,
        'reconciled'=>$remaining===0,
        'high_service_fee'=>$knownFee>0&&$knownFee>$subtotal,
        'service_fee_recorded'=>$recordedHandlingCents!==null];
}
