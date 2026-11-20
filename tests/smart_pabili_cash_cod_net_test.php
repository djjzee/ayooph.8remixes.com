<?php
declare(strict_types=1);

/** Standalone arithmetic + static integration checks. Never accesses live DB. */
require_once dirname(__DIR__).'/api/v1/_smart_pabili_rider_cash.php';

function checkCashCod(bool $ok,string $description):void {
    if(!$ok){fwrite(STDERR,"FAIL: {$description}\n");exit(1);}
    echo "PASS: {$description}\n";
}

$first=ayooSpCashCodSplit(28300,19300,4400);
checkCashCod($first['retail_retained_cents']===19300,'Original store advance retained by rider');
checkCashCod($first['rider_cash_earnings_cents']===4400,'Ride earnings retained in physical cash');
checkCashCod($first['ayoo_net_remittance_cents']===4600,'AYOO net = service fee + delivery share');

$allocation=ayooSpCashCodSplit(28300,19300,6000);
checkCashCod($allocation['ayoo_net_remittance_cents']===3000,'₱2,000 allocation reserves only ₱30 in example');
checkCashCod(200000-$allocation['ayoo_net_remittance_cents']===197000,'Available COD becomes ₱1,970');
checkCashCod($allocation['retail_retained_cents']+$allocation['rider_cash_earnings_cents']+$allocation['ayoo_net_remittance_cents']===28300,'No double reimbursement or ghost income');

$prepaid=ayooSpCashCodSplit(28300,19300,6000);
checkCashCod($prepaid['ayoo_net_remittance_cents']===3000,'Pure math is deterministic, independent of cash source');
foreach([[-1,100,100],[100,101,0],[100,25,100]] as $invalid){
    $threw=false;
    try{ayooSpCashCodSplit(...$invalid);}catch(InvalidArgumentException $e){$threw=true;}
    checkCashCod($threw,'Reject negative or unsupported cash retention');
}
$read=static fn(string $path):string=>(string)file_get_contents(dirname(__DIR__).'/'.$path);
$policy=$read('api/v1/_cod_allocation_policy.php');
$proof=$read('api/v1/_smart_pabili_v3_proofs.php');
$status=$read('api/v1/rider/orders/status.php');
$cash=$read('api/v1/_smart_pabili_rider_cash.php');
$cod=$read('api/v1/_phase5_cod.php');
$admin=$read('admin/actions.php');

checkCashCod(str_contains($policy,"($shop['state']??'')")&&str_contains($policy,"['purchase_completed','completed']"),'Retail offset only after completed store purchase, not declaration');
checkCashCod(str_contains($policy,"($row['payment_method']??'')==='cod'"),'Prepaid purchase is never discounted from COD credit');
checkCashCod(str_contains($proof,'if($cashCodRemitted){')&&str_contains($proof,"$a['rider_earnings_cashout_cents']=0;"),'Cash-to-cash branch suppresses duplicate wallet earnings');
checkCashCod(str_contains($proof,"'system:cod-receivable'=>-$netDue"),'Financial journal books net AYOO receivable only');
checkCashCod(str_contains($status,'ayooP5Collect($pdo')&&str_contains($status,'ayooSpCashApplyCodOffset($pdo'), 'Offset shares COD RECEIVED transaction');
checkCashCod(str_contains($cash,"'COD-RETAINED-'.$order")&&str_contains($cash,"status='reimbursed'"),'Cash retention is marked once and blocks external reimbursement');
checkCashCod(str_contains($cash,"'system:sp_customer_cod_retail_retained'=>-$retail"),'Retail recovery never debits AYOO purchase cash');
checkCashCod(str_contains($cash,"r.status='confirmed'")&&str_contains($cash,"a.obligation_id=?"),'Net cash must be verified and allocated before final settlement');
checkCashCod(str_contains($cod,'function ayooP5Summary(')&&str_contains($cod,"state NOT IN ('released','settled')"),'COD limit remains reduced until verified remittance settles obligation');
checkCashCod(str_contains($admin,'ayooSpCashAfterVerifiedCodRemittance($pdo,$id)'), 'Finance-approved remittance invokes final net reconciliation');
checkCashCod(str_contains($cash,'function ayooSpCashFinanceDecision(')&&str_contains($cash,"'reimburse'"), 'Prepaid rider cash still requires Finance-controlled external reimbursement');

echo "Cash-to-cash COD source regression checks passed; live integration tests still required.\n";
