<?php
declare(strict_types=1);
require_once __DIR__.'/../api/v1/_phase1_financial.php';
class DummyPdoForRendering extends PDO {public function __construct(){}}
function ayooPhase1Ready(PDO $pdo):bool{return false;}
function ayooPhase1CanEdit(array $admin):bool{return $admin['admin_level']==='ceo';}
function e(?string $s):string{return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function money(float|int|string $v):string{return '₱'.number_format((float)$v,2);}
$_SERVER['REQUEST_URI']='/admin/index.php?section=settings';
$pdo=new DummyPdoForRendering();$admin=['admin_level'=>'staff'];$environmentMode='test';$csrf='test-csrf';$settings=[];
$tabs=['commissions','delivery','cod','vendor','rider','security','simulator','history'];
foreach($tabs as $tab){
 $_GET=['settings_tab'=>$tab];ob_start();require __DIR__.'/../admin/_phase1_settings_panel.php';$html=ob_get_clean();
 if(!str_contains($html,'AYOO FINANCIAL SETTINGS')||!str_contains($html,'Database migration required')||!str_contains($html,'Commission Simulator'))throw new RuntimeException('Failed render: '.$tab);
 if($tab==='simulator' && !str_contains($html,'data-p1-result="customer_total_payment"'))throw new RuntimeException('Simulator missing outputs');
 if($tab==='history' && !str_contains($html,'Financial Settings Change History'))throw new RuntimeException('History not rendered');
 echo "PASS phase1 tab renders: $tab\n";
}
