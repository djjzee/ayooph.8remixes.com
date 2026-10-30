<?php
declare(strict_types=1);

// UTC DATETIME values; customers choose target times in Asia/Manila.
function ayooFulfillmentOptions(array $input, ?int $now=null): array {
 $method=(string)($input['fulfillment_method']??'delivery');
 if(!in_array($method,['delivery','pickup'],true))throw new RuntimeException('Choose Delivery or Pickup.');
 $raw=trim((string)($input['scheduled_for']??''));
 if($raw==='')return ['fulfillment_method'=>$method,'scheduled_for'=>null,'fulfillment_release_at'=>null];
 if(!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d{1,3})?)?(?:Z|[+-]\d{2}:\d{2})$/D',$raw))throw new RuntimeException('Choose a valid scheduled date and time.');
 try{$date=new DateTimeImmutable($raw);}catch(Throwable $e){throw new RuntimeException('Choose a valid scheduled date and time.');}
 $errors=DateTimeImmutable::getLastErrors();if($errors&&($errors['warning_count']||$errors['error_count']))throw new RuntimeException('Choose a valid scheduled date and time.');
 $timestamp=$date->getTimestamp();$now??=time();
 if($timestamp<$now+3600||$timestamp>$now+7*86400)throw new RuntimeException('Schedule between 1 hour and 7 days from now.');
 return ['fulfillment_method'=>$method,'scheduled_for'=>gmdate('Y-m-d H:i:s',$timestamp),'fulfillment_release_at'=>gmdate('Y-m-d H:i:s',$timestamp-45*60)];
}
function ayooFulfillmentQuote(PDO $pdo,array $options,?float $fromLat,?float $fromLng,?float $toLat,?float $toLng):array {
 if($options['fulfillment_method']==='pickup')return ['delivery_fee'=>0.0,'distance_km'=>0.0,'rider_earning'=>0.0];
 return ayooDeliveryQuote($pdo,'order',$fromLat,$fromLng,$toLat,$toLng,$options['scheduled_for']??null);
}
function ayooSaveOrderFulfillment(PDO $pdo,int $orderId,array $options,array $store):void {
 $pdo->prepare('UPDATE orders SET fulfillment_method=?,scheduled_for=?,fulfillment_release_at=? WHERE id=?')->execute([$options['fulfillment_method'],$options['scheduled_for'],$options['fulfillment_release_at'],$orderId]);
 if($options['fulfillment_method']==='pickup')$pdo->prepare('UPDATE orders SET delivery_address=?,delivery_latitude=?,delivery_longitude=? WHERE id=?')->execute([(string)($store['store_address']??'Pickup at '.$store['store_name']),$store['latitude']??null,$store['longitude']??null,$orderId]);
}
function ayooFulfillmentPayload(array $row):array {
 $scheduled=$row['scheduled_for']??null;$release=$row['fulfillment_release_at']??null;
 return ['fulfillment_method'=>$row['fulfillment_method']??'delivery','scheduled_for'=>$scheduled ? str_replace(' ','T',$scheduled).'Z':null,'fulfillment_release_at'=>$release ? str_replace(' ','T',$release).'Z':null,'scheduled_label'=>$scheduled?(new DateTimeImmutable($scheduled,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Manila'))->format('M j, Y · g:i A').' PHT':null,'can_prepare'=>!$release||strtotime($release.' UTC')<=time()];
}
function ayooAssertFulfillmentTransition(array $order,string $status):void {
 if($status!=='cancelled'&&!ayooFulfillmentPayload($order)['can_prepare'])throw new RuntimeException('This scheduled order opens for preparation 45 minutes before the requested time.');
 if($status==='delivered'&&(($order['fulfillment_method']??'delivery')!=='pickup'||($order['payment_status']??'')!=='paid'))throw new RuntimeException('Only paid customer-pickup orders can be completed by the merchant.');
}
function ayooRiderDispatchSql(string $alias='o'):string {
 return "$alias.fulfillment_method='delivery' AND ($alias.fulfillment_release_at IS NULL OR $alias.fulfillment_release_at<=UTC_TIMESTAMP())";
}

function ayooValidateScheduledStore(array $store,array $options):void {
 if(empty($options['scheduled_for'])||empty($store['opening_time'])||empty($store['closing_time']))return;
 $time=(new DateTimeImmutable($options['scheduled_for'],new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Manila'))->format('H:i:s');
 $open=(string)$store['opening_time'];$close=(string)$store['closing_time'];
 $allowed=$open===$close||($open<$close?($time>=$open&&$time<$close):($time>=$open||$time<$close));
 if(!$allowed)throw new RuntimeException($store['store_name'].' is closed at the requested time. Choose a time during its opening hours.');
}
