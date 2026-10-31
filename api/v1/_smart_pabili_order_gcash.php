<?php
declare(strict_types=1);

/**
 * Pilot is deliberately TEST-only and disabled unless explicitly enabled.
 * Do not activate LIVE payment capture through this feature.
 */
function ayooSpOrderGcashEnabled(): bool
{
    return ayooFinancialLivemode() === 0
        && ayooEnv('AYOO_TEST_ORDER_GCASH_ENABLED','0') === '1';
}

/**
 * Exact integer-centavos routing. No unverified amount or customer screenshot
 * ever enters these calculations. Excess belongs to the customer's AYOO Pay.
 */
function ayooSpOrderGcashSplit(int $amountCents,int $remainingCents):array
{
    if($amountCents<1 || $remainingCents<0)
        throw new RuntimeException('Invalid payment amount or remaining balance.');
    $applied=min($amountCents,$remainingCents);
    return ['applied_cents'=>$applied,'wallet_credit_cents'=>$amountCents-$applied,
            'cod_due_cents'=>$remainingCents-$applied];
}

function ayooSpOrderGcashId(array $topup):int
{
    // A regular wallet top-up can NEVER be repurposed as an order payment.
    if(!str_starts_with((string)($topup['reference']??''),'ORDERPAY-'))return 0;
    $key=(string)($topup['request_key']??'');
    if(!preg_match('/^orderpay_([1-9][0-9]*)_[A-Za-z0-9_-]{16,100}$/D',$key,$m))return 0;
    return (int)$m[1];
}

/**
 * Invoked only AFTER _wallet_paymongo has verified the actual PayMongo
 * payment ID, intent identity, successful paid state, amount, customer, mode.
 * Call INSIDE the same transaction that marks the top-up paid.
 */
function ayooSpOrderGcashApply(PDO $pdo,array $topup,int $providerAmountCents):array
{
    $orderId=ayooSpOrderGcashId($topup);
    if($orderId<1)throw new RuntimeException('Invalid order-bound payment reference.');
    // Always reconcile a provider-confirmed TEST payment issued while the pilot
    // was enabled, even if the switch was later turned off. Otherwise genuinely
    // paid customer funds could be stranded; new requests remain default-OFF.
    if(ayooFinancialLivemode()!==0 || (int)$topup['livemode']!==0)
        throw new RuntimeException('Order payment mode mismatch.');
    if(!$pdo->inTransaction())throw new LogicException('Order payment must be atomic with gateway reconciliation.');
    if($providerAmountCents<1||(int)$topup['amount_cents']!==$providerAmountCents)
        throw new RuntimeException('Verified payment amount does not match the order payment request.');
    $st=$pdo->prepare("SELECT o.id,o.customer_id,o.status,o.payment_method,o.financial_livemode,
                   s.final_total_cents,s.collected_cents,s.refunded_cents,s.settled_at_utc,s.execution_mode
          FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id
          WHERE o.id=? AND o.customer_id=? AND o.financial_livemode=0 FOR UPDATE");
    $st->execute([$orderId,(int)$topup['user_id']]);
    $order=$st->fetch(PDO::FETCH_ASSOC);
    // If order was closed or cancelled while provider payment was pending,
    // preserve ALL verified funds in AYOO Pay. Never take new COD silently.
    $eligible=$order && ($order['payment_method']??'')==='cod'
        && ($order['execution_mode']??'')==='secure_v3'
        && in_array($order['status'],['picked_up','on_the_way'],true)
        && empty($order['settled_at_utc'])
        && $order['final_total_cents']!==null;
    // Check the canonical journal key before computing a second amount.
    // Otherwise a duplicate delivery can see a smaller balance and produce
    // a different fingerprint for the same verified provider payment.
    $key='topup:'.$topup['reference'];
    $seen=$pdo->prepare('SELECT id FROM ayoo_wallet_events WHERE event_key=? AND livemode=0 LIMIT 1 FOR UPDATE');
    $seen->execute([$key]);
    if($seen->fetchColumn())return ['order_id'=>$orderId,'already_applied'=>true];
    $due=$eligible
        ? max(0,(int)$order['final_total_cents']
            -max(0,(int)$order['collected_cents']-(int)$order['refunded_cents']))
        : 0;
    $split=ayooSpOrderGcashSplit($providerAmountCents,$due);
    $deltas=['system:clearing'=>-$providerAmountCents];
    if($split['applied_cents']>0)$deltas['system:escrow']=$split['applied_cents'];
    if($split['wallet_credit_cents']>0)$deltas['user:'.(int)$topup['user_id']]=$split['wallet_credit_cents'];
    // Existing wallet event fingerprint enforces idempotency per provider receipt.
    $posted=ayooWalletPost($pdo,$key,$deltas,
        'PayMongo-verified TEST GCash order payment, excess to AYOO Pay');
    if(!$posted)return ['order_id'=>$orderId,'already_applied'=>true];
    if($eligible && $split['applied_cents']>0){
        $pdo->prepare("UPDATE ayoo_sp_orders SET collected_cents=collected_cents+?,
                      updated_at_utc=UTC_TIMESTAMP(6) WHERE order_id=?")
            ->execute([$split['applied_cents'],$orderId]);
        if($split['cod_due_cents']===0)
            $pdo->prepare("UPDATE orders SET payment_status='paid' WHERE id=? AND status IN('picked_up','on_the_way')")
                ->execute([$orderId]);
    }
    return ['order_id'=>$orderId]+$split;
}
