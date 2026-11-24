<?php
declare(strict_types=1);
// Isolated fixture: production environment files and credentials are never used.
$tmp=sys_get_temp_dir().'/ayoo-operator-test-'.bin2hex(random_bytes(8));mkdir($tmp.'/api/v1',0700,true);mkdir($tmp.'/config',0700,true);
register_shutdown_function(static function()use($tmp){foreach(glob($tmp.'/api/v1/*') as $f)unlink($f);unlink($tmp.'/config/environment.php');rmdir($tmp.'/api/v1');rmdir($tmp.'/api');rmdir($tmp.'/config');rmdir($tmp);});
foreach(['_operator_portal.php','_operators.php','_financial_mode.php'] as $f)copy(dirname(__DIR__).'/api/v1/'.$f,$tmp.'/api/v1/'.$f);
file_put_contents($tmp.'/config/environment.php','<?php function ayooPaymentMode(): string { return "live"; }');
require $tmp.'/api/v1/_operator_portal.php';
function assertOp(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);echo 'PASS: '.$label.PHP_EOL;}
$start=(new DateTimeImmutable('2026-11-24 23:59:30',new DateTimeZone('Asia/Manila')))->getTimestamp();$split=opPortalActivitySegments($start,$start+60);
assertOp(count($split)===2&&$split[0]['day']==='2026-11-24'&&$split[0]['seconds']===30&&$split[1]['seconds']===30,'Philippine midnight split');
assertOp(opPortalActivitySegments($start,$start+121)===[]&&opPortalActivitySegments($start,$start)===[],'Stale GPS and duplicate heartbeat excluded');
$r=['application_status'=>'approved','account_status'=>'active','online_status'=>'busy','gps_age'=>20];
assertOp(opPortalStatus($r)==='On delivery'&&opPortalStatus(array_replace($r,['gps_age'=>121]))==='GPS stale'&&opPortalStatus(array_replace($r,['online_status'=>'offline']))==='Offline'&&opPortalStatus(array_replace($r,['application_status'=>'pending']))==='Inactive','On-duty status requires fresh GPS and approval');
try{opPortalPassword('short1');throw new LogicException('Accepted weak password');}catch(RuntimeException $e){}
opPortalPassword('LongPassword123');
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->sqliteCreateFunction('DATABASE',fn()=>'test',0);
$pdo->exec("ATTACH DATABASE ':memory:' AS information_schema");
$pdo->exec("CREATE TABLE information_schema.TABLES(TABLE_SCHEMA TEXT,TABLE_NAME TEXT);INSERT INTO information_schema.TABLES VALUES('test','deleted_data')");
$pdo->exec("CREATE TABLE deleted_data(entity_type TEXT,entity_id INT);CREATE TABLE ayoo_operator_riders(rider_id INT,operator_id INT,application_id INT,linked_at TEXT);CREATE TABLE riders(id INT,user_id INT,vehicle_type TEXT,vehicle_plate TEXT,online_status TEXT);CREATE TABLE users(id INT,name TEXT,status TEXT,phone TEXT,email TEXT);CREATE TABLE partner_applications(id INT,status TEXT);CREATE TABLE ayoo_operator_portal_riders(operator_id INT,rider_id INT,bag_count INT,uniform_count INT,contact_granted INT,documents_granted INT);CREATE TABLE rider_verification_documents(id INT,application_id INT,address TEXT,or_image TEXT,cr_image TEXT,license_front_image TEXT,license_back_image TEXT,license_selfie_image TEXT,motor_front_image TEXT,motor_back_image TEXT,motor_side_image TEXT);CREATE TABLE ayoo_operator_portal_audit(operator_id INT,rider_id INT,actor_type TEXT,actor_id INT,action TEXT)");
$pdo->exec("INSERT INTO riders VALUES(1,11,'Motorcycle','123ABC','online'),(2,12,'Bicycle','','online'),(3,13,'Motorcycle','999ABC','offline');INSERT INTO users VALUES(11,'Fleet A','active','09123456789','a@example.test'),(12,'Fleet B','active','09111111111','b@example.test'),(13,'Direct','active','09100000000','direct@example.test');INSERT INTO partner_applications VALUES(21,'approved'),(22,'approved');INSERT INTO ayoo_operator_riders VALUES(1,101,21,'2026-11-01 00:00:00'),(2,102,22,'2026-11-01 00:00:00');INSERT INTO rider_verification_documents VALUES(1,21,'Test address','uploads/private_rider_verification/test.webp','',NULL,NULL,NULL,NULL,NULL,NULL);INSERT INTO ayoo_operator_portal_riders VALUES(101,1,1,2,0,0)");
assertOp(opPortalRider($pdo,101,1)['name']==='Fleet A'&&opPortalRider($pdo,101,2)===null&&opPortalRider($pdo,101,3)===null,'Rider profile isolates operators and direct riders');
assertOp(opPortalContact($pdo,101,1,false,101)===null&&opPortalContact($pdo,101,2,true,999)===null,'Contact grant cannot be bypassed or cross fleet');
$pdo->exec("UPDATE ayoo_operator_portal_riders SET contact_granted=1 WHERE rider_id=1");
assertOp(opPortalContact($pdo,101,1,false,101)['address']==='Test address'&&(int)$pdo->query("SELECT COUNT(*) FROM ayoo_operator_portal_audit WHERE action='contact_view'")->fetchColumn()===1,'Authorized contact view is audited');
assertOp(opPortalDocumentPath($pdo,101,1,'or')===null&&opPortalDocumentPath($pdo,101,2,'cr')===null&&opPortalDocumentPath($pdo,101,1,'license_front')===null,'Document grants and OR/CR allowlist');
foreach(['orders','pabili_requests','pharmacy_requests'] as $table){$ref=$table==='orders'?'order_no':'request_no';$pdo->exec("CREATE TABLE $table(id INT,rider_id INT,$ref TEXT,status TEXT,payment_status TEXT,delivery_fee REAL,rider_earning REAL,updated_at TEXT,delivered_at TEXT,financial_livemode INT,created_at TEXT)");}
$pdo->exec("INSERT INTO orders VALUES(1,1,'A','delivered','paid',100,90,'2026-11-24 09:00:00','2026-11-24 09:00:00',1,'2026-11-24 09:00:00'),(2,2,'B','delivered','paid',100,90,'2026-11-24 09:00:00','2026-11-24 09:00:00',1,'2026-11-24 09:00:00'),(3,3,'DIRECT','delivered','paid',100,90,'2026-11-24 09:00:00','2026-11-24 09:00:00',1,'2026-11-24 09:00:00'),(4,1,'TEST','delivered','paid',100,90,'2026-11-24 09:00:00','2026-11-24 09:00:00',0,'2026-11-24 09:00:00'),(5,1,'OLD','delivered','paid',100,90,'2026-10-24 09:00:00','2026-10-24 09:00:00',1,'2026-10-24 09:00:00'),(6,1,'TRASH','delivered','paid',100,90,'2026-11-24 09:00:00','2026-11-24 09:00:00',1,'2026-11-24 09:00:00');INSERT INTO deleted_data VALUES('order',6);INSERT INTO pabili_requests VALUES(1,1,'P','delivered','paid',50,45,'2026-11-24 09:00:00','2026-11-24 09:00:00',1,'2026-11-24 09:00:00')");
$summary=opPortalJobSummary($pdo,101,'2026-11-01 00:00:00','2026-12-01 00:00:00');
$pdo->exec("UPDATE orders SET created_at='2026-10-01 00:00:00',updated_at='2026-11-25 00:00:00' WHERE id=5");
assertOp(count(opPortalJobSummary($pdo,101,'2026-11-01 00:00:00','2026-12-01 00:00:00'))===1&&(int)opPortalJobSummary($pdo,101,'2026-11-01 00:00:00','2026-12-01 00:00:00')[0]['jobs']===2,'Old order updates cannot enter new affiliation');
assertOp(count($summary)===1&&(int)$summary[0]['jobs']===2&&(float)$summary[0]['earnings']===135.0,'Job earnings exclude other fleets, direct, test, trashed and pre-link records');
assertOp(opPortalJobList($pdo,101,'2026-11-01 00:00:00','2026-12-01 00:00:00',2)===[],'Job detail filter cannot reveal another fleet');
$pdo->exec("INSERT INTO deleted_data VALUES('rider',1)");
assertOp(opPortalRider($pdo,101,1)===null&&opPortalContact($pdo,101,1,false,101)===null&&opPortalJobSummary($pdo,101,'2026-11-01 00:00:00','2026-12-01 00:00:00')===[],'Deleted rider is excluded everywhere');
$root=dirname(__DIR__);$index=file_get_contents($root.'/operator/index.php');$admin=file_get_contents($root.'/admin/operator_portal.php');$document=file_get_contents($root.'/operator/document.php');
assertOp(str_contains($index,'opPortalCurrent($pdo)')&&str_contains($index,'must_change')&&str_contains($index,'opPortalVerifyCsrf()'),'Portal requires session, password change, CSRF');
assertOp(str_contains($admin,'$isAdmin=true')&&str_contains($admin,"['master','ceo']")&&str_contains($admin,'requireAdmin()'),'Admin preview separately authenticated');
assertOp(str_contains($document,'opPortalDocumentPath')&&str_contains($document,'opPortalAudit')&&strpos($document,'opPortalAudit')<strpos($document,'readfile'),'Document view requires audit before streaming');
foreach(['api/v1/rider/status/toggle.php','api/v1/rider/location/update.php'] as $f){$src=file_get_contents($root.'/'.$f);assertOp(strpos($src,'opPortalObserve')>strpos($src,'$pdo->commit()'),'Optional attendance after existing commit: '.$f);}
