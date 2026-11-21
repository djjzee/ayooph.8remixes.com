<?php
declare(strict_types=1);
function check(bool $ok,string $name):void{if(!$ok)throw new RuntimeException('Live first policy failure: '.$name);}
$root=dirname(__DIR__);
$nav=file_get_contents($root.'/admin/database_switch.php');
$sidebar=file_get_contents($root.'/admin/_sidebar.php');
$control=file_get_contents($root.'/admin/transaction_control_api.php');
$controlUi=file_get_contents($root.'/admin/transaction_control.php');
$integrations=file_get_contents($root.'/admin/integrations.php');
$checker=file_get_contents($root.'/deployment/check-financial-mode-isolation.php');
$guide=file_get_contents($root.'/deployment/AYOO_LIVE_FIRST_LAUNCH.md');
check(str_contains($nav,"'AYOO_STAGING_APP_URL'"),'staging is opt-in, never inferred');
check(str_contains($nav,"if(\$stagingBase===null)"),'no staging switch unless configured');
check(str_contains($nav,'Open TEST Admin'),'navigation to isolated test Admin offered after setup');
check(str_contains($nav,"'https'"),'HTTPS-only environment URLs');
check(str_contains($nav,".8remixes.com"),'switch targets must be allowlisted');
check(!str_contains($nav,'ayooPaymentWriteMode('),'navigation must never enable provider money movement');
check(!preg_match('/\b(?:DELETE|TRUNCATE|UPDATE|INSERT)\s+(?:FROM|INTO|[A-Za-z_])/i',$nav),
      'environment navigator never issues financial data mutations');
check(str_contains($sidebar,"'database_switch','Switch Database'"),'Master Admin navigation present');
check(str_contains($control,"if(\$mode==='test' && ayooEnv('AYOO_PRODUCTION_LOCK','0')==='1')"),
      'production TEST payment activation locked');
check(str_contains($control,"if(ayooEnv('AYOO_PRODUCTION_LOCK','0')==='1')"),
      'financial reset and virtual-fund operations locked');
check(str_contains($integrations,"if(\$mode==='test'&&ayooEnv('AYOO_PRODUCTION_LOCK','0')==='1')"),
      'alternate settings route cannot bypass production lock');
check(str_contains($controlUi,'if(!$productionLocked)'), 'LIVE-only UI hides Sandbox option');
check(str_contains($checker,"'safe_to_auto_enable'=>false"),'read-only preflight never authorizes live');
check(str_contains($checker,"PHP_SAPI!=='cli'"),'read-only script is not public web endpoint');
check(str_contains($guide,'restore-test'), 'launch requires database backup verification');
check(str_contains($guide,'not a substitute for the audit'),'existing cleanup not blindly safe');
echo "LIVE-first separate-database navigation, production lock, and no-destructive-launch policy verified.\n";
