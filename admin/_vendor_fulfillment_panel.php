<?php
require_once dirname(__DIR__).'/api/v1/_smart_pabili.php';
$spReady=ayooSpReady($pdo);$spMode=$spReady?ayooSpMode($pdo,(int)$vendor['vendor_id']):'partner_vendor';
$spCanActivate=$spReady&&ayooSpPurchasingEnabled($pdo)&&(!ayooSpSandboxEnabled($pdo)||(int)ayooSpSandboxConfig($pdo)['vendor_id']===(int)$vendor['vendor_id']);
?>
<section class="panel detail-panel"><h2>Vendor Operating Model</h2>
<p><?=e($spMode==='smart_pabili'?'Model 2 — Smart Pabili (AYOO Managed)':'Model 1 — Partner Vendor')?></p>
<p>The same store, catalog, images and ratings are retained. Existing orders keep their original workflow.</p>
<?php if($spReady&&!$spCanActivate):?><p role="status">Configure the purchase-funding operation in <a href="smart_pabili.php">Shopping Operations</a> before enabling Smart Pabili. Keep operating stores on Partner Vendor until then.<?php if($spMode==='smart_pabili'):?> This store currently blocks new orders; select Partner Vendor below and save to restore its normal vendor workflow. Existing orders retain their original workflow.<?php endif;?></p><?php endif;?>
<?php if($spReady&&adminHasPermission('vendors.manage',$admin)):?>
<form method="post" action="vendor_fulfillment.php" class="review-form" onsubmit="return confirm('Change the store operating model? Smart Pabili gives catalog control to AYOO and bypasses vendor acceptance for new orders. AYOO must send separate purchase advances and verify receipts, unused returns and COD remittances. Existing orders keep their original workflow.');">
<input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="vendor_id" value="<?=(int)$vendor['vendor_id']?>"><input type="hidden" name="previous_mode" value="<?=e($spMode)?>">
<label>Operating model <select name="fulfillment_mode" required><option value="partner_vendor" <?=$spMode==='partner_vendor'?'selected':''?>>Model 1 — Partner Vendor</option><option value="smart_pabili" <?=$spMode==='smart_pabili'?'selected':''?> <?=$spCanActivate?'':'disabled'?>>Model 2 — Smart Pabili (AYOO Managed)<?=$spCanActivate?'':' — unavailable'?></option></select></label>
<label>Reason <input name="reason" required minlength="5" maxlength="500" placeholder="Reason for switching"></label><button class="btn primary">Save operating model</button></form>
<a class="btn ghost" href="smart_pabili.php">Shopping operations &amp; unavailable items</a>
<?php elseif(!$spReady):?><p>Install the additive Smart Pabili SQL migration to enable mode switching.</p><?php endif;?></section>
