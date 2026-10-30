<?php
declare(strict_types=1);
/**
 * AYOO Finance & Operations: tabular, transaction-snapshot-backed, read-only financial reporting.
 * TEST-only vendor payout batch creation delegates to a fail-closed TEST handler.
 * No wallet ledger mutations, new money calculations or SQL schema changes.
 */
require_once __DIR__.'/_stage2.php';
require_once __DIR__.'/_sidebar.php';
$admin=requireAdmin();
$pdo=adminDb();
$canFinance=adminHasPermission('finance.view',$admin);
$canPayouts=adminHasPermission('payouts.view',$admin);
$canSend=adminHasPermission('payouts.manage',$admin);
$canExport=adminHasPermission('reports.export',$admin);
if(!$canFinance&&!$canPayouts){http_response_code(403);exit('You do not have permission to view Finance & Operations.');}
$tabs=[];
if($canFinance){$tabs=['vendors'=>'Vendors','riders'=>'Riders','customers'=>'Customers'];}
if($canPayouts){$tabs['payouts']='Payout Queue';}
if($canFinance){$tabs['transactions']='Transactions';}
$requested=(string)($_GET['tab']??'vendors');
$tab=isset($tabs[$requested])?$requested:array_key_first($tabs);
function mtDate($value,string $fallback):string {
 if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value))return $fallback;
 $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
 return $d&&$d->format('Y-m-d')===$value?$value:$fallback;
}
function mtMoney($n):string{return '₱'.number_format((float)$n,2);}
function mtPercent($part,$base):string{return (float)$base>0?number_format(((float)$part/(float)$base)*100,2).'%':'—';}
function mtQuery(PDO $pdo,string $sql,array $params=[]):array {$q=$pdo->prepare($sql);$q->execute($params);return $q->fetchAll(PDO::FETCH_ASSOC);}
function mtPaymentLabel(string $method):string{return match(strtolower(trim($method))){'wallet','ayoo_pay'=>'AYOO Pay','gcash'=>'GCash','maya'=>'Maya','cod'=>'COD','card','bank_card','credit_card','debit_card','visa','mastercard','master_card'=>'Bank Card',default=>$method!==''?ucwords(str_replace('_',' ',$method)):'Unknown'};}
function mtPaymentMethodSql(string $alias,string $service,bool $hasWalletEvents):string {
 $stored="LOWER(TRIM(COALESCE($alias.payment_method,'')))";
 return $hasWalletEvents?"CASE WHEN EXISTS(SELECT 1 FROM ayoo_wallet_events awe WHERE awe.event_key=CONCAT('charge:$service:',$alias.id)) THEN 'wallet' ELSE $stored END":$stored;
}
function mtUrl(array $extra=[]):string {
 global $tab,$from,$to,$search,$page,$pageSize,$queueVendorFilter,$showAll;
 return 'money_management.php?'.http_build_query(array_merge(['tab'=>$tab,'from'=>$from,'to'=>$to,'q'=>$search,'page'=>$page,'size'=>$pageSize,'show_all'=>($showAll?1:null),'vendor_id'=>($tab==='payouts'&&$queueVendorFilter>0?$queueVendorFilter:null)],$extra));
}
function mtCellsCsv(string $tab):array {
 return match($tab){
 'vendors'=>['Vendor ID','Vendor','Completed Orders','Gross Product Sales (Period)','AYOO Commission (Period)','Effective Rate (Period)','Net Vendor Earnings (Period)','Eligible Payout (All Dates)','Payout Account'],
 'riders'=>['Rider ID','Rider','Completed Jobs','Customer Delivery Fees (Period)','AYOO Rider Commission (Period)','Effective Rate (Period)','Net Rider Earnings (Period)','COD Outstanding (Source)','Available COD Allocation (TEST)','COD Source'],
 'customers'=>['Customer ID','Customer','Completed Orders','COD (Period)','AYOO Pay (Period)','GCash (Period)','Maya (Period)','Bank Card (Period)','Other/Unknown (Period)','Total Paid (Period)','Lifetime Total Paid'],
 'payouts'=>['Vendor ID','Vendor','Eligible Amount (All Dates)','Payout Account Verified','Minimum Payout','Payout Readiness'],
 'transactions'=>['Service','Reference','Customer','Vendor','Rider','Customer Paid','Merchandise','Delivery Fee','Vendor Commission','Rider Commission','AYOO Revenue (if available)','Payment Method','Completed At'],
 default=>[]};
}
$from=mtDate($_GET['from']??null,date('Y-m-01'));
$to=mtDate($_GET['to']??null,date('Y-m-d'));
if($from>$to){[$from,$to]=[$to,$from];}
// Only active on Vendors / Riders / Customers. Off by default; no storage or data mutations.
$showAll=isset($_GET['show_all'])&&(string)$_GET['show_all']==='1';
$search=trim((string)($_GET['q']??''));$search=function_exists('mb_substr')?mb_substr($search,0,80,'UTF-8'):substr($search,0,80);
$page=max(1,min(100000,(int)($_GET['page']??1)));
$requestedPageSize=(int)($_GET['size']??25);
$pageSize=in_array($requestedPageSize,[25,50,100],true)?$requestedPageSize:25;
$start=$from.' 00:00:00';$end=$to.' 23:59:59';
$parts=[];$args=[];$base='';$where='';$rows=[];$warnings=[];$details=[];
$hasSnapshot=adminTableExists($pdo,'ayoo_phase3_order_financials');
$hasOrders=adminTableExists($pdo,'orders');
// A table's existence does NOT imply that finance snapshots have been populated.
// Each paid/delivered order is counted once, with stored order amounts as fallback.
$regularMoneySource = $hasOrders ? ($hasSnapshot
  ? 'FROM orders o LEFT JOIN ayoo_phase3_order_financials f ON f.order_id=o.id'
  : 'FROM orders o') : null;
