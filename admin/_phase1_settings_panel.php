<?php
/** Embedded in existing AYOO admin/index.php after RBAC authentication. */
$tabs=ayooPhase1Definition();
$tabTitles=[];
foreach ($tabs as $id=>$tabDef) $tabTitles[$id]=$tabDef['title'];
$tabTitles['simulator']='Commission Simulator';
$tabTitles['history']='Settings Change History';
$activeTab=(string)($_GET['settings_tab']??'commissions');
if (!isset($tabTitles[$activeTab])) $activeTab='commissions';
$phase1Ready=ayooPhase1Ready($pdo);
$phase1CanEdit=ayooPhase1CanEdit($admin);
$phase1Values=$phase1Ready?ayooPhase1Settings($pdo):ayooPhase1DefaultValues();
$phase1History=[];$phase1Future=[];
if ($phase1Ready && $activeTab==='history') {
    $phase1History=$pdo->query('SELECT v.*,u.name AS admin_name FROM ayoo_phase1_financial_versions v LEFT JOIN users u ON u.id=v.changed_by ORDER BY v.id DESC LIMIT 150')->fetchAll(PDO::FETCH_ASSOC);
}
if ($phase1Ready) {
    $future=$pdo->prepare('SELECT v.setting_key,v.setting_value,v.effective_at_utc,u.name AS admin_name FROM ayoo_phase1_financial_versions v LEFT JOIN users u ON u.id=v.changed_by WHERE v.effective_at_utc > ? ORDER BY v.effective_at_utc ASC LIMIT 30');
    $future->execute([(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u')]);
    $phase1Future=$future->fetchAll(PDO::FETCH_ASSOC);
}
$initialQuote=ayooPhase1Calculate($phase1Values,500.0,3.5,1.0,0.0);
?>
<div class="p1-banner" role="status"><b>AYOO FINANCIAL SETTINGS · <?=e(strtoupper($environmentMode))?></b><p>In TEST, Phase 3 uses the shared financial engine for new browser quotes, orders and simulation. The simulator never makes transactions. In LIVE, Phase 2 is disabled and legacy pricing remains active. Existing confirmed prices stay unchanged. COD remittances, transfers and payouts are not activated.</p></div>
<?php if(!$phase1Ready):?>
<section class="panel p1-error"><h2>Database migration required</h2><p>Import <code>database/035_phase1_admin_financial_settings.sql</code> into the <b><?=e(strtoupper($environmentMode))?></b> database. It only adds Phase 1 tables. Save and simulator are disabled until migration succeeds.</p></section>
<?php endif;?>
<nav class="p1-tabs" aria-label="Phase 1 System Settings">
<?php foreach($tabTitles as $id=>$label):?><a class="<?=($activeTab===$id?'current':'')?>" href="?section=settings&amp;settings_tab=<?=e($id)?>" <?=($activeTab===$id?'aria-current="page"':'')?>><?=e($label)?></a><?php endforeach;?>
</nav>
<?php if (isset($tabs[$activeTab])): $definition=$tabs[$activeTab]; ?>
<section class="panel p1-form-panel">
 <div class="panel-head"><div><h2><?=e($definition['title'])?></h2><p>Saved per <?=e(strtoupper($environmentMode))?> database with timestamped revision history.</p></div></div>
 <form method="post" action="actions.php" class="p1-form">
  <input type="hidden" name="csrf" value="<?=e($csrf)?>">
  <input type="hidden" name="action" value="phase1_settings_save">
  <input type="hidden" name="settings_tab" value="<?=e($activeTab)?>">
  <input type="hidden" name="return_to" value="index.php?section=settings&amp;settings_tab=<?=e($activeTab)?>">
  <div class="p1-grid">
  <?php foreach($definition['fields'] as $key=>$spec):
    [$label,$type,$default,$unit,$help]=$spec;
    $value=(string)($phase1Values[$key]??$default);
  ?>
  <div class="p1-field">
   <label for="p1_<?=e($key)?>"><?=e($label)?></label>
   <div class="p1-field-control">
   <?php if($type==='select'):?>
    <select class="input" id="p1_<?=e($key)?>" name="<?=e($key)?>" <?=(!$phase1Ready||!$phase1CanEdit?'disabled':'')?>>
      <?php foreach($spec[5] as $choice=>$caption):?><option value="<?=e($choice)?>" <?=$value===$choice?'selected':''?>><?=e($caption)?></option><?php endforeach;?>
    </select>
   <?php elseif($type==='boolean'):?>
    <select class="input" id="p1_<?=e($key)?>" name="<?=e($key)?>" <?=(!$phase1Ready||!$phase1CanEdit||($key==='automatic_real_money_payout'&&ayooPaymentIsTest())?'disabled':'')?>>
      <option value="1" <?=$value==='1'?'selected':''?>>Enabled</option><option value="0" <?=$value!=='1'?'selected':''?>>Disabled</option>
    </select>
    <?php if($key==='automatic_real_money_payout'&&ayooPaymentIsTest()):?><input type="hidden" name="automatic_real_money_payout" value="0"><?php endif;?>
   <?php else:?>
    <input class="input" id="p1_<?=e($key)?>" type="number" name="<?=e($key)?>" min="0" max="<?=$type==='percent'?'100':($type==='distance'?'1000':($type==='integer'?'100000':'10000000'))?>" step="<?=$type==='integer'?'1':($type==='distance'?'0.001':'0.01')?>" value="<?=e($value)?>" required <?=(!$phase1Ready||!$phase1CanEdit?'disabled':'')?> >
   <?php endif;?>
   <?php if($unit!==''):?><span class="p1-unit"><?=e($unit)?></span><?php endif;?>
   </div><small><?=e($help)?></small>
  </div>
  <?php endforeach;?>
  </div>
  <div class="p1-save-row">
   <div><label for="p1_effective">Effective date & time (Philippines)</label><input id="p1_effective" class="input" type="datetime-local" name="effective_at" <?=(!$phase1Ready||!$phase1CanEdit?'disabled':'')?>><small>Blank = immediately. Future values become effective for TEST quotes on their specified date; past dates cannot be created.</small></div>
   <?php if($phase1CanEdit):?><button class="btn primary" type="submit" <?=!$phase1Ready?'disabled':''?>>Save Changes</button><?php else:?><p class="p1-notice">Read-only: only Master Admin and CEO Admin can modify financial settings.</p><?php endif;?>
  </div>
 </form>
</section>
<?php if($activeTab==='commissions' && $phase1Ready && $environmentMode==='test'):?>
<section class="panel p1-form-panel"><div class="panel-head"><div><h2>Vendor-specific commission override</h2><p>Master/CEO only · effective dates · audited changes · does not reprice old orders.</p></div></div>
<?php
$p3Vendors=[];$p3Overrides=[];
try {
 $p3Vendors=$pdo->query('SELECT id,business_name FROM vendors ORDER BY business_name,id LIMIT 1000')->fetchAll(PDO::FETCH_ASSOC);
 $p3Overrides=$pdo->query('SELECT ov.vendor_id,ov.commission_pct,ov.enabled,ov.effective_at_utc,v.business_name FROM ayoo_phase3_vendor_commission_overrides ov JOIN vendors v ON v.id=ov.vendor_id ORDER BY v.business_name LIMIT 1000')->fetchAll(PDO::FETCH_ASSOC);
}catch(Throwable $p3Error) {echo '<p>Import database/037_phase3_commissions_test.sql in local TEST first.</p>';}
?>
<?php if($phase1CanEdit && $p3Vendors):?><form method="post" action="actions.php" class="p1-form"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="phase3_vendor_override_save"><input type="hidden" name="return_to" value="index.php?section=settings&amp;settings_tab=commissions"><div class="p1-grid">
<div class="p1-field"><label>Vendor</label><select class="input" name="vendor_id" required><?php foreach($p3Vendors as $v):?><option value="<?=(int)$v['id']?>"><?=e($v['business_name'])?> (#<?=(int)$v['id']?>)</option><?php endforeach;?></select></div>
<div class="p1-field"><label>Override rate (%)</label><input class="input" type="number" step=".01" min="0" max="100" name="vendor_commission_pct" value="15.00" required></div>
<div class="p1-field"><label>Override status</label><select class="input" name="enabled"><option value="1">Enabled</option><option value="0">Disabled (use global)</option></select></div>
<div class="p1-field"><label>Effective (Philippines; blank = now)</label><input class="input" type="datetime-local" name="effective_at"></div>
</div><button class="btn primary" type="submit">Save Vendor Override</button></form><?php endif;?>
<?php if($p3Overrides):?><div class="table-wrap"><table><thead><tr><th>Vendor</th><th>Rate</th><th>Enabled</th><th>Effective UTC</th></tr></thead><tbody><?php foreach($p3Overrides as $o):?><tr><td><?=e($o['business_name'])?></td><td><?=e($o['commission_pct'])?>%</td><td><?=((int)$o['enabled']?'Yes':'No')?></td><td><?=e($o['effective_at_utc'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
<?php endif;?>
<?php if($activeTab==='commissions'):?>
<details class="panel p1-legacy"><summary>Existing checkout pricing (legacy controls, separate from Phase 1)</summary><div class="p1-legacy-body"><p><b>Warning:</b> these are your original settings. Saving them <b>does affect new real orders immediately</b>. The new Phase 1 settings above do not.</p>
<?php require __DIR__.'/_phase1_legacy_settings.php'; ?>
</div></details>
<?php endif;?>
<?php elseif($activeTab==='simulator'):?>
<section class="panel p1-form-panel"><div class="panel-head"><div><h2>Commission Simulator</h2><p>Sandbox math only · uses effective Phase 1 database settings · never writes an order, wallet entry, or payment.</p></div></div>
<form id="p1-simulate" class="p1-simulator" data-token="<?=e($csrf)?>">
<div class="p1-grid">
 <div class="p1-field"><label for="p1_subtotal">Merchandise subtotal (PHP)</label><input id="p1_subtotal" name="subtotal" class="input" type="number" min="0" step=".01" value="500.00" required></div>
 <div class="p1-field"><label for="p1_delivery">Vendor to customer route (KM)</label><input id="p1_delivery" name="delivery_km" class="input" type="number" min="0" step=".001" value="3.5" required></div>
 <div class="p1-field"><label for="p1_pickup">Rider to vendor pickup route (KM)</label><input id="p1_pickup" name="pickup_km" class="input" type="number" min="0" step=".001" value="1" required></div>
 <?php if($environmentMode==='test' && $phase1Ready):?>
 <div class="p1-field"><label>Vendor-specific rate preview</label><select class="input" name="vendor_id"><option value="0">Global vendor rate</option><?php foreach($pdo->query('SELECT id,business_name FROM vendors ORDER BY business_name LIMIT 1000')->fetchAll(PDO::FETCH_ASSOC) as $v):?><option value="<?=(int)$v['id']?>"><?=e($v['business_name'])?></option><?php endforeach;?></select></div>
 <?php endif;?>
 <div class="p1-field"><label for="p1_tip">Optional rider tip (PHP)</label><input id="p1_tip" name="tip" class="input" type="number" min="0" step=".01" value="0" required></div>
</div>
<button class="btn primary" type="submit" <?=!$phase1Ready?'disabled':''?>>Calculate Preview</button><p id="p1-sim-error" class="p1-error-text" role="alert" aria-live="polite"></p>
</form>
<div id="p1-sim-results" class="p1-results" aria-live="polite">
<?php foreach(['customer_total_payment'=>'Customer Total Payment','vendor_net_payout'=>'Vendor Net Payout','rider_net_earnings'=>'Rider Net Earnings','ayoo_gross_revenue'=>'AYOO Gross Revenue','delivery_fee'=>'Distance-Based Delivery Fee','pickup_incentive'=>'Additional Rider Pickup Pay','customer_platform_fee'=>'Customer Platform Fee','vendor_commission'=>'Vendor Commission','rider_commission'=>'Rider Commission','ayoo_margin_after_pickup_incentive'=>'AYOO Revenue Minus Pickup Incentive'] as $key=>$label):?>
<div><small><?=e($label)?></small><b data-p1-result="<?=e($key)?>"><?=money($initialQuote[$key])?></b></div>
<?php endforeach;?>
</div>
<p class="p1-sim-warning" id="p1-distance-warning"></p>
<p class="muted">Gross platform revenue excludes pickup incentive and other operating costs. Extra distance rounds up to each started KM. Pickup incentives are treated as AYOO-funded, not an extra customer charge. Delivery and rider-to-vendor distances must be actual routed distances when Phase 2 is connected to Google Maps.</p>
</section>
<?php else:?>
<section class="panel p1-form-panel"><div class="panel-head"><div><h2>Financial Settings Change History</h2><p>Append-only changes with administrator, original value, new value, effective timestamp and batch ID. Local display uses Manila time.</p></div></div>
<?php if(!$phase1History):?><p class="muted">No changes yet. Seeded defaults have not been edited.</p><?php else:?>
<div class="table-wrap"><table><thead><tr><th>Saved</th><th>Effective (PH)</th><th>Setting</th><th>Old → New</th><th>Admin</th><th>Batch</th></tr></thead><tbody>
<?php foreach($phase1History as $h): $toPh=static fn(string $utc):string=>(new DateTimeImmutable($utc,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Manila'))->format('Y-m-d H:i'); ?>
<tr><td><?=e($toPh((string)$h['changed_at_utc']))?></td><td><?=e($toPh((string)$h['effective_at_utc']))?></td><td><?=e($h['setting_key'])?></td><td><?=e($h['old_value'])?> → <b><?=e($h['setting_value'])?></b></td><td><?=e($h['admin_name']??'#'.$h['changed_by'])?></td><td><code><?=e(substr($h['batch_id'],0,12))?></code></td></tr>
<?php endforeach;?></tbody></table></div>
<?php endif;?>
</section>
<?php endif;?>
<?php if($phase1Future):?><section class="panel p1-future"><h2>Scheduled changes (not active yet)</h2><div class="table-wrap"><table><thead><tr><th>Setting</th><th>Future value</th><th>Effective (UTC)</th><th>Administrator</th></tr></thead><tbody><?php foreach($phase1Future as $f):?><tr><td><?=e($f['setting_key'])?></td><td><?=e($f['setting_value'])?></td><td><?=e($f['effective_at_utc'])?></td><td><?=e($f['admin_name']??'—')?></td></tr><?php endforeach;?></tbody></table></div></section><?php endif;?>
<link rel="stylesheet" href="assets/phase1-settings.css?v=1">
<script src="assets/phase1-settings.js?v=1" defer></script>
