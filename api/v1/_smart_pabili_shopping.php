<?php
declare(strict_types=1);
require_once __DIR__.'/_smart_pabili.php';
require_once __DIR__.'/_smart_pabili_prepaid_adjustment.php';
require_once __DIR__.'/_customer_push.php';
require_once __DIR__.'/_rider_push.php';
require_once dirname(__DIR__,2).'/admin/_operations_monitor.php';

function ayooSpAdminAlert(PDO $pdo,string $type,int $orderId,string $message,string $category='order'):void {
 // Reuse the existing Admin in-app alert pipeline; the operations page remains a fallback on older installations.
 foreach(['ayoo_operational_alerts','ayoo_operational_alert_history','ayoo_operational_alert_notifications'] as $table)if(!opsTable($pdo,$table)){error_log('[AYOO shopping alert] '.$message);return;}
 opsUpsert($pdo,'smart_pabili_'.$type,$category,'warning','order',$orderId,$message,['shopping_order_id'=>$orderId,'test_only'=>!ayooSpOperationalOrder($pdo,$orderId)||ayooFinancialLivemode()===0]);
}

/** Keep future branch estimates aligned with a rider-confirmed shelf/cashier price. */
function ayooSpSyncCatalogPrice(PDO $pdo,array $order,array $item,int $lineCents):void {
 $productId=(int)($item['product_id']??0);$snapshot=json_decode((string)($item['snapshot_json']??'{}'),true)?:[];
 $quantity=max(1,(int)($snapshot['quantity']??1));$unitCents=(int)round($lineCents/$quantity);
 if($productId<1||$unitCents<1)return;
 $pdo->prepare('UPDATE products SET price=?,base_price_minor=?,promo_price=NULL,catalog_version=catalog_version+1 WHERE id=? AND vendor_id=?')->execute([$unitCents/100,$unitCents,$productId,(int)$order['vendor_id']]);
 try{
  $pdo->prepare("UPDATE ayoo_pabili_catalog_items SET estimate_cents=?,source_kind='rider_verified',source_seen_at=UTC_TIMESTAMP(),revision=revision+1 WHERE product_id=?")->execute([$unitCents,$productId]);
 }catch(PDOException $ignored){/* Older non-Pabili installations have no estimate table. */}
}