$regularGross = $hasSnapshot ? 'COALESCE(f.merchandise_subtotal,o.subtotal)' : 'o.subtotal';
$regularVendorFee = $hasSnapshot ? 'COALESCE(f.vendor_commission,o.platform_commission)' : 'o.platform_commission';
$regularVendorNet = $hasSnapshot ? 'COALESCE(f.vendor_net,o.subtotal-o.platform_commission)' : '(o.subtotal-o.platform_commission)';
$regularDeliveryFee = $hasSnapshot ? 'COALESCE(f.delivery_fee,o.delivery_fee)' : 'o.delivery_fee';
// The stored rider_earning is the source of truth for an unsnapshotted order.
// Difference from delivery_fee is a reporting spread, not a posted commission ledger.
$regularRiderNet = $hasSnapshot ? 'COALESCE(f.rider_base_earning,o.rider_earning)' : 'o.rider_earning';
$regularRiderFee = $hasSnapshot ? 'COALESCE(f.rider_commission,GREATEST(o.delivery_fee-o.rider_earning,0))' : 'GREATEST(o.delivery_fee-o.rider_earning,0)';
$regularCustomerPaid = $hasSnapshot ? 'COALESCE(f.customer_total,o.total)' : 'o.total';
$regularRevenue = $hasSnapshot ? 'f.ayoo_gross_revenue' : 'NULL';
$hasPharmacy=adminTableExists($pdo,'pharmacy_requests');
$hasPabili=adminTableExists($pdo,'pabili_requests');
$hasSettlements=adminTableExists($pdo,'ayoo_phase6_settlements')&&adminTableExists($pdo,'ayoo_vendor_payout_accounts');
$hasWalletWithdrawals=adminTableExists($pdo,'ayoo_wallet_withdrawals');
$hasWalletEvents=adminTableExists($pdo,'ayoo_wallet_events');
$hasBatches=adminTableExists($pdo,'ayoo_phase6_payout_batches');
$queueVendorFilter=max(0,(int)($_GET['vendor_id']??0));
$minPayout=0.0;
if(adminTableExists($pdo,'ayoo_phase1_financial_settings')){
 try{$q=$pdo->query("SELECT default_value FROM ayoo_phase1_financial_settings WHERE setting_key='vendor_min_payout_php' LIMIT 1");$minPayout=max(0,(float)$q->fetchColumn());}catch(Throwable $x){error_log('Money table payout minimum: '.$x->getMessage());}
}
if($tab==='vendors'||$tab==='riders'){
 if($hasOrders){
  if($tab==='vendors'){
   $parts[]="SELECT o.vendor_id party_id, $regularGross gross, $regularVendorFee commission, $regularVendorNet net $regularMoneySource WHERE o.status='delivered' AND o.payment_status='paid' AND o.updated_at BETWEEN ? AND ?";
  }else{
   $parts[]="SELECT o.rider_id party_id, $regularDeliveryFee gross, $regularRiderFee commission, $regularRiderNet net $regularMoneySource WHERE o.status='delivered' AND o.payment_status='paid' AND o.rider_id IS NOT NULL AND o.updated_at BETWEEN ? AND ?";
  }
  array_push($args,$start,$end);
 }else $warnings[]='Regular orders table is unavailable; regular order income cannot be displayed.';
 if($tab==='vendors'&&$hasPharmacy){
  $parts[]="SELECT p.vendor_id party_id, COALESCE(p.quoted_subtotal,0) gross, p.platform_commission commission, COALESCE(p.quoted_subtotal,0)-p.platform_commission net FROM pharmacy_requests p WHERE p.status='delivered' AND p.payment_status='paid' AND p.delivered_at BETWEEN ? AND ?";
  array_push($args,$start,$end);
 }
 if($tab==='riders'){
  foreach(['pabili_requests','pharmacy_requests'] as $service){
   if(!adminTableExists($pdo,$service))continue;
   $parts[]="SELECT p.rider_id party_id, p.delivery_fee gross, GREATEST(p.delivery_fee-p.rider_earning,0) commission, p.rider_earning net FROM $service p WHERE p.status='delivered' AND p.payment_status='paid' AND p.rider_id IS NOT NULL AND p.delivered_at BETWEEN ? AND ?";
   array_push($args,$start,$end);
  }
 }
 $tx=$parts?"(SELECT party_id,COUNT(*) completed,COALESCE(SUM(gross),0) gross,COALESCE(SUM(commission),0) commission,COALESCE(SUM(net),0) net FROM (".implode(' UNION ALL ',$parts).") ft GROUP BY party_id)":"(SELECT NULL party_id,0 completed,0 gross,0 commission,0 net WHERE 1=0)";
 if($tab==='vendors'){
  $base="FROM vendors v JOIN users u ON u.id=v.user_id LEFT JOIN $tx tx ON tx.party_id=v.id ";
  if($hasSettlements){
   $base.="LEFT JOIN (SELECT party_id,SUM(net_amount) due FROM ayoo_phase6_settlements WHERE party_type='vendor' AND status='eligible' AND eligible_at_utc<=UTC_TIMESTAMP(6) GROUP BY party_id) due ON due.party_id=v.id ";
   $base.="LEFT JOIN (SELECT vendor_id, MAX(CASE WHEN status='verified' THEN 1 ELSE 0 END) verified FROM ayoo_vendor_payout_accounts GROUP BY vendor_id) pa ON pa.vendor_id=v.id ";
  }
  $activityOnly=$showAll?'':"COALESCE(tx.completed,0)>0 AND COALESCE(tx.gross,0)>0 AND ";
  $where=" WHERE ".$activityOnly."(v.business_name LIKE ? OR u.name LIKE ? OR u.email LIKE ? OR CAST(v.id AS CHAR) LIKE ?)";
  $select="v.id, v.business_name name, u.name owner_name, COALESCE(tx.completed,0) completed, COALESCE(tx.gross,0) gross, COALESCE(tx.commission,0) commission, COALESCE(tx.net,0) net".
   ($hasSettlements?", COALESCE(due.due,0) due, COALESCE(pa.verified,0) verified":", NULL due, 0 verified");
  $order=' ORDER BY name ASC,v.id ASC';
 }else{
  $base="FROM riders r JOIN users u ON u.id=r.user_id LEFT JOIN $tx tx ON tx.party_id=r.id ";
  $activityOnly=$showAll?'':"COALESCE(tx.completed,0)>0 AND COALESCE(tx.net,0)>0 AND ";
  $where=" WHERE ".$activityOnly."(u.name LIKE ? OR u.email LIKE ? OR CAST(r.id AS CHAR) LIKE ?)";
  $select="r.id, u.name name, COALESCE(tx.completed,0) completed, COALESCE(tx.gross,0) gross, COALESCE(tx.commission,0) commission, COALESCE(tx.net,0) net";
  $order=' ORDER BY name ASC,r.id ASC';
 }
 $like='%'.$search.'%';$searchArgs=array_fill(0,$tab==='vendors'?4:3,$like);
 $queryArgs=array_merge($args,$searchArgs);
 $countSql="SELECT COUNT(*) $base $where";
 $querySql="SELECT $select $base $where $order LIMIT ".(int)$pageSize.' OFFSET '.(int)(($page-1)*$pageSize);
} elseif($tab==='customers') {
 // Payment instruments are classified only from the stored payment_method, not guessed from gateway labels.
 $sources=[];$lifetimeSources=[];$args=[];
 foreach(['orders'=>'order','pabili_requests'=>'pabili','pharmacy_requests'=>'pharmacy'] as $source=>$service){
  if(!adminTableExists($pdo,$source))continue;
  $dateCol=$source==='orders'?'updated_at':'delivered_at';
  $method=mtPaymentMethodSql('s',$service,$hasWalletEvents);
  $sources[]="SELECT s.customer_id,s.total,$method method FROM $source s WHERE s.status='delivered' AND s.payment_status='paid' AND s.$dateCol BETWEEN ? AND ?";
  $lifetimeSources[]="SELECT s.customer_id,s.total FROM $source s WHERE s.status='delivered' AND s.payment_status='paid'";
  array_push($args,$start,$end);
 }
 $tx=$sources?"(".implode(' UNION ALL ',$sources).")":"(SELECT NULL customer_id,0 total,'' method WHERE 1=0)";
 $normal="(SELECT customer_id,COUNT(*) completed, SUM(total) total, ".
   "SUM(CASE WHEN method='cod' THEN total ELSE 0 END) cod, ".
   "SUM(CASE WHEN method IN ('wallet','ayoo_pay') THEN total ELSE 0 END) ayoo_pay, ".
   "SUM(CASE WHEN method='gcash' THEN total ELSE 0 END) gcash, ".
   "SUM(CASE WHEN method='maya' THEN total ELSE 0 END) maya, ".
   "SUM(CASE WHEN method IN ('card','bank_card','credit_card','debit_card','visa','mastercard','master_card') THEN total ELSE 0 END) card, ".
   "SUM(CASE WHEN method NOT IN ('cod','wallet','ayoo_pay','gcash','maya','card','bank_card','credit_card','debit_card','visa','mastercard','master_card') THEN total ELSE 0 END) other ".
   "FROM $tx x GROUP BY customer_id)";
 $lifetime=$lifetimeSources?"(SELECT customer_id,SUM(total) total FROM (".implode(' UNION ALL ',$lifetimeSources).") lifetime_rows GROUP BY customer_id)":"(SELECT NULL customer_id,0 total WHERE 1=0)";
 $base="FROM users u LEFT JOIN $normal tx ON tx.customer_id=u.id LEFT JOIN $lifetime lifetime ON lifetime.customer_id=u.id";
 $activityOnly=$showAll?'':"COALESCE(tx.completed,0)>0 AND COALESCE(tx.total,0)>0 AND ";
 $where=" WHERE u.role='customer' AND ".$activityOnly."(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR CAST(u.id AS CHAR) LIKE ?)";
 $searchArgs=array_fill(0,4,'%'.$search.'%');
 $queryArgs=array_merge($args,$searchArgs);
 $select='u.id,u.name,COALESCE(tx.completed,0) completed,COALESCE(tx.total,0) total,COALESCE(tx.cod,0) cod,COALESCE(tx.ayoo_pay,0) ayoo_pay,COALESCE(tx.gcash,0) gcash,COALESCE(tx.maya,0) maya,COALESCE(tx.card,0) card,COALESCE(tx.other,0) other,COALESCE(lifetime.total,0) lifetime_total';
 $countSql="SELECT COUNT(*) $base $where";
 $querySql="SELECT $select $base $where ORDER BY u.name ASC,u.id ASC LIMIT ".(int)$pageSize.' OFFSET '.(int)(($page-1)*$pageSize);
 } elseif($tab==='payouts') {
 // Today's queue comes exclusively from currently eligible settlement records, NOT period revenue.
 // Neither wallet balances nor 'processing' batches are added to this payable amount.
 if(!$hasSettlements){
  $warnings[]='Vendor settlement or verified payout-account tables are missing. Payout readiness is unavailable.';
  $base="FROM (SELECT 0 id,'' name,0 due,0 verified WHERE 1=0) q";
  $where=' WHERE 1=0';$select='q.*';$queryArgs=[];
 } else {
  $base="FROM vendors v LEFT JOIN (SELECT party_id,SUM(net_amount) due,COUNT(*) settlements FROM ayoo_phase6_settlements WHERE party_type='vendor' AND status='eligible' AND eligible_at_utc<=UTC_TIMESTAMP(6) GROUP BY party_id) s ON s.party_id=v.id LEFT JOIN (SELECT a.vendor_id,a.institution_name,a.provider,a.account_name,RIGHT(a.account_number,4) last4 FROM ayoo_vendor_payout_accounts a JOIN (SELECT vendor_id,MAX(id) newest_id FROM ayoo_vendor_payout_accounts WHERE status='verified' GROUP BY vendor_id) chosen ON chosen.newest_id=a.id) pa ON pa.vendor_id=v.id ";
  $where=" WHERE COALESCE(s.due,0)>0 AND (v.business_name LIKE ? OR CAST(v.id AS CHAR) LIKE ?)";
  $select='v.id,v.business_name name,COALESCE(s.due,0) due,COALESCE(s.settlements,0) settlements,CASE WHEN pa.vendor_id IS NOT NULL THEN 1 ELSE 0 END verified,pa.institution_name,pa.provider,pa.account_name,pa.last4';
  $queryArgs=['%'.$search.'%','%'.$search.'%'];
  if($queueVendorFilter>0){$where.=' AND v.id=?';$queryArgs[]=$queueVendorFilter;}
 }
 $countSql="SELECT COUNT(*) $base $where";
 $querySql="SELECT $select $base $where ORDER BY due DESC,name ASC LIMIT ".(int)$pageSize.' OFFSET '.(int)(($page-1)*$pageSize);
 $warnings[]='Payout Queue is an ALL-DATES balance at the present moment; the From/To transaction filter does not change payout eligibility.';
} else {
 // Use stored paid/delivered orders, preferring Phase 3 snapshot fields per order when populated.
 // This is a transaction investigation table, not a provider settlement ledger.
 $parts=[];$queryArgs=[];
 if($hasOrders){
  $method=mtPaymentMethodSql('o','order',$hasWalletEvents);
  $parts[]="SELECT 'Order' service, o.id ref_id, o.updated_at occurred_at, $method method, $regularCustomerPaid paid, $regularGross products, $regularVendorFee vendor_commission, $regularVendorNet vendor_net, $regularDeliveryFee delivery_fee, $regularRiderFee rider_commission, $regularRiderNet rider_net, $regularRevenue ayoo_revenue, u.name customer, v.business_name vendor, ru.name rider $regularMoneySource LEFT JOIN users u ON u.id=o.customer_id LEFT JOIN vendors v ON v.id=o.vendor_id LEFT JOIN riders r ON r.id=o.rider_id LEFT JOIN users ru ON ru.id=r.user_id WHERE o.status='delivered' AND o.payment_status='paid' AND o.updated_at BETWEEN ? AND ?";
  array_push($queryArgs,$start,$end);
 }else $warnings[]='Regular orders table is unavailable.';
 if($hasPharmacy){
  $method=mtPaymentMethodSql('p','pharmacy',$hasWalletEvents);
  $parts[]="SELECT 'Pharmacy' service, p.id ref_id, p.delivered_at occurred_at, $method method, p.total paid, COALESCE(p.quoted_subtotal,0) products, p.platform_commission vendor_commission, COALESCE(p.quoted_subtotal,0)-p.platform_commission vendor_net, p.delivery_fee delivery_fee, GREATEST(p.delivery_fee-p.rider_earning,0) rider_commission, p.rider_earning rider_net, NULL ayoo_revenue, u.name customer, v.business_name vendor, ru.name rider FROM pharmacy_requests p LEFT JOIN users u ON u.id=p.customer_id LEFT JOIN vendors v ON v.id=p.vendor_id LEFT JOIN riders r ON r.id=p.rider_id LEFT JOIN users ru ON ru.id=r.user_id WHERE p.status='delivered' AND p.payment_status='paid' AND p.delivered_at BETWEEN ? AND ?";
  array_push($queryArgs,$start,$end);
 }
 if($hasPabili){
  $method=mtPaymentMethodSql('p','pabili',$hasWalletEvents);
  $parts[]="SELECT 'Pabili' service, p.id ref_id, p.delivered_at occurred_at, $method method, p.total paid, NULL products, NULL vendor_commission, NULL vendor_net, p.delivery_fee delivery_fee, GREATEST(p.delivery_fee-p.rider_earning,0) rider_commission, p.rider_earning rider_net, NULL ayoo_revenue, u.name customer, NULL vendor, ru.name rider FROM pabili_requests p LEFT JOIN users u ON u.id=p.customer_id LEFT JOIN riders r ON r.id=p.rider_id LEFT JOIN users ru ON ru.id=r.user_id WHERE p.status='delivered' AND p.payment_status='paid' AND p.delivered_at BETWEEN ? AND ?";
  array_push($queryArgs,$start,$end);
 }
 $base=$parts?'FROM ('.implode(' UNION ALL ',$parts).') x':"FROM (SELECT '' service,0 ref_id,NULL occurred_at,'' method,0 paid,NULL products,NULL vendor_commission,NULL vendor_net,0 delivery_fee,0 rider_commission,0 rider_net,NULL ayoo_revenue,'' customer,'' vendor,'' rider WHERE 1=0) x";
 $where=" WHERE (x.customer LIKE ? OR x.vendor LIKE ? OR x.rider LIKE ? OR CAST(x.ref_id AS CHAR) LIKE ? OR x.service LIKE ?)";
 $queryArgs=array_merge($queryArgs,array_fill(0,5,'%'.$search.'%'));
 $countSql="SELECT COUNT(*) $base $where";
 $querySql="SELECT x.* $base $where ORDER BY x.occurred_at DESC,x.ref_id DESC LIMIT ".(int)$pageSize.' OFFSET '.(int)(($page-1)*$pageSize);
 $warnings[]='AYOO Revenue is shown only when an immutable revenue snapshot exists; missing revenue or merchandise amounts are marked N/A rather than guessed.';
}
$total=0;$queryError='';
try {
 $countQuery=$pdo->prepare($countSql);$countQuery->execute($queryArgs);$total=(int)$countQuery->fetchColumn();
 $maxPage=max(1,(int)ceil($total/$pageSize));if($page>$maxPage){$page=$maxPage;}
 // OFFSET is changed only when range validation changed the supplied page.
 $querySql=preg_replace('/ OFFSET \d+$/',' OFFSET '.(($page-1)*$pageSize),$querySql);
 $rows=mtQuery($pdo,$querySql,$queryArgs);
} catch(Throwable $err){error_log('AYOO money tables '.$tab.': '.$err->getMessage());$queryError='Could not load this table. Check the server log and database migrations.';}
$codLookup=[];$codIsTest=false;
if($tab==='riders'&&$rows){
 $path=dirname(__DIR__).'/api/v1/_phase5_cod.php';
 if(ayooEnvironmentIsTest()&&is_file($path)){
  try{require_once $path;
   if(function_exists('ayooP5Enabled')&&ayooP5Enabled()&&adminTableExists($pdo,'ayoo_phase5_cod_obligations')){
    $codIsTest=true;$settings=ayooP5Settings($pdo);
    foreach($rows as $r){$summary=ayooP5Summary($pdo,(int)$r['id'],$settings);$codLookup[(int)$r['id']]=['outstanding'=>(float)$summary['collected_cod_outstanding'],'capacity'=>(float)$summary['available_cod_capacity'],'source'=>'Phase 5 TEST'];}
   }
  }catch(Throwable $err){error_log('AYOO COD finance table: '.$err->getMessage());$warnings[]='COD summary is temporarily unavailable.';$codLookup=[];}
 }
 if(!$codLookup){
  // Legacy delivered COD less *confirmed* remittances; informational estimate ONLY, not safe for payout checks.
  $ids=array_map(static fn($r)=>(int)$r['id'],$rows);$bind=implode(',',array_fill(0,count($ids),'?'));
  $codSources=[];$codParams=[];
  foreach(['orders','pabili_requests','pharmacy_requests'] as $table){if(!adminTableExists($pdo,$table))continue;
   $codSources[]="SELECT rider_id, total amount FROM $table WHERE status='delivered' AND payment_status='paid' AND payment_method='cod' AND rider_id IN ($bind)";
   $codParams=array_merge($codParams,$ids);
  }
  if($codSources){
   try{
    $riderCod=mtQuery($pdo,"SELECT rider_id, SUM(amount) collected FROM (".implode(' UNION ALL ',$codSources).") x GROUP BY rider_id",$codParams);
    foreach($riderCod as $r)$codLookup[(int)$r['rider_id']]=['outstanding'=>(float)$r['collected'],'capacity'=>null,'source'=>'Legacy estimate'];
    if(adminTableExists($pdo,'rider_cod_remittances')){
     $remits=mtQuery($pdo,"SELECT rider_id, SUM(amount) confirmed FROM rider_cod_remittances WHERE status='confirmed' AND rider_id IN ($bind) GROUP BY rider_id",$ids);
     foreach($remits as $r){$rid=(int)$r['rider_id'];$codLookup[$rid]??=['outstanding'=>0.0,'capacity'=>null,'source'=>'Legacy estimate'];$codLookup[$rid]['outstanding']=max(0,$codLookup[$rid]['outstanding']-(float)$r['confirmed']);}
    }
   }catch(Throwable $err){error_log('AYOO legacy COD table: '.$err->getMessage());$warnings[]='Legacy COD estimate could not be loaded.';}
  }
  $warnings[]='Rider COD outstanding is a legacy estimate unless Phase 5 TEST is active. Available COD allocation is not verified for live payouts; use the official COD ledger.';
 }
}
// Reporting fallback warning: snapshot-backed vs raw-order fields remain distinguishable.
if($hasOrders){
 $warnings[]='Completed paid orders without Phase 3 snapshots are included using their stored order values. For those orders, Rider AYOO Fee is the delivery-fee minus rider-earning spread (not a verified commission ledger entry).';
}
if($hasSettlements){
 $warnings[]='Vendor Net Earnings is not a payout authorization. Only eligible, recorded settlements may enter the payout queue. Historical net earnings must never be sent directly.';
}
// Read-only drilldown: show only documented, completed & paid money-flow transactions.
// Product line totals come from stored order_items (not a guessed share of AYOO fees).
// Detail pages are bounded; no changes to ledger, COD or payout processing.
$detailId=max(0,(int)($_GET['detail_id']??0));
$detailPage=max(1,min(10000,(int)($_GET['detail_page']??1)));
$detailPageSize=20;
$detailRows=[];$detailItemRows=[];$detailTitle='';$detailError='';$detailTotal=0;
$detailMode=$detailId>0&&in_array($tab,['vendors','riders','customers'],true);
$detailName='';$detailItemLimit=500;
$canViewPharmacyItems=adminHasPermission('pharmacy.view',$admin);
$canViewPabiliItems=adminHasPermission('pabili.view',$admin);
if($detailMode){
 try {
  if($tab==='vendors'){
   $named=mtQuery($pdo,'SELECT business_name name FROM vendors WHERE id=? LIMIT 1',[$detailId]);
  }elseif($tab==='riders'){
   $named=mtQuery($pdo,'SELECT u.name name FROM riders r JOIN users u ON u.id=r.user_id WHERE r.id=? LIMIT 1',[$detailId]);
  }else{
   $named=mtQuery($pdo,"SELECT name FROM users WHERE id=? AND role='customer' LIMIT 1",[$detailId]);
  }
  $detailName=(string)($named[0]['name']??'');
  if($detailName===''){
   $detailError='Account not found.';
  }else{
   $sources=[];$params=[];
   if($hasOrders){
    $partyCol=$tab==='vendors'?'o.vendor_id':($tab==='riders'?'o.rider_id':'o.customer_id');
    $gross=$tab==='vendors'?$regularGross:($tab==='riders'?$regularDeliveryFee:$regularCustomerPaid);
    $fee=$tab==='vendors'?$regularVendorFee:($tab==='riders'?$regularRiderFee:'NULL');
    $net=$tab==='vendors'?$regularVendorNet:($tab==='riders'?$regularRiderNet:'NULL');
    $method=mtPaymentMethodSql('o','order',$hasWalletEvents);
    $sources[]="SELECT o.id ref_id, COALESCE(NULLIF(o.order_no,''),CONCAT('ORD-',o.id)) reference,'Order' service,o.created_at placed_at,o.updated_at completed_at,$gross gross,$fee fee,$net net,$method method,v.business_name pickup_name,o.delivery_address dropoff_address,NULL item_description $regularMoneySource LEFT JOIN vendors v ON v.id=o.vendor_id WHERE $partyCol=? AND o.status='delivered' AND o.payment_status='paid' AND o.updated_at BETWEEN ? AND ?";
    array_push($params,$detailId,$start,$end);
   }
   foreach(['pharmacy_requests'=>'Pharmacy','pabili_requests'=>'Pabili'] as $tbl=>$service){
    if(!adminTableExists($pdo,$tbl))continue;
    if($tab==='vendors'&&$service==='Pabili')continue;
    $partyCol=$tab==='vendors'?'p.vendor_id':($tab==='riders'?'p.rider_id':'p.customer_id');
    $gross=$tab==='vendors'?'COALESCE(p.quoted_subtotal,0)':($tab==='riders'?'p.delivery_fee':'p.total');
    $fee=$tab==='vendors'?'p.platform_commission':($tab==='riders'?'GREATEST(p.delivery_fee-p.rider_earning,0)':'NULL');
    $net=$tab==='vendors'?'COALESCE(p.quoted_subtotal,0)-p.platform_commission':($tab==='riders'?'p.rider_earning':'NULL');
    $pickup=$service==='Pharmacy'?'v.business_name':'p.buy_from';
    // Finance-only staff must not receive pharmacy medicine requests or Pabili lists without the corresponding service permission.
    $description=$service==='Pharmacy'?($canViewPharmacyItems?'p.requested_items':'NULL'):($canViewPabiliItems?'p.item_list':'NULL');
    $join=$service==='Pharmacy'?' LEFT JOIN vendors v ON v.id=p.vendor_id ':'';
    $method=mtPaymentMethodSql('p',strtolower($service),$hasWalletEvents);
    $sources[]="SELECT p.id ref_id,COALESCE(NULLIF(p.request_no,''),CONCAT('SRV-',p.id)) reference,'$service' service,p.created_at placed_at,p.delivered_at completed_at,$gross gross,$fee fee,$net net,$method method,$pickup pickup_name,p.delivery_address dropoff_address,$description item_description FROM $tbl p $join WHERE $partyCol=? AND p.status='delivered' AND p.payment_status='paid' AND p.delivered_at BETWEEN ? AND ?";
    array_push($params,$detailId,$start,$end);
   }
   if($sources){
    $union='('.implode(' UNION ALL ',$sources).')';
    $summary=mtQuery($pdo,"SELECT COUNT(*) total FROM $union d",$params);
    $detailTotal=(int)($summary[0]['total']??0);
    $detailPage=min($detailPage,max(1,(int)ceil($detailTotal/$detailPageSize)));
    $detailRows=mtQuery($pdo,"SELECT d.* FROM $union d ORDER BY d.completed_at DESC,d.reference DESC LIMIT $detailPageSize OFFSET ".(($detailPage-1)*$detailPageSize),$params);
   }
   // Only itemize NORMAL orders on the currently visible detail page. This preserves
   // matching order/item versions and prevents a fan-out from inflating commissions.
   if(($tab==='vendors'||$tab==='customers')&&adminTableExists($pdo,'order_items')){
    $ids=[];
    foreach($detailRows as $dr)if($dr['service']==='Order')$ids[]=(int)$dr['ref_id'];
    if($ids){
     $placeholders=implode(',',array_fill(0,count($ids),'?'));
     $detailItemRows=mtQuery($pdo,"SELECT oi.order_id,oi.item_name,oi.quantity,oi.unit_price,oi.line_total,COALESCE(NULLIF(o.order_no,''),CONCAT('ORD-',o.id)) reference,o.updated_at completed_at FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.order_id IN ($placeholders) AND o.status='delivered' AND o.payment_status='paid' ORDER BY o.updated_at DESC,o.id DESC,oi.id ASC LIMIT ".$detailItemLimit,$ids);
    }
   }
   $detailTitle=($tab==='vendors'?'Vendor':($tab==='riders'?'Rider':'Customer')).' · '.$detailName;
  }
 }catch(Throwable $err){error_log('AYOO finance drilldown: '.$err->getMessage());$detailError='Unable to load financial details. Check server logs.';}
}
// Payout activity is separate from eligible unpaid balances and is never summed as new earnings.
$batchRows=[];$withdrawRows=[];
if($tab==='payouts'&&$canPayouts){
 if($hasBatches){
  try {$batchRows=mtQuery($pdo,"SELECT b.id,b.reference,b.amount,b.status,b.requested_at_utc,v.business_name name FROM ayoo_phase6_payout_batches b JOIN vendors v ON v.id=b.party_id WHERE b.party_type='vendor' ORDER BY b.id DESC LIMIT 30");}
  catch(Throwable $err){error_log('AYOO batch history: '.$err->getMessage());$warnings[]='Recent vendor payout batches could not be loaded.';}
 }
 if($hasWalletWithdrawals){
  try {$withdrawRows=mtQuery($pdo,"SELECT w.id,w.reference,w.role,w.amount_cents,w.status,u.name FROM ayoo_wallet_withdrawals w JOIN users u ON u.id=w.user_id ORDER BY w.id DESC LIMIT 30");}
  catch(Throwable $err){error_log('AYOO withdrawal history: '.$err->getMessage());$warnings[]='Wallet withdrawal queue is unavailable; check the secured Wallet page.';}
 }
}
if(isset($_GET['export'])){
 if(!$canExport){http_response_code(403);exit('Report export permission is required.');}
 if($queryError!==''){http_response_code(503);exit('Report data could not be loaded.');}
 header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="ayoo_money_'.preg_replace('/[^a-z]/','',$tab).'_page_'.$page.'.csv"');
 echo "\xEF\xBB\xBF";$out=fopen('php://output','wb');fputcsv($out,mtCellsCsv($tab));
 foreach($rows as $r){
  if($tab==='vendors'){$cols=[$r['id'],$r['name'],$r['completed'],$r['gross'],$r['commission'],mtPercent($r['commission'],$r['gross']),$r['net'],$r['due']??'N/A',!$hasSettlements?'Unavailable':((int)$r['verified']?'Verified':'Unverified')];}
  elseif($tab==='riders'){$cod=$codLookup[(int)$r['id']]??[];$cols=[$r['id'],$r['name'],$r['completed'],$r['gross'],$r['commission'],mtPercent($r['commission'],$r['gross']),$r['net'],$cod['outstanding']??'N/A',$cod['capacity']??'N/A',$cod['source']??'Unavailable'];}
  elseif($tab==='customers'){$cols=[$r['id'],$r['name'],$r['completed'],$r['cod'],$r['ayoo_pay'],$r['gcash'],$r['maya'],$r['card'],$r['other'],$r['total'],$r['lifetime_total']];}
  elseif($tab==='payouts'){$cols=[$r['id'],$r['name'],$r['due'],(int)$r['verified']?'Yes':'No',$minPayout,(!(int)$r['verified']?'Account not verified':((float)$r['due']<$minPayout?'Below minimum':'Ready for review'))];}
  else {$cols=[$r['service'],$r['ref_id'],$r['customer'],$r['vendor'],$r['rider'],$r['paid'],$r['products']??'N/A',$r['delivery_fee'],$r['vendor_commission']??'N/A',$r['rider_commission'],$r['ayoo_revenue']??'N/A',$r['method'],$r['occurred_at']];}
  // Prevent formula injection when an admin opens the CSV in spreadsheet software.
  fputcsv($out,array_map(static function($v){$s=(string)$v;return preg_match('/^[\s]*[=+@\-]/u',$s)?"'".$s:$s;},$cols));
 }
 fclose($out);exit;
}
$env=ayooPaymentMode();$csrf=csrfToken();$flash=takeFlash();
$footnotes=[
 'vendors'=>($showAll?'All registered vendors, including those without paid sales in the selected period.':'Vendors with completed, paid sales in the selected period.').' Select a name for itemized sales and order-level commission. Eligible funds are separate from period earnings.',
 'riders'=>($showAll?'All registered riders, including those without paid completed trips in the selected period.':'Only riders with earned income from completed, paid deliveries.').' Select a name for routes, order times, completion times, fees and net earnings. COD is not rider income.',
 'customers'=>($showAll?'All registered customers, including those without completed paid purchases in the selected period.':'Only customers with completed, paid purchases in the selected period.').' Select a name for purchased items and payment history.',
 'payouts'=>'Current eligible vendor balances, account checks, TEST batch creation, and recent transfer statuses. No LIVE transfer button is added here.',
 'transactions'=>'Individual completed, paid services with amounts from snapshots or stored orders. Missing total AYOO revenue remains N/A.'
];
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Finance & Operations · AYOO Admin</title>
<link rel="stylesheet" href="assets/admin.css?v=20261015"><link rel="stylesheet" href="assets/money-management.css?v=20261015b">
</head><body><div class="admin-layout ayoo-admin-layout">
<?=adminSidebar($admin,'money',[],adminRbacReady($pdo))?>
<div class="sidebar-scrim" data-menu-close></div>
<main class="main ayoo-main mt-main">
<header class="topbar ayoo-topbar"><button class="menu-btn" type="button" data-menu aria-label="Open navigation">☰</button><div class="topbar-title"><span class="topbar-kicker">PRODUCTION DATA · PAYMENTS <?=e(strtoupper($env))?></span><h1>Finance & Operations</h1><p>Sales · Earnings · Payout Review · Audit</p></div></header>
<?php if($flash):?><div class="mt-flash <?=e((string)($flash['type']??'success'))?>" role="status"><?=e((string)($flash['message']??'Action completed.'))?></div><?php endif;?>
<?php if(!ayooPaymentIsTest()):?><div class="mt-safety"><span>PAYMENTS LIVE</span><p>The production database remains active. New online payment provider payments can move real money. Direct payout initiation remains inside the secured payout controls.</p></div><?php else:?><div class="mt-safety is-test"><span>PAYMENTS TEST</span><p>The production database remains active while payment provider uses sandbox payments. Finance staff can create practice payout batches; they do not send real money.</p></div><?php endif;?>
<nav class="mt-tabs" aria-label="Finance & Operations tabs"><?php foreach($tabs as $key=>$label):?><a class="mt-tab<?=($tab===$key?' is-active':'')?>" href="<?=e(mtUrl(['tab'=>$key,'page'=>1,'q'=>'','detail_id'=>null,'vendor_id'=>null]))?>" <?=($tab===$key?'aria-current="page"':'')?>><?=e($label)?></a><?php endforeach;?></nav>
<section class="mt-panel">
<div class="mt-section-top"><div><h2><?=e($tabs[$tab])?></h2><p><?=e($footnotes[$tab])?></p></div><span class="mt-env <?=e($env)?>">PAYMENTS <?=e(strtoupper($env))?></span></div>
<form class="mt-toolbar" method="get" action="money_management.php"><input name="tab" type="hidden" value="<?=e($tab)?>"><input type="hidden" name="page" value="1"><?php if($detailMode):?><input type="hidden" name="detail_id" value="<?=$detailId?>"><input type="hidden" name="detail_page" value="1"><?php endif;?>
<?php if($queueVendorFilter>0&&$tab==='payouts'):?><input type="hidden" name="vendor_id" value="<?=$queueVendorFilter?>"><?php endif;?>
<label class="mt-field mt-search"><span>Search</span><input name="q" value="<?=e($search)?>" maxlength="80" placeholder="Name, reference or ID"></label>
<?php if($tab!=='payouts'):?><label class="mt-field"><span>From</span><input name="from" type="date" value="<?=e($from)?>" required></label><label class="mt-field"><span>To</span><input name="to" type="date" value="<?=e($to)?>" required></label><?php endif;?>
<label class="mt-field mt-rows"><span>Rows</span><select name="size"><?php foreach([25,50,100] as $s):?><option value="<?=$s?>" <?=$pageSize===$s?'selected':''?>><?=$s?></option><?php endforeach;?></select></label>
<?php if(in_array($tab,['vendors','riders','customers'],true)):?>
<label class="mt-account-toggle" title="Include accounts with no completed paid activity in the selected date range">
 <input type="checkbox" name="show_all" value="1" <?=($showAll?'checked':'')?> onchange="this.form.submit()">
 <span class="mt-toggle-track" aria-hidden="true"></span>
 <span class="mt-toggle-label">Show All Accounts</span>
