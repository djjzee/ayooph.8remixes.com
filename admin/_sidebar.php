<?php
/** Shared sidebar for Admin Dashboard and Command Center. */
/** Tagalog explanations are display-only: no changes to routes, permissions or business actions. */
function adminNavHelp(string $key): string {
    static $help = [
        'commandcenter' => 'Live monitoring ng ongoing bookings, rider locations, online vendors at mga order na kailangang asikasuhin agad.',
        'dashboard' => 'Pangkalahatang buod ng orders, customers, vendors, riders at kinita ng AYOO. Dito unang titingin ng business performance.',
        'orders' => 'Lahat ng normal na Food, Mart at store orders. Makikita ang customer, tindahan, rider, bayad at status ng delivery.',
        'pabili' => 'Mga request na bibili ang rider ng item para sa customer. Dito makikita ang listahan, resibo at status.',
        'pharmacy' => 'Mga order o request ng gamot at pharmacy items, kasama ang reseta kung mayroon at delivery status.',
        'brandbranches' => 'Mga branch, pickup pin at hiwalay na menu at presyo bawat brand. Model 1 muna.',
        'storeorganizer' => 'Store types, brands, shared products at physical branches. Dito inaayos ang branch prices, oras, pickup pins at branding.',
        'pabilipartners' => 'Mga nag-register na Pabili Partner, kanilang pickup location, produkto at payment account review.',
        'vendors' => 'Listahan ng mga tindahang partner ng AYOO. Tingnan ang account, status, produkto, sales at iba pang records.',
        'riders' => 'Listahan at status ng riders, pati mga impormasyon sa delivery at pending COD remittances.',
        'customers' => 'Mga customer account, order history at impormasyon tungkol sa verification status.',
        'products' => 'Mga produktong naka-list sa mga tindahan. Tingnan at pamahalaan ang availability ng item.',
        'promos' => 'Gumawa at mamahala ng promo codes, vouchers at discounts para sa AYOO orders.',
        'money' => 'Dito sinusuri ang sales, vendor at rider earnings, COD, payout queue at transaction records. Bawat payout ay may verification at review bago iproseso.',
        'payouts' => 'Mga dating vendor at rider payout requests na puwedeng i-approve, i-reject o markahang paid. Ang bagong settlement at reconciliation ay nasa Finance & Settlements.',
        'finance' => 'Tingnan ang AYOO commissions, financial records at manual adjustments. Hindi ito pareho sa pag-withdraw ng wallet balance.',
        'wallet' => 'Dito inaasikaso ang AYOO Pay withdrawal queue, source account at pag-reconcile ng payout transfers. Hindi ito kapareho ng Finance reports.',
        'reports' => 'Mga ulat tungkol sa orders, revenue, vendor at rider performance. Puwedeng pumili ng petsa at mag-export ng report.',
        'social' => 'Pamamahala ng vendor social posts, comments at mga ni-report na content.',
        'homecontent' => 'Ayusin ang banners, campaign priority at recommended stores na lumalabas sa homepage ng AYOO Customer.',
        'serviceareas' => 'Piliin at i-activate ang mga lungsod kung saan puwedeng mag-order o mag-operate ang AYOO.',
        'apps' => 'Pamamahala ng AYOO Android app download links at APK files para sa Customer, Vendor at Rider.',
        'privacy' => 'Mga request ng user para sa privacy o account deletion. Dapat suriin bago iproseso.',
        'integrations' => 'PayMongo LIVE, Google sign-in, Maps, Firebase, API keys at app links. Master Admin at CEO lamang.',
        'transactioncontrol' => 'Read-only production status: payment acceptance, PayMongo keys at server lock.',
        'mastersettings' => 'Central pricing, commission, vehicle coverage, earnings at funded incentives kada city.',
        'settings' => 'Mga patakaran ng AYOO tulad ng commissions, delivery fees, COD, payouts at iba pang system configuration.',
        'imageoptimizer' => 'Gumawa ng mas maliit na AVIF copies habang pinapanatili ang original JPG, PNG at WebP bilang fallback.',
        'staff' => 'Gumawa at mamahala ng AYOO admin at office staff accounts.',
        'roles' => 'Tukuyin kung aling features at actions ang puwedeng ma-access ng bawat staff role.',
        'audit' => 'History ng mahahalagang admin actions at pagbabago sa system. Ginagamit sa pag-check kung sino ang gumawa ng action.',
        'trash' => 'Mga record na na-delete sa admin. Puwedeng i-restore o permanenteng burahin kapag pinayagan.',
    ];
    return $help[$key] ?? 'Impormasyon tungkol sa menu na ito.';
}
function adminNavItem(string $key,string $label,string $icon,string $href,bool $active=false,int $badge=0,bool $topLevel=false): string {
    $b = $badge>0?'<em>'.(int)$badge.'</em>':'';
    $description = adminNavHelp($key);
    $id = 'nav-help-'.preg_replace('/[^a-z0-9_-]/','',$key);
    $linkClass=trim(($active?'active ':'').($topLevel?'admin-nav-group-toggle':''));
    return '<div class="nav-entry">'
        .'<a class="'.e($linkClass).'" href="'.e($href).'" title="'.e($description).'"><span>'.e($icon).'</span>'.e($label).$b.'</a>'
        .'<button class="nav-info-toggle" type="button" aria-label="Ano ang '.e($label).'?" aria-controls="'.e($id).'" aria-expanded="false" title="Ipaliwanag ang menu">ⓘ</button>'
        .'<p class="nav-info-copy" id="'.e($id).'" hidden>'.e($description).'</p>'
        .'</div>';
}
function navLink(string $key,string $label,string $icon,string $section,int $badge=0): string { return adminNavItem($key,$label,$icon,'index.php?section='.$key,$key===$section,$badge); }
function navLinkIf(array $admin,string $permission,string $key,string $label,string $icon,string $section,int $badge=0): string { return adminHasPermission($permission,$admin)?navLink($key,$label,$icon,$section,$badge):''; }

