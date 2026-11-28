<?php
declare(strict_types=1);
require_once __DIR__ . '/_settings_help_tl.php';
require_once dirname(__DIR__).'/api/v1/_smart_dispatch.php';
require_once dirname(__DIR__).'/api/v1/_pricing.php';

$requestedSettingsTab = (string)($_GET['tab'] ?? '');
$masterSettingsEmbedded=!empty($masterSettingsEmbedded);
$settingsHref=$masterSettingsEmbedded?'smart_pabili_v3.php?view=pricing&tab=':'index.php?section=settings&tab=';

if(!$masterSettingsEmbedded&&in_array((string)($admin['admin_level']??''),['master','ceo'],true))echo '<section class="panel"><h2>API &amp; Integration Center</h2><p>PayMongo TEST/LIVE, Google, Maps, Firebase and app links.</p><a class="btn primary" href="integrations.php">Manage all integrations</a></section>';
$businessGroups = [
    'business-delivery' => [
        'title' => 'Normal Delivery',
        'description' => 'Base, distance and minimum pricing for regular store deliveries.',
        'fields' => [
            ['delivery_base_fee','Base fee','18.00',0,10000,'Base amount charged before distance pricing.'],
            ['delivery_per_km','Per kilometer','0.00',0,1000,'Additional delivery fee for every routed kilometer.'],
            ['delivery_min_fee','Minimum fee','18.00',0,10000,'Lowest allowed delivery fee.'],
        ],
    ],
    'business-pabili' => [
        'title' => 'Pabili Pricing',
        'description' => 'Service pricing for Pabili requests.',
        'fields' => [
            ['pabili_base_fee','Base fee','30.00',0,10000,'Starting Pabili service fee.'],
            ['pabili_per_km','Per kilometer','0.00',0,1000,'Additional fee for every routed kilometer.'],
            ['pabili_min_fee','Minimum fee','30.00',0,10000,'Lowest allowed Pabili fee.'],
        ],
    ],
    'business-rider-pricing' => [
        'title' => 'Rider Booking KM',
        'description' => 'Official customer delivery fee and guaranteed rider earnings. Road distance and Philippine time are used; accepted bookings keep their original price.',
        'fields' => [
            ['rider_pricing_max_delivery_km','Maximum store-to-customer distance (km)','50.00',1,50,'Nearest open branch may be selected up to this road distance.'],
            ['rider_pricing_pickup_radius_km','Rider-to-store pickup radius (km)','3.00',0.5,3,'Smart Pabili riders must be this close to the pickup store.'],
            ['rider_pricing_customer_base','Customer base delivery fee','39.00',0,10000,'Customer delivery fee at 0 km before the time adjustment.'],
            ['rider_pricing_rider_base','Rider base earning','32.00',0,10000,'Guaranteed rider earning at 0 km before the time adjustment.'],
            ['rider_pricing_per_started_km','Per started kilometer','10.00',0,1000,'Added to both delivery fee and rider earning for every started road kilometer.'],
            ['rider_pricing_long_distance_km','Long-distance starts after (km)','30.00',1,50,'Bookings beyond this distance require explicit rider acceptance.'],
            ['rider_pricing_return_allowance_per_km','Remote return allowance / km','8.00',0,1000,'Added for every started kilometer beyond the long-distance threshold.'],
            ['rider_pricing_time_0000_0600','12 AM–6 AM adjustment','4.00',0,1000,'Philippine-time adjustment added to customer fee and rider earning.'],
            ['rider_pricing_time_0600_0900','6 AM–9 AM adjustment','4.00',0,1000,'Philippine-time adjustment added to customer fee and rider earning.'],
            ['rider_pricing_time_0900_1200','9 AM–12 NN adjustment','0.00',0,1000,'Philippine-time adjustment added to customer fee and rider earning.'],
            ['rider_pricing_time_1200_1500','12 NN–3 PM adjustment','2.00',0,1000,'Philippine-time adjustment added to customer fee and rider earning.'],
            ['rider_pricing_time_1500_1800','3 PM–6 PM adjustment','2.00',0,1000,'Philippine-time adjustment added to customer fee and rider earning.'],
            ['rider_pricing_time_1800_2100','6 PM–9 PM adjustment','4.00',0,1000,'Philippine-time adjustment added to customer fee and rider earning.'],
            ['rider_pricing_time_2100_2400','9 PM–12 AM adjustment','0.00',0,1000,'Philippine-time adjustment added to customer fee and rider earning.'],
        ],
    ],
    'business-pharmacy' => [
        'title' => 'Pharmacy Pricing',
        'description' => 'Pricing for prescription and pharmacy deliveries.',
        'fields' => [
            ['pharmacy_base_fee','Base fee','30.00',0,10000,'Starting pharmacy delivery fee.'],
            ['pharmacy_per_km','Per kilometer','0.00',0,1000,'Additional fee for every routed kilometer.'],
            ['pharmacy_min_fee','Minimum fee','30.00',0,10000,'Lowest allowed pharmacy delivery fee.'],
        ],
    ],
    'business-commission' => [
        'title' => 'Legacy Commission & Rider Split',
        'description' => 'Legacy production rates snapshotted when each transaction is created.',
        'fields' => [
            ['order_commission_pct','Normal order AYOO %','10.00',0,100,'AYOO share of normal orders.'],
            ['pabili_commission_pct','Pabili AYOO %','10.00',0,100,'AYOO share of Pabili transactions.'],
            ['pharmacy_commission_pct','Pharmacy AYOO %','10.00',0,100,'AYOO share of pharmacy transactions.'],
            ['rider_delivery_share_pct','Delivery fee credited to rider %','100.00',0,100,'Percentage of the delivery fee credited to the rider.'],
        ],
    ],
    'business-payout' => [
        'title' => 'Coverage & Payout',
        'description' => 'Payout limits and nationwide service behavior.',
        'fields' => [
            ['vendor_min_payout','Vendor minimum payout','500.00',0,10000000,'Minimum vendor withdrawal amount.'],
        ],
    ],
];