</label>
<?php endif;?>
<button class="mt-btn mt-primary" type="submit">Apply</button>
<?php if($canExport):?><a class="mt-btn mt-outline" href="<?=e(mtUrl(['export'=>1]))?>">Export Visible Rows</a><?php endif;?></form>
<?php if($tab==='payouts'&&$queueVendorFilter>0):?><p class="mt-inline-notice">Filtered to vendor #<?=$queueVendorFilter?> · <a href="<?=e(mtUrl(['vendor_id'=>null,'page'=>1]))?>">Clear vendor filter</a></p><?php endif;?>
<?php if($queryError!==''):?><div class="mt-warning" role="alert"><?=e($queryError)?></div><?php endif;?>
<?php foreach($warnings as $msg):?><div class="mt-warning"><?=e($msg)?></div><?php endforeach;?>
<?php if($tab==='payouts'):?><div class="mt-sop" aria-label="Payout review workflow"><span>1 · Review settled orders</span><span>2 · Verify eligible amount</span><span>3 · Check destination</span><span>4 · Create TEST batch</span><span>5 · Reconcile status</span></div><?php endif;?>
<?php if(!$detailMode):?>
<div class="mt-table-count"><span><?=number_format($total)?> records · Showing <?=count($rows)?> · Page <?=$page?><?php if(in_array($tab,['vendors','riders','customers'],true)):?> · <?=$showAll?'All accounts':'With financial activity only'?><?php endif;?></span><span>Currency: PHP</span></div>
<div class="mt-table-wrap" tabindex="0" aria-label="Scrollable financial table"><table class="mt-table"><thead><tr>
<?php if($tab==='vendors'):?>
<th>Vendor <small>Click for details</small></th><th class="num">Orders</th><th class="num">Gross Sales</th><th class="num">AYOO Fee</th><th class="num">AYOO %</th><th class="num">Net Earnings</th><th class="num">Eligible Now <small>All dates</small></th><th>Account</th><th>Review</th>
<?php elseif($tab==='riders'):?>
<th>Rider <small>Click for details</small></th><th class="num">Jobs</th><th class="num">Delivery Fees</th><th class="num">AYOO Fee</th><th class="num">AYOO %</th><th class="num">Net Earnings</th><th class="num">COD Outstanding</th><th class="num">COD Allocation Left</th><th>Review</th>
<?php elseif($tab==='customers'):?>
<th>Customer <small>Click for details</small></th><th class="num">Orders <small>Period</small></th><th class="num">COD</th><th class="num">AYOO Pay</th><th class="num">GCash</th><th class="num">Maya</th><th class="num">Bank Card</th><th class="num">Other / Unknown</th><th class="num">Period Total</th><th class="num">Lifetime Total</th><th>Review</th>
<?php elseif($tab==='payouts'):?>
<th>Vendor</th><th class="num">Eligible Amount <small>All dates</small></th><th class="num">Settlements</th><th>Payout Destination</th><th>Readiness</th><th>Next Step</th>
<?php else:?>
<th>Reference</th><th>Completed</th><th>Customer</th><th>Vendor</th><th>Rider</th><th class="num">Customer Paid</th><th class="num">Goods</th><th class="num">Delivery</th><th class="num">Vendor Fee</th><th class="num">Rider Fee</th><th class="num">AYOO Revenue</th><th>Method</th>
<?php endif;?></tr></thead><tbody>
<?php foreach($rows as $r):?>
<?php if($tab==='vendors'):$eligible=(float)($r['due']??0);$verified=(int)($r['verified']??0)===1; ?>
<tr><td class="mt-name"><a href="<?=e(mtUrl(['detail_id'=>(int)$r['id']]))?>"><?=e((string)$r['name'])?></a><small>Vendor #<?=(int)$r['id']?> · <?=e((string)$r['owner_name'])?><?php if((float)$r['gross']<=0):?><span class="mt-no-activity">No sales in period</span><?php endif;?></small></td><td class="num"><?=(int)$r['completed']?></td><td class="num"><?=mtMoney($r['gross'])?></td><td class="num"><?=mtMoney($r['commission'])?></td><td class="num"><?=mtPercent($r['commission'],$r['gross'])?></td><td class="num mt-net"><?=mtMoney($r['net'])?></td><td class="num"><?=$hasSettlements?mtMoney($eligible):'N/A'?></td><td><span class="mt-tag <?=($verified?'good':'neutral')?>"><?=$hasSettlements?($verified?'Verified':'Not verified'):'Unavailable'?></span></td><td><?php if($canPayouts):?><a class="mt-link" href="<?=e(mtUrl(['tab'=>'payouts','vendor_id'=>(int)$r['id'],'detail_id'=>null,'page'=>1]))?>">Review payout →</a><?php else:?>View only<?php endif;?></td></tr>
<?php elseif($tab==='riders'):$cod=$codLookup[(int)$r['id']]??[]; ?>
<tr><td class="mt-name"><a href="<?=e(mtUrl(['detail_id'=>(int)$r['id']]))?>"><?=e((string)$r['name'])?></a><small>Rider #<?=(int)$r['id']?><?php if((float)$r['net']<=0):?><span class="mt-no-activity">No earnings in period</span><?php endif;?></small></td><td class="num"><?=(int)$r['completed']?></td><td class="num"><?=mtMoney($r['gross'])?></td><td class="num"><?=mtMoney($r['commission'])?></td><td class="num"><?=mtPercent($r['commission'],$r['gross'])?></td><td class="num mt-net"><?=mtMoney($r['net'])?></td><td class="num"><?=array_key_exists('outstanding',$cod)?mtMoney($cod['outstanding']):'N/A'?><small><?=e((string)($cod['source']??'No data'))?></small></td><td class="num"><?=isset($cod['capacity'])?mtMoney($cod['capacity']):'N/A'?></td><td><a class="mt-link" href="<?=e(mtUrl(['detail_id'=>(int)$r['id']]))?>">View jobs →</a></td></tr>
<?php elseif($tab==='customers'):?>
<tr><td class="mt-name"><a href="<?=e(mtUrl(['detail_id'=>(int)$r['id']]))?>"><?=e((string)$r['name'])?></a><small>Customer #<?=(int)$r['id']?><?php if((float)$r['total']<=0):?><span class="mt-no-activity">No purchases in period</span><?php endif;?></small></td><td class="num"><?=(int)$r['completed']?></td><td class="num"><?=mtMoney($r['cod'])?></td><td class="num"><?=mtMoney($r['ayoo_pay'])?></td><td class="num"><?=mtMoney($r['gcash'])?></td><td class="num"><?=mtMoney($r['maya'])?></td><td class="num"><?=mtMoney($r['card'])?></td><td class="num"><?=mtMoney($r['other'])?></td><td class="num"><?=mtMoney($r['total'])?></td><td class="num mt-net"><?=mtMoney($r['lifetime_total'])?></td><td><a class="mt-link" href="<?=e(mtUrl(['detail_id'=>(int)$r['id']]))?>">View orders →</a></td></tr>
<?php elseif($tab==='payouts'): $eligible=(float)$r['due'];$verified=(int)$r['verified']===1;$ready=$verified&&$eligible>0&&$eligible>=$minPayout; ?>
<tr><td class="mt-name"><?=e((string)$r['name'])?><small>Vendor #<?=(int)$r['id']?></small></td><td class="num mt-net"><?=mtMoney($eligible)?></td><td class="num"><?=(int)$r['settlements']?></td><td><span class="mt-tag <?=($verified?'good':'neutral')?>"><?=$verified?'Verified':'Not verified'?></span><?php if($verified):?><small><?=e((string)($r['institution_name']?:$r['provider']))?> · ••••<?=e((string)$r['last4'])?></small><?php endif;?></td><td><span class="mt-tag <?=($ready?'good':'neutral')?>"><?=$ready?'Ready for review':($verified?'Below minimum':'Verify account')?></span></td><td class="mt-action-col">
<?php if(ayooPaymentIsTest()&&$ready&&$canSend):?><form method="post" action="money_practice_action.php" onsubmit="return confirm('Create a TEST payout batch for the reviewed vendor? The amount will be rechecked. No real money is sent.');"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="practice_action" value="create_test_batch"><input type="hidden" name="vendor_id" value="<?=(int)$r['id']?>"><input type="hidden" name="from" value="<?=e($from)?>"><input type="hidden" name="to" value="<?=e($to)?>"><input type="hidden" name="return_money" value="1"><input type="hidden" name="expected_amount" value="<?=e(number_format($eligible,2,'.',''))?>"><button class="mt-btn mt-send" type="submit">Create TEST Batch</button></form>
<?php elseif(!ayooPaymentIsTest()):?><span class="mt-disabled">PAYMENTS LIVE: review only</span>
<?php else:?><span class="mt-disabled"><?=$ready?'Insufficient permission':'Not ready'?></span><?php endif;?></td></tr>
<?php else:?>
<tr><td class="mt-name"><?=e((string)$r['service'])?> #<?=(int)$r['ref_id']?></td><td><?=e((string)$r['occurred_at'])?></td><td><?=e((string)($r['customer']??'—'))?></td><td><?=e((string)($r['vendor']??'—'))?></td><td><?=e((string)($r['rider']??'—'))?></td><td class="num"><?=mtMoney($r['paid'])?></td><td class="num"><?=isset($r['products'])?mtMoney($r['products']):'N/A'?></td><td class="num"><?=mtMoney($r['delivery_fee'])?></td><td class="num"><?=isset($r['vendor_commission'])?mtMoney($r['vendor_commission']):'N/A'?></td><td class="num"><?=mtMoney($r['rider_commission'])?></td><td class="num"><?=isset($r['ayoo_revenue'])?mtMoney($r['ayoo_revenue']):'N/A'?></td><td><?=e(mtPaymentLabel((string)$r['method']))?></td></tr>
<?php endif;?>
<?php endforeach;?>
<?php if(!$rows):?><tr><td class="mt-no-data" colspan="13">No matching records. Try adjusting the search or date filters.</td></tr><?php endif;?>
</tbody></table></div>
<div class="mt-table-footer"><span>Page <?=$page?> of <?=max(1,(int)ceil($total/$pageSize))?></span><div><?php if($page>1):?><a class="mt-btn mt-outline" href="<?=e(mtUrl(['page'=>$page-1,'detail_id'=>null]))?>">← Previous</a><?php endif;?><?php if($page*$pageSize<$total):?><a class="mt-btn mt-outline" href="<?=e(mtUrl(['page'=>$page+1,'detail_id'=>null]))?>">Next →</a><?php endif;?></div></div>
<?php endif; // End master table; detail view has its own in-page table. ?>
<?php if($detailMode):?>
<section class="mt-details mt-drill" id="transaction-details">
 <div class="mt-details-header mt-drill-heading">
  <div><div class="mt-crumb"><a href="<?=e(mtUrl(['detail_id'=>null,'detail_page'=>null,'page'=>1]))?>"><?=e($tabs[$tab])?></a> <span>›</span> <?=e($detailName!==''?$detailName:'#'.$detailId)?></div>
   <h3><?=e($detailTitle?:'Financial history')?></h3><p><?=number_format($detailTotal)?> completed, paid transactions within <?=e($from)?> to <?=e($to)?> · Showing <?=count($detailRows)?> on page <?=$detailPage?></p>
  </div><a class="mt-btn mt-outline" href="<?=e(mtUrl(['detail_id'=>null,'detail_page'=>null,'page'=>1]))?>">← Back to <?=e($tabs[$tab])?></a>
 </div>
 <?php if($detailError):?><div class="mt-warning" role="alert"><?=e($detailError)?></div><?php endif;?>
 <?php if($tab==='vendors'):?>
  <div class="mt-subhead"><h4>Sold Products</h4><p>Exact product lines from paid completed orders. AYOO commission is charged at order level, not assigned to each product.</p></div>
  <div class="mt-table-wrap"><table class="mt-table mt-drill-table"><thead><tr><th>Order</th><th>Completed</th><th>Product</th><th class="num">Qty</th><th class="num">Unit Price</th><th class="num">Product Sales</th></tr></thead><tbody>
  <?php foreach($detailItemRows as $it):?><tr><td><?=e((string)$it['reference'])?></td><td><?=e((string)$it['completed_at'])?></td><td class="mt-item-name"><?=e((string)$it['item_name'])?></td><td class="num"><?=number_format((float)$it['quantity'],0)?></td><td class="num"><?=mtMoney($it['unit_price'])?></td><td class="num"><?=mtMoney($it['line_total'])?></td></tr><?php endforeach;?>
  <?php if(!$detailItemRows):?><tr><td colspan="6" class="mt-no-data">No itemized normal-order products on this page. Pharmacy sales, if present, appear in the financial records below.</td></tr><?php endif;?></tbody></table></div>
  <?php if(count($detailItemRows)===$detailItemLimit):?><p class="mt-small-note">Only the first <?=$detailItemLimit?> product lines on this page are displayed. Narrow your date range if needed.</p><?php endif;?>
  <div class="mt-subhead"><h4>Order Earnings & Fees</h4><p>Source financial amounts per order. Medicine requests have a quoted subtotal but no verified per-medicine pricing.</p></div>
  <div class="mt-table-wrap"><table class="mt-table mt-drill-table"><thead><tr><th>Order</th><th>Service</th><th>Completed</th><th>Requested Items (when available)</th><th class="num">Gross Sales</th><th class="num">AYOO Commission</th><th class="num">Vendor Net</th><th>Payment</th></tr></thead><tbody>
  <?php foreach($detailRows as $dr):?><tr><td><?=e((string)$dr['reference'])?></td><td><?=e((string)$dr['service'])?></td><td><?=e((string)$dr['completed_at'])?></td><td class="mt-wrap-cell"><?=e((string)($dr['item_description']?:'—'))?></td><td class="num"><?=mtMoney($dr['gross'])?></td><td class="num"><?=isset($dr['fee'])?mtMoney($dr['fee']):'N/A'?></td><td class="num"><?=isset($dr['net'])?mtMoney($dr['net']):'N/A'?></td><td><?=e(mtPaymentLabel((string)$dr['method']))?></td></tr><?php endforeach;?>
  <?php if(!$detailRows):?><tr><td colspan="8" class="mt-no-data">No completed paid sales for the selected period.</td></tr><?php endif;?></tbody></table></div>
 <?php elseif($tab==='riders'):?>
  <div class="mt-subhead"><h4>Completed Delivery Trips</h4><p>Order placed and service completion times are shown. Regular-order completion uses the latest status update time; neither timestamp is a GPS-confirmed trip departure.</p></div>
  <div class="mt-table-wrap"><table class="mt-table mt-drill-table"><thead><tr><th>Booking</th><th>Service</th><th>Order Placed</th><th>Completion / Update</th><th>Pickup / Store</th><th>Delivery Destination</th><th class="num">Customer Delivery Fee</th><th class="num">AYOO Fee</th><th class="num">Rider Earnings</th><th>Payment</th></tr></thead><tbody>
  <?php foreach($detailRows as $dr):?><tr><td><?=e((string)$dr['reference'])?></td><td><?=e((string)$dr['service'])?></td><td><?=e((string)$dr['placed_at'])?></td><td><?=e((string)$dr['completed_at'])?></td><td class="mt-wrap-cell"><?=e((string)($dr['pickup_name']?:'—'))?></td><td class="mt-wrap-cell"><?=e((string)($dr['dropoff_address']?:'—'))?></td><td class="num"><?=mtMoney($dr['gross'])?></td><td class="num"><?=isset($dr['fee'])?mtMoney($dr['fee']):'N/A'?></td><td class="num"><?=isset($dr['net'])?mtMoney($dr['net']):'N/A'?></td><td><?=e(mtPaymentLabel((string)$dr['method']))?></td></tr><?php endforeach;?>
  <?php if(!$detailRows):?><tr><td colspan="10" class="mt-no-data">No completed paid trips for the selected period.</td></tr><?php endif;?></tbody></table></div>
 <?php else:?>
  <div class="mt-subhead"><h4>Purchased Products</h4><p>Items from completed, paid store orders. Unit price and line total are captured at checkout.</p></div>
  <div class="mt-table-wrap"><table class="mt-table mt-drill-table"><thead><tr><th>Order</th><th>Completed</th><th>Product</th><th class="num">Qty</th><th class="num">Unit Price</th><th class="num">Line Total</th></tr></thead><tbody>
  <?php foreach($detailItemRows as $it):?><tr><td><?=e((string)$it['reference'])?></td><td><?=e((string)$it['completed_at'])?></td><td class="mt-item-name"><?=e((string)$it['item_name'])?></td><td class="num"><?=number_format((float)$it['quantity'],0)?></td><td class="num"><?=mtMoney($it['unit_price'])?></td><td class="num"><?=mtMoney($it['line_total'])?></td></tr><?php endforeach;?>
  <?php if(!$detailItemRows):?><tr><td colspan="6" class="mt-no-data">No itemized store products on this page. Pabili and Pharmacy requests are listed below.</td></tr><?php endif;?></tbody></table></div>
  <?php if(count($detailItemRows)===$detailItemLimit):?><p class="mt-small-note">Only the first <?=$detailItemLimit?> product lines on this page are displayed. Narrow your date range if needed.</p><?php endif;?>
  <div class="mt-subhead"><h4>Purchases & Payment History</h4><p>Completed paid orders only, including item requests for Pabili and Pharmacy when the admin has matching service permission. Unitemized request totals are not treated as per-product prices.</p></div>
  <div class="mt-table-wrap"><table class="mt-table mt-drill-table"><thead><tr><th>Order</th><th>Service</th><th>Completed</th><th>Requested / Purchased</th><th class="num">Total Paid</th><th>Payment Method</th></tr></thead><tbody>
  <?php foreach($detailRows as $dr):?><tr><td><?=e((string)$dr['reference'])?></td><td><?=e((string)$dr['service'])?></td><td><?=e((string)$dr['completed_at'])?></td><td class="mt-wrap-cell"><?=e((string)($dr['item_description']?:($dr['service']==='Order'?'See product lines above':'—')))?></td><td class="num"><?=mtMoney($dr['gross'])?></td><td><?=e(mtPaymentLabel((string)$dr['method']))?></td></tr><?php endforeach;?>
  <?php if(!$detailRows):?><tr><td colspan="6" class="mt-no-data">No completed paid orders for the selected period.</td></tr><?php endif;?></tbody></table></div>
 <?php endif;?>
 <div class="mt-table-footer"><span>Detail page <?=$detailPage?> of <?=max(1,(int)ceil($detailTotal/$detailPageSize))?> · <?=$detailPageSize?> bookings per page</span><div><?php if($detailPage>1):?><a class="mt-btn mt-outline" href="<?=e(mtUrl(['detail_id'=>$detailId,'detail_page'=>$detailPage-1]))?>">← Previous</a><?php endif;?><?php if($detailPage*$detailPageSize<$detailTotal):?><a class="mt-btn mt-outline" href="<?=e(mtUrl(['detail_id'=>$detailId,'detail_page'=>$detailPage+1]))?>">Next →</a><?php endif;?></div></div>
 </section>
