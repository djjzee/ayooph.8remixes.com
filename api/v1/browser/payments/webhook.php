<?php
declare(strict_types=1);

require_once __DIR__ . '/_paymongo.php';
require_once dirname(__DIR__) . '/_checkout_common.php';
require_once dirname(__DIR__,4) . '/admin/_operations_monitor.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$raw=file_get_contents('php://input') ?: '';
$payload=json_decode($raw,true);
if (!is_array($payload)) ayooJson(['success'=>false,'message'=>'Invalid payload.'],400);
$attrs=is_array($payload['data']['attributes'] ?? null)?$payload['data']['attributes']:[];
$livemode=(bool)($attrs['livemode'] ?? false);
// A webhook may update records only when its payment provider mode matches the active mode.
if ($livemode !== (ayooPaymentMode()==='live')) ayooJson(['success'=>false,'message'=>'Webhook payment mode does not match the active payment provider mode.'],403);
$cfg=ayooPaymongoWebhookSettings('checkout',$livemode);
$signature=(string)($_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? $_SERVER['HTTP_X_PAYMONGO_SIGNATURE'] ?? '');
if (!ayooPaymongoVerifySignature($raw,$signature,$cfg)) ayooJson(['success'=>false,'message'=>'Invalid webhook signature.'],401);

$eventId=(string)($payload['data']['id'] ?? '');
$eventType=(string)($attrs['type'] ?? '');
$resource=is_array($attrs['data'] ?? null)?$attrs['data']:[];
$resourceAttrs=is_array($resource['attributes'] ?? null)?$resource['attributes']:[];
$pdo=ayooDb();

if ($eventId!=='') {
    try {
        $dup=$pdo->prepare('SELECT event_id FROM paymongo_webhook_events WHERE event_id=? LIMIT 1');
        $dup->execute([$eventId]);
        if ($dup->fetch()) {try{opsRecordPaymentWebhookIssue($pdo,$eventId,$eventType,'duplicate');}catch(Throwable $ignored){} ayooJson(['success'=>true,'message'=>'Already processed.']);}
    } catch (Throwable $ignored) {}
}

try {
    $piId='';
    if (($resource['type'] ?? '')==='payment_intent') $piId=(string)($resource['id'] ?? '');
    if (($resource['type'] ?? '')==='payment') $piId=(string)($resourceAttrs['payment_intent_id'] ?? '');

    if ($eventType==='payment.paid' || $eventType==='payment_intent.succeeded') {
        if ($piId!=='') {
            $pi=ayooPaymongoApi('GET','/v1/payment_intents/'.rawurlencode($piId),null,$cfg);
            $piAttrs=is_array($pi['data']['attributes'] ?? null)?$pi['data']['attributes']:[];
            if ((string)($piAttrs['status'] ?? '')==='succeeded') {
                $s=$pdo->prepare('SELECT amount,livemode FROM browser_payment_sessions WHERE paymongo_payment_intent_id=? LIMIT 1');
                $s->execute([$piId]);$session=$s->fetch();
                if ($session) {
                    if ((bool)$session['livemode'] !== $livemode) throw new RuntimeException('Payment session environment mismatch.');
                    $expected=(int)round((float)$session['amount']*100);
                    if ((int)($piAttrs['amount'] ?? 0)!==$expected) throw new RuntimeException('Webhook payment amount mismatch.');
                    ayooBrowserFinalizePaidSession($pdo,$piId);
                }
            }
        }
    } elseif ($eventType==='payment.failed' || $eventType==='payment_intent.awaiting_payment_method' || $eventType==='qrph.expired') {
        if ($piId!=='') {
            $pdo->prepare("UPDATE browser_payment_sessions SET status='failed',last_error=?,updated_at=NOW() WHERE paymongo_payment_intent_id=? AND order_ids_json IS NULL")->execute([$eventType,$piId]);
        }
    }

    if(in_array($eventType,['payment.paid','payment_intent.succeeded'],true)&&$piId!=='') {
        require_once dirname(__DIR__,2).'/_wallet_paymongo.php';
        $q=$pdo->prepare('SELECT checkout_id FROM ayoo_wallet_topups WHERE checkout_id=? AND livemode=?');$q->execute([$piId,$livemode?1:0]);
        if($q->fetchColumn())ayooWalletReconcileTopup($pdo,$piId);
    }
    if ($eventId!=='') {
        try {$pdo->prepare('INSERT IGNORE INTO paymongo_webhook_events(event_id,event_type,livemode) VALUES(?,?,?)')->execute([$eventId,$eventType,$livemode?1:0]);} catch (Throwable $ignored) {}
    }
    ayooJson(['success'=>true]);
} catch (Throwable $e) {
    try{opsRecordPaymentWebhookIssue($pdo,$eventId,$eventType,'failed');}catch(Throwable $ignored){}
    ayooJson(['success'=>false,'message'=>'Webhook processing failed.'],500);
}