// The three shared road-fare fields are edited only in Master delivery pricing.
if($masterSettingsEmbedded){
    $businessGroups['business-rider-pricing']['title']='Advanced road fare rules (global)';
    $businessGroups['business-rider-pricing']['description']='Global distance, time and remote-return settings. Base fares and per-km pay are managed in Master Delivery Pricing.';
    $businessGroups['business-rider-pricing']['fields']=array_values(array_filter($businessGroups['business-rider-pricing']['fields'],static fn($field)=>!in_array($field[0],['rider_pricing_customer_base','rider_pricing_rider_base','rider_pricing_per_started_km'],true)));
    $businessGroups['business-commission']['title']='Legacy / fallback service commission';
    $businessGroups['business-commission']['description']='Fallback and separate Pabili/Pharmacy rates. These are not city-specific Master store commission rates.';
}
$financialKeys = array_keys($phase1Definition);
if (isset($phase1Definition[$requestedSettingsTab])) {
    $activeSettingsTab = $requestedSettingsTab;
} elseif (isset($businessGroups[$requestedSettingsTab]) || in_array($requestedSettingsTab, ['smart-dispatch','business-system','password'], true)) {
    $activeSettingsTab = $requestedSettingsTab;
} else {
    $activeSettingsTab = $financialKeys[0] ?? 'business-delivery';
}
$activeFinancial = $phase1Definition[$activeSettingsTab] ?? null;
$activeBusiness = $businessGroups[$activeSettingsTab] ?? null;
?>