<?php endif;?>
<?php if($tab==='payouts'):?>
<section class="mt-details"><div class="mt-details-header"><div><h3>Recent Vendor Payout Batches</h3><p>A batch is not complete until its payment status has been reconciled.</p></div><?php if($canPayouts):?><a class="mt-btn mt-outline" href="index.php?section=reports">Open settlement controls ↗</a><?php endif;?></div>
<div class="mt-table-wrap"><table class="mt-table mt-short-table"><thead><tr><th>Reference</th><th>Vendor</th><th class="num">Amount</th><th>Status</th><th>Requested (UTC)</th></tr></thead><tbody><?php foreach($batchRows as $b):?><tr><td><?=e((string)$b['reference'])?></td><td><?=e((string)$b['name'])?></td><td class="num"><?=mtMoney($b['amount'])?></td><td><span class="mt-tag neutral"><?=e((string)$b['status'])?></span></td><td><?=e((string)$b['requested_at_utc'])?></td></tr><?php endforeach;?><?php if(!$batchRows):?><tr><td class="mt-no-data" colspan="5">No payout batches found.</td></tr><?php endif;?></tbody></table></div></section>
<section class="mt-details"><div class="mt-details-header"><div><h3>AYOO Pay Withdrawal Requests</h3><p>Wallet withdrawals are separate from vendor settlements. COD obligations must be checked before a rider can withdraw.</p></div><a class="mt-btn mt-outline" href="wallet.php">Open secure wallet controls ↗</a></div>
<div class="mt-table-wrap"><table class="mt-table mt-short-table"><thead><tr><th>Reference</th><th>Account</th><th>Role</th><th class="num">Requested Amount</th><th>Status</th></tr></thead><tbody><?php foreach($withdrawRows as $w):?><tr><td><?=e((string)$w['reference'])?></td><td><?=e((string)$w['name'])?></td><td><?=e((string)$w['role'])?></td><td class="num"><?=mtMoney(((int)$w['amount_cents'])/100)?></td><td><span class="mt-tag neutral"><?=e((string)$w['status'])?></span></td></tr><?php endforeach;?><?php if(!$withdrawRows):?><tr><td class="mt-no-data" colspan="5">No withdrawal requests found.</td></tr><?php endif;?></tbody></table></div></section>
<?php endif;?>
<div class="mt-note"><span>ⓘ</span><p><?php if($tab==='vendors'):?>Gross Sales is the product subtotal. Net Earnings is gross less AYOO commission. Eligible Now is a current all-time settlement balance, not the same as selected-period earnings.<?php elseif($tab==='riders'):?>COD money received by the rider is not rider earnings. COD allocation balances shown as legacy estimates cannot authorize withdrawals.<?php elseif($tab==='customers'):?>AYOO Pay is verified from wallet charge events when available. Period columns follow the selected dates; Lifetime Total covers every delivered, paid purchase recorded in the system. Unclear gateway values go to Other / Unknown.<?php elseif($tab==='payouts'):?>Never pay from a period Net Earnings figure. Review only verified eligible settlements, avoid duplicate batches, and reconcile confirmed transfers. LIVE actions remain in secured controls.<?php else:?>This table covers paid delivered transactions. Order amounts may come from stored orders when Phase 3 snapshots are unavailable. Total AYOO revenue is N/A without a verified revenue snapshot.<?php endif;?></p></div>
</section><p class="mt-end">No new database tables or changes to live payment processing. TEST payout creation uses an isolated TEST-only action with CSRF, permissions, account verification, and amount re-check. No live transfers are sent by this page.</p>
</main></div><script src="assets/admin.js?v=20261015"></script></body></html>
