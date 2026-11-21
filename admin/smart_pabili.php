<?php
declare(strict_types=1);
require_once __DIR__.'/_stage2.php';
require_once __DIR__.'/_sidebar.php';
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
?><!doctype html>
<html lang="en">
<head>
 <meta charset="utf-8">
 <meta name="viewport" content="width=device-width,initial-scale=1">
 <title>Smart Pabili Operations · AYOO Admin</title>
 <link rel="stylesheet" href="assets/admin.css?v=28">
 <link rel="stylesheet" href="assets/smart-pabili-admin.css?v=1">
</head>
<body class="sp-admin-page">
<div class="app-shell">
 <?=adminSidebar($admin,'pabili',[],adminRbacReady($pdo))?>
 <div class="sidebar-scrim" data-menu-close></div>
 <main class="main ayoo-main sp-main">
  <header class="topbar ayoo-topbar sp-topbar">
   <button class="menu-btn" type="button" data-menu aria-label="Open Admin navigation">☰</button>
   <div class="topbar-title">
    <span class="top-kicker">AYOO OPERATIONS / SHOP &amp; DELIVER</span>
    <h1>Smart Pabili</h1>
    <p>Review shopping orders, product exceptions and verified purchase finance.</p>
   </div>
   <div class="sp-header-actions">
    <a class="btn ghost" href="index.php?section=pabili">Pabili Orders</a>
    <a class="btn primary" href="smart_pabili_v3.php">Secure Finance</a>
   </div>
  </header>

  <?php if($error):?><div class="sp-message sp-message-error" role="alert"><?=e($error)?></div><?php endif;?>
  <?php foreach($readWarnings as $warning):?>
  <div class="sp-message sp-message-warning" role="alert"><?=e($warning)?></div>
  <?php endforeach;?>

  <section class="sp-summary-grid" aria-label="Smart Pabili overview">
   <div class="sp-summary-card"><span class="sp-summary-icon">🛍️</span><div><small>Recent shopping orders</small><strong><?=number_format(count($orders))?></strong><p>Latest 100 records in the active financial environment</p></div></div>
   <div class="sp-summary-card"><span class="sp-summary-icon">📦</span><div><small>Product exception reports</small><strong><?=number_format(count($stock))?></strong><p>Top reported store-and-product combinations</p></div></div>
   <div class="sp-summary-card"><span class="sp-summary-icon">🔐</span><div><small>Payment protection</small><strong>Verified finance</strong><p>Provider transfers and reconciliation stay in Secure V3</p></div></div>
  </section>

  <section class="panel sp-intro-panel">
   <div class="sp-intro-copy">
    <span class="sp-eyebrow">FINANCE &amp; OPERATIONS</span>
    <h2>Controlled purchasing and settlement</h2>
    <p>Purchase advances, merchant QR attempts, COD returns and rider earnings require independent reconciliation. Legacy unverified transfers cannot be executed on this page.</p>
   </div>
   <div class="sp-intro-links">
    <a class="btn primary" href="smart_pabili_v3.php">Open Secure V3 Command Center</a>
    <a class="btn ghost" href="money_management.php">Finance &amp; Operations</a>
   </div>
  </section>

  <div class="sp-section-heading">
   <div><span class="sp-eyebrow">MANAGEMENT TOOLS</span><h2>Pricing, purchase float &amp; reconciliation</h2></div>
   <p>Existing secured controls, organized for desktop and mobile.</p>
  </div>
  <div class="sp-module-grid">
   <?php
   try { adminSpV2Panel($pdo); }
   catch(PDOException $e) {
    error_log('[AYOO Admin Smart Pabili] V2 panel read failed: '.$e->getMessage());
    echo '<section class="panel"><h2>Purchase Float</h2><p>Finance panel data is unavailable. Check installed schema migrations and server logs. No balances were changed.</p></section>';
   }
   ?>
  </div>

  <?php if(ayooSpTestEnabled($pdo)):?>
   <section class="panel sp-data-panel">
    <div class="sp-panel-header"><div><span class="sp-eyebrow">ISOLATED DEVELOPMENT ONLY</span><h2>TEST rider capacity</h2></div></div>
    <form class="sp-inline-form" method="post">
     <input type="hidden" name="csrf" value="<?=e(csrfToken())?>">
     <input type="hidden" name="action" value="capacity">
     <label>Rider ID<input type="number" name="rider_id" min="1" required></label>
     <label>TEST purchase limit (₱)<input type="number" name="amount" min="0" max="1000000" step="0.01" required></label>
     <button class="btn primary">Save TEST capacity</button>
    </form>
   </section>
  <?php endif;?>

  <section class="panel sp-data-panel" id="shopping-orders">
   <div class="sp-panel-header">
    <div><span class="sp-eyebrow">OPERATIONS MONITOR</span><h2>Shopping orders &amp; exceptions</h2><p>Recent order states and the recorded purchase funding status.</p></div>
    <span class="sp-count"><?=number_format(count($orders))?> records</span>
   </div>
   <div class="sp-table-scroll" role="region" aria-label="Shopping orders table" tabindex="0">
    <table class="sp-table">
     <thead><tr><th>Order / Store</th><th>Shopping status</th><th>Purchase funding</th><th>Actions</th></tr></thead>
     <tbody>
     <?php foreach($orders as $o):?>
      <tr>
       <td><strong><?=e((string)$o['order_no'])?></strong><small><?=e((string)$o['business_name'])?></small></td>
       <td><span class="sp-status"><?=e((string)$o['state'])?></span><small><?=e((string)$o['status'])?></small></td>
       <td><strong>₱<?=number_format((int)$o['authorized_cents']/100,2)?></strong><small><?=e((string)$o['funding_state'])?></small></td>
       <td>
        <div class="sp-actions">
         <?php if(!empty($o['receipt_sha256'])):?>
         <a class="btn ghost" href="smart_pabili_receipt.php?order_id=<?=(int)$o['id']?>" target="_blank" rel="noopener">Review receipt</a>
         <?php endif;?>
         <?php if(ayooSpTestEnabled($pdo)):?>
         <form method="post" class="sp-test-row-form">
          <input type="hidden" name="csrf" value="<?=e(csrfToken())?>">
          <input type="hidden" name="order_id" value="<?=(int)$o['id']?>">
          <input type="number" name="amount" min="0" step="0.01" aria-label="TEST budget" placeholder="TEST budget">
          <button class="btn ghost" name="action" value="fund">Authorize TEST budget</button>
          <button class="btn danger" name="action" value="cancel" onclick="return confirm('Cancel this TEST order before purchase?');">Controlled cancellation</button>
         </form>
         <?php endif;?>
         <?php if(empty($o['receipt_sha256'])&&!ayooSpTestEnabled($pdo)):?><span class="sp-muted">View in Secure Finance</span><?php endif;?>
        </div>
       </td>
      </tr>
     <?php endforeach;?>
     <?php if(!$orders):?><tr><td colspan="4" class="sp-empty">No shopping orders to display for the active financial environment.</td></tr><?php endif;?>
     </tbody>
    </table>
   </div>
  </section>

  <section class="panel sp-data-panel" id="product-exceptions">
   <div class="sp-panel-header">
    <div><span class="sp-eyebrow">CATALOG QUALITY</span><h2>Frequently unavailable products</h2><p>Rider reports are observations. Changes to availability still require Admin review in the Vendor Portal.</p></div>
    <span class="sp-count"><?=number_format(count($stock))?> reports</span>
   </div>
   <div class="sp-table-scroll" role="region" aria-label="Product exceptions table" tabindex="0">
    <table class="sp-table">
     <thead><tr><th>Store / Product</th><th>Reports / Orders / Riders</th><th>Last reported</th><th>Catalog</th></tr></thead>
     <tbody>
      <?php foreach($stock as $s):?>
       <tr>
        <td><strong><?=e((string)$s['business_name'])?></strong><small><?=e((string)($s['name']??'Historical product'))?></small></td>
        <td><span class="sp-data-number"><?=(int)$s['report_count']?></span> / <?=(int)$s['affected_orders']?> / <?=(int)$s['reporting_riders']?></td>
        <td><?=e((string)$s['last_report'])?> <small>UTC</small></td>
        <td><form method="post" action="vendor_store_access.php">
          <input type="hidden" name="csrf" value="<?=e(csrfToken())?>">
          <input type="hidden" name="vendor_id" value="<?=(int)$s['vendor_id']?>">
          <button class="btn ghost">Manage Store</button>
        </form></td>
       </tr>
      <?php endforeach;?>
      <?php if(!$stock):?><tr><td colspan="4" class="sp-empty">No unavailable-product reports to display.</td></tr><?php endif;?>
     </tbody>
    </table>
   </div>
  </section>
 </main>
</div>
<script src="assets/admin.js?v=24" defer></script>
</body>
</html>
