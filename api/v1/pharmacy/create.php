<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_smart_pabili.php';
require_once dirname(__DIR__).'/_vendor_visibility.php';
require_once dirname(__DIR__).'/_customer_order_location.php';
require_once dirname(__DIR__).'/_phase5_cod.php';
require_once dirname(__DIR__) . '/_service_policy.php';
require_once dirname(__DIR__).'/_wallet.php';
require_once dirname(__DIR__).'/_financial_mode.php';
require_once __DIR__ . '/_pharmacy.php';
require_once dirname(__DIR__) . '/_pricing.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$user=ayooPharmacyCustomer($pdo);$in=ayooInput();$vendorId=(int)($in['vendor_id']??0);$items=trim((string)($in['requested_items']??''));$address=trim((string)($in['delivery_address']??''));$lat=filter_var($in['delivery_latitude']??null,FILTER_VALIDATE_FLOAT);$lng=filter_var($in['delivery_longitude']??null,FILTER_VALIDATE_FLOAT);$payment=strtolower(trim((string)($in['payment_method']??'cod')));$notes=trim((string)($in['notes']??''));$promoCode=trim((string)($in['promo_code']??''));
try{$customerGps=ayooCustomerOrderGps($pdo,(int)$user['id'],$in);}catch(RuntimeException $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}$lat=$customerGps['latitude'];$lng=$customerGps['longitude'];
if($vendorId>0&&!ayooVendorPubliclyVisible($pdo,$vendorId))ayooJson(['success'=>false,'message'=>'This pharmacy is temporarily hidden on AYOO.'],409);
if($vendorId<=0||$items===''||$address===''||$lat===false||$lng===false)ayooJson(['success'=>false,'message'=>'Pharmacy, requested medicines, delivery address, and exact delivery pin are required.'],422);if($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180)ayooJson(['success'=>false,'message'=>'Invalid delivery coordinates.'],422);if(!in_array($payment,['cod','gcash','wallet'],true))ayooJson(['success'=>false,'message'=>'Invalid payment method.'],422);
if(ayooP5Enabled() && $payment==='cod' && (ayooP5Settings($pdo)['cod_enabled']??'1')!=='1')ayooJson(['success'=>false,'message'=>'COD is temporarily unavailable for new orders. Please choose an online payment method.'],409);
ayooAssertCustomerPayment($pdo,$payment,$in,(int)$user['id']);
$vs=$pdo->prepare("SELECT v.id,v.latitude,v.longitude FROM vendors v JOIN users u ON u.id=v.user_id WHERE v.id=? AND v.business_type='pharmacy' AND v.is_open=1 AND u.status='active' LIMIT 1");$vs->execute([$vendorId]);$vendor=$vs->fetch();if(!$vendor)ayooJson(['success'=>false,'message'=>'This pharmacy is unavailable or closed.'],409);
if(ayooSpMode($pdo,$vendorId)==='smart_pabili')ayooJson(['success'=>false,'message'=>'Assisted pharmacy purchases require AYOO review. This store cannot accept a vendor-managed prescription request in Model 2.'],409);
$image=ayooPharmacySaveImage(isset($in['prescription_image_base64'])?(string)$in['prescription_image_base64']:null,'rx');$requestNo='RX-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));$paymentStatus=$payment==='gcash'?'pending':'unpaid';
try{ayooAssertOrderingOpen($pdo);$pdo->beginTransaction();if(ayooSpMode($pdo,$vendorId,true)==='smart_pabili')throw new RuntimeException('AYOO-managed prescriptions require purchase review.');$quote=ayooDeliveryQuote($pdo,'pharmacy',$vendor['latitude']!==null?(float)$vendor['latitude']:null,$vendor['longitude']!==null?(float)$vendor['longitude']:null,(float)$lat,(float)$lng);$fee=(float)$quote['delivery_fee'];$promo=ayooPromoValidate($pdo,$promoCode,'pharmacy',0.0,$fee,$vendorId,(int)$user['id'],true,false);$commissionRate=ayooCommissionRate($pdo,'pharmacy');
 $st=$pdo->prepare("INSERT INTO pharmacy_requests (request_no,customer_id,vendor_id,status,payment_method,payment_status,requested_items,prescription_image_url,customer_notes,delivery_fee,distance_km,discount_amount,promo_code,platform_commission_rate,platform_commission,rider_earning,total,delivery_address,delivery_latitude,delivery_longitude,financial_livemode) VALUES (?,?,?,'submitted',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
 $st->execute([$requestNo,(int)$user['id'],$vendorId,$payment,$paymentStatus,$items,$image,$notes!==''?$notes:null,$fee,(float)$quote['distance_km'],0.0,$promo['code']??null,$commissionRate,0.0,(float)$quote['rider_earning'],$fee,$address,$lat,$lng,ayooFinancialLivemode()]);$id=(int)$pdo->lastInsertId();ayooPharmacyHistory($pdo,$id,'submitted',(int)$user['id'],'Prescription request submitted by customer.'.($promo?' Promo '.$promo['code'].' reserved until quote acceptance.':''));$pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e->getMessage()?:'Unable to submit prescription request.'],422);}
$st=$pdo->prepare(ayooPharmacyBaseQuery().' WHERE pr.id=? LIMIT 1');$st->execute([$id]);$row=$st->fetch();ayooJson(['success'=>true,'message'=>'Prescription request submitted.','data'=>['request'=>ayooPharmacyPayload($row)]]);
