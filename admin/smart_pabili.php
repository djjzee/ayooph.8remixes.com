<?php
declare(strict_types=1);
require_once __DIR__.'/_stage2.php';
require_once dirname(__DIR__).'/api/v1/_smart_pabili_shopping.php';
// Legacy operational Admin module was never shipped. Its finance functions
// are not reconstructed here; verified V3 operations live in smart_pabili_v3.php.
require_once __DIR__.'/_smart_pabili_v2_admin.php';
$admin=requireAdminPermission('vendors.manage');$pdo=adminDb();$error='';
if(!ayooSpReady($pdo)){http_response_code(503);exit('Install the Smart Pabili migration first.');}
if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
 verifyCsrf();try{
  if(str_starts_with((string)($_POST['action']??''),'v2_')){adminSpV2Action($pdo,$admin,$_POST);header('Location: smart_pabili.php');exit;}
  if(str_starts_with((string)($_POST['action']??''),'op_')){
   throw new RuntimeException('Legacy purchase-transfer actions are unavailable here. Use Secure V3 Command Center for independently verified operational finance.');
  }
  if(!ayooSpTestEnabled($pdo))throw new RuntimeException('Operations are available only in explicitly enabled TEST mode. No real purchase funds can be issued here.');
  $pdo->beginTransaction();$action=(string)($_POST['action']??'');$id=(int)($_POST['order_id']??0);
  if($action==='capacity'){
   $rid=(int)($_POST['rider_id']??0);$amount=ayooSpCents($_POST['amount']??null);
   $q=$pdo->prepare("SELECT r.id FROM riders r JOIN users u ON u.id=r.user_id WHERE r.id=? AND u.status='active' FOR UPDATE");$q->execute([$rid]);if(!$q->fetchColumn())throw new RuntimeException('Active rider not found.');
   $pdo->prepare('INSERT INTO ayoo_sp_rider_capacity(rider_id,test_limit_cents,enabled,reviewed_by) VALUES(?,?,1,?) ON DUPLICATE KEY UPDATE test_limit_cents=VALUES(test_limit_cents),enabled=1,reviewed_by=VALUES(reviewed_by),reviewed_at_utc=UTC_TIMESTAMP(6)')->execute([$rid,$amount,(int)$admin['id']]);
  }else{
   $q=$pdo->prepare("SELECT o.*,s.state shopping_state,s.receipt_path FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE o.id=? AND o.fulfillment_mode='smart_pabili' AND o.financial_livemode=0 FOR UPDATE");$q->execute([$id]);$o=$q->fetch(PDO::FETCH_ASSOC);if(!$o)throw new RuntimeException('TEST shopping order not found.');
   if($action==='fund'){
    if($o['status']!=='rider_assigned')throw new RuntimeException('Assign a rider first.');$amount=ayooSpCents($_POST['amount']??null);
    $q=$pdo->prepare('SELECT test_limit_cents FROM ayoo_sp_rider_capacity WHERE rider_id=? AND enabled=1 FOR UPDATE');$q->execute([(int)$o['rider_id']]);$limit=$q->fetchColumn();if($limit===false||$amount>(int)$limit)throw new RuntimeException('Amount exceeds reviewed TEST capacity.');
    $q=$pdo->prepare("UPDATE ayoo_sp_purchase_funding SET authorized_cents=?,state='test_authorized',external_reference=?,authorized_by=?,authorized_at_utc=UTC_TIMESTAMP(6) WHERE order_id=? AND state IN ('awaiting_test_authorization','test_authorized')");$q->execute([$amount,'TEST-'.bin2hex(random_bytes(8)),(int)$admin['id'],$id]);
   }elseif($action==='cancel'){
    if(in_array($o['status'],['picked_up','on_the_way','delivered'],true)||$o['receipt_path'])throw new RuntimeException('Purchased/receipted orders require manual financial investigation; cancellation is held.');
    require_once dirname(__DIR__).'/api/v1/_catalog.php';require_once dirname(__DIR__).'/api/v1/_smart_dispatch.php';
    if($o['status']!=='cancelled'){
     if(ayooCatalogReady($pdo))ayooCatalogRestoreOrderStock($pdo,$id,'sp-admin-cancel:'.$id);
     else{$stock=$pdo->prepare('SELECT product_id,quantity FROM order_items WHERE order_id=?');$stock->execute([$id]);foreach($stock->fetchAll(PDO::FETCH_ASSOC) as $item)$pdo->prepare('UPDATE products SET stock_quantity=stock_quantity+?,is_available=1 WHERE id=? AND vendor_id=? AND stock_quantity IS NOT NULL')->execute([(int)$item['quantity'],(int)$item['product_id'],(int)$o['vendor_id']]);}
     if(!empty($o['rider_id']))ayooSmartDispatchHandleActiveFailure($pdo,'order',$id,(int)$o['rider_id'],(int)$admin['id']);
     $pdo->prepare("UPDATE orders SET status='cancelled' WHERE id=?")->execute([$id]);
     if(!empty($o['rider_id']))$pdo->prepare("UPDATE riders SET online_status='offline',dispatch_available_since=NULL WHERE id=?")->execute([(int)$o['rider_id']]);
     $pdo->prepare("UPDATE ayoo_sp_orders SET updated_at_utc=UTC_TIMESTAMP(6),state='cancelled',version=version+1 WHERE order_id=?")->execute([$id]);
     $pdo->prepare("UPDATE ayoo_sp_purchase_funding SET state='test_cancelled',actual_cents=0,unused_cents=authorized_cents WHERE order_id=?")->execute([$id]);
     $pdo->prepare("UPDATE ayoo_sp_requests SET status='cancelled' WHERE order_id=? AND status='pending'")->execute([$id]);
     $pdo->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'cancelled',?,'AYOO controlled TEST cancellation before purchase.')")->execute([$id,(int)$admin['id']]);
     ayooSpNotify($pdo,$o,'admin-cancel','AYOO cancelled this TEST purchase before shopping completion.');
    }
   }else throw new RuntimeException('Invalid operation.');
  }
  // This audit must succeed within the same transaction.
  $pdo->prepare('INSERT INTO admin_audit_logs(admin_user_id,action,entity_type,entity_id,details_json,ip_address) VALUES(?,?,?,?,?,?)')->execute([(int)$admin['id'],'smart_pabili.'.$action,'order',$id?:null,json_encode(['test_only'=>true,'amount'=>$_POST['amount']??null,'rider_id'=>$_POST['rider_id']??null],JSON_THROW_ON_ERROR),$_SERVER['REMOTE_ADDR']??'']);
  $pdo->commit();header('Location: smart_pabili.php');exit;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof PDOException?'Unable to update shopping operation.':$e->getMessage();}
}
$orders=[];$stock=[];$readWarnings=[];
try {
 $orders=$pdo->query("SELECT o.id,o.order_no,o.status,o.rider_id,v.business_name,s.state,s.estimated_cents,s.actual_cents,s.adjustment_cents,s.receipt_sha256,f.state funding_state,f.authorized_cents FROM ayoo_sp_orders s JOIN orders o ON o.id=s.order_id JOIN vendors v ON v.id=o.vendor_id JOIN ayoo_sp_purchase_funding f ON f.order_id=o.id WHERE o.financial_livemode=".ayooFinancialLivemode()." ORDER BY o.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e){
 error_log('[AYOO Admin Smart Pabili] Order read failed: '.$e->getMessage());
 $readWarnings[]='Shopping orders cannot be loaded. Review installed Smart Pabili migrations and the server PHP error log. No financial records were modified.';
}
try {
 $stock=$pdo->query('SELECT r.vendor_id,r.product_id,v.business_name,p.name,COUNT(*) report_count,COUNT(DISTINCT r.order_id) affected_orders,COUNT(DISTINCT r.rider_id) reporting_riders,MAX(r.created_at_utc) last_report,v.user_id FROM ayoo_sp_stock_reports r JOIN vendors v ON v.id=r.vendor_id LEFT JOIN products p ON p.id=r.product_id GROUP BY r.vendor_id,r.product_id,v.business_name,p.name,v.user_id ORDER BY report_count DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e){
 error_log('[AYOO Admin Smart Pabili] Stock report read failed: '.$e->getMessage());
 $readWarnings[]='Stock observations could not be loaded. No catalog or order changes were made.';
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Shop &amp; Deliver · AYOO</title><link rel="stylesheet" href="assets/admin.css?v=27"></head><body><main class="verification-shell"><a class="btn ghost" href="index.php?section=vendors">Back to Vendors</a><h1>Smart Pabili operations</h1><a class="btn primary" href="smart_pabili_v3.php">Secure V3 Command Center</a><p>Purchase advances, customer payments, returns and delivery earnings are reconciled separately. Changes apply to the active payment mode.</p><?php if($error):?><p role="alert"><?=e($error)?></p><?php endif;?>
<?php foreach($readWarnings as $warning):?><p role="alert"><?=e($warning)?></p><?php endforeach;?>
<section class="panel"><h2>Operational purchase finance</h2>
<p>Verified advances, merchant QR attempts, COD returns, and financial reconciliation are managed in the Secure V3 Command Center. Legacy unverified transfer actions on this page are unavailable.</p>
<a class="btn primary" href="smart_pabili_v3.php">Open Secure V3 Command Center</a>
</section>
<?php
try { adminSpV2Panel($pdo); }
catch(PDOException $e) {
 error_log('[AYOO Admin Smart Pabili] V2 panel read failed: '.$e->getMessage());
 echo '<section class="panel"><h2>Purchase Float</h2><p>Finance panel data is unavailable. Check installed schema migrations and server logs. No balances were changed.</p></section>';
}
?>
<?php if(ayooSpTestEnabled($pdo)):?><section class="panel"><h2>TEST rider capacity</h2><form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="capacity"><label>Rider ID <input type="number" name="rider_id" min="1" required></label><label>TEST purchase limit (₱) <input type="number" name="amount" min="0" max="1000000" step="0.01" required></label><button class="btn primary">Save TEST capacity</button></form></section><?php endif;?>
<section class="panel"><h2>Shopping orders and exceptions</h2><div style="overflow:auto"><table><thead><tr><th>Order / Store</th><th>State</th><th>Funding</th><th>TEST actions</th></tr></thead><tbody><?php foreach($orders as $o):?><tr><td><?=e($o['order_no'].' / '.$o['business_name'])?></td><td><?=e($o['state'])?> / <?=e($o['status'])?></td><td><?=e($o['funding_state'])?> · ₱<?=number_format((int)$o['authorized_cents']/100,2)?></td><td><?php if(!empty($o['receipt_sha256'])):?><a class="btn ghost" href="smart_pabili_receipt.php?order_id=<?=(int)$o['id']?>" target="_blank" rel="noopener">Review receipt</a><?php endif;?><?php if(ayooSpTestEnabled($pdo)):?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="order_id" value="<?=(int)$o['id']?>"><input type="number" name="amount" min="0" step="0.01" placeholder="TEST budget"><button class="btn ghost" name="action" value="fund">Authorize TEST budget</button><button class="btn danger" name="action" value="cancel" onclick="return confirm('Cancel this TEST order before purchase?');">Controlled cancellation</button></form><?php endif;?></td></tr><?php endforeach;?></tbody></table></div></section>
<section class="panel"><h2>Frequently unavailable products</h2><p>Reports are observations. Availability changes require Admin review in the same existing Vendor Portal.</p><table><thead><tr><th>Store / Product</th><th>Reports / Orders / Riders</th><th>Latest</th><th>Catalog</th></tr></thead><tbody><?php foreach($stock as $s):?><tr><td><?=e($s['business_name'].' / '.($s['name']??'Historical product'))?></td><td><?=(int)$s['report_count']?> / <?=(int)$s['affected_orders']?> / <?=(int)$s['reporting_riders']?></td><td><?=e($s['last_report'])?> UTC</td><td><form method="post" action="vendor_store_access.php"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="vendor_id" value="<?=(int)$s['vendor_id']?>"><button class="btn ghost">Manage Store</button></form></td></tr><?php endforeach;?></tbody></table></section></main></body></html>
