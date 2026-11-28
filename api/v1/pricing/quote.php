<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_pricing.php';
require_once dirname(__DIR__) . '/_brand_branches.php';
require_once dirname(__DIR__) . '/_delivery_merge.php';
require_once dirname(__DIR__) . '/_order_additions.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$user=ayooAuthUser($pdo);if(($user['role']??'')!=='customer')ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
$in=ayooInput();$service=(string)($in['service']??'order');if(!in_array($service,['order','pabili','pharmacy'],true))ayooJson(['success'=>false,'message'=>'Invalid service.'],422);
$subtotal=max(0.0,(float)($in['subtotal']??0));$vendorId=isset($in['vendor_id'])?(int)$in['vendor_id']:null;$paymentMethod=strtolower(trim((string)($in['payment_method']??'cod')));
$destLat=filter_var($in['delivery_latitude']??null,FILTER_VALIDATE_FLOAT);$destLng=filter_var($in['delivery_longitude']??null,FILTER_VALIDATE_FLOAT);
if($destLat===false||$destLng===false)ayooJson(['success'=>false,'message'=>'Delivery pin is required.'],422);
$originLat=null;$originLng=null;
if($service==='pabili'){$originLat=filter_var($in['pickup_latitude']??null,FILTER_VALIDATE_FLOAT);$originLng=filter_var($in['pickup_longitude']??null,FILTER_VALIDATE_FLOAT);if($originLat===false||$originLng===false)ayooJson(['success'=>false,'message'=>'Pickup pin is required.'],422);}
elseif($vendorId){$st=$pdo->prepare("SELECT v.latitude,v.longitude,v.business_name,COALESCE(vp.minimum_order,0) minimum_order FROM vendors v LEFT JOIN vendor_profiles vp ON vp.vendor_id=v.id WHERE v.id=? LIMIT 1");$st->execute([$vendorId]);$v=$st->fetch();if($v){$originLat=$v['latitude']!==null?(float)$v['latitude']:null;$originLng=$v['longitude']!==null?(float)$v['longitude']:null;}}
try{
 if($service==='order'&&$vendorId)ayooBrandAssertVendor($pdo,$vendorId,(float)$destLat,(float)$destLng);
 $quote=ayooDeliveryQuote($pdo,$service,$originLat,$originLng,(float)$destLat,(float)$destLng);$openOrder=$service==='order'&&$vendorId?ayooOrderAdditionFind($pdo,(int)$user['id'],$vendorId,$paymentMethod,'delivery',(float)$destLat,(float)$destLng):null;if($openOrder)$quote['delivery_fee']=0.0;$promo=$openOrder?null:ayooPromoValidate($pdo,(string)($in['promo_code']??''),$service,$subtotal,(float)$quote['delivery_fee'],$vendorId,(int)$user['id'],false);$discount=(float)($promo['discount']??0);$markup=$service==='order'?ayooCustomerOrderMarkup($pdo,$subtotal,$vendorId):['rate'=>0.0,'amount'=>0.0,'purchase_subtotal'=>$subtotal];$total=round(max(0,(float)$markup['purchase_subtotal']+(float)$quote['delivery_fee']-$discount),2);ayooJson(['success'=>true,'data'=>['service'=>$service,'distance_km'=>$quote['distance_km'],'delivery_fee'=>$quote['delivery_fee'],'purchase_subtotal'=>$markup['purchase_subtotal'],'added_to_existing'=>$openOrder!==null,'existing_order_no'=>$openOrder['order_no']??null,'discount_amount'=>$discount,'promo_code'=>$promo['code']??null,'promo_name'=>$promo['name']??null,'total'=>$total]]);
}catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}
