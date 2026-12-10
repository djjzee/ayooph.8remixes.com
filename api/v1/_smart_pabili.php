<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/config/environment.php';
require_once __DIR__.'/_financial_mode.php';
require_once __DIR__.'/_smart_pabili_finance.php';
require_once __DIR__.'/_smart_pabili_v3.php';
require_once __DIR__.'/_pabili_order_flow.php';

const AYOO_SP_DISCLOSURE='AYOO Assisted Purchase — Catalog prices are estimates. The official store receipt controls the final item cost. Your approval limit is not a fee; unused money is returned to AYOO Pay, and any amount above your limit requires approval before purchase.';
function ayooSpReady(PDO $pdo):bool {
 static $ready; if($ready!==null)return $ready;
 try{
  if(!$pdo->query("SHOW TABLES LIKE 'ayoo_sp_schema_versions'")->fetchColumn())return $ready=false;
  return $ready=(bool)$pdo->query('SELECT 1 FROM ayoo_sp_schema_versions WHERE schema_version=1')->fetchColumn();
 }catch(Throwable $e){return $ready=false;}
}
function ayooSpMode(PDO $pdo,int $vendorId,bool $lock=false):string {
 if(!ayooSpReady($pdo))return 'partner_vendor';
 $q=$pdo->prepare('SELECT fulfillment_mode FROM vendors WHERE id=?'.($lock?' FOR UPDATE':''));$q->execute([$vendorId]);
 $mode=$q->fetchColumn();if($mode===false)throw new RuntimeException('Store not found.');return (string)$mode;
}
function ayooSpIsOrder(PDO $pdo,int $orderId):bool {
 if(!ayooSpReady($pdo))return false;
 $q=$pdo->prepare('SELECT fulfillment_mode FROM orders WHERE id=?');$q->execute([$orderId]);return $q->fetchColumn()==='smart_pabili';
}
function ayooSpPartnerPredicate(PDO $pdo,string $alias='o'):string {
 if(!preg_match('/^[a-z][a-z0-9_]*$/D',$alias))throw new LogicException('Invalid order alias.');
 return ayooSpReady($pdo)?$alias.".fulfillment_mode='partner_vendor'":'1=1';
}
function ayooSpStatusLabel(PDO $pdo,int $orderId):?string {
 if(!ayooSpIsOrder($pdo,$orderId))return null;
 $q=$pdo->prepare('SELECT o.status,s.state FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE o.id=?');$q->execute([$orderId]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)return null;
 if(in_array($r['status'],['delivered','cancelled','on_the_way'],true))return $r['status']==='on_the_way'?'Rider heading to customer':ucfirst($r['status']);
 return match($r['state']){'finding_rider'=>'Finding rider','rider_assigned'=>'Rider heading to store','shopping'=>'Shopping in progress','waiting_customer'=>'Waiting for customer decision','purchase_completed'=>'Purchase completed','completed'=>'Completed',default=>'Awaiting AYOO review'};
}
function ayooSpTestEnabled(PDO $pdo):bool {return ayooEnvironmentIsTest()&&ayooPaymentIsTest()&&ayooEnv('AYOO_SMART_PABILI_TEST_ENABLED','0')==='1'&&str_starts_with((string)$pdo->query('SELECT DATABASE()')->fetchColumn(),'ayoo_sp_test_');}
function ayooSpAssertCheckout(PDO $pdo,int $vendorId,string $method='cod',string $fulfillment='delivery'):string {
 $mode=ayooSpMode($pdo,$vendorId,$pdo->inTransaction());
 if($mode==='smart_pabili'){
  if(ayooSpV3Ready($pdo)){
   if(ayooSpCatalogTestCheckout($pdo,$vendorId)){
    if($fulfillment!=='delivery'||!in_array($method,['cod','wallet','gcash','maya','shopeepay','qrph','card','bpi','ubp'],true))throw new RuntimeException('Choose a supported delivery payment method.');
    return $mode;
   }
   // LIVE customer acceptance is independent of merchant funding and rider
   // availability. Require durable order cancellation/recovery infrastructure.
   if(ayooFinancialLivemode()===1){
    if($fulfillment!=='delivery'||!in_array($method,['cod','wallet','gcash','maya','shopeepay','qrph','card','bpi','ubp'],true))throw new RuntimeException('Choose a supported delivery payment method.');
    if(!ayooPabiliFlowReady($pdo))throw new RuntimeException('Order recovery is temporarily unavailable. Please try again later.');
    if($method==='cod'){require_once __DIR__.'/_phase5_cod.php';if(!ayooP5Enabled())throw new RuntimeException('Cash on delivery is temporarily unavailable.');}
    return $mode;
   }
   $cashReady=ayooSpV3CashCheckoutReady($pdo,$vendorId);
   if(!$cashReady&&!ayooSpV3CanCheckout($pdo))throw new RuntimeException('Smart Pabili purchase service is temporarily unavailable. Please try again later.');
   if(ayooSpSandboxEnabled($pdo)&&(int)ayooSpSandboxConfig($pdo)['vendor_id']!==$vendorId)throw new RuntimeException('Only the dedicated TEST Smart Pabili store is available in the online sandbox.');
   $sandboxCod=$method==='cod'&&ayooSpSandboxCodCheckout($pdo,$vendorId);
   if($fulfillment!=='delivery'||!in_array($method,['cod','wallet','gcash','maya','shopeepay','qrph','card','bpi','ubp'],true))throw new RuntimeException('Choose a supported delivery payment method.');
   if($method==='cod'&&!$sandboxCod){
     require_once __DIR__.'/_phase5_cod.php';
     if(!$cashReady||!ayooP5Enabled())throw new RuntimeException('Cash on delivery is temporarily unavailable for this store.');
   }
   return $mode;
  }
  if(!ayooSpPurchasingEnabled($pdo))throw new RuntimeException('Smart Pabili is unavailable until AYOO Finance configures purchase advances and reconciliation in Shopping Operations.');
  if(!in_array($method,ayooSpTestEnabled($pdo)?['cod']:['cod','wallet'],true)||$fulfillment!=='delivery')throw new RuntimeException('Smart Pabili supports immediate delivery with COD or AYOO Pay. For GCash or other online methods, top up AYOO Pay through the existing PayMongo payment screen.');
 }
 return $mode;
}
function ayooSpAdminAllowed(PDO $pdo,int $id):bool {
 $q=$pdo->prepare("SELECT u.status,ap.admin_level,ap.role_id FROM users u JOIN admin_profiles ap ON ap.user_id=u.id WHERE u.id=? AND u.role='admin'");$q->execute([$id]);$a=$q->fetch(PDO::FETCH_ASSOC);
 if(!$a||$a['status']!=='active')return false;
 if(in_array($a['admin_level'],['master','ceo'],true))return true;
 $q=$pdo->prepare("SELECT 1 FROM admin_role_permissions WHERE role_id=? AND permission_key='vendors.manage'");$q->execute([$a['role_id']]);return (bool)$q->fetchColumn();
}
function ayooSpCanManage(PDO $pdo,int $vendorId,?int $delegatedAdmin=null):bool {
 if($delegatedAdmin!==null)return ayooSpAdminAllowed($pdo,$delegatedAdmin);
 return ayooSpMode($pdo,$vendorId)==='partner_vendor';
}
function ayooSpAssertVendorOrder(PDO $pdo,int $orderId):void {
 if(ayooSpIsOrder($pdo,$orderId))throw new RuntimeException('Shop & Deliver orders are managed by AYOO. Vendor acceptance and handover do not apply.');
}
function ayooSpCatalogLock(PDO $pdo,int $vendorId):void {
 static $held=[];$key=spl_object_id($pdo).':'.$vendorId;if(isset($held[$key]))return;
 $name='ayoo-sp-vendor:'.hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn().':'.$vendorId);
 $name=substr($name,0,64);$q=$pdo->prepare('SELECT GET_LOCK(?,5)');$q->execute([$name]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Store is being updated. Retry shortly.');
 $held[$key]=true;register_shutdown_function(static function()use($pdo,$name){try{$q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$name]);}catch(Throwable $ignored){}});
}
function ayooSpSwitch(PDO $pdo,int $vendorId,int $adminId,string $mode,string $reason,string $expected):void {
 if(!in_array($mode,['partner_vendor','smart_pabili'],true)||mb_strlen(trim($reason))<5||mb_strlen($reason)>500)throw new RuntimeException('Choose a valid mode and provide a reason (5–500 characters).');
 if($mode==='smart_pabili'&&!ayooSpPurchasingEnabled($pdo))throw new RuntimeException('Smart Pabili activation is unavailable until AYOO Finance configures purchase advances in Shopping Operations. Keep this store on Partner Vendor for normal orders.');
 if($mode==='smart_pabili'&&ayooSpSandboxEnabled($pdo)&&(int)ayooSpSandboxConfig($pdo)['vendor_id']!==$vendorId)throw new RuntimeException('Online sandbox activation is restricted to its dedicated TEST store.');
 ayooSpCatalogLock($pdo,$vendorId);
 $pdo->beginTransaction();try{
  if(!ayooSpAdminAllowed($pdo,$adminId))throw new RuntimeException('Vendor management permission required.');
  $old=ayooSpMode($pdo,$vendorId,true);
  if($old!==$expected)throw new RuntimeException('Store mode changed. Refresh before switching.');
  if($old!==$mode){
   $pdo->prepare('UPDATE vendors SET fulfillment_mode=?,mode_switched_by=?,mode_switched_at=UTC_TIMESTAMP(),mode_change_reason=? WHERE id=?')->execute([$mode,$adminId,$reason,$vendorId]);
   $pdo->prepare('INSERT INTO ayoo_sp_mode_audit(vendor_id,previous_mode,new_mode,admin_id,reason,configuration_json) VALUES(?,?,?,?,?,?)')->execute([$vendorId,$old,$mode,$adminId,$reason,json_encode(['catalog_authority'=>$mode==='smart_pabili'?'ayoo':'vendor','financial_rates_changed'=>false,'operational_purchasing_enabled'=>ayooSpOperationalEnabled($pdo),'livemode'=>ayooFinancialLivemode()],JSON_THROW_ON_ERROR)]);
  }require_once __DIR__.'/_store_organizer.php';ayooSoFulfillmentChanged($pdo,$vendorId,$mode,$adminId);$pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function ayooSpCents(mixed $value):int {
 if(!is_numeric($value)||!is_finite((float)$value)||(float)$value<0||(float)$value>1000000)throw new RuntimeException('Invalid amount.');
 return (int)round((float)$value*100);
}
function ayooSpAllocation(int $retail,int $handling,int $delivery,int $riderEarnings):array {
 if(min($retail,$handling,$delivery,$riderEarnings)<0||$riderEarnings>$delivery)throw new RuntimeException('Invalid financial allocation.');
 return ['purchase_expense_cents'=>$retail,'handling_revenue_cents'=>$handling,'delivery_commission_cents'=>$delivery-$riderEarnings,'rider_delivery_earnings_cents'=>$riderEarnings,'vendor_payout_cents'=>0,'ayoo_gross_revenue_cents'=>$handling+$delivery-$riderEarnings];
}
function ayooSpSnapshot(PDO $pdo,int $orderId,array $input,array $verifiedPayment=[],array $serverQuote=[]):void {
 if(!$pdo->inTransaction())throw new LogicException('Order snapshot requires the order creation transaction.');
 if(!ayooSpReady($pdo)){require_once __DIR__.'/_pabili_catalog.php';if(ayooSoPublicReady($pdo)){$q=$pdo->prepare('SELECT * FROM orders WHERE id=?');$q->execute([$orderId]);$order=$q->fetch(PDO::FETCH_ASSOC);if($order)ayooPcBindOrder($pdo,$order);}return;}
 $q=$pdo->prepare('SELECT o.*,v.business_name,v.address store_address,v.latitude,v.longitude FROM orders o JOIN vendors v ON v.id=o.vendor_id WHERE o.id=?');$q->execute([$orderId]);$o=$q->fetch(PDO::FETCH_ASSOC);
 $mode=ayooSpAssertCheckout($pdo,(int)$o['vendor_id'],(string)$o['payment_method'],(string)$o['fulfillment_method']);
 require_once __DIR__.'/_pabili_catalog.php';ayooPcBindOrder($pdo,$o);
 // Called only for NEW orders inside their creation transaction. Never resnapshot existing orders.
 $pdo->prepare('UPDATE orders SET fulfillment_mode=? WHERE id=?')->execute([$mode,$orderId]);if($mode!=='smart_pabili')return;
 $pref=(string)($input['replacement_preference']??'ask_first');if(!in_array($pref,['ask_first','remove_unavailable','preapproved'],true))throw new RuntimeException('Invalid replacement preference.');
 $alternatives=$input['preapproved_alternatives']??[];if(is_array($alternatives))$alternatives=ayooSoAlternativeKeys($pdo,$orderId,$alternatives);if(!is_array($alternatives)||strlen(json_encode($alternatives))>20000)throw new RuntimeException('Invalid alternatives.');
 if($pref==='preapproved'&&!$alternatives)throw new RuntimeException('Add explicit alternatives with quantity and maximum price limits.');
 foreach($alternatives as $productId=>$alt){if(!is_numeric($productId)||!is_array($alt)||trim((string)($alt['name']??''))===''||(int)($alt['quantity']??0)<1||(int)$alt['quantity']>99||ayooSpCents($alt['max_total']??null)<1)throw new RuntimeException('Each pre-approved alternative needs a product, name, quantity and maximum line price.');}
 $bufferPct=$input['price_increase_limit_pct']??20;if(!is_numeric($bufferPct)||(float)$bufferPct<0||(float)$bufferPct>100)throw new RuntimeException('Price approval limit must be between 0% and 100%.');$bufferPct=round((float)$bufferPct,2);
 $estimated=ayooSpCents($o['subtotal']);$total=ayooSpCents($o['total']);$handling=max(0,$total-$estimated-ayooSpCents($o['delivery_fee'])-ayooSpCents($o['tip_amount']));
 $approved=(int)ceil($estimated*(100+$bufferPct)/100);
 $pdo->prepare('INSERT INTO ayoo_sp_orders(order_id,store_snapshot,preference,alternatives_json,estimated_cents,approved_cents,handling_cents,original_total_cents) VALUES(?,?,?,?,?,?,?,?)')->execute([$orderId,json_encode(['vendor_id'=>(int)$o['vendor_id'],'name'=>$o['business_name'],'address'=>$o['store_address'],'latitude'=>$o['latitude'],'longitude'=>$o['longitude'],'price_kind'=>'estimated','price_increase_limit_pct'=>$bufferPct,'estimated_cents'=>$estimated,'approved_ceiling_cents'=>$approved],JSON_THROW_ON_ERROR),$pref,json_encode($alternatives,JSON_THROW_ON_ERROR),$estimated,$approved,$handling,$total]);
 if(!ayooSpV3Ready($pdo)&&!ayooSpTestEnabled($pdo)&&ayooSpOperationalEnabled($pdo)){
  $settings=ayooSpOperationalSettings($pdo);
  $pdo->prepare("UPDATE ayoo_sp_orders SET execution_mode='operational',financial_state='awaiting_purchase',collected_cents=?,developer_share_bp=? WHERE order_id=?")->execute([$o['payment_method']==='wallet'&&$o['payment_status']==='paid'?$total:0,(int)$settings['developer_share_bp'],$orderId]);
 }
 $q=$pdo->prepare('SELECT * FROM order_items WHERE order_id=? ORDER BY id');$q->execute([$orderId]);
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $item){$pid=$item['product_id']!==null?(int)$item['product_id']:null;$item['image_url']=null;if($pid!==null){$photo=$pdo->prepare('SELECT image_url FROM products WHERE id=?');$photo->execute([$pid]);$item['image_url']=$photo->fetchColumn()?:null;}
  $lineOriginal=ayooSpCents($item['line_total']);$lineApproved=(int)ceil($lineOriginal*(100+$bufferPct)/100);
  $item['price_kind']='estimated';$item['price_increase_limit_pct']=$bufferPct;
  $pdo->prepare('INSERT INTO ayoo_sp_items(order_item_id,order_id,product_id,snapshot_json,original_cents,approved_cents) VALUES(?,?,?,?,?,?)')->execute([(int)$item['id'],$orderId,$pid,json_encode($item,JSON_THROW_ON_ERROR),$lineOriginal,$lineApproved]);
 }
 $pdo->prepare('INSERT INTO ayoo_sp_purchase_funding(order_id,budget_cents) VALUES(?,?)')->execute([$orderId,$estimated]);
 if(ayooSpV3Ready($pdo))ayooSpV3Initialize($pdo,$o,$verifiedPayment);
 // New LIVE rider-funded COD only. No new payment or wallet movement.
 $fare=$serverQuote['vehicle_earnings_cents']??null;
 $incentive=$serverQuote['master_incentive']??null;
 if((is_array($fare)||is_array($incentive))&&ayooSpV3Ready($pdo)){
  $q=$pdo->prepare('SELECT store_snapshot,prepaid_provider_reference,developer_share_bp,secure_fee_cents FROM ayoo_sp_orders WHERE order_id=? FOR UPDATE');$q->execute([$orderId]);$saved=$q->fetch(PDO::FETCH_ASSOC);
  if($saved&&ayooSpV3LiveCashCodOrder(array_merge($o,$saved))){
   $snapshot=json_decode($saved['store_snapshot'],true,512,JSON_THROW_ON_ERROR);
   $tip=ayooSpCents($o['tip_amount']);$fee=ayooSpCents($o['delivery_fee']);
   $legacy=ayooSpCents($o['rider_earning']);
   if(!is_array($fare))$fare=['bicycle'=>$legacy-$tip,'motorcycle'=>$legacy-$tip];
   foreach(['bicycle','motorcycle'] as $type)if(!isset($fare[$type])||!is_int($fare[$type])||$fare[$type]<0||$fare[$type]>$fee)throw new RuntimeException('Invalid vehicle fare snapshot.');
   $locked=['bicycle_cents'=>$fare['bicycle']+$tip,'motorcycle_cents'=>$fare['motorcycle']+$tip,'legacy_cents'=>$legacy];
   if(is_array($incentive)){
    // Actual checkout consideration, not estimated markup or future income.
    $fundedSpread=$total-$estimated-$tip;
    if($fundedSpread<$fee)throw new RuntimeException('Checkout promotion exceeds the available assisted-purchase service fee. Refresh the cart.');
    $reserve=max(0,(int)($serverQuote['master_reserve_cents']??0))+max(0,(int)$saved['secure_fee_cents']);
    $share=max(0,min(10000,(int)$saved['developer_share_bp']));
    $grossRequired=$share===10000?($reserve>0?$fundedSpread+1:0):(int)ceil($reserve*10000/(10000-$share));
    $maxRider=$tip+min($fee,$fundedSpread-$grossRequired);
    if($maxRider<max($locked['bicycle_cents'],$locked['motorcycle_cents'],$locked['legacy_cents']))throw new RuntimeException('Checkout pricing cannot cover rider pay and the configured AYOO reserve. Contact AYOO Support.');
    $locked['incentive']=[
      'included_pickup_meters'=>(int)round($incentive['included_pickup_km']*1000),
      'pickup_per_km_cents'=>(int)round($incentive['pickup_per_km']*100),
      'shopping_cents'=>(int)round($incentive['shopping_base']*100),
      'max_bonus_cents'=>(int)round($incentive['max_bonus']*100),
      'max_rider_cents'=>$maxRider,
    ];
   }
   $snapshot['vehicle_fare_v1']=$locked;
   $pdo->prepare('UPDATE ayoo_sp_orders SET store_snapshot=? WHERE order_id=?')->execute([json_encode($snapshot,JSON_THROW_ON_ERROR),$orderId]);
   // Conservative exposure until the assigned rider fare is locked.
   $pdo->prepare('UPDATE orders SET rider_earning=? WHERE id=?')->execute([min($locked['bicycle_cents'],$locked['motorcycle_cents'],$locked['legacy_cents'])/100,$orderId]);
  }
 }
 if(ayooSpOperationalOrder($pdo,$orderId)&&!ayooSpV3Order($pdo,$orderId))$pdo->prepare("UPDATE ayoo_sp_purchase_funding SET state='awaiting_advance' WHERE order_id=?")->execute([$orderId]);
 require_once __DIR__.'/_customer_push.php';
 ayooPushEvent($pdo,(int)$o['customer_id'],'sp:'.$orderId.':placed','ORDER_UPDATE','AYOO is finding a rider','Shop & Deliver order placed. No vendor acceptance is required.','order_updates',$orderId);
 // Canonical dispatchable status means waiting for a rider, never simulated vendor acceptance.
 $pdo->prepare("UPDATE orders SET status='ready_for_pickup',platform_commission_rate=0,platform_commission=0 WHERE id=?")->execute([$orderId]);
 if(ayooPabiliFlowReady($pdo))ayooPabiliFlowEnsure($pdo,$orderId);
 $pdo->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'ready_for_pickup',?,'Shop & Deliver: finding a funded rider; no vendor acceptance required.')")->execute([$orderId,(int)$o['customer_id']]);
}
function ayooSpCheckoutClaim(PDO $pdo,int $customerId,array $input):?array {
 if(!ayooSpReady($pdo))return null;
 $key=(string)($input['request_key']??'');if(!preg_match('/^[A-Za-z0-9_-]{16,100}$/D',$key))return null;
 $canonical=$input;foreach(['customer_latitude','customer_longitude','customer_location_at','test_delivery_pin_fallback','checkout_request_id'] as $keyToIgnore)unset($canonical[$keyToIgnore]);
 $hash=hash('sha256',json_encode($canonical,JSON_THROW_ON_ERROR));
 $q=$pdo->prepare('INSERT IGNORE INTO ayoo_sp_checkout_requests(customer_id,request_key,request_hash) VALUES(?,?,?)');$q->execute([$customerId,$key,$hash]);
 if($q->rowCount()===1)return null;
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_checkout_requests WHERE customer_id=? AND request_key=? FOR UPDATE');$q->execute([$customerId,$key]);$r=$q->fetch(PDO::FETCH_ASSOC);
 if(!hash_equals($r['request_hash'],$hash))throw new RuntimeException('Checkout request key belongs to a different cart.');
 if(!$r['response_json'])throw new RuntimeException('Checkout is still processing.');return json_decode($r['response_json'],true,512,JSON_THROW_ON_ERROR);
}
function ayooSpCheckoutSave(PDO $pdo,int $customerId,array $input,array $response):void {
 if(!ayooSpReady($pdo))return;
 $pdo->prepare('UPDATE ayoo_sp_checkout_requests SET response_json=? WHERE customer_id=? AND request_key=?')->execute([json_encode($response,JSON_THROW_ON_ERROR),$customerId,(string)($input['request_key']??'')]);
}
function ayooSpRequireRequestKey(array $input):void {
 if(!preg_match('/^[A-Za-z0-9_-]{16,100}$/D',(string)($input['request_key']??'')))throw new RuntimeException('Checkout requires a persistent request key. Update the app and retry.');
}
function ayooSpTestCodConfirm(PDO $pdo,int $orderId,string $party,int $userId,?int $amount=null):void {
 if(!$pdo->inTransaction())throw new LogicException('COD confirmation requires a locked transaction.');
 if(ayooSpV3Order($pdo,$orderId)){
  if(!ayooSpSandboxCodOrder($pdo,$orderId)){
   if($party!=='customer')throw new RuntimeException('V3 Model 2 COD remains disabled outside the isolated TEST workflow.');
   $q=$pdo->prepare('SELECT customer_id FROM orders WHERE id=? AND status=\'delivered\' FOR UPDATE');$q->execute([$orderId]);if((int)$q->fetchColumn()!==$userId||!ayooSpV3HasProof($pdo,$orderId,'dropoff_package'))throw new RuntimeException('Owning customer and drop-off proof required.');
   $pdo->prepare('UPDATE ayoo_sp_orders SET customer_received_at_utc=COALESCE(customer_received_at_utc,UTC_TIMESTAMP(6)) WHERE order_id=?')->execute([$orderId]);ayooSpV3Settle($pdo,$orderId);return;
  }
  $q=$pdo->prepare("SELECT o.customer_id,o.rider_id,o.status,o.payment_method,s.final_total_cents,s.actual_cents,s.estimated_cents,s.original_total_cents,s.customer_received_at_utc,s.rider_cod_confirmed_at_utc FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE o.id=? FOR UPDATE");$q->execute([$orderId]);$o=$q->fetch(PDO::FETCH_ASSOC);
  if(!$o||$o['status']!=='delivered'||$o['payment_method']!=='cod'||!ayooSpV3HasProof($pdo,$orderId,'dropoff_package'))throw new RuntimeException('Delivered TEST COD order and drop-off proof required.');
  $final=(int)($o['final_total_cents']??0);if($final<1)throw new RuntimeException('Final TEST COD amount is unavailable.');
  if($party==='customer'){
   if((int)$o['customer_id']!==$userId)throw new RuntimeException('Owning customer confirmation required.');
   $pdo->prepare('UPDATE ayoo_sp_orders SET customer_received_at_utc=COALESCE(customer_received_at_utc,UTC_TIMESTAMP(6)) WHERE order_id=?')->execute([$orderId]);
  }elseif($party==='rider'){
    $expected=(int)$o['original_total_cents']+(int)$o['actual_cents']-(int)$o['estimated_cents'];
    if($o['actual_cents']===null||$expected<1||$final!==$expected)
      throw new RuntimeException('COD pricing mismatch: do not collect extra cash. Ask AYOO Admin to reconcile this order.');
   $q=$pdo->prepare('SELECT user_id FROM riders WHERE id=?');$q->execute([(int)$o['rider_id']]);if((int)$q->fetchColumn()!==$userId||$amount!==$final)throw new RuntimeException('Assigned rider and exact final TEST COD amount required.');
   require_once __DIR__.'/_phase5_cod.php';$ob=$pdo->prepare("SELECT approved_amount,state FROM ayoo_phase5_cod_obligations WHERE service='order' AND service_id=? AND rider_id=? FOR UPDATE");$ob->execute([$orderId,(int)$o['rider_id']]);$reserve=$ob->fetch(PDO::FETCH_ASSOC);if(!$reserve)throw new RuntimeException('TEST COD allocation reservation is missing.');
   $reserved=ayooP5Money($reserve['approved_amount']);if($reserve['state']==='reserved'&&$final<$reserved)ayooP5AdjustReserved($pdo,'order',$orderId,(int)$o['rider_id'],$final/100,$userId);
   if($reserve['state']==='reserved')ayooP5Collect($pdo,'order',$orderId,(int)$o['rider_id'],$userId,$final/100);elseif(!in_array($reserve['state'],['collected','partial','settled'],true))throw new RuntimeException('TEST COD allocation requires review.');
   $pdo->prepare("UPDATE orders SET payment_status='paid' WHERE id=?")->execute([$orderId]);$pdo->prepare('UPDATE ayoo_sp_orders SET rider_cod_confirmed_at_utc=COALESCE(rider_cod_confirmed_at_utc,UTC_TIMESTAMP(6)),collected_cents=? WHERE order_id=?')->execute([$final,$orderId]);
  }else throw new RuntimeException('Invalid TEST COD confirmation.');
  $pdo->prepare("UPDATE ayoo_sp_orders SET state='completed',secure_state='TEST_RECONCILED',financial_state='test_reconciled',settled_at_utc=COALESCE(settled_at_utc,UTC_TIMESTAMP(6)) WHERE order_id=? AND customer_received_at_utc IS NOT NULL AND rider_cod_confirmed_at_utc IS NOT NULL")->execute([$orderId]);return;
 }
 if(ayooSpOperationalOrder($pdo,$orderId)){ayooSpOperationalConfirm($pdo,$orderId,$party,$userId,$amount);return;}
 if(!ayooSpTestEnabled($pdo))throw new RuntimeException('Live purchasing settlement is disabled.');
 $q=$pdo->prepare("SELECT o.*,s.final_total_cents,s.financial_state FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE o.id=? AND o.fulfillment_mode='smart_pabili' FOR UPDATE");$q->execute([$orderId]);$o=$q->fetch(PDO::FETCH_ASSOC);
 if(!$o||$o['status']!=='delivered'||$o['financial_state']!=='test_reconciled')throw new RuntimeException('TEST purchase reconciliation and delivery are required.');
 if($party==='customer'){
  if((int)$o['customer_id']!==$userId)throw new RuntimeException('Customer confirmation required.');
  $pdo->prepare('UPDATE ayoo_sp_orders SET updated_at_utc=UTC_TIMESTAMP(6),customer_received_at_utc=COALESCE(customer_received_at_utc,UTC_TIMESTAMP(6)) WHERE order_id=?')->execute([$orderId]);
 }elseif($party==='rider'){
  $q=$pdo->prepare('SELECT user_id FROM riders WHERE id=?');$q->execute([(int)$o['rider_id']]);
  if((int)$q->fetchColumn()!==$userId||$amount!==(int)$o['final_total_cents'])throw new RuntimeException('Assigned rider and exact final COD amount required.');
  $pdo->prepare('UPDATE ayoo_sp_orders SET updated_at_utc=UTC_TIMESTAMP(6),rider_cod_confirmed_at_utc=COALESCE(rider_cod_confirmed_at_utc,UTC_TIMESTAMP(6)) WHERE order_id=?')->execute([$orderId]);
 }else throw new RuntimeException('Invalid confirmation.');
 $pdo->prepare("UPDATE orders o JOIN ayoo_sp_orders s ON s.order_id=o.id SET o.payment_status='paid',s.state='completed' WHERE o.id=? AND s.rider_cod_confirmed_at_utc IS NOT NULL AND s.customer_received_at_utc IS NOT NULL AND s.financial_state='test_reconciled'")->execute([$orderId]);
 // This is test evidence only. No legacy COD reserve, customer charge, rider credit, vendor payout or developer revenue is posted.
}
function ayooSpDispatchEligible(PDO $pdo,array $booking,int $riderId):void {
 if(($booking['service']??'')!=='order'||!ayooSpIsOrder($pdo,(int)$booking['id']))return;
 if(ayooSpV3Order($pdo,(int)$booking['id'])){
   if(ayooSpSandboxOrder($pdo,(int)$booking['id'])&&(!ayooSpSandboxEnabled($pdo)||(int)ayooSpSandboxConfig($pdo)['rider_id']!==$riderId))throw new RuntimeException('Online TEST shopping is reserved for its configured QA rider.');
  $sandboxCod=ayooSpSandboxCodOrder($pdo,(int)$booking['id']);
  $q=$pdo->prepare("SELECT o.payment_method,o.payment_status,o.financial_livemode,o.vendor_id,o.subtotal,s.prepaid_provider_reference,s.prepaid_verified_at_utc,f.state funding_state FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id JOIN ayoo_sp_purchase_funding f ON f.order_id=o.id WHERE o.id=?");$q->execute([(int)$booking['id']]);$cashOrder=$q->fetch(PDO::FETCH_ASSOC)?:[];
  $instapayOrder=ayooSpV3LiveInstapayCodOrder($cashOrder);
  $liveInstapay=$instapayOrder&&$cashOrder['funding_state']==='company_fund_reserved'
    &&ayooSpV3LiveCodPilot($pdo,$cashOrder+['rider_id'=>$riderId]);
  $cashDispatch=($cashOrder['funding_state']??'')==='awaiting_advance' && ayooSpV3CashCheckoutReady($pdo,(int)($cashOrder['vendor_id']??0),ayooSpCents($cashOrder['subtotal']??'0'),ayooSpV3LiveCashCodOrder($cashOrder))
    && (ayooSpV3LiveCashCodOrder($cashOrder) || (($cashOrder['payment_method']??'')!=='cod' && ($cashOrder['payment_status']??'')==='paid' && !empty($cashOrder['prepaid_verified_at_utc'])));
  if(!$cashDispatch){
   $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_reservations r JOIN ayoo_sp_orders s ON s.order_id=r.order_id WHERE r.order_id=? AND r.state='held' AND (s.prepaid_verified_at_utc IS NOT NULL OR ?=1)");$q->execute([(int)$booking['id'],($sandboxCod||$liveInstapay)?1:0]);
   if(!$q->fetchColumn()){
    $reason='verified_customer_payment_or_test_cod_and_purchase_fund_required';
    if(!$cashOrder)$reason='pabili_funding_record_missing';
    elseif(ayooSpV3LiveCashCodOrder($cashOrder)){
     $reason=($cashOrder['funding_state']??'')!=='awaiting_advance'
      ?'pabili_funding_state_unready'
      :(ayooSpV3CashCheckoutBlock($pdo,(int)$cashOrder['vendor_id'],ayooSpCents($cashOrder['subtotal']),true)??$reason);
    }
    throw new RuntimeException(ayooSpV3DispatchBlockMessage($reason));
   }
  }
  if(ayooSmartDispatchActiveJob($pdo,$riderId)||ayooSmartDispatchHasQueue($pdo,$riderId))throw new RuntimeException('shopping_requires_idle_rider');
  if(ayooSpCatalogTestOrder($pdo,(int)$booking['id']))ayooSpCatalogTestRiderSession($pdo,$riderId);
  elseif(!$liveInstapay){
   // An ordinary rider-funded LIVE COD may proceed without a device record.
   $q=$pdo->prepare("SELECT status FROM ayoo_sp_v3_devices WHERE rider_id=?");$q->execute([$riderId]);$deviceStatus=$q->fetchColumn();
   if($deviceStatus!=='approved'&&!($deviceStatus===false&&$cashDispatch&&ayooSpV3LiveCashCodOrder($cashOrder)))throw new RuntimeException(ayooSpV3DispatchBlockMessage('approved_purchase_device_required'));
  }return;
 }
 $operational=ayooSpOperationalOrder($pdo,(int)$booking['id']);
 if(!$operational&&!ayooSpTestEnabled($pdo))throw new RuntimeException('purchase_funding_not_operational');
 if(ayooSmartDispatchActiveJob($pdo,$riderId)||ayooSmartDispatchHasQueue($pdo,$riderId))throw new RuntimeException('shopping_requires_idle_rider');
 if($operational){$q=$pdo->prepare('SELECT c.limit_cents test_limit_cents,f.budget_cents FROM ayoo_sp_operational_rider_limits c JOIN ayoo_sp_purchase_funding f ON f.order_id=? WHERE c.rider_id=? AND c.livemode=? AND c.enabled=1');$q->execute([(int)$booking['id'],$riderId,ayooFinancialLivemode()]);}
 else{$q=$pdo->prepare('SELECT c.test_limit_cents,f.budget_cents FROM ayoo_sp_rider_capacity c JOIN ayoo_sp_purchase_funding f ON f.order_id=? WHERE c.rider_id=? AND c.enabled=1');$q->execute([(int)$booking['id'],$riderId]);}$r=$q->fetch(PDO::FETCH_ASSOC);
 if(!$r||(int)$r['test_limit_cents']<(int)$r['budget_cents'])throw new RuntimeException('insufficient_verified_test_purchase_capacity');
}
