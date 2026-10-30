<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/api/v1/_bootstrap.php';
require_once dirname(__DIR__).'/api/v1/_wallet.php';
if(ayooEnvironmentMode()!=='test')throw new RuntimeException('Tests require TEST mode.');
function verify(bool $condition,string $message): void{if(!$condition)throw new RuntimeException($message);}
foreach(['0'=>0,'1'=>100,'1.2'=>120,'1.23'=>123,'50000'=>5000000] as $raw=>$expected)verify(ayooWalletCents($raw)===$expected,'Amount parsing failed.');
foreach(['-1','1.001','NaN','1e3','1,000',''] as $bad){try{ayooWalletCents($bad);throw new LogicException('Invalid amount accepted.');}catch(RuntimeException $e){}}
$pdo=ayooDb();ayooWalletAssertReady($pdo);$pdo->beginTransaction();
try{
 $suffix=bin2hex(random_bytes(8));$ids=[];
 foreach(['customer','vendor','rider'] as $role){$pdo->prepare("INSERT INTO users(role,name,email,phone,password_hash,status) VALUES(?,?,?,?,?,'active')")->execute([$role,'Wallet test '.$role,'wallet_'.$role.'_'.$suffix.'@example.invalid','TEST_'.$role.'_'.$suffix,password_hash('NotARealAccount123',PASSWORD_DEFAULT)]);$ids[$role]=(int)$pdo->lastInsertId();}
 $pdo->prepare("INSERT INTO vendors(user_id,business_name,business_type,address,latitude,longitude,is_open) VALUES(?,'Wallet test store','food','Test',14.6,121.0,1)")->execute([$ids['vendor']]);$vendor=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO riders(user_id,vehicle_type,vehicle_plate,online_status) VALUES(?,'Motorcycle','TEST','online')")->execute([$ids['rider']]);$rider=(int)$pdo->lastInsertId();
 foreach($ids as $uid)ayooWalletInit($pdo,$uid);
 $fund=['user:'.$ids['customer']=>30000,'system:test'=>-30000];
 verify(ayooWalletPost($pdo,'test:'.$suffix,$fund,'Test funding'),'Initial journal missing');
 verify(!ayooWalletPost($pdo,'test:'.$suffix,$fund,'Test replay'),'Replay credited twice');
 verify(ayooWalletBalance($pdo,$ids['customer'])===30000,'Incorrect funding');
 $pdo->exec('SAVEPOINT overdraft');
 try{ayooWalletPost($pdo,'overdraft:'.$suffix,['user:'.$ids['customer']=>-30001,'system:test'=>30001],'Overdraft');throw new LogicException('Overdraft accepted');}catch(RuntimeException $e){$pdo->exec('ROLLBACK TO SAVEPOINT overdraft');}
 verify(ayooWalletBalance($pdo,$ids['customer'])===30000,'Failed debit modified balance');
 $pdo->prepare("INSERT INTO orders(order_no,customer_id,vendor_id,rider_id,status,payment_method,payment_status,subtotal,delivery_fee,platform_commission,rider_earning,total,delivery_address) VALUES(?,?,?,?,'pending','wallet','paid',180,20,18,20,200,'Test')")->execute(['WT-'.$suffix,$ids['customer'],$vendor,$rider]);$order=(int)$pdo->lastInsertId();
 ayooWalletCharge($pdo,$ids['customer'],'order',$order,20000);verify(ayooWalletBalance($pdo,$ids['customer'])===10000,'Order charge incorrect');
 $pdo->prepare("UPDATE orders SET status='delivered' WHERE id=?")->execute([$order]);ayooWalletSettle($pdo,'order',$order);ayooWalletSettle($pdo,'order',$order);
 verify(ayooWalletBalance($pdo,$ids['vendor'])===16200,'Vendor commission or duplicate settlement incorrect');
 verify(ayooWalletBalance($pdo,$ids['rider'])===0,'Rider earnings bypassed the COD reserve.');
 verify(ayooWalletRiderReserveBalance($pdo,$rider)===2000,'Rider earning did not fund the COD reserve.');
 $pdo->prepare("INSERT INTO orders(order_no,customer_id,vendor_id,status,payment_method,payment_status,subtotal,delivery_fee,total,delivery_address) VALUES(?,?,?,'pending','wallet','paid',30,20,50,'Test')")->execute(['WC-'.$suffix,$ids['customer'],$vendor]);$cancel=(int)$pdo->lastInsertId();
 ayooWalletCharge($pdo,$ids['customer'],'order',$cancel,5000);ayooWalletAdjustCharge($pdo,$ids['customer'],$cancel,-1000);
 $pdo->prepare("UPDATE orders SET status='cancelled',total=40 WHERE id=?")->execute([$cancel]);ayooWalletSettle($pdo,'order',$cancel);ayooWalletSettle($pdo,'order',$cancel);
 verify(ayooWalletBalance($pdo,$ids['customer'])===10000,'Cancellation or edited payment refund incorrect');
 ayooWalletPost($pdo,'hold:'.$suffix,['user:'.$ids['vendor']=>-5000,'system:withdrawals'=>5000],'Withdrawal hold');
 ayooWalletPost($pdo,'paid:'.$suffix,['system:withdrawals'=>-5000,'system:test'=>5000],'Withdrawal settled');
 ayooWalletPost($pdo,'fee:'.$suffix,['system:fees'=>-1000,'system:test'=>1000],'AYOO pays transfer fee');
 verify(ayooWalletBalance($pdo,$ids['vendor'])===11200,'Provider fee was charged to user');
 ayooWalletPost($pdo,'service-funding:'.$suffix,['user:'.$ids['customer']=>30000,'system:test'=>-30000],'Test service funding');
 $vendorBefore=ayooWalletBalance($pdo,$ids['vendor']);$riderBefore=ayooWalletBalance($pdo,$ids['rider']);
 $pdo->prepare("INSERT INTO pharmacy_requests(request_no,customer_id,vendor_id,rider_id,status,payment_method,payment_status,requested_items,prescription_image_url,quoted_subtotal,delivery_fee,platform_commission,rider_earning,total,delivery_address,delivery_latitude,delivery_longitude,delivered_at) VALUES(?,?,?,?,'delivered','wallet','paid','Test','test.webp',200,30,20,30,230,'Test',14.6,121,NOW())")->execute(['WP-'.$suffix,$ids['customer'],$vendor,$rider]);$pharmacy=(int)$pdo->lastInsertId();
 ayooWalletCharge($pdo,$ids['customer'],'pharmacy',$pharmacy,23000);ayooWalletSettle($pdo,'pharmacy',$pharmacy);ayooWalletSettle($pdo,'pharmacy',$pharmacy);
 verify(ayooWalletBalance($pdo,$ids['vendor'])===$vendorBefore+18000,'Pharmacy net sale incorrect');
 $pdo->prepare("INSERT INTO pabili_requests(request_no,customer_id,rider_id,status,payment_method,payment_status,buy_from,item_list,pickup_latitude,pickup_longitude,delivery_address,delivery_latitude,delivery_longitude,estimated_budget,actual_purchase_amount,delivery_fee,rider_earning,total,delivered_at) VALUES(?,?,?,'delivered','wallet','paid','Test','Test',14.6,121,'Test',14.6,121,120,100,30,30,130,NOW())")->execute(['WB-'.$suffix,$ids['customer'],$rider]);$pabili=(int)$pdo->lastInsertId();
 ayooWalletCharge($pdo,$ids['customer'],'pabili',$pabili,15000);ayooWalletAdjustCharge($pdo,$ids['customer'],$pabili,-2000,'pabili');ayooWalletSettle($pdo,'pabili',$pabili);ayooWalletSettle($pdo,'pabili',$pabili);
 verify(ayooWalletRiderReserveBalance($pdo,$rider)===8000,'Delivery earnings did not continue refilling the COD reserve.');
 verify(ayooWalletBalance($pdo,$ids['rider'])===$riderBefore+10000,'Pabili reimbursement was incorrectly held in the COD reserve.');
 verify(ayooWalletBalance($pdo,$ids['customer'])===4000,'Pharmacy/Pabili charge or cheaper purchase adjustment incorrect');
 $pdo->prepare("INSERT INTO users(role,name,email,password_hash,status) VALUES('vendor','Legacy wallet test',?,?,'active')")->execute(['legacy_'.$suffix.'@example.invalid',password_hash('TestOnly123',PASSWORD_DEFAULT)]);$legacyUser=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO vendors(user_id,business_name,business_type,address) VALUES(?,'Legacy test','food','Test')")->execute([$legacyUser]);$legacyVendor=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO orders(order_no,customer_id,vendor_id,status,payment_method,payment_status,subtotal,delivery_fee,platform_commission,total,delivery_address) VALUES(?,?,?,'delivered','gcash','paid',100,0,10,100,'Test')")->execute(['WL-'.$suffix,$ids['customer'],$legacyVendor]);$legacyOrder=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO ayoo_wallet_legacy_deliveries(service,transaction_id) VALUES('order',?)")->execute([$legacyOrder]);
 $pdo->prepare("INSERT INTO vendor_payout_requests(vendor_id,amount,payout_method,payout_account,status) VALUES(?,20,'Test','Test','paid'),(?,5,'Test','Test','pending')")->execute([$legacyVendor,$legacyVendor]);
 ayooWalletInit($pdo,$legacyUser);ayooWalletInit($pdo,$legacyUser);verify(ayooWalletBalance($pdo,$legacyUser)===6500,'Legacy opening did not preserve paid/reserved payouts');
 ayooWalletSettle($pdo,'order',$legacyOrder);verify(ayooWalletBalance($pdo,$legacyUser)===6500,'Legacy delivery was paid twice');
 verify((int)$pdo->query('SELECT COALESCE(SUM(balance_cents),0) FROM ayoo_wallet_accounts')->fetchColumn()===0,'Ledger does not balance');
 echo "PASS: integer money, COD-reserve-first rider earnings, duplicate protection, overdraft rollback, customer payment, vendor/rider settlement, reimbursement, cancellation, withdrawal reservation and AYOO-paid fees.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();}
