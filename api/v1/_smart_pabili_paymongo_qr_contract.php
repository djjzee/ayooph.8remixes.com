<?php
declare(strict_types=1);
require_once __DIR__.'/_smart_pabili_qrph.php';

/**
 * SERVER-ONLY contract preparation for the officially documented PayMongo
 * POST /v3/qr/mpm/execute endpoint.
 *
 * SAFETY: This module never sends a request, changes a payment, stores a
 * provider acknowledgement, or credits a wallet. Live execution and provider
 * success verification are deliberately NOT wired into the rider flow.
 */
function ayooSpV3QrPrepareExecute(array $attempt,string $rawQr,string $approvedFingerprint):array
{
    if((int)($attempt['livemode']??-1)!==1
        ||(int)($attempt['simulated']??-1)!==0
        ||!empty($attempt['sandbox']))
        throw new RuntimeException('qr_execute_requires_real_live_non_simulated_attempt');
    if(($attempt['status']??'')!=='submitting'
        ||(int)($attempt['order_id']??0)<1
        ||(int)($attempt['rider_id']??0)<1
        ||(int)($attempt['recipient_id']??0)<1)
        throw new RuntimeException('qr_execute_requires_locked_committed_order_and_recipient');
    $reference=(string)($attempt['reference_number']??'');
    if(!preg_match('/^AYM2[A-F0-9]{20}$/D',$reference))
        throw new RuntimeException('qr_execute_requires_unique_order_bound_reference');
    $amount=(int)($attempt['amount_cents']??0);
    if($amount<1||$amount>500)
        throw new RuntimeException('qr_execute_5_peso_pilot_cap');
    if(!preg_match('/^[a-f0-9]{64}$/D',$approvedFingerprint))
        throw new RuntimeException('qr_execute_requires_independently_approved_fingerprint');
    $parsed=ayooSpV3Qr($rawQr);
    if(!hash_equals($approvedFingerprint,$parsed['fingerprint']))
        throw new RuntimeException('qr_execute_recipient_changed_since_authorization');
    if($parsed['amount_cents']!==null && $parsed['amount_cents']!==$amount)
        throw new RuntimeException('qr_execute_dynamic_amount_changed');
    return [
        'method'=>'POST',
        'path'=>'/v3/qr/mpm/execute',
        'body'=>[
            'qr_string'=>$rawQr,
            'amount'=>$amount,
            'reference_number'=>$reference
        ],
        'idempotency_key'=>'ayoo-model2-qr-'.$reference,
        'send_authorized'=>false,
        'reason'=>'offline_contract_only_provider_outcome_not_verified'
    ];
}

/**
 * The HTTP 200 response to Execute MPM QR can be an acknowledgement of
 * initiation, not authoritative proof that the store received money.
 * Never promote ANY create response to succeeded in AYOO's ledger.
 */
function ayooSpV3QrCreateAckIsPaymentProof(array $createResponse):bool
{
    return false;
}
