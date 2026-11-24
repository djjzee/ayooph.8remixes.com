<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_operators.php';
function opAssert(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);echo 'PASS: '.$label.PHP_EOL;}
function opReject(callable $fn,string $label):void{try{$fn();}catch(RuntimeException $e){opAssert(true,$label);return;}throw new RuntimeException('FAIL: '.$label);}
$date=(new DateTimeImmutable('+2 days',new DateTimeZone('Asia/Manila')))->format('Y-m-d');
$in=['first_name'=>'Sample','middle_name'=>'','last_name'=>'Applicant','age'=>'30','address'=>'Test address','email'=>'sample@example.test','city'=>'Iligan City','motivation'=>'Recruit a fleet','questions'=>'','phone'=>'09123456789','recruit_range'=>'26-50','capital_range'=>'50000-99999','experience'=>'yes','meeting_method'=>'online','meeting_date'=>$date,'meeting_time'=>'10:00','equipment'=>'1','consent'=>'1'];
$v=ayooOperatorApplication($in);
opAssert($v['phone']==='+639123456789'&&$v['preferred_at']===$date.' 10:00:00','Valid application and Philippine time');
opReject(fn()=>ayooOperatorApplication(array_replace($in,['age'=>'17'])),'Reject minor applicants');
opReject(fn()=>ayooOperatorApplication(array_replace($in,['equipment'=>'0'])),'Equipment agreement required');
opReject(fn()=>ayooOperatorApplication(array_replace($in,['consent'=>'0'])),'Consent required');
opReject(fn()=>ayooOperatorApplication(array_replace($in,['meeting_date'=>'2000-01-01'])),'Reject past appointment');
opReject(fn()=>ayooOperatorApplication(array_replace($in,['meeting_time'=>'03:00'])),'Reject outside meeting slots');
opAssert(ayooOperatorCode('ayo-0123456789abcdef')==='AYO-0123456789ABCDEF','Normalized operator code');
opReject(fn()=>ayooOperatorCode('test'),'Reject malformed operator code');
opAssert(ayooOperatorCode('ayo123abc')==='AYO123ABC','Short recruitment code normalized');
opReject(fn()=>ayooOperatorCode('AYO123AB'),'Reject incomplete short code');
opReject(fn()=>ayooOperatorCode('AYOABC123'),'Reject wrong short-code format');
for($i=0;$i<100;$i++){
    $code=ayooOperatorGenerateCode();
    if(!preg_match('/^AYO[0-9]{3}[A-Z]{3}$/D',$code)||ayooOperatorCode($code)!==$code)throw new RuntimeException('Bad generated operator code');
}
opAssert(true,'Generated codes have nine uppercase characters');

opAssert(ayooOperatorShareBps('3.00')===300,'3% configured as basis points');
opReject(fn()=>ayooOperatorShareBps('11'),'Operator rate bounded by proposed 10% platform share');
$reg=file_get_contents(dirname(__DIR__).'/api/v1/rider/auth/register.php');
opAssert(str_contains($reg,"\$affiliation=\$in['affiliation']??'direct'")&&str_contains($reg,'ayooOperatorFind($pdo,$operatorCode,true)'),'Legacy direct rider and locked operator verification');
opAssert(strpos($reg,'INSERT INTO ayoo_operator_riders')<strpos($reg,'$pdo->commit()'),'Affiliation saved in registration transaction');