<div class="settings-workspace">
  <aside class="panel settings-local-nav" aria-label="Settings categories">
    <div class="settings-local-head"><span class="eyebrow">SETTINGS MENU</span><h2>Configuration</h2><p>Select one category to review and edit.</p></div>
    <?php if ($phase1Definition): ?>
      <div class="settings-local-group"><small>VERSIONED / FALLBACK RULES</small>
        <?php foreach ($phase1Definition as $tabKey => $tab): ?>
          <a class="<?=$activeSettingsTab===$tabKey?'active':''?>" href="<?=e($settingsHref.$tabKey)?>"><span><?=e(strtoupper(substr($tabKey,0,2)))?></span><b><?=e($tab['title'])?></b><i>›</i></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <div class="settings-local-group"><small>BUSINESS SETTINGS</small>
      <?php foreach ($businessGroups as $tabKey => $group): ?>
        <a class="<?=$activeSettingsTab===$tabKey?'active':''?>" href="<?=e($settingsHref.$tabKey)?>"><span>BS</span><b><?=e($group['title'])?></b><i>›</i></a>
      <?php endforeach; ?>
      <a class="<?=$activeSettingsTab==='smart-dispatch'?'active':''?>" href="<?=e($settingsHref.'smart-dispatch')?>"><span>SD</span><b>Smart Dispatch</b><i>›</i></a>
      <a class="<?=$activeSettingsTab==='business-system'?'active':''?>" href="<?=e($settingsHref.'business-system')?>"><span>SY</span><b>System & Support</b><i>›</i></a>
    </div>
    <div class="settings-local-group"><small>ACCOUNT</small>
      <a class="<?=$activeSettingsTab==='password'?'active':''?>" href="account.php"><span>PW</span><b>My Account · Password</b><i>›</i></a>
    </div>
  </aside>

  <div class="settings-category-area">
    <?php if ($activeFinancial): ?>
      <section class="panel settings-category-panel">
        <div class="panel-head settings-category-head"><div><span class="eyebrow">VERSIONED FINANCIAL SETTINGS</span><h2><?=e($activeFinancial['title'])?></h2><p>Versioned rules used by their respective financial flows. Master profiles take priority where supported. Existing confirmed transactions keep their original amounts.</p></div><span class="badge success">PRODUCTION</span></div>
        <form method="post" action="actions.php" class="settings-single-form">
          <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="phase1_settings_save"><input type="hidden" name="settings_tab" value="<?=e($activeSettingsTab)?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>">
          <div class="settings-fields-grid">
            <?php foreach($activeFinancial['fields'] as $key=>$spec): $value=(string)($phase1Values[$key]??$spec[2]); $inputId='set_'.$key;?>
              <div class="settings-field">
                <div class="settings-field-header"><label for="<?=e($inputId)?>"><?=e($spec[0])?></label><?=ayooSettingsHelpButton($activeSettingsTab, (string)$key, (string)$spec[0], (string)$spec[1])?></div>
                <?php if($spec[1]==='boolean'):?><select id="<?=e($inputId)?>" name="<?=e($key)?>"> <option value="1" <?=$value==='1'?'selected':''?>>Enabled</option><option value="0" <?=$value!=='1'?'selected':''?>>Disabled</option></select>
                <?php elseif($spec[1]==='select'):?><select id="<?=e($inputId)?>" name="<?=e($key)?>"><?php foreach($spec[5] as $option=>$optionLabel):?><option value="<?=e($option)?>" <?=$value===(string)$option?'selected':''?>><?=e($optionLabel)?></option><?php endforeach;?></select>
                <?php else:?><input id="<?=e($inputId)?>" class="input" type="number" min="0" step="<?=$spec[1]==='integer'?'1':'0.01'?>" name="<?=e($key)?>" value="<?=e($value)?>"><?php endif;?>
                <small><?=e($spec[4])?></small>
              </div>
            <?php endforeach;?>
            <div class="settings-field"><div class="settings-field-header"><label for="set_effective_at">Effective time (optional)</label><?=ayooSettingsHelpButton($activeSettingsTab, 'effective_at', 'Effective time (optional)')?></div><input id="set_effective_at" class="input" type="datetime-local" name="effective_at"> <small>Leave blank to apply immediately to new transactions.</small></div>
          </div>
          <?php if(ayooPhase1CanEdit($admin)):?><div class="settings-form-actions"><span>Only new transactions use the updated values.</span><button class="btn primary" type="submit">Save <?=e($activeFinancial['title'])?></button></div><?php endif;?>
        </form>
      </section>

    <?php elseif ($activeBusiness): ?>
      <section class="panel settings-category-panel">
        <div class="panel-head settings-category-head"><div><span class="eyebrow">BUSINESS SETTINGS</span><h2><?=e($activeBusiness['title'])?></h2><p><?=e($activeBusiness['description'])?></p></div></div>
        <form method="post" action="actions.php" class="settings-single-form">
          <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="settings_save"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>">
          <div class="settings-fields-grid">
            <?php if($activeSettingsTab==='business-payout'):?><div class="settings-info-card"><b>Nationwide delivery</b><span>Rider availability, vendor registration and COD eligibility still use Service Cities.</span></div><?php endif;?>
            <?php foreach($activeBusiness['fields'] as [$key,$label,$default,$min,$max,$help]):?>
              <div class="settings-field"><div class="settings-field-header"><label for="set_<?=e($key)?>"><?=e($label)?></label><?=ayooSettingsHelpButton($activeSettingsTab, (string)$key, (string)$label)?></div><input id="set_<?=e($key)?>" class="input" name="<?=e($key)?>" type="number" min="<?=$min?>" max="<?=$max?>" step="0.01" value="<?=e($settings[$key]['setting_value']??$default)?>"><small><?=e($help)?></small></div>
            <?php endforeach;?>
            <?php if($activeSettingsTab==='business-payout'):?><div class="settings-field"><div class="settings-field-header"><label for="set_rider_min_payout">Rider minimum payout</label><?=ayooSettingsHelpButton($activeSettingsTab, 'rider_min_payout', 'Rider minimum payout')?></div><input id="set_rider_min_payout" class="input" type="number" value="0.00" readonly><small>No minimum — riders may request any positive available balance.</small></div><?php endif;?>
          </div>
          <div class="settings-form-actions"><span>Changes apply to the applicable new transactions only.</span><button class="btn primary" type="submit">Save <?=e($activeBusiness['title'])?></button></div>
        </form>
        <?php if($activeSettingsTab==='business-rider-pricing'): $preview=[];foreach(range(0,50) as $km){try{$preview[$km]=ayooRiderDistancePricing($pdo,(float)$km);}catch(Throwable $ignored){break;}}?>
          <div class="table-wrap"><table><thead><tr><th>Road KM</th><th>Customer delivery fee</th><th>Rider earning</th><th>Return allowance</th></tr></thead><tbody>
          <?php foreach($preview as $km=>$price):?><tr><td><?=$km?> km<?=$price['long_distance']?' · Long-distance':''?></td><td>₱<?=number_format((float)$price['delivery_fee'],2)?></td><td>₱<?=number_format((float)$price['rider_earning'],2)?></td><td>₱<?=number_format((float)$price['remote_return_allowance'],2)?></td></tr><?php endforeach;?>
          </tbody></table></div><p class="muted">Preview uses the current Philippine-time band: <?=e((string)($preview[0]['time_band']??''))?>. Checkout displays the final delivery fee before the customer places the order.</p>
        <?php endif;?>
      </section>

    <?php elseif ($activeSettingsTab === 'smart-dispatch'): $dispatchReady=ayooSmartDispatchReady($pdo); ?>
      <section class="panel settings-category-panel">
        <div class="panel-head settings-category-head"><div><span class="eyebrow">UNIFIED RIDER ASSIGNMENT</span><h2>Smart Dispatch Settings</h2><p>Controls ranking, offers and one queued next delivery. Distance fields here are fallback rules for bookings without a Master vehicle profile; city vehicle limits are edited in Master Coverage.</p></div><span class="badge <?=$dispatchReady?'success':'warning'?>"><?=$dispatchReady?'READY':'MIGRATION REQUIRED'?></span></div>
        <?php if(!$dispatchReady):?><div class="alert warning">Apply <code>database/053_smart_dispatch_v1.sql</code> locally before enabling these controls.</div><?php else:?>
        <form method="post" action="actions.php" class="settings-single-form">
          <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="smart_dispatch_save"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>">
          <div class="settings-fields-grid">
            <?php foreach([
              ['smart_dispatch_enabled','Smart Dispatch','boolean','1','Server selects the highest-ranked eligible rider.'],
              ['smart_dispatch_back_to_back_enabled','Back-to-back booking','boolean','1','Allow one queued next delivery near drop-off.'],
              ['smart_dispatch_cross_service_enabled','Cross-service matching','boolean','1','Allow Food, Mart, Pharmacy and Pabili combinations.'],
              ['smart_dispatch_max_pickup_eta_minutes','Maximum pickup ETA (minutes)','number','20','Reject candidates beyond this routed ETA.'],
              ['smart_dispatch_max_pickup_radius_km','Maximum pickup radius (km)','number','15','Shortlist and routed pickup boundary.'],
              ['smart_dispatch_bicycle_pickup_km','Bicycle: maximum pickup distance (km)','number','1','Road distance from rider to store.'],
              ['smart_dispatch_bicycle_delivery_km','Bicycle: maximum delivery distance (km)','number','3','Road distance from store to customer.'],
              ['smart_dispatch_bicycle_total_km','Bicycle: maximum total distance (km)','number','4','Pickup plus delivery; one booking at a time.'],
              ['smart_dispatch_manual_offer_timeout_seconds','Manual offer timeout (seconds)','number','15','Backend-authoritative acceptance countdown.'],
              ['smart_dispatch_back_to_back_trigger_minutes','Back-to-back trigger (minutes)','number','3','Reliable remaining delivery ETA required before queueing.'],
            ] as [$key,$label,$type,$default,$help]):$value=$settings[$key]['setting_value']??$default;?>
              <div class="settings-field"><label for="set_<?=e($key)?>"><?=e($label)?></label><?php if($type==='boolean'):?><select id="set_<?=e($key)?>" name="<?=e($key)?>"><option value="1" <?=$value==='1'?'selected':''?>>Enabled</option><option value="0" <?=$value!=='1'?'selected':''?>>Disabled</option></select><?php else:?><input class="input" id="set_<?=e($key)?>" name="<?=e($key)?>" type="number" min="1" step="<?=($key==='smart_dispatch_max_pickup_radius_km'||str_starts_with($key,'smart_dispatch_bicycle_'))?'0.1':'1'?>" value="<?=e($value)?>"><?php endif;?><small><?=e($help)?></small></div>
            <?php endforeach;?>
            <div class="settings-field"><label>Maximum queued bookings</label><input class="input" name="smart_dispatch_max_queued_bookings" type="number" value="1" readonly><small>V1 safety maximum is one and cannot be increased.</small></div>
          </div>
          <h3>Priority scoring</h3><p>All five weights must total exactly 100%.</p>
          <div class="settings-fields-grid">
            <?php foreach(['eta'=>'Pickup ETA','rating'=>'Rider rating','auto_accept'=>'Auto Accept','performance'=>'Completion / cancellation','fairness'=>'Fairness'] as $suffix=>$label):$key='smart_dispatch_weight_'.$suffix;$defaults=['eta'=>'40','rating'=>'20','auto_accept'=>'15','performance'=>'15','fairness'=>'10'];?>
              <div class="settings-field"><label for="set_<?=e($key)?>"><?=e($label)?> (%)</label><input class="input" id="set_<?=e($key)?>" name="<?=e($key)?>" type="number" min="0" max="100" step="0.1" value="<?=e($settings[$key]['setting_value']??$defaults[$suffix])?>"></div>
            <?php endforeach;?>
          </div>
          <div class="settings-form-actions"><span>COD safeguards cannot be overridden here.</span><button class="btn primary" type="submit">Save Smart Dispatch</button></div>
        </form>
        <?php endif;?>
      </section>
      <?php if($dispatchReady):$term=trim((string)($_GET['dispatch_q']??''));$params=[];$where='';if($term!==''){$where='WHERE CAST(l.service_id AS CHAR)=? OR CAST(l.rider_id AS CHAR)=? OR l.service=? OR l.event_type LIKE ?';$params=[$term,$term,$term,'%'.$term.'%'];}$st=$pdo->prepare("SELECT l.* FROM ayoo_dispatch_logs l {$where} ORDER BY l.id DESC LIMIT 100");$st->execute($params);$dispatchLogs=$st->fetchAll(PDO::FETCH_ASSOC);?>
      <section class="panel"><div class="panel-head"><div><span class="eyebrow">AUDIT TRAIL</span><h2>Dispatch Logs</h2><p>Scores, eligibility decisions, offers and assignment transitions. No customer details are shown.</p></div></div>
        <form method="get" class="settings-single-form"><?php if($masterSettingsEmbedded):?><input type="hidden" name="view" value="pricing"><?php else:?><input type="hidden" name="section" value="settings"><?php endif;?><input type="hidden" name="tab" value="smart-dispatch"><div class="settings-fields-grid one-column"><div class="settings-field"><label for="dispatch_q">Search order/request ID, rider ID, service or event</label><input class="input" id="dispatch_q" name="dispatch_q" value="<?=e($term)?>"></div></div></form>
        <div class="table-wrap"><table><thead><tr><th>Time</th><th>Booking</th><th>Rider</th><th>Decision</th><th>Score / ETA</th><th>Reason</th></tr></thead><tbody><?php foreach($dispatchLogs as $log):?><tr><td><?=e((string)$log['created_at_utc'])?> UTC</td><td><?=e(ucfirst((string)$log['service']))?> #<?=e((string)$log['service_id'])?></td><td><?=e($log['rider_id']!==null?'#'.$log['rider_id']:'—')?></td><td><?=e(str_replace('_',' ',(string)$log['event_type']))?><br><small><?=e((string)($log['assignment_mode']??''))?> <?=e((string)($log['assignment_state']??''))?></small></td><td><?=e($log['candidate_score']!==null?number_format((float)$log['candidate_score'],2):'—')?> / <?=e($log['pickup_eta_seconds']!==null?ceil((int)$log['pickup_eta_seconds']/60).' min':'—')?></td><td><?=e((string)$log['reason'])?></td></tr><?php endforeach;?><?php if(!$dispatchLogs):?><tr><td colspan="6">No matching dispatch activity.</td></tr><?php endif;?></tbody></table></div>
      </section><?php endif;?>

    <?php elseif ($activeSettingsTab === 'business-system'): ?>
      <section class="panel settings-category-panel">
        <div class="panel-head settings-category-head"><div><span class="eyebrow">BUSINESS SETTINGS</span><h2>System & Support</h2><p>Support contact and checkout availability controls.</p></div></div>
        <form method="post" action="actions.php" class="settings-single-form">
          <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="settings_save"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><input type="hidden" name="maintenance_mode_present" value="1"><input type="hidden" name="rider_face_recognition_present" value="1">
          <div class="settings-fields-grid one-column">
            <div class="settings-field"><div class="settings-field-header"><label for="set_support_email">Support email</label><?=ayooSettingsHelpButton('business-system', 'support_email', 'Support email')?></div><input id="set_support_email" class="input" type="email" name="support_email" value="<?=e($settings['support_email']['setting_value']??'')?>"><small>Shown to customers and partners who need assistance.</small></div>
            <div class="settings-field settings-toggle-row"><input id="set_maintenance_mode" type="checkbox" name="maintenance_mode" value="1" <?=($settings['maintenance_mode']['setting_value']??'0')==='1'?'checked':''?>><div><div class="settings-field-header"><label for="set_maintenance_mode">Pause new checkout</label><?=ayooSettingsHelpButton('business-system', 'maintenance_mode', 'Pause new checkout', 'boolean')?></div><small>Temporarily stop new Order, Pabili and Pharmacy checkout.</small></div></div>
            <div class="settings-field settings-toggle-row"><input id="set_rider_face_recognition" type="checkbox" name="rider_face_recognition_enabled" value="1" <?=($settings['rider_face_recognition_enabled']['setting_value']??'1')==='1'?'checked':''?>><div><div class="settings-field-header"><label for="set_rider_face_recognition">Rider Face Recognition</label><?=ayooSettingsHelpButton('business-system', 'rider_face_recognition_enabled', 'Rider Face Recognition', 'boolean')?></div><small>Enable for normal operation. Disable temporarily when testing the Rider app on an emulator; GPS and service-city checks remain active.</small></div></div>
          </div>
          <div class="settings-form-actions"><span>Face Recognition changes apply on the Rider app's next refresh.</span><button class="btn primary" type="submit">Save System Settings</button></div>
        </form>
      </section>

    <?php else: ?>
      <section class="panel settings-category-panel">
        <div class="panel-head settings-category-head"><div><span class="eyebrow">ACCOUNT SECURITY</span><h2>Admin Password</h2><p>Change the password for the currently signed-in administrator.</p></div></div>
        <form method="post" action="actions.php" class="settings-single-form password-form">
          <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="admin_password"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>">
          <div class="settings-fields-grid one-column"><div class="settings-field"><div class="settings-field-header"><label for="set_current_password">Current password</label><?=ayooSettingsHelpButton('password', 'current_password', 'Current password')?></div><input id="set_current_password" class="input" type="password" name="current_password" required></div><div class="settings-field"><div class="settings-field-header"><label for="set_new_password">New password</label><?=ayooSettingsHelpButton('password', 'new_password', 'New password')?></div><input id="set_new_password" class="input" type="password" name="new_password" minlength="8" required><small>Use at least 8 characters.</small></div></div>
          <div class="settings-form-actions"><span>Your other settings will not be changed.</span><button class="btn primary" type="submit">Change Password</button></div>
        </form>
      </section>
    <?php endif; ?>
  </div>
</div>
