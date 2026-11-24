<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_operator_transfer.php';
function xAssert(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);echo 'PASS: '.$label.PHP_EOL;}
function xReject(callable $fn,string $label):void{try{$fn();}catch(RuntimeException $e){xAssert(true,$label);return;}throw new RuntimeException('FAIL: '.$label);}
foreach(['master','ceo'] as $role)xAssert(ayooTransferAdmin(['id'=>1,'admin_level'=>$role]),$role.' allowed');
foreach(['admin','staff','operator','rider','manager',''] as $role)xAssert(!ayooTransferAdmin(['id'=>1,'admin_level'=>$role]),$role.' denied');
xAssert(!ayooTransferAdmin(['id'=>0,'admin_level'=>'master']),'Unauthenticated denied');
$r=['operator_id'=>null,'linked_at'=>null,'online_status'=>'offline','account_status'=>'active','application_status'=>'approved','application_id'=>100];
ayooTransferValidate($r,0,'',55,'Rider agreed');xAssert(true,'Existing direct rider can be assigned');
$linked=array_replace($r,['operator_id'=>55,'linked_at'=>'2026-11-24 10:00:00']);
ayooTransferValidate($linked,55,$linked['linked_at'],56,'Rider agreed');ayooTransferValidate($linked,55,$linked['linked_at'],0,'Rider agreed');xAssert(true,'Operator to operator and back to direct supported');
xReject(fn()=>ayooTransferValidate($linked,0,'',56,'Rider agreed'),'Stale affiliation denied');
xReject(fn()=>ayooTransferValidate($linked,55,'wrong',56,'Rider agreed'),'Stale linkage timestamp denied');
xReject(fn()=>ayooTransferValidate($linked,55,$linked['linked_at'],55,'Rider agreed'),'No-op denied');
xReject(fn()=>ayooTransferValidate(array_replace($r,['online_status'=>'online']),0,'',55,'Rider agreed'),'Online transfer denied');
xReject(fn()=>ayooTransferValidate(array_replace($r,['online_status'=>'busy']),0,'',55,'Rider agreed'),'Busy transfer denied');
xReject(fn()=>ayooTransferValidate(array_replace($r,['application_id'=>null]),0,'',55,'Rider agreed'),'Missing application denied');
xReject(fn()=>ayooTransferValidate(array_replace($r,['application_status'=>'rejected']),0,'',55,'Rider agreed'),'Rejected application denied');
xReject(fn()=>ayooTransferValidate($r,0,'',55,' '),'Reason required');
$root=dirname(__DIR__);$admin=file_get_contents($root.'/admin/operator_transfer.php');$core=file_get_contents($root.'/api/v1/_operator_transfer.php');$portal=file_get_contents($root.'/api/v1/_operator_portal.php');
xAssert(str_contains($admin,'requireAdmin()')&&str_contains($admin,'ayooTransferAdmin($admin)')&&str_contains($admin,'verifyCsrf()'),'Admin endpoint is role and CSRF protected');
xAssert(str_contains($core,'FOR UPDATE')&&str_contains($core,'ayooTransferHasJobs($pdo,$rid)')&&str_contains($core,"state IN('active','queued')"),'Transfer locks and checks active and queued bookings');
xAssert(strpos($core,'INSERT INTO ayoo_operator_transfer_history')<strpos($core,'UPDATE ayoo_operator_riders')&&str_contains($core,'$pdo->rollBack()'),'Transfer and mandatory history are atomic');
xAssert(str_contains($core,'contact_granted=0')&&str_contains($core,'documents_granted=0')&&str_contains($core,'DELETE FROM ayoo_operator_activity_cursor'),'Old private access and attendance cursor revoked');
xAssert(!preg_match('/(?:UPDATE|DELETE FROM|INSERT INTO) (?:users|riders|orders|pabili_requests|pharmacy_requests|rider_wallets|financial_adjustments)\\b/i',$core),'No rider account, booking or financial mutation');
xAssert(str_contains($portal,'j.created_at>ar.linked_at')&&str_contains($portal,'UNIX_TIMESTAMP(ar.linked_at)'),'Historical jobs and attendance excluded from new link');
