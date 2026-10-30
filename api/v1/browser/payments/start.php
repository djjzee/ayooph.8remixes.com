<?php
declare(strict_types=1);

require_once __DIR__ . '/_paymongo.php';
require_once dirname(__DIR__) . '/_checkout_common.php';
require_once dirname(dirname(__DIR__)) . '/_customer_order_location.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);

$pdo=ayooDb();
$user=ayooAuthUser($pdo);
if (($user['role'] ?? '') !== 'customer') ayooJson(['success'=>false,'message'=>'Customer account required.'],403);

$in=ayooInput();
$method=strtolower(trim((string)($in['payment_method'] ?? '')));
$address=trim((string)($in['delivery_address'] ?? ''));
$lat=isset($in['delivery_latitude']) && is_numeric($in['delivery_latitude']) ? (float)$in['delivery_latitude'] : null;
$lng=isset($in['delivery_longitude']) && is_numeric($in['delivery_longitude']) ? (float)$in['delivery_longitude'] : null;
if(($in['fulfillment_method']??'delivery')==='delivery'){try{$customerGps=ayooBrandOrderLocation($pdo,(int)$user['id'],$in);}catch(RuntimeException $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}$lat=$customerGps['latitude'];$lng=$customerGps['longitude'];}
if (($in['fulfillment_method']??'delivery')!=='pickup' && ($lat===null || $lng===null)) ayooJson(['success'=>false,'message'=>'Choose an exact delivery address first.'],422);

