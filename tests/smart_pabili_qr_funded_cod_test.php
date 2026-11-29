<?php
declare(strict_types=1);
/** Isolated centavo and source-control regressions: no real DB, no API keys. */
require_once dirname(__DIR__).'/api/v1/_smart_pabili_cod_readiness.php';
function fundedCodAssert(bool $value,string $why):void {
 if(!$value){fwrite(STDERR,"FAIL: {$why}\n");exit(1);}
 echo "PASS: {$why}\n";
}
$split=ayooSpV3FundedCodSplit(5500,500,2000);
fundedCodAssert($split['retail_ayoo_advanced_cents']===500,'AYOO spent ₱5 from wallet, NOT rider cash');
fundedCodAssert($split['rider_earning_cash_retained_cents']===2000,'Rider retained ₱20 earning in customer cash');
fundedCodAssert($split['net_ayoo_remittance_cents']===3500,'Rider owes ₱5 advance + ₱30 AYOO commission');
fundedCodAssert($split['ayoo_commission_before_outgoing_fees_cents']===3000,'AYOO gross service/delivery share is ₱30');
fundedCodAssert(200000-$split['net_ayoo_remittance_cents']===196500,'₱2,000 COD capacity has ₱1,965 remaining until remittance');
fundedCodAssert($split['rider_earning_cash_retained_cents']+$split['net_ayoo_remittance_cents']===5500,'Rider cash plus AYOO remittance exactly equals customer COD');
foreach([[-1,500,2000],[5500,0,2000],[5500,5500,1],[5500,500,-1]] as $bad){
 $threw=false;try{ayooSpV3FundedCodSplit(...$bad);}catch(InvalidArgumentException $e){$threw=true;}
 fundedCodAssert($threw,'Reject impossible or negative retail/earnings split');
}
$base=dirname(__DIR__).'/';
$read=static fn(string $path):string=>(string)file_get_contents($base.$path);
$cod=$read('api/v1/_smart_pabili_cod_readiness.php');
$proof=$read('api/v1/_smart_pabili_v3_proofs.php');
$pay=$read('api/v1/_smart_pabili_v3_payments.php');
$order=$read('api/v1/_smart_pabili_v3_orders.php');
$v3=$read('api/v1/_smart_pabili_v3.php');
$admin=$read('admin/actions.php');
$phase=$read('api/v1/_cod_allocation_policy.php');