function ayooSpNotify(PDO $pdo,array $o,string $key,string $message):void {
 ayooPushEvent($pdo,(int)$o['customer_id'],'sp:'.$o['id'].':'.$key,'ORDER_UPDATE','AYOO Shop & Deliver',$message,'order_updates',(int)$o['id'],empty($o['rider_id'])?null:(int)$o['rider_id']);
 if(!empty($o['rider_id'])){$q=$pdo->prepare('SELECT user_id FROM riders WHERE id=?');$q->execute([(int)$o['rider_id']]);$uid=(int)$q->fetchColumn();
  ayooRiderPushEvent($pdo,$uid,(int)$o['rider_id'],'sp:'.$o['id'].':'.$key,'ORDER_UPDATE','Shop & Deliver update',$message,'booking_updates','order',(int)$o['id']);
 }
}
function ayooSpExpire(PDO $pdo,array $o):void {
 $q=$pdo->prepare("SELECT * FROM ayoo_sp_requests WHERE order_id=? AND status='pending' AND expires_at_utc<=UTC_TIMESTAMP(6) FOR UPDATE");$q->execute([(int)$o['id']]);
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
  $pdo->prepare("UPDATE ayoo_sp_requests SET status='expired',decided_at_utc=UTC_TIMESTAMP(6) WHERE id=? AND status='pending'")->execute([(int)$r['id']]);
  $pdo->prepare("UPDATE ayoo_sp_orders SET updated_at_utc=UTC_TIMESTAMP(6),state='admin_review',version=version+1 WHERE order_id=?")->execute([(int)$o['id']]);
  if($r['order_item_id'])$pdo->prepare("UPDATE ayoo_sp_items SET status='unavailable',version=version+1 WHERE order_item_id=? AND status='replacement_pending'")->execute([(int)$r['order_item_id']]);
  ayooSpNotify($pdo,$o,'expired:'.$r['id'],'Approval expired. AYOO must review this purchase; no unauthorized substitute will be purchased.');
  ayooSpAdminAlert($pdo,'approval_timeout',(int)$o['id'],'Customer approval timed out. Review the Shop & Deliver order before any purchase.');
 }
 if(ayooPabiliFlowReady($pdo)){ayooPabiliMaintain($pdo,(int)$o['id']);return;}
 // A failed match becomes a visible review queue instead of pretending a rider was assigned.
 $pdo->prepare("UPDATE ayoo_sp_orders SET updated_at_utc=UTC_TIMESTAMP(6),state='dispatch_timeout',version=version+1 WHERE order_id=? AND state='finding_rider' AND created_at_utc<UTC_TIMESTAMP()-INTERVAL 10 MINUTE AND NOT EXISTS(SELECT 1 FROM orders WHERE id=? AND rider_id IS NOT NULL)")->execute([(int)$o['id'],(int)$o['id']]);
 $q=$pdo->prepare("SELECT state FROM ayoo_sp_orders WHERE order_id=?");$q->execute([(int)$o['id']]);$state=$q->fetchColumn();
 if($state==='dispatch_timeout')ayooSpAdminAlert($pdo,'unassigned',(int)$o['id'],'No eligible shopping rider has accepted within 10 minutes. Review or cancel before purchase.');
 if($state==='dispatch_timeout'&&empty($o['rider_id'])&&ayooSpOperationalOrder($pdo,(int)$o['id']))ayooSpCancelOperational($pdo,(int)$o['id'],0,'No eligible shopping rider accepted within 10 minutes; unpurchased order cancelled and AYOO Pay refunded.');
}
function ayooSpPayload(PDO $pdo,int $id,string $audience='customer'):?array {
 if(!ayooSpReady($pdo))return null;
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_orders WHERE order_id=?');$q->execute([$id]);$s=$q->fetch(PDO::FETCH_ASSOC);if(!$s)return null;
 if(function_exists('ayooPcReady')&&ayooPcReady($pdo)){$bound=$pdo->prepare('SELECT snapshot_json FROM ayoo_pabili_catalog_order_snapshots WHERE order_id=?');$bound->execute([$id]);$saved=$bound->fetchColumn();if($saved)$s['catalog_branch']=json_decode($saved,true);}
 $s['store']=json_decode($s['store_snapshot'],true);unset($s['store']['_catalog_test_device'],$s['store_snapshot'],$s['receipt_path']);
 $s['dispatch']=ayooPabiliFlowPayload($pdo,$id);
 $operational=in_array($s['execution_mode']??'isolated_test',['operational','secure_v3'],true);
 $s['disclosure']=AYOO_SP_DISCLOSURE;$s['live_purchasing_enabled']=$operational&&ayooFinancialLivemode()===1;$s['test_only']=!$operational||ayooFinancialLivemode()===0;
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_items WHERE order_id=? ORDER BY order_item_id');$q->execute([$id]);$s['items']=$q->fetchAll(PDO::FETCH_ASSOC);
 foreach($s['items'] as &$item){$item['original']=json_decode($item['snapshot_json'],true);$item['replacement']=$item['replacement_json']?json_decode($item['replacement_json'],true):null;unset($item['snapshot_json'],$item['replacement_json']);}unset($item);
 $q=$pdo->prepare('SELECT *,GREATEST(0,TIMESTAMPDIFF(SECOND,UTC_TIMESTAMP(6),expires_at_utc)) seconds_remaining FROM ayoo_sp_requests WHERE order_id=? ORDER BY id DESC');$q->execute([$id]);$s['requests']=$q->fetchAll(PDO::FETCH_ASSOC);
 foreach($s['requests'] as &$r){$r['proposal']=json_decode($r['proposal_json'],true);unset($r['proposal_json']);}unset($r);
 $q=$pdo->prepare('SELECT budget_cents,authorized_cents,actual_cents,unused_cents,state FROM ayoo_sp_purchase_funding WHERE order_id=?');$q->execute([$id]);$s['funding']=$q->fetch(PDO::FETCH_ASSOC);
 $s['funding_instructions']='TEST ONLY. No actual purchase funds are disbursed. Do not use personal money, earnings, withdrawals or COD allocation.';
 if($operational){
  $s['funding_instructions']=ayooFinancialLivemode()===1?'AYOO sends a separate bank/e-wallet purchase advance. Confirm only money you actually received. Purchase funds are not earnings or COD allocation. Return unused funds and remit collected COD separately; Finance verifies receipts and transfers before earnings are released.':'PAYMENT TEST MODE: practice the transfer confirmations with test references only. Do not transfer real money.';
  if($audience==='rider'){$q=$pdo->prepare('SELECT id,direction,amount_cents,channel,external_reference,state FROM ayoo_sp_fund_transfers WHERE order_id=? ORDER BY id');$q->execute([$id]);$s['transfers']=$q->fetchAll(PDO::FETCH_ASSOC);}
  $s['funding']['returned_cents']=ayooSpTransferred($pdo,$id,'return');$s['funding']['cod_remitted_cents']=ayooSpTransferred($pdo,$id,'cod_remittance');
 }
 if(($s['execution_mode']??'')==='secure_v3'){$secure=ayooSpV3Payload($pdo,$id,$audience);$s=array_replace($s,$secure);unset($s['transfers']);}
 if(function_exists('ayooSpV2Payload')){
  $q=$pdo->prepare('SELECT o.*,u.name customer_name FROM orders o JOIN users u ON u.id=o.customer_id WHERE o.id=?');$q->execute([$id]);$order=$q->fetch(PDO::FETCH_ASSOC);
  if($order){$s['customer']=['name'=>(string)$order['customer_name'],'delivery_address'=>(string)$order['delivery_address']];$s['payment_method']=(string)$order['payment_method'];$s['payment_status']=(string)$order['payment_status'];$s=array_replace($s,ayooSpV2Payload($pdo,$order,$s));}
 }
 unset($s['settlement_json'],$s['developer_share_bp'],$s['receipt_verified_by'],$s['receipt_verified_sha256'],$s['receipt_verified_cents'],$s['prepaid_provider_reference']);
 return $s;
}
function ayooSpRequest(PDO $pdo,array $o,?int $itemId,string $kind,array $proposal,int $actor):void {
 $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_requests WHERE order_id=? AND (order_item_id<=>?) AND status='pending'");$q->execute([(int)$o['id'],$itemId]);if($q->fetchColumn())throw new RuntimeException('An approval request is already pending.');
 $timeout=(int)ayooEnv('AYOO_SMART_PABILI_APPROVAL_SECONDS','300');$timeout=max(60,min(1800,$timeout));
 $pdo->prepare("INSERT INTO ayoo_sp_requests(order_id,order_item_id,kind,proposal_json,requested_by,expires_at_utc) VALUES(?,?,?,?,?,TIMESTAMPADD(SECOND,?,UTC_TIMESTAMP(6)))")->execute([(int)$o['id'],$itemId,$kind,json_encode($proposal,JSON_THROW_ON_ERROR),$actor,$timeout]);
 $rid=(int)$pdo->lastInsertId();
 $pdo->prepare("UPDATE ayoo_sp_orders SET updated_at_utc=UTC_TIMESTAMP(6),state='waiting_customer' WHERE order_id=?")->execute([(int)$o['id']]);
 ayooSpNotify($pdo,$o,'request:'.$rid,'Please review a '.$kind.' request in your active order.');
}
function ayooSpAssertResolved(array $items):int {
 $actual=0;foreach($items as $item){
  if(!in_array($item['status'],['found','replacement_approved','removed'],true))throw new RuntimeException('Resolve every shopping-list item before confirming purchase.');
  if($item['status']==='removed')continue;
  if($item['actual_cents']===null||(int)$item['actual_cents']>(int)$item['approved_cents'])throw new RuntimeException('Actual item prices must be explicitly approved before purchase.');
  $actual+=(int)$item['actual_cents'];
 }if($actual<=0)throw new RuntimeException('No purchasable items remain. Request controlled cancellation.');return $actual;
}
function ayooSpAction(PDO $pdo,array $o,array $user,array $in,bool $secureCommon=false):array {
 if(!$pdo->inTransaction())throw new LogicException('Shopping changes require the locked order transaction.');
 $secure=ayooSpV3Order($pdo,(int)$o['id']);if($secure&&!$secureCommon)return ayooSpV3Action($pdo,$o,$user,$in);
 $id=(int)$o['id'];$actor=(int)$user['id'];$role=(string)$user['role'];$action=(string)($in['action']??'');
 $operational=ayooSpOperationalOrder($pdo,$id);
 if(!$operational&&!ayooSpTestEnabled($pdo))throw new RuntimeException('Smart Pabili purchasing is disabled.');
 if($o['status']==='cancelled'||($o['status']==='delivered'&&!($operational&&$action==='transfer_return')))throw new RuntimeException('This order is closed.');
 ayooSpRequireRequestKey($in);
 $q=$pdo->prepare('SELECT details_json FROM ayoo_sp_events WHERE order_id=? AND actor_user_id=? AND request_key=?');$q->execute([$id,$actor,$in['request_key']]);$prior=$q->fetchColumn();if($prior){$event=json_decode($prior,true);if(($event['request_hash']??'')!==hash('sha256',json_encode($in,JSON_THROW_ON_ERROR)))throw new RuntimeException('Request key was reused for another action.');return ayooSpPayload($pdo,$id,$role);}
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_orders WHERE order_id=? FOR UPDATE');$q->execute([$id]);$s=$q->fetch(PDO::FETCH_ASSOC);if(!$s)throw new RuntimeException('Shopping record not found.');
 if($s['state']==='cancellation_review'&&!in_array($action,['cancel_review','transfer_return','confirm_advance'],true))throw new RuntimeException('AYOO is reviewing cancellation. Further shopping and approvals are paused.');
 if((int)($in['version']??0)!==(int)$s['version'])throw new RuntimeException('Shopping list changed. Refresh and retry.');
 $customer=$role==='customer'&&(int)$o['customer_id']===$actor;
 $rider=false;if($role==='rider'&&!empty($o['rider_id'])){$q=$pdo->prepare('SELECT user_id FROM riders WHERE id=?');$q->execute([(int)$o['rider_id']]);$rider=(int)$q->fetchColumn()===$actor;}
 if($action==='cancel_review'&&$customer){
  ayooPabiliCancel($pdo,$id,$actor,$actor,'Cancelled by customer.');
 }elseif($action==='decision'&&$customer){
  $q=$pdo->prepare("SELECT * FROM ayoo_sp_requests WHERE id=? AND order_id=? AND status='pending' AND expires_at_utc>UTC_TIMESTAMP(6) FOR UPDATE");$q->execute([(int)($in['approval_id']??0),$id]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)throw new RuntimeException('Request already answered or expired.');
  $decision=(string)($in['decision']??'');if(!in_array($decision,['approve','reject','remove'],true))throw new RuntimeException('Choose approve, reject or remove.');
  if($decision==='remove'&&!$r['order_item_id'])throw new RuntimeException('A total-price request cannot remove an item.');
  $p=json_decode($r['proposal_json'],true,512,JSON_THROW_ON_ERROR);
  if($r['kind']==='availability'&&$decision==='approve')throw new RuntimeException('Ask the rider for a specific replacement before approving; or remove the unavailable item.');
  $pdo->prepare('UPDATE ayoo_sp_requests SET status=?,decided_by=?,decided_at_utc=UTC_TIMESTAMP(6) WHERE id=?')->execute([$decision==='approve'?'approved':($decision==='remove'?'removed':'rejected'),$actor,(int)$r['id']]);
  if($r['kind']==='payment'&&$decision==='approve'){
   if(!$operational)throw new RuntimeException('Operational payment reconciliation required.');
   $q=$pdo->prepare('SELECT * FROM ayoo_sp_items WHERE order_id=?');$q->execute([$id]);
    $currentItems=$q->fetchAll(PDO::FETCH_ASSOC);
    $currentActual=$secure?ayooSpV2Actual($pdo,$id,$currentItems):ayooSpAssertResolved($currentItems);
    $currentHandling=$secure?ayooSpV2CheckoutHandling($o,$s):(int)$s['handling_cents'];
    $currentFinal=$currentActual+$currentHandling+ayooSpCents($o['delivery_fee'])+ayooSpCents($o['tip_amount']);
   if($currentFinal!==(int)$p['final_total_cents'])throw new RuntimeException('The proposed total changed. Ask the rider to request the current amount.');
   if($secure){ayooSpV3WalletCoverage($pdo,(int)$o['customer_id'],max(0,$currentFinal-((int)$s['collected_cents']-(int)$s['refunded_cents'])));ayooSpV3CustomerReconcile($pdo,$o,$currentFinal,true);}else ayooSpReconcileCustomer($pdo,$o,$currentFinal);
   $pdo->prepare('UPDATE ayoo_sp_orders SET purchase_authorized_total_cents=? WHERE order_id=?')->execute([$currentFinal,$id]);
  }
  if($r['order_item_id']){
   if($decision==='approve')$pdo->prepare('UPDATE ayoo_sp_items SET status=?,approved_cents=?,actual_cents=?,replacement_json=?,version=version+1 WHERE order_item_id=? AND order_id=?')->execute([$r['kind']==='replacement'?'replacement_approved':'found',(int)$p['total_cents'],(int)$p['total_cents'],$r['kind']==='replacement'?json_encode($p,JSON_THROW_ON_ERROR):null,(int)$r['order_item_id'],$id]);
   else $pdo->prepare('UPDATE ayoo_sp_items SET status=?,approved_cents=IF(?=1,0,approved_cents),actual_cents=IF(?=1,0,NULL),version=version+1 WHERE order_item_id=? AND order_id=?')->execute([$decision==='remove'?'removed':'replacement_rejected',$decision==='remove'?1:0,$decision==='remove'?1:0,(int)$r['order_item_id'],$id]);
   if($decision==='approve'&&$r['kind']==='price'){$q=$pdo->prepare('SELECT * FROM ayoo_sp_items WHERE order_item_id=?');$q->execute([(int)$r['order_item_id']]);if($approvedItem=$q->fetch(PDO::FETCH_ASSOC))ayooSpSyncCatalogPrice($pdo,$o,$approvedItem,(int)$p['total_cents']);}
   if(function_exists('ayooSpV2InvalidateCashier'))ayooSpV2InvalidateCashier($pdo,$id);
  }
  $pdo->prepare("UPDATE ayoo_sp_orders SET updated_at_utc=UTC_TIMESTAMP(6),state=? WHERE order_id=?")->execute([$decision==='reject'?'admin_review':'shopping',$id]);
 }elseif($rider&&$operational&&in_array($action,['confirm_advance','transfer_return'],true)){
  if($action==='confirm_advance')ayooSpTransferConfirm($pdo,$id,(int)($in['transfer_id']??0),ayooSpCents($in['amount']??null),$actor,false);
  else ayooSpTransferRecord($pdo,$id,(string)($in['direction']??''),ayooSpCents($in['amount']??null),(string)($in['channel']??''),(string)($in['reference']??''),$actor,false);
 }elseif($rider){
  if(!in_array($o['status'],['rider_assigned'],true))throw new RuntimeException('Shopping requires the active assigned booking.');
  if($action==='start'){
   if($s['state']!=='rider_assigned')throw new RuntimeException('Shopping already started or needs review.');
   if($operational&&!$secure){$q=$pdo->prepare('SELECT authorized_cents,state FROM ayoo_sp_purchase_funding WHERE order_id=? FOR UPDATE');$q->execute([$id]);$advance=$q->fetch(PDO::FETCH_ASSOC);if($advance['state']!=='funds_received'||(int)$advance['authorized_cents']<(int)$s['estimated_cents'])throw new RuntimeException('Receive and confirm the AYOO purchase advance before starting shopping.');}
   $q=$pdo->prepare('SELECT current_latitude,current_longitude,TIMESTAMPDIFF(SECOND,last_location_at,NOW()) age FROM riders WHERE id=?');$q->execute([(int)$o['rider_id']]);$gps=$q->fetch(PDO::FETCH_ASSOC);$store=json_decode($s['store_snapshot'],true);
   require_once __DIR__.'/_phase4_handover.php';
   if($gps['age']===null||(int)$gps['age']>60||$gps['current_latitude']===null||$gps['current_longitude']===null||ayooPhase4DistanceMeters((float)$gps['current_latitude'],(float)$gps['current_longitude'],(float)$store['latitude'],(float)$store['longitude'])>150)throw new RuntimeException('Move within 150 meters of the store with a fresh GPS location.');
   $pdo->prepare("UPDATE ayoo_sp_orders SET updated_at_utc=UTC_TIMESTAMP(6),state='shopping' WHERE order_id=?")->execute([$id]);
  }elseif($action==='cashier_total'&&$operational){
   if(!in_array($s['state'],['shopping','admin_review'],true))throw new RuntimeException('Resolve the checklist before confirming the cashier total.');
   $amount=ayooSpCents($in['cashier_total']??null);ayooSpV2SaveCashier($pdo,$o,$s,(int)$o['rider_id'],$amount);
  }elseif(in_array($action,['found','unavailable','replacement','price'],true)){
   if(!in_array($s['state'],['shopping','waiting_customer','admin_review'],true))throw new RuntimeException('Start shopping first.');
   $q=$pdo->prepare('SELECT * FROM ayoo_sp_items WHERE order_item_id=? AND order_id=? FOR UPDATE');$q->execute([(int)($in['item_id']??0),$id]);$item=$q->fetch(PDO::FETCH_ASSOC);if(!$item)throw new RuntimeException('Item not found.');$itemId=(int)$item['order_item_id'];
   $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_requests WHERE order_item_id=? AND status='pending'");$q->execute([$itemId]);if($q->fetchColumn()){
    if(!in_array($action,['replacement','found'],true))throw new RuntimeException('Wait for the current customer decision.');
    $q=$pdo->prepare("UPDATE ayoo_sp_requests SET status='superseded' WHERE order_item_id=? AND kind='availability' AND status='pending'");$q->execute([$itemId]);
    $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_requests WHERE order_item_id=? AND status='pending'");$q->execute([$itemId]);if($q->fetchColumn())throw new RuntimeException('Wait for the current customer decision.');
   }
   if($item['status']==='removed'&&$action!=='found')throw new RuntimeException('Customer removed this item.');
   if($action==='unavailable'){
    $pdo->prepare('UPDATE ayoo_sp_items SET status=?,approved_cents=IF(?=1,0,approved_cents),actual_cents=IF(?=1,0,NULL),version=version+1 WHERE order_item_id=?')->execute([$s['preference']==='remove_unavailable'?'removed':'unavailable',$s['preference']==='remove_unavailable'?1:0,$s['preference']==='remove_unavailable'?1:0,$itemId]);
    $pdo->prepare('INSERT IGNORE INTO ayoo_sp_stock_reports(order_id,order_item_id,vendor_id,product_id,rider_id) VALUES(?,?,?,?,?)')->execute([$id,$itemId,(int)$o['vendor_id'],$item['product_id'],(int)$o['rider_id']]);
    $count=$pdo->prepare('SELECT COUNT(*) FROM ayoo_sp_stock_reports WHERE vendor_id=? AND product_id=?');$count->execute([(int)$o['vendor_id'],$item['product_id']]);if((int)$count->fetchColumn()>=3)ayooSpAdminAlert($pdo,'stock_reports',$id,'Repeated unavailable-item reports need catalog review. Availability has not been changed automatically.','vendor');
    if($s['preference']!=='remove_unavailable')ayooSpRequest($pdo,$o,$itemId,'availability',['original'=>json_decode($item['snapshot_json'],true)],$actor);
   }else{
    $actual=ayooSpCents($in['actual_total']??null);
    $proposal=['name'=>mb_substr(trim((string)($in['name']??'')),0,180),'quantity'=>(int)($in['quantity']??1),'total_cents'=>$actual,'difference_cents'=>$actual-(int)$item['original_cents'],'unit_cents'=>0,'original'=>json_decode($item['snapshot_json'],true)];
    if($proposal['quantity']<1||$proposal['quantity']>99||$actual<1)throw new RuntimeException('Enter a valid quantity and total price.');$proposal['unit_cents']=(int)round($actual/$proposal['quantity']);
    if($action==='replacement'){
     if(!in_array($item['status'],['unavailable','replacement_rejected'],true)||$proposal['name']==='')throw new RuntimeException('Mark the item unavailable and resolve its availability request before proposing a replacement.');
     $alternatives=json_decode($s['alternatives_json'],true);$authorized=$alternatives[(string)$item['product_id']]??null;
     $preapproved=$s['preference']==='preapproved'&&is_array($authorized)&&mb_strtolower(trim((string)$authorized['name']))===mb_strtolower($proposal['name'])&&$proposal['quantity']<=(int)$authorized['quantity']&&$actual<=ayooSpCents($authorized['max_total']);
     if($preapproved){$proposal['authorization']='customer_checkout_alternative';$pdo->prepare("UPDATE ayoo_sp_items SET status='replacement_approved',approved_cents=?,actual_cents=?,replacement_json=?,version=version+1 WHERE order_item_id=?")->execute([$actual,$actual,json_encode($proposal,JSON_THROW_ON_ERROR),$itemId]);}
     else{$pdo->prepare("UPDATE ayoo_sp_items SET status='replacement_pending',version=version+1 WHERE order_item_id=?")->execute([$itemId]);ayooSpRequest($pdo,$o,$itemId,'replacement',$proposal,$actor);}
    }elseif($actual>(int)$item['approved_cents']){
     $pdo->prepare("UPDATE ayoo_sp_items SET status='pending',actual_cents=NULL,version=version+1 WHERE order_item_id=?")->execute([$itemId]);
     ayooSpRequest($pdo,$o,$itemId,'price',$proposal,$actor);
    }else{
     $pdo->prepare("UPDATE ayoo_sp_items SET status=IF(replacement_json IS NULL,'found','replacement_approved'),actual_cents=?,version=version+1 WHERE order_item_id=?")->execute([$actual,$itemId]);
     if($action==='price'||$action==='found')ayooSpSyncCatalogPrice($pdo,$o,$item,$actual);
    }
   }
    if(function_exists('ayooSpV2InvalidateCashier'))ayooSpV2InvalidateCashier($pdo,$id);
  }elseif($action==='prepare_purchase'&&$operational){
   if(!in_array($s['state'],['shopping','admin_review'],true))throw new RuntimeException('Resolve pending customer decisions before the purchase review.');
   $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_requests WHERE order_id=? AND status='pending'");$q->execute([$id]);if($q->fetchColumn())throw new RuntimeException('Customer decisions are still pending.');
   $q=$pdo->prepare('SELECT * FROM ayoo_sp_items WHERE order_id=?');$q->execute([$id]);$items=$q->fetchAll(PDO::FETCH_ASSOC);$actual=function_exists('ayooSpV2Actual')?ayooSpV2Actual($pdo,$id,$items):ayooSpAssertResolved($items);
   $q=$pdo->prepare('SELECT authorized_cents,state FROM ayoo_sp_purchase_funding WHERE order_id=? FOR UPDATE');$q->execute([$id]);$fund=$q->fetch(PDO::FETCH_ASSOC);
   if($secure){
    if(($fund['state']??'')==='awaiting_advance' && (int)($o['financial_livemode']??-1)===1){
     if(!ayooSpV3CashCheckoutReady($pdo,(int)$o['vendor_id'],$actual,ayooSpV3LiveCashCodOrder(array_merge($o,['prepaid_provider_reference'=>$s['prepaid_provider_reference']??null]))))throw new RuntimeException('Rider-funded purchase is unavailable for this actual cashier amount.');
     // Rider-funded retail: do not reserve company cash just to prepare the
     // authorized cashier total. QR authorization still reserves real funds.
    }else ayooSpV3Reserve($pdo,$id,$actual);
   }
   elseif($fund['state']!=='funds_received'||$actual>(int)$fund['authorized_cents'])throw new RuntimeException('Receive and confirm enough AYOO purchase funds before paying the cashier.');
   $pricing=function_exists('ayooSpV2Pricing')?ayooSpV2Pricing($pdo,$o,$s,$actual):null;$final=$pricing?$pricing['customer_total_cents']:$actual+(int)$s['handling_cents']+ayooSpCents($o['delivery_fee'])+ayooSpCents($o['tip_amount']);
   if($s['receipt_path']&&($s['purchase_authorized_total_cents']===null||$final>(int)$s['purchase_authorized_total_cents']))throw new RuntimeException('A receipted purchase above the approved total requires AYOO financial investigation.');
   // Verified prepaid orders get an exact customer-facing AYOO Pay approval request;
   // the store still receives only the actual cashier amount from the Purchase Fund.
   // COD orders keep their separate customer cash obligation.
   $shortfall=$secure?ayooSpV3PrepaidShortfallCents(
        (string)$o['payment_method'],
        (int)$s['collected_cents'],(int)$s['refunded_cents'],$final):0;
    if($shortfall>0){
        ayooSpRequest($pdo,$o,null,'payment',[
            'final_total_cents'=>$final,
            'shortfall_cents'=>$shortfall,
            'payment_source'=>'verified_ayoo_pay_topup_only',
            'original_payment_method'=>(string)$o['payment_method']
        ],$actor);
    }else{
        $pdo->prepare('UPDATE ayoo_sp_orders SET purchase_authorized_total_cents=? WHERE order_id=?')->execute([$final,$id]);
    }
  }elseif($action==='receipt'){
   if(!in_array($s['state'],['shopping','waiting_customer','admin_review'],true))throw new RuntimeException('Receipt cannot be changed in this state.');
   if($operational&&$s['purchase_authorized_total_cents']===null)throw new RuntimeException('Get final purchase/payment approval before paying the cashier and uploading the receipt.');
   $encoded=(string)($in['image_base64']??'');if(strlen($encoded)>8000000)throw new RuntimeException('Receipt is too large.');$bytes=base64_decode($encoded,true);$info=$bytes?@getimagesizefromstring($bytes):false;
   if(!$info||!in_array($info['mime'],['image/jpeg','image/png','image/webp'],true)||$info[0]*$info[1]>20000000)throw new RuntimeException('Upload a valid JPG, PNG or WebP receipt.');
   $image=@imagecreatefromstring($bytes);if(!$image)throw new RuntimeException('Unreadable receipt.');$dir=dirname(__DIR__,2).'/storage/smart-pabili-receipts';if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('Receipt storage unavailable.');
   $name=$id.'-'.bin2hex(random_bytes(12)).'.webp';$file=$dir.'/'.$name;
   if(!imagewebp($image,$file,85))throw new RuntimeException('Unable to save receipt.');imagedestroy($image);
   $pdo->prepare('UPDATE ayoo_sp_orders SET updated_at_utc=UTC_TIMESTAMP(6),receipt_path=?,receipt_sha256=? WHERE order_id=?')->execute([$name,hash_file('sha256',$file),$id]);
  }elseif($action==='complete_purchase'){
   if(!in_array($s['state'],['shopping','waiting_customer','admin_review'],true)||!$s['receipt_path'])throw new RuntimeException('Upload the receipt and resolve all approvals first.');
   $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_requests WHERE order_id=? AND status='pending'");$q->execute([$id]);if($q->fetchColumn())throw new RuntimeException('Customer decisions are still pending.');
   $q=$pdo->prepare('SELECT * FROM ayoo_sp_items WHERE order_id=?');$q->execute([$id]);$actual=ayooSpAssertResolved($q->fetchAll(PDO::FETCH_ASSOC));
   $q=$pdo->prepare('SELECT * FROM ayoo_sp_purchase_funding WHERE order_id=? FOR UPDATE');$q->execute([$id]);$fund=$q->fetch(PDO::FETCH_ASSOC);
   if($fund['state']!==($operational?'funds_received':'test_authorized')||(int)$fund['rider_id']!==(int)$o['rider_id']||$actual>(int)$fund['authorized_cents'])throw new RuntimeException('Receive and confirm sufficient authorized purchase funding first.');
   $checkoutHandling=ayooSpV2CheckoutHandling($o,$s);$final=$actual+$checkoutHandling+ayooSpCents($o['delivery_fee'])+ayooSpCents($o['tip_amount']);$delta=$final-(int)$s['original_total_cents'];
   if($operational&&($s['purchase_authorized_total_cents']===null||$final>(int)$s['purchase_authorized_total_cents']))throw new RuntimeException('Review and approve the final purchase total before paying the cashier.');
   if($operational&&$o['payment_method']==='wallet'&&$final>(int)$s['collected_cents']-(int)$s['refunded_cents'])throw new RuntimeException('Additional payment must be approved and collected before the physical purchase.');
   if($operational){
    ayooSpReconcileCustomer($pdo,$o,$final);
    require_once __DIR__.'/_wallet.php';
    ayooWalletPost($pdo,'sp:purchase:'.$id,['system:sp_purchase_rider:'.$o['rider_id']=>-$actual,'system:sp_retail_expense'=>$actual],'Receipt-backed retail purchase · order #'.$id);
   }
   $pdo->prepare("UPDATE ayoo_sp_orders SET updated_at_utc=UTC_TIMESTAMP(6),state='purchase_completed',actual_cents=?,handling_cents=?,final_total_cents=?,adjustment_cents=?,financial_state='test_reconciled' WHERE order_id=?")->execute([$actual,$checkoutHandling,$final,$delta,$id]);
   $pdo->prepare("UPDATE ayoo_sp_purchase_funding SET actual_cents=?,unused_cents=authorized_cents-?,state='test_reconciled' WHERE order_id=?")->execute([$actual,$actual,$id]);
   if($operational){$pdo->prepare("UPDATE ayoo_sp_orders SET financial_state='awaiting_clearance' WHERE order_id=?")->execute([$id]);$pdo->prepare("UPDATE ayoo_sp_purchase_funding SET state='purchase_reconciled' WHERE order_id=?")->execute([$id]);}
   $pdo->prepare("UPDATE ayoo_sp_items SET status='purchased' WHERE order_id=? AND status<>'removed'")->execute([$id]);
   // Final payable is derived from approved retail and frozen fees. Earnings wait for clearance.
   $pdo->prepare("UPDATE orders SET total=?,status='picked_up' WHERE id=? AND status='rider_assigned'")->execute([number_format($final/100,2,'.',''),$id]);
   $pdo->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'picked_up',?,?)")->execute([$id,$actor,($operational?'':'TEST ').'Shop & Deliver receipt reconciled; no vendor handover.']);
  }else throw new RuntimeException('Unknown shopping action.');
 }else throw new RuntimeException('This action is not permitted for your account.');
 $pending=$pdo->prepare("SELECT COUNT(*) FROM ayoo_sp_requests WHERE order_id=? AND status='pending'");$pending->execute([$id]);if((int)$pending->fetchColumn()===0)$pdo->prepare("UPDATE ayoo_sp_orders SET updated_at_utc=UTC_TIMESTAMP(6),state='shopping' WHERE order_id=? AND state='waiting_customer'")->execute([$id]);
 $pdo->prepare('UPDATE ayoo_sp_orders SET updated_at_utc=UTC_TIMESTAMP(6),approved_cents=(SELECT COALESCE(SUM(approved_cents),0) FROM ayoo_sp_items WHERE order_id=?),version=version+1 WHERE order_id=?')->execute([$id,$id]);
 $pdo->prepare('INSERT INTO ayoo_sp_events(order_id,actor_user_id,request_key,event_type,details_json) VALUES(?,?,?,?,?)')->execute([$id,$actor,$in['request_key'],$action,json_encode(['request_hash'=>hash('sha256',json_encode($in,JSON_THROW_ON_ERROR)),'item_id'=>$in['item_id']??null,'approval_id'=>$in['approval_id']??null],JSON_THROW_ON_ERROR)]);
 ayooSpNotify($pdo,$o,(string)$in['request_key'],'Shopping update: '.str_replace('_',' ',$action).'. Open the order for details.');
 return ayooSpPayload($pdo,$id,$role);
}
