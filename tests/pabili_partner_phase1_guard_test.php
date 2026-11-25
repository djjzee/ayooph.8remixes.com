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
echo "Partner portal static safety checks passed\n";