fundedCodAssert(str_contains($cod,"r.status='confirmed'"),'COD remittance must be Finance/PayMongo confirmed');
fundedCodAssert(str_contains($cod,'ayoo_phase5_cod_allocations')&&str_contains($cod,'funding_state'), 'Remittance bound to same order, retailer payment and funding record');
fundedCodAssert(str_contains($cod,"a.status='succeeded'"),'AYOO purchase requires provider-confirmed outgoing QR success');
fundedCodAssert(str_contains($cod,"'purchase_reconciled'"),'Receipt-backed final purchase remains eligible after provider-funded state update');
fundedCodAssert(str_contains($cod,'p.simulated=?'), 'Live Finance reconciliation never treats simulated outgoing as real');
fundedCodAssert(str_contains($proof,'$fundedCodRemitted=ayooSpV3FundedCodRemittanceReady'), 'V3 settlement checks verified net merchant-funded COD');
fundedCodAssert(str_contains($proof,'$a[\'rider_earnings_cashout_cents\']=0'), 'Rider income is cash-retained record, not withdrawable wallet credit');
$start=strpos($proof,'if($fundedCodRemitted){');
$end=strpos($proof,'// QR-paid or prepaid orders retain their existing cash-backed rider wallet', $start);
fundedCodAssert($start!==false&&$end!==false&&$start<$end,'QR-funded settlement distinct from prepaid payout');
$funded=substr($proof,$start,$end-$start);
fundedCodAssert(!str_contains($funded,'ayooWalletCreditRiderSettlement'), 'No wallet credit inside QR-funded COD branch');
fundedCodAssert(str_contains($funded,'system:sp_retail_recovery'), 'AYOO store retail advance is recovered from COD');
fundedCodAssert(str_contains($funded,'system:cod-receivable'), 'Company net due is recognized only after confirmed remittance');
fundedCodAssert(str_contains($admin,'ayooSpV3AfterFundedCodRemittance'), 'Finance COD remittance confirms before QR settlement');
fundedCodAssert(str_contains($cod,'ayooSpV3AfterFundedCodRemittance($pdo,$remittanceId)'), 'Gateway COD remittance confirms before QR settlement');
fundedCodAssert(str_contains($phase,'ayooCodNetCollectedCents'), 'Gross COD minus cash-retained rider earning determines credit exposure');
fundedCodAssert(str_contains($order,'AYOO_V3_LIVE_COD_PILOT_ENABLED'), 'Live COD pilot default-off env gate exists');
fundedCodAssert(str_contains($order,"classification!=='verified_pabili_partner'")&&str_contains($order,'ayooSpV3CanCheckout($pdo)'), 'Live COD pilot covers active verified Pabili Partners while retaining the provider gate');
fundedCodAssert(!str_contains($order,'AYOO_V3_LIVE_COD_PILOT_VENDOR_ID')&&!str_contains($order,'AYOO_V3_LIVE_COD_PILOT_RIDER_ID'), 'No single test vendor or rider allowlist blocks other approved Pabili Partners');
require_once $base.'api/v1/_smart_pabili_v3_orders.php';
fundedCodAssert(ayooSpV3CompanyAmountAllowed(200000,0,200000),'PHP 2,000 exact company QR ceiling');
fundedCodAssert(ayooSpV3CompanyAmountAllowed(199000,1000,200000),'Reserved fee counts toward ceiling');
foreach([[200001,0,200000],[200000,1,200000],[501,0,500],[1,0,200001],[1,-1,200000],[0,0,200000]] as $bad)
 fundedCodAssert(!ayooSpV3CompanyAmountAllowed(...$bad),'Reject excess, invalid fee or lower configured limit');
fundedCodAssert(substr_count($pay,'ayooSpV3CompanyAmountAllowed(')>=2,'Actual amount and fee checked at authorization and provider execution');
fundedCodAssert(str_contains($order,'ayooSpV3CanCheckout($pdo)'), 'Live COD pilot still requires independently approved outgoing provider capabilities');
fundedCodAssert(str_contains($pay,"'/v3/qr/mpm/execute'")&&str_contains($pay,'company_transfer_not_durably_claimed')&&str_contains($pay,'ayooSpV3CompanyRecipientMatches'), 'Company pilot sends only after durable claim and approved per-seller QR binding');
fundedCodAssert(str_contains($pay,"'funding_source'")&&str_contains($v3,'ayooSpV3ReserveRiderSource')&&str_contains($pay,'system:sp_source_reserve'), 'AYOO Pay and Rider Earnings are reserved before a PayMongo transfer');
fundedCodAssert(str_contains($pay,"'system:escrow'")&&str_contains($pay,"'system:rider-earnings'"), 'Successful rider wallet QR payments release the matching source liability');
fundedCodAssert(str_contains($v3,'ayooSpV3ReleaseRiderSource'), 'Confirmed failed outgoing transfers restore the reserved rider wallet balance');
fundedCodAssert(str_contains($pay,'personal_p2p_candidate')&&str_contains($pay,"'personal_gcash'"), 'Personal GCash P2P is distinct from merchant QR at authorization and provider execution');
fundedCodAssert(str_contains($pay,'outgoing_provider_adapter_unverified')&&str_contains($pay,'company_transfer_lookup_pending_or_ambiguous'), 'Missing contract or ambiguous provider status fails closed without resending');
fundedCodAssert(str_contains($pay,'existing_payment_attempt'), 'Unknown prior QR attempts block resubmission');
fundedCodAssert(str_contains($proof,'ayooSpCashCodRemittanceReady'), 'Rider-funded COD retains its own separate verified settlement');
fundedCodAssert(str_contains($proof,'ayooWalletCreditRiderSettlement'), 'Prepaid rider earnings still post through existing wallet flow');
echo "QR-funded COD and provider-live guards passed; transactional staging remains required.\n";
