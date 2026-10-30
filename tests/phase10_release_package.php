<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$dir=$root.'/database/phase10';
$required=['PRE_DEPLOYMENT_CHECK.sql','PRODUCTION_MIGRATION.sql','POST_DEPLOYMENT_VERIFY.sql','DATA_RECONCILIATION.sql'];
$checks=0;
foreach($required as $file){$checks++;if(!is_file($dir.'/'.$file))throw new RuntimeException("Missing {$file}");}
$migration=file_get_contents($dir.'/PRODUCTION_MIGRATION.sql');
if(!is_string($migration))throw new RuntimeException('Migration unreadable');
foreach(['027_ayoo_wallet','035_phase1_admin_financial_settings','036_phase2_road_delivery','037_phase3_commissions','038_phase4_handover','039_phase5_cod_accountability','040_phase6_settlements','042_phase9_security_readiness'] as $version){$checks++;if(!str_contains($migration,$version))throw new RuntimeException("Missing version {$version}");}
$checks++;if(preg_match('/\b(?:DROP|TRUNCATE|DELETE)\b\s+(?:TABLE|FROM)?/i',$migration))throw new RuntimeException('Destructive SQL found');
$checks++;if(!str_contains($migration,"setting_key='automatic_real_money_payout'")||!str_contains($migration,"default_value='0'"))throw new RuntimeException('Automatic payouts are not disabled');
$checks++;if(!str_contains($migration,'checksum_sha256'))throw new RuntimeException('Migration checksums not recorded');
echo "Phase 10 release package checks passed: {$checks}\n";
