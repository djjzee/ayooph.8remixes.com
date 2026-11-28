<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_store_organizer_dispatch.php';
require_once dirname(__DIR__) . '/_smart_pabili.php';
require_once dirname(__DIR__) . '/_brand_branches.php';
require_once dirname(__DIR__).'/_phase5_cod.php';
require_once dirname(__DIR__) . '/_service_policy.php';
require_once dirname(__DIR__) . '/_pricing.php';
require_once dirname(__DIR__) . '/_order_conversation.php';
require_once dirname(__DIR__) . '/_wallet.php';
require_once dirname(__DIR__) . '/_financial_mode.php';
require_once dirname(__DIR__) . '/_order_display.php';
require_once dirname(__DIR__) . '/_delivery_merge.php';
require_once dirname(__DIR__) . '/_order_additions.php';
require_once dirname(__DIR__) . '/_catalog.php';
require_once dirname(__DIR__) . '/_customer_order_location.php';
require_once dirname(__DIR__) . '/_image.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb(); $user=ayooAuthUser($pdo); if(($user['role']??'')!=='customer') ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
$in=ayooInput(); $vendorId=(int)($in['vendor_id']??0); $deliveryAddress=trim((string)($in['delivery_address']??''));
$deliveryLatitude=isset($in['delivery_latitude'])?(float)$in['delivery_latitude']:null; $deliveryLongitude=isset($in['delivery_longitude'])?(float)$in['delivery_longitude']:null;
try{$customerGps=ayooBrandOrderLocation($pdo,(int)$user['id'],$in);}catch(RuntimeException $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}$deliveryLatitude=$customerGps['latitude'];$deliveryLongitude=$customerGps['longitude'];
$paymentMethod=strtolower(trim((string)($in['payment_method']??'cod'))); $notes=trim((string)($in['notes']??'')); $items=$in['items']??null;$promoCode=trim((string)($in['promo_code']??''));$tipAmount=round((float)($in['tip_amount']??0),2);
if(ayooP5Enabled() && $paymentMethod==='cod' && (ayooP5Settings($pdo)['cod_enabled']??'1')!=='1')ayooJson(['success'=>false,'message'=>'COD is temporarily unavailable for new orders. Please choose an online payment method.'],409);
if($vendorId<=0) ayooJson(['success'=>false,'message'=>'Invalid store.'],422); if($deliveryAddress==='') ayooJson(['success'=>false,'message'=>'Delivery address is required.'],422);
if($deliveryLatitude===null||$deliveryLongitude===null) ayooJson(['success'=>false,'message'=>'Please set the exact delivery pin on the map.'],422);
if($deliveryLatitude< -90||$deliveryLatitude>90||$deliveryLongitude< -180||$deliveryLongitude>180) ayooJson(['success'=>false,'message'=>'Invalid delivery map coordinates.'],422);
if(!in_array($paymentMethod,['cod','wallet'],true)) ayooJson(['success'=>false,'message'=>'Complete the selected online payment before placing the order. Unpaid GCash or card orders are not accepted.'],409); if($tipAmount<0||$tipAmount>5000) ayooJson(['success'=>false,'message'=>'Rider tip must be between ₱0 and ₱5,000.'],422); if(!is_array($items)||count($items)===0) ayooJson(['success'=>false,'message'=>'Your cart is empty.'],422); if(count($items)>50) ayooJson(['success'=>false,'message'=>'Too many items in one order.'],422);
ayooAssertCustomerPayment($pdo,$paymentMethod,$in,(int)$user['id']);
function ayooCreateOrderNo(PDO $pdo): string {for($a=0;$a<6;$a++){ $c='AY-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3))); $s=$pdo->prepare('SELECT id FROM orders WHERE order_no=? LIMIT 1');$s->execute([$c]);if(!$s->fetch())return $c;} return 'AY-'.date('ymdHis').'-'.random_int(100,999);}
try{
 ayooBrandAssertVendor($pdo,$vendorId,$deliveryLatitude,$deliveryLongitude);
 ayooAssertOrderingOpen($pdo);
 if($paymentMethod==='wallet')ayooWalletSync($pdo,(int)$user['id']);
 $pdo->beginTransaction();
 $replay=ayooSpCheckoutClaim($pdo,(int)$user['id'],$in);if($replay!==null){$pdo->rollBack();ayooJson($replay);}
 $storeMode=ayooSpAssertCheckout($pdo,$vendorId,$paymentMethod);if($storeMode==='smart_pabili'){ayooSpRequireRequestKey($in);if($promoCode!=='')throw new RuntimeException('Smart Pabili promo adjustments are unavailable until the settlement adapter is verified.');}
 $vendorStmt=$pdo->prepare("SELECT v.id,v.business_name,v.is_open,v.latitude,v.longitude,COALESCE(vp.delivery_minutes,'20-30 mins') delivery_minutes,COALESCE(vp.minimum_order,0) minimum_order FROM vendors v JOIN users u ON u.id=v.user_id AND u.status='active' LEFT JOIN vendor_profiles vp ON vp.vendor_id=v.id WHERE v.id=? LIMIT 1 FOR UPDATE");
 $vendorStmt->execute([$vendorId]); $vendor=$vendorStmt->fetch(); if(!$vendor){$pdo->rollBack();ayooJson(['success'=>false,'message'=>'Store not found.'],404);} if((int)$vendor['is_open']!==1){$pdo->rollBack();ayooJson(['success'=>false,'message'=>'This store is currently closed.'],409);}
 $productStmt=$pdo->prepare("SELECT id,name,price,promo_price,stock_quantity,is_available,CASE WHEN promo_price IS NOT NULL AND promo_price>0 AND promo_price<price THEN promo_price ELSE price END effective_price FROM products WHERE id=? AND vendor_id=? LIMIT 1 FOR UPDATE");
 $validated=[];$subtotal=0.0;
 if(ayooCatalogReady($pdo)){foreach($items as $item){
   if(!is_array($item))throw new InvalidArgumentException('Invalid cart item.');
   if(!empty($item['custom_item'])){
     if($storeMode!=='smart_pabili')throw new RuntimeException('Smart Pabili custom items are only available for assisted-purchase stores.');
     $customName=trim((string)($item['name']??''));$customQuantity=(int)($item['quantity']??0);$customUnit=round((float)($item['estimated_unit_price']??0),2);$customNote=trim((string)($item['note']??''));$customReference=trim((string)($item['reference_image_base64']??''));
     if($customName===''||mb_strlen($customName)>180||$customQuantity<1||$customQuantity>99||$customUnit<0.01||$customUnit>1000000)throw new RuntimeException('Smart Pabili custom item needs a valid product name, quantity and estimated price.');
     if(mb_strlen($customNote)>1500)throw new RuntimeException('The custom item note is too long.');
     if($customName==='Prescription request'&&($customNote===''||$customReference===''))throw new RuntimeException('A prescription photo and note are required.');
     $customLine=round($customUnit*$customQuantity,2);
     $validated[]=['product_id'=>null,'item_name'=>$customName,'unit_price'=>$customUnit,'quantity'=>$customQuantity,'line_total'=>$customLine,'tracked_stock'=>false,'custom_item'=>true,'custom_note'=>$customNote,'reference_image_base64'=>$customReference];
     $subtotal=round($subtotal+$customLine,2);
     continue;
   }
   $quote=ayooCatalogQuote($pdo,$item,$vendorId);$validated[]=$quote;$subtotal=round($subtotal+$quote['line_total'],2);
 }}
 else foreach($items as $item){if(!is_array($item)){throw new RuntimeException('Invalid cart item.');}$productId=(int)($item['product_id']??0);$quantity=(int)($item['quantity']??0);if($productId<=0||$quantity<=0||$quantity>99){$pdo->rollBack();ayooJson(['success'=>false,'message'=>'Invalid product quantity.'],422);} $productStmt->execute([$productId,$vendorId]);$product=$productStmt->fetch();if(!$product||(int)$product['is_available']!==1){$pdo->rollBack();ayooJson(['success'=>false,'message'=>'One or more products are unavailable. Please refresh your cart.'],409);} if($product['stock_quantity']!==null&&(int)$product['stock_quantity']<$quantity){$pdo->rollBack();ayooJson(['success'=>false,'message'=>(string)$product['name'].' does not have enough stock.'],409);} $unit=(float)$product['effective_price'];$line=round($unit*$quantity,2);$subtotal=round($subtotal+$line,2);$validated[]=['product_id'=>(int)$product['id'],'item_name'=>(string)$product['name'],'unit_price'=>$unit,'quantity'=>$quantity,'line_total'=>$line,'tracked_stock'=>$product['stock_quantity']!==null];}
 ayooPcPurchasePreflight($pdo,$vendorId,(int)round($subtotal*100));
 $minimum=(float)$vendor['minimum_order'];
 $openOrder=$storeMode==='smart_pabili'?null:ayooOrderAdditionFind($pdo,(int)$user['id'],$vendorId,$paymentMethod,'delivery',$deliveryLatitude,$deliveryLongitude,null,true);
 if(!$openOrder&&$subtotal<$minimum){$pdo->rollBack();ayooJson(['success'=>false,'message'=>'Minimum order for this store is ₱'.number_format($minimum,2).'.'],409);}
 $quote=ayooDeliveryQuote($pdo,'order',$vendor['latitude']!==null?(float)$vendor['latitude']:null,$vendor['longitude']!==null?(float)$vendor['longitude']:null,(float)$deliveryLatitude,(float)$deliveryLongitude);
 $deliveryFee=$openOrder?0.0:(float)$quote['delivery_fee'];$promo=$openOrder?null:ayooPromoValidate($pdo,$promoCode,'order',$subtotal,$deliveryFee,$vendorId,(int)$user['id'],true);$discount=(float)($promo['discount']??0);
 $markup=ayooCustomerOrderMarkup($pdo,$subtotal);$commissionRate=ayooCommissionRate($pdo,'order');$commission=round($subtotal*$commissionRate/100,2);if($storeMode==='smart_pabili'){$commissionRate=0;$commission=0;}$riderEarning=round(($openOrder?0.0:(float)$quote['rider_earning'])+$tipAmount,2);$total=round(max(0,(float)$markup['purchase_subtotal']+$deliveryFee+$tipAmount-$discount),2);$paymentStatus=$paymentMethod==='wallet'?'paid':($paymentMethod==='gcash'?'pending':'unpaid');
 ayooSoAssertCheckout($pdo,$vendorId,$deliveryLatitude,$deliveryLongitude,$paymentMethod,$total,$subtotal);
 if($openOrder){
   $appended=ayooOrderAppendItems($pdo,$openOrder,$validated,$subtotal,$tipAmount,(int)$user['id'],true,(float)$markup['amount']);
   $orderId=(int)$appended['id'];$orderNo=(string)$appended['order_no'];$displayOrderNo=ayooOrderDisplayNumber($pdo,$orderId);
   $subtotal=(float)$appended['subtotal'];$deliveryFee=(float)$appended['delivery_fee'];$total=(float)$appended['total'];$paymentStatus=(string)$openOrder['payment_status'];
 } else {
 $orderNo=ayooCreateOrderNo($pdo);
 $orderStmt=$pdo->prepare("INSERT INTO orders (order_no,customer_id,vendor_id,status,payment_method,payment_status,subtotal,delivery_fee,tip_amount,distance_km,discount_amount,promo_code,platform_commission_rate,platform_commission,rider_earning,total,delivery_address,delivery_latitude,delivery_longitude,notes,financial_livemode) VALUES (?,?,?,'pending',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
 $orderStmt->execute([$orderNo,(int)$user['id'],$vendorId,$paymentMethod,$paymentStatus,$subtotal,$deliveryFee,$tipAmount,(float)$quote['distance_km'],$discount,$promo['code']??null,$commissionRate,$commission,$riderEarning,$total,$deliveryAddress,$deliveryLatitude,$deliveryLongitude,$notes!==''?$notes:null,ayooFinancialLivemode()]);$orderId=(int)$pdo->lastInsertId();$displayOrderNo=ayooAssignOrderDisplayNumber($pdo,$orderId);
 if($paymentMethod==='wallet')ayooWalletCharge($pdo,(int)$user['id'],'order',$orderId,(int)round($total*100));
 $itemStmt=$pdo->prepare('INSERT INTO order_items (order_id,product_id,item_name,unit_price,quantity,line_total) VALUES (?,?,?,?,?,?)');$stockStmt=$pdo->prepare('UPDATE products SET stock_quantity=stock_quantity-?, is_available=CASE WHEN stock_quantity-?<=0 THEN 0 ELSE is_available END WHERE id=? AND vendor_id=? AND stock_quantity IS NOT NULL');
 foreach($validated as $item){$itemStmt->execute([$orderId,$item['product_id'],$item['item_name'],$item['unit_price'],(int)ceil((float)$item['quantity']),$item['line_total']]);$orderItemId=(int)$pdo->lastInsertId();if(ayooCatalogReady($pdo)&&empty($item['custom_item'])){ayooCatalogStoreSnapshot($pdo,$orderItemId,$item);ayooCatalogConsumeStock($pdo,$item,$orderId,'app-order:'.$orderId.':item:'.$orderItemId);}elseif(ayooCatalogReady($pdo)&&!empty($item['custom_item'])){$referenceUrl=null;if(!empty($item['reference_image_base64'])){$binary=ayooImageBytesFromBase64((string)$item['reference_image_base64'],8*1024*1024,'Prescription image');if($binary!==null){$dir=dirname(__DIR__,3).'/uploads/pabili';$file=ayooSaveWebpImage($binary,$dir,'prescription',2000,82,'Prescription image');$referenceUrl='/uploads/pabili/'.$file;}}$snapshot=['schema_version'=>1,'custom_item'=>true,'note'=>(string)($item['custom_note']??''),'reference_image_url'=>$referenceUrl,'estimated_unit_price'=>(float)$item['unit_price']];$pdo->prepare('UPDATE order_items SET configuration_summary=?,configuration_snapshot=?,quantity_decimal=?,unit_price_minor=?,line_total_minor=? WHERE id=?')->execute([(string)($item['custom_note']??''),json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),(float)$item['quantity'],(int)round((float)$item['unit_price']*100),(int)round((float)$item['line_total']*100),$orderItemId]);}elseif(!empty($item['tracked_stock']))$stockStmt->execute([$item['quantity'],$item['quantity'],$item['product_id'],$vendorId]);}
 ayooPromoRedeem($pdo,$promo,(int)$user['id'],'order',$orderId);
 $history=$pdo->prepare('INSERT INTO order_status_history (order_id,status,actor_user_id,note) VALUES (?,?,?,?)');$history->execute([$orderId,'pending',(int)$user['id'],'Order placed by customer.'.($promo?' Promo '.$promo['code'].' applied.':'')]);
 ayooSpSnapshot($pdo,$orderId,$in);
 ayooOrderStatusSystemMessage($pdo,$orderId,'pending');
 }
 $success=['success'=>true,'message'=>$openOrder?'Items added to your existing order.':'Order placed successfully.','data'=>['order'=>['id'=>$orderId,'order_no'=>$orderNo,'display_order_no'=>$displayOrderNo,'store_name'=>(string)$vendor['business_name'],'fulfillment_mode'=>$storeMode,'status'=>$storeMode==='smart_pabili'?'ready_for_pickup':($openOrder?(string)$openOrder['status']:'pending'),'status_label'=>$storeMode==='smart_pabili'?'Finding rider':($openOrder&&$openOrder['status']==='accepted'?'Accepted':'Pending'),'payment_method'=>$paymentMethod,'payment_status'=>$paymentStatus,'subtotal'=>$subtotal,'delivery_fee'=>$deliveryFee,'tip_amount'=>$openOrder?round((float)$openOrder['tip_amount']+$tipAmount,2):$tipAmount,'distance_km'=>(float)$quote['distance_km'],'discount_amount'=>$openOrder?(float)$openOrder['discount_amount']:$discount,'promo_code'=>$openOrder?($openOrder['promo_code']??null):($promo['code']??null),'total'=>$total,'delivery_address'=>$deliveryAddress,'delivery_latitude'=>$deliveryLatitude,'delivery_longitude'=>$deliveryLongitude,'eta'=>(string)$vendor['delivery_minutes'],'added_to_existing'=>$openOrder!==null,'created_at'=>date(DATE_ATOM)]]];
 ayooSpCheckoutSave($pdo,(int)$user['id'],$in,$success);
 $pdo->commit();
 // The committed order is the durable dispatch queue. Rider dispatch polling and
 // the dispatch cron consume it independently; never delay the checkout response.
 error_log('[AYOO order committed] order_id='.(int)$orderId.' mode='.(int)ayooFinancialLivemode());
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log(sprintf('[AYOO app order create] %s in %s:%d',$e->getMessage(),$e->getFile(),$e->getLine()));$m=$e->getMessage();if($riderError=ayooSoRiderError($e))ayooJson($riderError,409);if(str_contains($m,'Smart Pabili')||str_contains($m,'Checkout')||str_contains($m,'service radius')||str_contains($m,'Promo')||str_contains($m,'maintenance')||str_contains($m,'AYOO Pay')||str_contains($m,'Wallet payment')||str_contains($m,'Wallet reference'))ayooJson(['success'=>false,'message'=>$m],422);ayooJson(['success'=>false,'message'=>'Unable to place your order right now.'],500);}
ayooJson($success,$openOrder?200:201);
