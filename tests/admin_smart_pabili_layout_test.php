<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$page=file_get_contents($root.'/admin/smart_pabili.php');
$css=file_get_contents($root.'/admin/assets/smart-pabili-admin.css');
function checkLayout(bool $condition,string $label):void {
 if(!$condition)throw new RuntimeException('Smart Pabili Admin layout: '.$label);
}
checkLayout(str_contains($page,"require_once __DIR__.'/_sidebar.php';"),'Sidebar module required');
checkLayout(str_contains($page,"adminSidebar(\$admin,'pabili',[],adminRbacReady(\$pdo))"),'Shared sidebar must render');
checkLayout(str_contains($page,'class="app-shell"'),'Standard Admin shell missing');
checkLayout(str_contains($page,'class="sidebar-scrim" data-menu-close'),'Mobile menu backdrop must close');
checkLayout(str_contains($page,'data-menu aria-label="Open Admin navigation"'),'Accessible mobile menu trigger missing');
checkLayout(str_contains($page,'class="main ayoo-main sp-main"'),'Main must have sidebar-aware spacing');
checkLayout(str_contains($page,'assets/admin.js?v=24'),'Shared nav JS missing');
checkLayout(str_contains($page,'assets/smart-pabili-admin.css?v=1'),'Scoped responsive stylesheet missing');
checkLayout(str_contains($page,'class="sp-table-scroll"'),'Responsive horizontal table containers missing');
checkLayout(str_contains($page,'class="sp-module-grid"'),'Financial controls layout grouping missing');
checkLayout(str_contains($page,'adminSpV2Panel($pdo)'),'Existing V2 actions/monitor retained');
checkLayout(str_contains($page,'smart_pabili_v3.php'),'Secure V3 finance link retained');
checkLayout(str_contains($page,"if(!ayooSpTestEnabled(\$pdo))"),'TEST-only financial operations guard retained');
checkLayout(str_contains($page,"WHERE o.financial_livemode="),'Financial mode order separation retained');
checkLayout(str_contains($page,'name="action" value="cancel"'),'Existing controlled cancellation action retained');
checkLayout(str_contains($page,'vendor_store_access.php'),'Existing vendor review action retained');
checkLayout(!str_contains($page,'class="verification-shell"'),'Legacy full-width shell must be removed');
checkLayout(str_contains($css,'@media(max-width:760px)'),'Mobile breakpoint missing');
checkLayout(str_contains($css,'overflow-x:auto'),'Tables must scroll on small screens');
checkLayout(str_contains($css,'.sp-admin-page'),'All styles must scope to Smart Pabili Admin page');
checkLayout(!str_contains($page,'ayooPaymentWriteMode('),'No payment mode toggle introduced');
echo "Smart Pabili shared Admin sidebar, responsiveness, legacy actions and finance guards verified.\n";
