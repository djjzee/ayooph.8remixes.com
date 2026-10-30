<?php
declare(strict_types=1);

require_once __DIR__ . '/_paymongo.php';
require_once dirname(__DIR__) . '/_checkout_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();
$user=ayooAuthUser($pdo);
if (($user['role'] ?? '') !== 'customer') ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
$ref=trim((string)($_GET['ref'] ?? ''));
if ($ref==='') ayooJson(['success'=>false,'message'=>'Payment reference is required.'],422);

$st=$pdo->prepare('SELECT * FROM browser_payment_sessions WHERE checkout_ref=? AND customer_id=? LIMIT 1');
$st->execute([$ref,(int)$user['id']]);
$session=$st->fetch();
if (!$session) ayooJson(['success'=>false,'message'=>'Payment session not found.'],404);

try {
    if (!empty($session['order_ids_json'])) {
        ayooJson(['success'=>true,'data'=>['status'=>'paid','paid'=>true,'order'=>ayooBrowserLoadSessionSuccess($pdo,$session),'checkout_ref'=>$ref]]);
    }
    $piId=(string)($session['paymongo_payment_intent_id'] ?? '');
    if ($piId==='') throw new RuntimeException('Payment Intent is missing.');
    $cfg=ayooPaymongoSettings((bool)$session['livemode']);
    $pi=ayooPaymongoApi('GET','/v1/payment_intents/'.rawurlencode($piId),null,$cfg);
    $attrs=is_array($pi['data']['attributes'] ?? null)?$pi['data']['attributes']:[];
    $status=(string)($attrs['status'] ?? 'unknown');
    $amountCentavos=(int)($attrs['amount'] ?? 0);
    $expected=(int)round((float)$session['amount']*100);
    if ($amountCentavos!==$expected) throw new RuntimeException('Payment amount mismatch. Manual review required.');

    if ($status==='succeeded') {
        $order=ayooBrowserFinalizePaidSession($pdo,$piId);
        ayooJson(['success'=>true,'data'=>['status'=>'paid','paid'=>true,'order'=>$order,'checkout_ref'=>$ref]]);
    }

    $lastError='';
    if (is_array($attrs['last_payment_error'] ?? null)) $lastError=trim((string)($attrs['last_payment_error']['message'] ?? $attrs['last_payment_error']['code'] ?? ''));
    $dbStatus=match($status){
        'awaiting_payment_method'=>'awaiting_payment_method',
        'awaiting_next_action'=>'awaiting_action',
        'processing'=>'processing',
        default=>(string)$session['status'],
    };
    $pdo->prepare('UPDATE browser_payment_sessions SET status=?,last_error=?,updated_at=NOW() WHERE id=?')->execute([$dbStatus,$lastError!==''?$lastError:null,(int)$session['id']]);
    ayooJson(['success'=>true,'data'=>[
        'status'=>$status,
        'paid'=>false,
        'checkout_ref'=>$ref,
        'last_error'=>$lastError,
    ]]);
} catch (Throwable $e) {
    ayooJson(['success'=>false,'message'=>$e->getMessage() ?: 'Unable to check payment status.'],422);
}