$sessionCreated=false;
try {
    $methodCfg=ayooPaymongoMethod($method);
    $cfg=ayooPaymongoSettings();
    ayooPaymongoAssertConfigured($cfg);
    $snapshot=ayooBrowserBuildPaymentSnapshot($pdo,$in['items'] ?? null,$address,$lat??0.0,$lng??0.0,$in,(int)$user['id'],$method);
    // Every payment method must confirm the same authoritative total produced
    // from System Settings before a payment provider intent is created.
    ayooPhase2AssertClientPrice($in,$snapshot);
    $checkoutRef='WEBPAY-'.date('ymdHis').'-'.strtoupper(bin2hex(random_bytes(3)));
    if(ayooPhase2Enabled()){
        $requestKey=ayooP3CheckoutRequestKey($in['checkout_request_id']??'');
        $checkoutRef='WEBPAY-'.strtoupper(substr(hash('sha256',(int)$user['id'].'|'.$requestKey),0,24));
        $prior=$pdo->prepare('SELECT * FROM browser_payment_sessions WHERE checkout_ref=? AND customer_id=? LIMIT 1');
        $prior->execute([$checkoutRef,(int)$user['id']]);$oldSession=$prior->fetch(PDO::FETCH_ASSOC);
        if($oldSession){
            $oldSnapshot=json_decode((string)$oldSession['snapshot_json'],true);
            if(!is_array($oldSnapshot)||!hash_equals((string)($oldSnapshot['quote_fingerprint']??''),(string)($snapshot['quote_fingerprint']??''))||ayooP3Money((string)$oldSession['amount'])!==ayooP3Money((string)$snapshot['total']) || (string)$oldSession['payment_method']!==$method)throw new RuntimeException('Checkout has changed. Begin a new payment attempt.');
            if(empty($oldSession['paymongo_payment_intent_id'])||empty($oldSession['paymongo_client_key']))throw new RuntimeException('Previous payment initialization is pending. Contact support if it remains stuck.');
            $type=ayooPaymongoMethod($method);
            ayooJson(['success'=>true,'data'=>['checkout_ref'=>$checkoutRef,'payment_intent_id'=>$oldSession['paymongo_payment_intent_id'],
              'client_key'=>$oldSession['paymongo_client_key'],'public_key'=>$cfg['public_key'],'mode'=>$cfg['mode'],'livemode'=>$cfg['livemode'],
              'payment_method'=>$method,'paymongo_payment_method_type'=>$type['pm_type'],'bank_code'=>$type['bank_code'],
              'method_label'=>$type['label'],'return_url'=>ayooPaymongoAppUrl().'/payment-return.php?ref='.rawurlencode($checkoutRef),
              'amount'=>(float)$oldSession['amount'],'currency'=>'PHP']],200);
        }
    }
    $amount=(float)$snapshot['total'];
    $amountCentavos=(int)round($amount*100);
    if ($amountCentavos<100) throw new RuntimeException('Minimum payment provider payment is ₱1.00.');

    $stmt=$pdo->prepare("INSERT INTO browser_payment_sessions(checkout_ref,customer_id,payment_method,amount,currency,snapshot_json,delivery_address,delivery_latitude,delivery_longitude,status,livemode) VALUES(?,?,?,?, 'PHP', ?,?,?,?,'created',?)");
    $stmt->execute([
        $checkoutRef,(int)$user['id'],$method,$amount,
        json_encode($snapshot,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),$address,$lat??0.0,$lng??0.0,$cfg['livemode']?1:0
    ]);
    $sessionCreated=true;

    $piBody=['data'=>['attributes'=>[
        'amount'=>$amountCentavos,
        'currency'=>'PHP',
        'payment_method_allowed'=>[$methodCfg['intent_type']],
        'description'=>'AYOO order '.$checkoutRef,
        'metadata'=>[
            'checkout_ref'=>$checkoutRef,
            'customer_id'=>(string)$user['id'],
            'ayoo_method'=>$method,
        ],
    ]]];
    if ($methodCfg['intent_type']==='card') {
        $piBody['data']['attributes']['payment_method_options']=['card'=>['request_three_d_secure'=>'any']];
    }

    $pi=ayooPaymongoApi('POST','/v1/payment_intents',$piBody,$cfg,'ayoo-'.$checkoutRef);
    $piData=$pi['data'] ?? [];
    $piId=(string)($piData['id'] ?? '');
    $attrs=is_array($piData['attributes'] ?? null)?$piData['attributes']:[];
    $clientKey=(string)($attrs['client_key'] ?? '');
    if ($piId==='' || $clientKey==='') throw new RuntimeException('payment provider did not return a valid Payment Intent.');

    $pdo->prepare("UPDATE browser_payment_sessions SET paymongo_payment_intent_id=?,paymongo_client_key=?,status='awaiting_payment_method',updated_at=NOW() WHERE checkout_ref=?")->execute([$piId,$clientKey,$checkoutRef]);

    $returnUrl=ayooPaymongoAppUrl().'/payment-return.php?ref='.rawurlencode($checkoutRef);
    ayooJson(['success'=>true,'data'=>[
        'checkout_ref'=>$checkoutRef,
        'payment_intent_id'=>$piId,
        'client_key'=>$clientKey,
        'public_key'=>$cfg['public_key'],
        'mode'=>$cfg['mode'],
        'livemode'=>$cfg['livemode'],
        'payment_method'=>$method,
        'paymongo_payment_method_type'=>$methodCfg['pm_type'],
        'bank_code'=>$methodCfg['bank_code'],
        'method_label'=>$methodCfg['label'],
        'return_url'=>$returnUrl,
        'amount'=>$amount,
        'currency'=>'PHP',
    ]],201);
} catch (Throwable $e) {
    if (!empty($checkoutRef ?? '') && $sessionCreated) {
        try {$pdo->prepare("UPDATE browser_payment_sessions SET status='failed',last_error=?,updated_at=NOW() WHERE checkout_ref=?")->execute([$e->getMessage(),$checkoutRef]);} catch (Throwable $ignored) {}
    }
    if(function_exists('ayooSoRiderError')&&($riderError=ayooSoRiderError($e)))ayooJson($riderError,409);
    ayooJson(['success'=>false,'message'=>$e->getMessage() ?: 'Unable to start payment provider payment.'],422);
}
