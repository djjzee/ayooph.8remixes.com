<?php
declare(strict_types=1);
$root=dirname(__DIR__);
function ppGuard(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$bridge=file_get_contents($root.'/admin/_pabili_partner_catalog_bridge.php');
$portal=file_get_contents($root.'/pabili/partner/index.php');
$map=file_get_contents($root.'/admin/_map_live_entities.php');
$payments=file_get_contents($root.'/api/v1/_smart_pabili_v3_payments.php');
ppGuard(str_contains($bridge,"'smart_pabili','inactive'"),'New branch must be inactive');
ppGuard(str_contains($bridge,'VALUES(?,?,0,0,0,?)'),'New branch checkout must be off');
ppGuard(str_contains($bridge,'Finish active orders before importing'),'Guard active-order catalog sync');
ppGuard(str_contains($bridge,'ayooSoSaveBranchProduct'),'Use existing branch catalog writer');
ppGuard(str_contains($portal,'ppLockAccount($p,$id)'),'Serialize seller mutations against import');
ppGuard(str_contains($portal,'!ppCatalogLinkReady($p)'),'Require link migration before accepting signup');
ppGuard(str_contains($map,"pabili_partner_id"),'Map must include partner identity');
ppGuard(str_contains($payments,'merchant_qr_required: Ask the cashier'),'Existing personal QR rejection retained');
ppGuard(!str_contains($bridge,'ayooSoActivateSmartBranch('),'Import cannot activate purchasing');
ppGuard(!str_contains($bridge,'ayoo_sp_v3_recipients'),'Import cannot approve recipients');
$sidebar=file_get_contents($root.'/admin/_sidebar.php');
$list=file_get_contents($root.'/admin/pabili_partners.php');
ppGuard(str_contains($sidebar,"adminHasPermission('vendors.manage',\$admin)?adminNavItem('pabilipartners','Pabili Partners','PP','pabili_partners.php'"),'Permission-scoped Pabili Partners sidebar link');
ppGuard(str_contains($list,"requireAdminPermission('vendors.manage')"),'Partner list permission remains');
ppGuard(str_contains($list,'No Pabili Partners registered yet.'),'Empty partner list state');
$operators=file_get_contents($root.'/admin/operators.php');
foreach(['pabilipartners'=>$list,'operators'=>$operators] as $section=>$page){
    ppGuard(str_contains($page,"adminSidebar(\$admin,'".$section."'"),'Shared Admin sidebar: '.$section);
    foreach(['class="app-shell"','class="main ayoo-main"','class="topbar ayoo-topbar"','data-menu-close','assets/admin.css?v=28','assets/admin.js?v=24'] as $marker)ppGuard(str_contains($page,$marker),'Shared Admin shell: '.$section.' '.$marker);
}
ppGuard(!str_contains($list,'/pabili/partner/portal.css'),'Do not mix public registration CSS with Admin');
foreach(['department-tabs','table-panel','For Review','Active','Suspended','ayooBrandSaveWeek','ayooSoAdminAction','1080 × 360 WebP','960 × 540 WebP'] as $marker)ppGuard(str_contains($list,$marker),'Partner table/settings: '.$marker);
ppGuard(str_contains($list,"'scope'=>'branch'"),'Banner upload uses linked branch, not a posted identifier');
ppGuard(str_contains($list,'verifyCsrf()'),'Partner settings require CSRF');
$branchJoin='b.branch_key COLLATE utf8mb4_bin=l.branch_key COLLATE utf8mb4_bin AND b.brand_slug COLLATE utf8mb4_bin=l.brand_slug COLLATE utf8mb4_bin';
ppGuard(substr_count($list,$branchJoin)===2,'Both list and settings lookups normalize mixed UTF8MB4 identifier collations');
ppGuard(str_contains($list,'s.branch_key COLLATE utf8mb4_bin=l.branch_key COLLATE utf8mb4_bin'),'Catalog store join normalizes identifier collation');
$settings=file_get_contents($root.'/pabili/partner/_settings.php');
ppGuard(str_contains($portal,'?tab=settings'),'Partner Settings tab');
ppGuard(str_contains($settings,'password_verify'),'Payment account edits require current password');
ppGuard(str_contains($settings,"VALUES(?,?,?,'pending')"),'Additional personal accounts are pending only');
ppGuard(!str_contains($settings,'ON DUPLICATE KEY UPDATE account_type'),'Adding accounts cannot overwrite registration account');
ppGuard(str_contains($portal,'Add Personal GCash Account'),'Partner can add multiple GCash accounts');
ppGuard(str_contains($settings,'already registered for your store'),'Duplicate number rejection');
ppGuard(str_contains($bridge,'ppApplySellerSettings'),'Reviewed settings sync exists');
ppGuard(str_contains($list,'apply_partner_settings'),'Admin explicit settings review');
require_once $root.'/pabili/partner/_settings.php';
$hours=array_fill(1,7,['mode'=>'closed']);$hours[1]=['mode'=>'hours','open'=>'18:00','close'=>'02:00'];$hours[2]=['mode'=>'all_day'];
$parsed=ppDraftHours($hours);ppGuard($parsed[1]===['open'=>'18:00','close'=>'02:00']&&$parsed[2]===['all_day'=>1]&&$parsed[7]===['closed'=>1],'Weekly schedule normalization');
$hours[1]['close']='18:00';$rejected=false;try{ppDraftHours($hours);}catch(RuntimeException $e){$rejected=true;}ppGuard($rejected,'Reject equal schedule times');
echo "Partner portal static safety checks passed\n";
