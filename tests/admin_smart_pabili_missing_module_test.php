<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$entry=file_get_contents($root.'/admin/smart_pabili.php');
$finance=file_get_contents($root.'/api/v1/_smart_pabili_finance.php');
$v2=file_get_contents($root.'/admin/_smart_pabili_v2_admin.php');
function assertPage(bool $ok,string $message):void {
 if(!$ok)throw new RuntimeException('Smart Pabili Admin repair: '.$message);
}
assertPage(!str_contains($entry,"require_once __DIR__.'/_smart_pabili_operations.php'"),
           'missing legacy module still required');
assertPage(!str_contains($entry,'adminSpOperationalPanel(') &&
           !str_contains($entry,'adminSpOperationalAction('),
           'undefined legacy UI or finance action still called');
assertPage(str_contains($entry,'Legacy purchase-transfer actions are unavailable here'),
           'old transfer posts must be rejected rather than invented');
assertPage(str_contains($entry,'smart_pabili_v3.php'),
           'secure V3 operational finance must remain accessible');
assertPage(str_contains($entry,'adminSpV2Panel($pdo)'),
           'existing V2 review panel must be preserved');
assertPage(str_contains($entry,'ayooFinancialLivemode()'),
           'orders must remain scoped to active financial mode');
assertPage(str_contains($entry,'$readWarnings'),
           'read-only query errors should show safe errors instead of a generic 500');
assertPage(str_contains($finance,'function ayooSpOperationalReady('),
           'shared operational finance module must still exist');
assertPage(str_contains($v2,'function adminSpV2Panel('),
           'V2 admin module must still exist');
assertPage(!preg_match('/\b(?:DROP|TRUNCATE|DELETE)\s+(?:TABLE|FROM)\b/i',$entry),
           'no dangerous SQL deletion introduced in the page');
echo "Smart Pabili missing-module fatal removed; operational finance and active-mode checks verified.\n";