/** Groups authorized menu items only. Does not alter permissions, links or actions. */
function adminNavGroup(string $key,string $label,array $entries,bool $isCurrent): string {
    $entries=array_values(array_filter($entries,static fn($html): bool => is_string($html) && trim($html)!==''));
    if ($entries===[]) return '';
    $id='admin-nav-panel-'.$key;
    return '<section class="admin-nav-group'.($isCurrent?' is-current':'').'" data-admin-nav-group="'.e($key).'">'
        .'<button type="button" class="admin-nav-group-toggle" aria-controls="'.e($id).'" aria-expanded="'.($isCurrent?'true':'false').'">'
        .'<span class="admin-nav-group-label">'.e($label).'</span>'
        .'<span class="admin-nav-group-arrow" aria-hidden="true">›</span>'
        .'</button>'
        .'<div class="admin-nav-group-content" id="'.e($id).'"'.($isCurrent?'':' hidden').'>'
        .implode('', $entries).'</div></section>';
}


function adminSidebar(array $admin,string $section,array $counts,bool $rbacReady): string {
    $counts += array_fill_keys(['active_orders','active_pabili','active_pharmacy','pending_vendor_applications','pending_rider_applications','pending_customer_reviews','pending_payouts','social_reports','trash'],0);
    ob_start();
?>
<aside class="sidebar ayoo-sidebar" id="sidebar">
    <div class="sidebar-glow sidebar-glow-one"></div><div class="sidebar-glow sidebar-glow-two"></div>
    <div class="logo ayoo-side-logo"><img src="assets/ayoo-logo-clean.webp" alt="AYOO"><div><b>ayoo</b><small>CONTROL CENTER</small></div></div>
    <nav aria-label="AYOO Admin main menu">
<div class="nav-info-hint">May tanong sa isang menu? Pindutin ang ⓘ.</div>
<div class="admin-nav-group-list">
<?=adminNavGroup('overview','OVERVIEW',[
    navLinkIf($admin,'dashboard.view','dashboard','Dashboard','DB',$section),
    adminHasPermission('commandcenter.view',$admin)?adminNavItem('commandcenter','Command Center','CC','command_center.php',$section==='commandcenter',(int)($counts['active_bookings_total']??(($counts['active_orders']??0)+($counts['active_pabili']??0)+($counts['active_pharmacy']??0)))):'',
],in_array($section,['dashboard','commandcenter'],true))?>
<?=adminNavGroup('bookings','BOOKINGS & DELIVERY',[
    navLinkIf($admin,'orders.view','orders','Orders','OR',$section,$counts['active_orders']),
    navLinkIf($admin,'pabili.view','pabili','Pabili','PB',$section,$counts['active_pabili']),
    navLinkIf($admin,'pharmacy.view','pharmacy','Pharmacy','PH',$section,$counts['active_pharmacy']),
    adminHasPermission('riders.view',$admin)?adminNavItem('shared_trips','Shared Deliveries Monitoring','SD','shared_trips.php',$section==='shared_trips'):'',
],in_array($section,['orders','pabili','pharmacy','shared_trips'],true))?>
<?=adminNavGroup('partners','PARTNERS & CUSTOMERS',[
    adminHasPermission('vendors.manage',$admin)?adminNavItem('storeorganizer','Store Organizer','SO','store_organizer.php',$section==='storeorganizer'):'',
    navLinkIf($admin,'vendors.view','vendors','Vendors','VN',$section,$counts['pending_vendor_applications']),
    adminHasPermission('vendors.manage',$admin)?adminNavItem('pabilipartners','Pabili Partners','PP','pabili_partners.php',$section==='pabilipartners'):'',
    navLinkIf($admin,'riders.view','riders','Riders','RD',$section,$counts['pending_rider_applications']),
    in_array($admin['admin_level']??'',['master','ceo'],true)?adminNavItem('operators','Operators Management','OP','operators.php',$section==='operators'):'',
    navLinkIf($admin,'customers.view','customers','Customers','CU',$section,$counts['pending_customer_reviews']),
    navLinkIf($admin,'products.view','products','Products','PR',$section),
],in_array($section,['vendors','riders','customers','products','brandbranches','pabilistores','storeorganizer','operators','pabilipartners'],true))?>
<?php
$financeNavVisible = adminHasPermission('finance.view',$admin)||adminHasPermission('finance.manage',$admin)||adminHasPermission('payouts.view',$admin)||adminHasPermission('reports.view',$admin);
$financeNavActive = in_array($section,['money','finance','wallet','payouts','reports'],true);
?>
<?php if ($financeNavVisible): ?>
<section class="admin-nav-group<?= $financeNavActive?' is-current':'' ?>" aria-label="Finance & Operations">
<?=adminNavItem('money','Finance & Operations','₱','money_management.php',$financeNavActive,adminHasPermission('payouts.view',$admin)?(int)($counts['pending_payouts']??0):0,true)?>
<?=adminHasPermission('finance.view',$admin)?adminNavItem('cod','COD & Remittances','CD','cod.php',$section==='cod'):''?>
</section>
<?php endif; ?>
<?=adminNavGroup('marketing','MARKETING & CONTENT',[
    ($admin['admin_level']??'')==='master'?adminNavItem('pushsetup','Push Setup','PS','push_setup.php',$section==='pushsetup'):'',
    (in_array($admin['admin_level']??'',['master','ceo'],true)||adminHasPermission('news.publish',$admin))?adminNavItem('newspush','News & Push Notifications','NP','news_push.php',$section==='newspush'):'',
    navLinkIf($admin,'promos.view','promos','Promotions','PM',$section),
    navLinkIf($admin,'social.view','social','Social Feed','SF',$section,$counts['social_reports']),
    navLinkIf($admin,'homecontent.view','homecontent','Home Content','HC',$section),
],in_array($section,['promos','social','homecontent'],true))?>
<?=adminNavGroup('platform','APP & SETTINGS',[
    navLinkIf($admin,'serviceareas.view','serviceareas','Service Cities','SC',$section),
    navLinkIf($admin,'apps.view','apps','App Builds','AB',$section),
    adminHasPermission('privacy.view',$admin)?adminNavItem('privacy','Privacy Requests','PV','privacy_requests.php',$section==='privacy'):'',
    (in_array($admin['admin_level']??'',['master','ceo'],true)&&adminHasPermission('settings.manage',$admin)&&adminHasPermission('finance.manage',$admin))?adminNavItem('mastersettings','Master System Settings','MS','smart_pabili_v3.php?view=pricing',$section==='mastersettings'):'',
    !(in_array($admin['admin_level']??'',['master','ceo'],true)&&adminHasPermission('settings.manage',$admin)&&adminHasPermission('finance.manage',$admin))?navLinkIf($admin,'settings.view','settings','System Settings','ST',$section):'',
    adminHasPermission('settings.manage',$admin)?adminNavItem('imageoptimizer','Image Optimizer','IM','image_optimizer.php',$section==='imageoptimizer'):'',
    in_array($admin['admin_level']??'',['master','ceo'],true)?adminNavItem('integrations','APIs & Keys','API','integrations.php',$section==='integrations'):'',
    ($admin['admin_level']??'')==='master'?adminNavItem('transactioncontrol','Production Status','PR','transaction_control.php',$section==='transactioncontrol'):'',
],in_array($section,['serviceareas','apps','privacy','settings','mastersettings','imageoptimizer','integrations','transactioncontrol'],true))?>
<?=adminNavGroup('administration','ADMIN & SECURITY',[
    $rbacReady?navLinkIf($admin,'staff.view','staff','Staff Accounts','SA',$section):'',
    $rbacReady?navLinkIf($admin,'roles.view','roles','Roles & Permissions','RB',$section):'',
    navLinkIf($admin,'audit.view','audit','Audit Logs','AL',$section),
    navLinkIf($admin,'audit.view','trash','Deleted Data','TR',$section,$counts['trash']),
],in_array($section,['staff','roles','audit','trash'],true))?>
</div>
    </nav>
    <div class="side-help"><span>?</span><div><b>AYOO Control Center</b><small>Dashboard at live operations</small></div></div>
    <div class="side-bottom"><div class="admin-mini"><div class="avatar"><?=e(strtoupper(substr((string)$admin['name'],0,1)))?></div><div><b><?=e($admin['name'])?></b><small><?=e($admin['email'])?></small></div></div><div class="side-account-links"><a href="account.php">My account</a><a class="logout" href="logout.php">Sign out →</a></div></div>
<?php if(adminHasPermission('calls.initiate',$admin)): ?><a href="calls.php" class="btn primary">AYOO Internet Call</a><?php endif; ?>
</aside>
<?php
    return (string)ob_get_clean();
}

