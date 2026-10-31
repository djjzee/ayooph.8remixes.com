<?php
declare(strict_types=1);
/** Explicitly installed branch-scoped checkout simulation. Never eligible in LIVE. */
function ayooSpCatalogTestReady(PDO $pdo):bool {
 try{return (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('ayoo_sp_catalog_test_branches','ayoo_sp_catalog_test_orders')")->fetchColumn()===2;}catch(PDOException $e){return false;}
}
function ayooSpCatalogTestCheckout(PDO $pdo,int $vendor):bool {
 if(!ayooPaymentIsTest()||ayooFinancialLivemode()!==0||$vendor<1||!ayooSpCatalogTestReady($pdo))return false;
 $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_catalog_test_branches t JOIN ayoo_so_branches b ON b.vendor_id=t.vendor_id JOIN ayoo_so_brands br ON br.brand_slug=b.brand_slug WHERE t.vendor_id=? AND t.enabled=1 AND b.model='smart_pabili' AND b.status IN('draft','inactive','active') AND br.status='active'");$q->execute([$vendor]);return (bool)$q->fetchColumn();
}
function ayooSpCatalogTestOrder(PDO $pdo,int $order):bool {
 if(!ayooPaymentIsTest()||ayooFinancialLivemode()!==0||!ayooSpCatalogTestReady($pdo))return false;
 $q=$pdo->prepare('SELECT 1 FROM ayoo_sp_catalog_test_orders t JOIN orders o ON o.id=t.order_id WHERE t.order_id=? AND o.financial_livemode=0');$q->execute([$order]);return (bool)$q->fetchColumn();
}
/** A simulation uses the rider's existing single-phone session, not LIVE funding approval. */
function ayooSpCatalogTestRiderSession(PDO $pdo,int $rider):array {
 $q=$pdo->prepare("SELECT s.token_id,t.token_hash FROM ayoo_rider_online_sessions s JOIN riders r ON r.id=s.rider_id JOIN users u ON u.id=r.user_id AND u.status='active' AND u.role='rider' JOIN api_tokens t ON t.id=s.token_id AND t.user_id=r.user_id AND t.expires_at>NOW() WHERE s.rider_id=? AND r.online_status IN('online','busy')");$q->execute([$rider]);$session=$q->fetch(PDO::FETCH_ASSOC);
 if(!$session)throw new RuntimeException('rider_session_required: Rider must go online again on the active phone.');return $session;
}
/** Bind TEST evidence to the assigned rider's authenticated active phone without approving LIVE outflows. */
function ayooSpCatalogTestDevice(PDO $pdo,array $order,string $device):void {
 if(!$pdo->inTransaction()||!ayooSpCatalogTestOrder($pdo,(int)$order['id'])||!preg_match('/^[a-f0-9]{64}$/D',$device))throw new RuntimeException('test_device_required: Valid TEST-order device code required.');
 $session=ayooSpCatalogTestRiderSession($pdo,(int)$order['rider_id']);
 $raw=function_exists('ayooBearerToken')?ayooBearerToken():null;
 if($raw!==null&&!hash_equals((string)$session['token_hash'],hash('sha256',$raw))){
  // The assigned, authenticated Rider app is authoritative for this isolated
  // TEST order. Repair stale ownership instead of showing a device-conflict
  // message that the rider cannot act on while a delivery is already Busy.
  $q=$pdo->prepare('SELECT t.id FROM api_tokens t JOIN riders r ON r.user_id=t.user_id WHERE r.id=? AND t.token_hash=? AND t.expires_at>NOW() FOR UPDATE');
  $q->execute([(int)$order['rider_id'],hash('sha256',$raw)]);$currentToken=(int)$q->fetchColumn();
  if(!$currentToken)throw new RuntimeException('rider_session_required: Refresh the active delivery.');
  ayooRiderActivateSession($pdo,(int)$order['rider_id'],$currentToken,true);
  $session=ayooSpCatalogTestRiderSession($pdo,(int)$order['rider_id']);
 }
 $q=$pdo->prepare('SELECT store_snapshot FROM ayoo_sp_orders WHERE order_id=? FOR UPDATE');$q->execute([(int)$order['id']]);$snapshot=json_decode((string)$q->fetchColumn(),true,512,JSON_THROW_ON_ERROR);if(!is_array($snapshot))throw new RuntimeException('TEST order snapshot missing.');
 $bound=$snapshot['_catalog_test_device']??null;
 if(is_array($bound)&&(int)($bound['token_id']??0)===(int)$session['token_id']&&(int)($bound['rider_id']??0)===(int)$order['rider_id']){
  if(!hash_equals((string)($bound['device_hash']??''),$device))throw new RuntimeException('test_device_changed: TEST order is bound to another phone.');return;
 }
 // Background workers can validate an existing binding but cannot create/rebind it.
 if($raw===null)throw new RuntimeException('test_device_required: Scan using the assigned rider app first.');
 $snapshot['_catalog_test_device']=['rider_id'=>(int)$order['rider_id'],'token_id'=>(int)$session['token_id'],'device_hash'=>$device];
 $pdo->prepare('UPDATE ayoo_sp_orders SET store_snapshot=? WHERE order_id=?')->execute([json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),(int)$order['id']]);
}
function ayooSpCatalogTestReserve(PDO $pdo,int $order,int $amount):void {
 if(!$pdo->inTransaction()||!ayooSpCatalogTestOrder($pdo,$order)||$amount<1)throw new RuntimeException('Active TEST catalog order required.');
 $q=$pdo->prepare('SELECT t.purchase_cap_cents FROM ayoo_sp_catalog_test_branches t JOIN orders o ON o.vendor_id=t.vendor_id WHERE o.id=? AND t.enabled=1 FOR UPDATE');$q->execute([$order]);$cap=(int)$q->fetchColumn();
 if($cap<1||$amount>$cap)throw new RuntimeException('This estimate exceeds the TEST purchase limit.');
 require_once __DIR__.'/_smart_pabili_test_fund.php';
 // The same locked Sandbox Purchase Fund applies to catalog TEST simulations.
 // Only the reservation increase consumes additional virtual buying power.
 $budget=ayooSpTestFundAvailable($pdo);
 $q=$pdo->prepare('SELECT state,amount_cents,fee_cents FROM ayoo_sp_v3_reservations WHERE order_id=? FOR UPDATE');$q->execute([$order]);$existing=$q->fetch(PDO::FETCH_ASSOC);
 if($existing && $existing['state']!=='held')throw new RuntimeException('Purchase already submitted; reconcile it first.');
 $increase=$amount-($existing?(int)$existing['amount_cents']+(int)$existing['fee_cents']:0);
 if($budget['shortfall_cents']>0 || $increase>$budget['available_cents'])
     throw new RuntimeException('Sandbox Purchase Fund insufficient. Adjust virtual funds in Admin → Sandbox / Live.');
 $pdo->prepare("INSERT INTO ayoo_sp_v3_reservations(order_id,livemode,amount_cents,fee_cents) VALUES(?,0,?,0) ON DUPLICATE KEY UPDATE amount_cents=VALUES(amount_cents),updated_at_utc=UTC_TIMESTAMP(6)")->execute([$order,$amount]);
}
function ayooSpCatalogTestInitialize(PDO $pdo,array $o,array $evidence):void {
 if(!$pdo->inTransaction()||!ayooSpCatalogTestCheckout($pdo,(int)$o['vendor_id'])||(int)$o['financial_livemode']!==0)throw new RuntimeException('TEST catalog checkout required.');
 $method=$o['payment_method'];$id=(int)$o['id'];
 if($method==='cod'){
  require_once __DIR__.'/_service_policy.php';
  if(ayooCustomerIdentityStatus($pdo,(int)$o['customer_id'])!=='approved')throw new RuntimeException('Verify your account to use COD.');
 }elseif($method==='wallet'){
  if($o['payment_status']!=='paid')throw new RuntimeException('AYOO Pay payment must be completed.');
 }else{
  if($o['payment_status']!=='paid'||empty($evidence['server_verified'])||(int)($evidence['livemode']??-1)!==0||trim((string)($evidence['reference']??''))==='')throw new RuntimeException('A successful server-verified PayMongo TEST payment is required.');
  ayooWalletPost($pdo,'sp:v3:prepaid:'.$id,['system:sp_customer_provider_pending'=>-ayooSpCents($o['total']),'system:escrow'=>ayooSpCents($o['total'])],'TEST catalog customer payment');
 }
 $pdo->prepare('INSERT INTO ayoo_sp_catalog_test_orders(order_id) VALUES(?)')->execute([$id]);
 $contract=ayooSpOperationalSettings($pdo);
 $pdo->prepare("UPDATE ayoo_sp_orders SET execution_mode='secure_v3',secure_state=?,prepaid_provider_reference=?,prepaid_verified_at_utc=?,collected_cents=?,developer_share_bp=?,financial_state='purchase_reserved' WHERE order_id=?")->execute([$method==='cod'?'TEST_COD_AUTHORIZED':'CUSTOMER_FUNDED','catalog-test:'.($evidence['reference']??$method),$method==='cod'?null:gmdate('Y-m-d H:i:s'),$method==='cod'?0:ayooSpCents($o['total']),(int)($contract['developer_share_bp']??0),$id]);
 ayooSpCatalogTestReserve($pdo,$id,ayooSpCents($o['subtotal']));
 $pdo->prepare("UPDATE ayoo_sp_purchase_funding SET state='company_fund_reserved' WHERE order_id=?")->execute([$id]);
}
