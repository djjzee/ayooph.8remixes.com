<?php
declare(strict_types=1);
function check(bool $ok,string $name):void{if(!$ok)throw new RuntimeException('Production policy failed: '.$name);}
$root=dirname(__DIR__);
$sidebar=file_get_contents($root.'/admin/_sidebar.php');
$status=file_get_contents($root.'/admin/transaction_control.php');
$api=file_get_contents($root.'/admin/transaction_control_api.php');
$navigator=file_get_contents($root.'/admin/database_switch.php');
$integrations=file_get_contents($root.'/admin/integrations.php');
$testPage=file_get_contents($root.'/admin/smart_pabili_test.php');
$checker=file_get_contents($root.'/deployment/check-financial-mode-isolation.php');
$guide=file_get_contents($root.'/deployment/AYOO_LIVE_FIRST_LAUNCH.md');
check(str_contains($sidebar,"'Production Status'"),'production status navigation must exist');
foreach(['Online Model 2 Test','Switch Database','Sandbox / Live'] as $label){
    check(!str_contains($sidebar,"adminNavItem('model2test','".$label."'") &&
          !str_contains($sidebar,"adminNavItem('database_switch','".$label."'") &&
          !str_contains($sidebar,"adminNavItem('transactioncontrol','".$label."'"),'test and switch controls hidden');
}
check(str_contains($status,'AYOO LIVE PRODUCTION'),'read-only live status screen');
check(!str_contains($status,'data-set-mode')&&!str_contains($status,'data-open-reset'),'no mode switch or reset button');
check(!str_contains($status,'ayooPaymentWriteMode('),'status never changes payment acceptance');
check(str_contains($status,'AYOO_PRODUCTION_LOCK'),'server lock readiness visible');
check(str_contains($status,'PAYMONGO_LIVE_WEBHOOK_SECRET'),'live webhook readiness visible');
check(str_contains($api,'http_response_code(403)'),'retired financial action route must reject legacy requests');
check(!str_contains($api,'tcRunStep(')&&!str_contains($api,'ayooPaymentWriteMode('),'no destructive actions remain');
check(str_contains($navigator,"Location: transaction_control.php"),'old environment-switch URL redirects');
check(str_contains($testPage,'http_response_code(404)'),'Model 2 sandbox setup is no longer available');
check(str_contains($integrations,"\$action==='payment_mode'"),'explicitly reject legacy mode actions');
check(str_contains($integrations,"throw new RuntimeException('The payment environment is fixed"),'mode switching cannot be submitted by POST');
check(str_contains($integrations,'ARRAY_FILTER_USE_BOTH'),'hide TEST keys in production UI');
check(str_contains($checker,"'safe_to_auto_enable'=>false"),'audit must not auto-enable LIVE');
check(str_contains($checker,"PHP_SAPI!=='cli'"),'audit not exposed to the web');
check(str_contains($guide,'restore-test'),'backup must still be mandatory');
echo "LIVE-only production Admin navigation, hard-disabled financial switching and readiness guards verified.\n";
