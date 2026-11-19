<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_rider.php';
require_once dirname(__DIR__,2) . '/_finance.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
require_once dirname(__DIR__,2).'/_financial_mode.php';
require_once dirname(__DIR__,2).'/_smart_pabili_rider_cash.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$riderId=(int)$ctx['rider']['rider_id'];
$visibleOrder=ayooTrashPredicate($pdo,'order','orders');
$visiblePabili=ayooTrashPredicate($pdo,'pabili','pabili_requests');
$visiblePharmacy=ayooTrashPredicate($pdo,'pharmacy','pharmacy_requests');
$moneyOrder=ayooFinancialModePredicate('orders');
$moneyPabili=ayooFinancialModePredicate('pabili_requests');
$moneyPharmacy=ayooFinancialModePredicate('pharmacy_requests');
$emptySummary=['today_earnings'=>0,'week_earnings'=>0,'month_earnings'=>0,'total_earnings'=>0,'total_deliveries'=>0,'cod_collected'=>0];
$financeLog=static function(string $section,Throwable $error): void {
 error_log('[AYOO rider finance] '.$section.' '.get_class($error).': '.$error->getMessage());
};

$orderSummary=$pdo->prepare("SELECT
 COALESCE(SUM(CASE WHEN status='delivered' AND DATE(updated_at)=CURDATE() THEN rider_earning ELSE 0 END),0) today_earnings,
 COALESCE(SUM(CASE WHEN status='delivered' AND DATE(updated_at)>=DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY) THEN rider_earning ELSE 0 END),0) week_earnings,
 COALESCE(SUM(CASE WHEN status='delivered' AND YEAR(updated_at)=YEAR(CURDATE()) AND MONTH(updated_at)=MONTH(CURDATE()) THEN rider_earning ELSE 0 END),0) month_earnings,
 COALESCE(SUM(CASE WHEN status='delivered' THEN rider_earning ELSE 0 END),0) total_earnings,
 SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END) total_deliveries,
 COALESCE(SUM(CASE WHEN status='delivered' AND payment_method='cod' THEN total ELSE 0 END),0) cod_collected
 FROM orders WHERE rider_id=? AND {$moneyOrder} AND {$visibleOrder}");$orderSummary->execute([$riderId]);$o=$orderSummary->fetch()?:[];
$p=$emptySummary;try{$pabiliSummary=$pdo->prepare("SELECT
 COALESCE(SUM(CASE WHEN status='delivered' AND DATE(delivered_at)=CURDATE() THEN rider_earning ELSE 0 END),0) today_earnings,
 COALESCE(SUM(CASE WHEN status='delivered' AND DATE(delivered_at)>=DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY) THEN rider_earning ELSE 0 END),0) week_earnings,
 COALESCE(SUM(CASE WHEN status='delivered' AND YEAR(delivered_at)=YEAR(CURDATE()) AND MONTH(delivered_at)=MONTH(CURDATE()) THEN rider_earning ELSE 0 END),0) month_earnings,
 COALESCE(SUM(CASE WHEN status='delivered' THEN rider_earning ELSE 0 END),0) total_earnings,
 SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END) total_deliveries,
 COALESCE(SUM(CASE WHEN status='delivered' AND payment_method='cod' THEN total ELSE 0 END),0) cod_collected
 FROM pabili_requests WHERE rider_id=? AND {$moneyPabili} AND {$visiblePabili}");$pabiliSummary->execute([$riderId]);$p=$pabiliSummary->fetch()?:$emptySummary;}catch(Throwable $error){$financeLog('pabili-summary',$error);}
$ph=$emptySummary;try{$pharmacySummary=$pdo->prepare("SELECT
 COALESCE(SUM(CASE WHEN status='delivered' AND DATE(delivered_at)=CURDATE() THEN rider_earning ELSE 0 END),0) today_earnings,
 COALESCE(SUM(CASE WHEN status='delivered' AND DATE(delivered_at)>=DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY) THEN rider_earning ELSE 0 END),0) week_earnings,
 COALESCE(SUM(CASE WHEN status='delivered' AND YEAR(delivered_at)=YEAR(CURDATE()) AND MONTH(delivered_at)=MONTH(CURDATE()) THEN rider_earning ELSE 0 END),0) month_earnings,
 COALESCE(SUM(CASE WHEN status='delivered' THEN rider_earning ELSE 0 END),0) total_earnings,
 SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END) total_deliveries,
 COALESCE(SUM(CASE WHEN status='delivered' AND payment_method='cod' THEN total ELSE 0 END),0) cod_collected
 FROM pharmacy_requests WHERE rider_id=? AND {$moneyPharmacy} AND {$visiblePharmacy}");$pharmacySummary->execute([$riderId]);$ph=$pharmacySummary->fetch()?:$emptySummary;}catch(Throwable $error){$financeLog('pharmacy-summary',$error);}

$r=['confirmed'=>0,'pending'=>0];try{$remitStmt=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN status='confirmed' THEN amount ELSE 0 END),0) confirmed,COALESCE(SUM(CASE WHEN status='pending' THEN amount ELSE 0 END),0) pending FROM rider_cod_remittances WHERE rider_id=?");$remitStmt->execute([$riderId]);$r=$remitStmt->fetch()?:$r;}catch(Throwable $error){$financeLog('legacy-remittances',$error);}
$emptyEvents=['accepted'=>0,'declined'=>0,'cancelled'=>0];
$e1=$emptyEvents;try{$eventStmt=$pdo->prepare("SELECT SUM(event_type='accepted') accepted,SUM(event_type='declined') declined,SUM(event_type='cancelled') cancelled FROM rider_job_events WHERE rider_id=?");$eventStmt->execute([$riderId]);$e1=$eventStmt->fetch()?:$emptyEvents;}catch(Throwable $error){$financeLog('order-events',$error);}
$e2=$emptyEvents;try{$pEventStmt=$pdo->prepare("SELECT SUM(event_type='accepted') accepted,SUM(event_type='declined') declined,SUM(event_type='cancelled') cancelled FROM rider_pabili_job_events WHERE rider_id=?");$pEventStmt->execute([$riderId]);$e2=$pEventStmt->fetch()?:$emptyEvents;}catch(Throwable $error){$financeLog('pabili-events',$error);}
$e3=$emptyEvents;try{$phEventStmt=$pdo->prepare("SELECT SUM(event_type='accepted') accepted,SUM(event_type='declined') declined,SUM(event_type='cancelled') cancelled FROM rider_pharmacy_job_events WHERE rider_id=?");$phEventStmt->execute([$riderId]);$e3=$phEventStmt->fetch()?:$emptyEvents;}catch(Throwable $error){$financeLog('pharmacy-events',$error);}
$accepted=(int)($e1['accepted']??0)+(int)($e2['accepted']??0)+(int)($e3['accepted']??0);$declined=(int)($e1['declined']??0)+(int)($e2['declined']??0)+(int)($e3['declined']??0);$cancelled=(int)($e1['cancelled']??0)+(int)($e2['cancelled']??0)+(int)($e3['cancelled']??0);$decisions=$accepted+$declined;$effectiveAccepted=max(0,$accepted-$cancelled);$rate=$decisions>0?round($effectiveAccepted/$decisions*100,1):0.0;
$ratingCount=0;$riderRating=5.0;try{$ratingStmt=$pdo->prepare('SELECT COALESCE(SUM(rv.rating),0) rating_sum,COUNT(*) rating_count FROM order_reviews rv JOIN orders ro ON ro.id=rv.order_id WHERE ro.rider_id=?');$ratingStmt->execute([$riderId]);$ratingRow=$ratingStmt->fetch()?:[];$ratingCount=(int)($ratingRow['rating_count']??0);$riderRating=$ratingCount>0?round(((float)$ratingRow['rating_sum']+50.0)/($ratingCount+10),1):5.0;}catch(Throwable $ignored){}
$cod=(float)($o['cod_collected']??0)+(float)($p['cod_collected']??0)+(float)($ph['cod_collected']??0);$confirmed=(float)($r['confirmed']??0);$pending=(float)($r['pending']??0);$cash=max(0.0,$cod-$confirmed);$requestable=max(0.0,$cash-$pending);

$deliveries=[];
$orderRows=[];try{$st=$pdo->prepare("SELECT o.id,o.order_no,o.delivery_fee,o.rider_earning,o.total,o.payment_method,o.payment_status,o.updated_at delivered_at,v.id vendor_id,v.business_name,v.logo_path FROM orders o JOIN vendors v ON v.id=o.vendor_id WHERE o.rider_id=? AND o.status='delivered' AND ".ayooFinancialModePredicate('o')." AND ".ayooTrashPredicate($pdo,'order','o')." ORDER BY o.updated_at DESC LIMIT 60");$st->execute([$riderId]);$orderRows=$st->fetchAll();}catch(Throwable $error){$financeLog('order-deliveries-with-logo',$error);try{$st=$pdo->prepare("SELECT o.id,o.order_no,o.delivery_fee,o.rider_earning,o.total,o.payment_method,o.payment_status,o.updated_at delivered_at,v.id vendor_id,v.business_name,NULL logo_path FROM orders o JOIN vendors v ON v.id=o.vendor_id WHERE o.rider_id=? AND o.status='delivered' AND ".ayooFinancialModePredicate('o')." AND ".ayooTrashPredicate($pdo,'order','o')." ORDER BY o.updated_at DESC LIMIT 60");$st->execute([$riderId]);$orderRows=$st->fetchAll();}catch(Throwable $fallbackError){$financeLog('order-deliveries',$fallbackError);}}
foreach($orderRows as $row){$deliveries[]=['service'=>'order','id'=>(int)$row['id'],'order_no'=>(string)$row['order_no'],'vendor_id'=>(int)$row['vendor_id'],'store_name'=>(string)$row['business_name'],'store_logo_url'=>!empty($row['logo_path'])?'/'.ltrim((string)$row['logo_path'],'/'):null,'delivery_fee'=>(float)$row['rider_earning'],'order_total'=>(float)$row['total'],'payment_method'=>(string)$row['payment_method'],'payment_status'=>(string)$row['payment_status'],'cod_collected'=>$row['payment_method']==='cod'?(float)$row['total']:0.0,'delivered_at'=>(string)$row['delivered_at']];}
try{$st=$pdo->prepare("SELECT id,request_no,delivery_fee,rider_earning,total,payment_method,payment_status,delivered_at,buy_from FROM pabili_requests WHERE rider_id=? AND status='delivered' AND {$moneyPabili} AND {$visiblePabili} ORDER BY delivered_at DESC LIMIT 60");$st->execute([$riderId]);foreach($st->fetchAll() as $row){$deliveries[]=['service'=>'pabili','id'=>(int)$row['id'],'order_no'=>(string)$row['request_no'],'vendor_id'=>null,'store_name'=>'Pabili • '.(string)$row['buy_from'],'store_logo_url'=>null,'delivery_fee'=>(float)$row['rider_earning'],'order_total'=>(float)$row['total'],'payment_method'=>(string)$row['payment_method'],'payment_status'=>(string)$row['payment_status'],'cod_collected'=>$row['payment_method']==='cod'?(float)$row['total']:0.0,'delivered_at'=>(string)$row['delivered_at']];}}catch(Throwable $error){$financeLog('pabili-deliveries',$error);}
try{$st=$pdo->prepare("SELECT pr.id,pr.request_no,pr.delivery_fee,pr.rider_earning,pr.total,pr.payment_method,pr.payment_status,pr.delivered_at,v.id vendor_id,v.business_name,v.logo_path FROM pharmacy_requests pr JOIN vendors v ON v.id=pr.vendor_id WHERE pr.rider_id=? AND pr.status='delivered' AND ".ayooFinancialModePredicate('pr')." AND ".ayooTrashPredicate($pdo,'pharmacy','pr')." ORDER BY pr.delivered_at DESC LIMIT 60");$st->execute([$riderId]);foreach($st->fetchAll() as $row){$deliveries[]=['service'=>'pharmacy','id'=>(int)$row['id'],'order_no'=>(string)$row['request_no'],'vendor_id'=>(int)$row['vendor_id'],'store_name'=>'Pharmacy • '.(string)$row['business_name'],'store_logo_url'=>!empty($row['logo_path'])?'/'.ltrim((string)$row['logo_path'],'/'):null,'delivery_fee'=>(float)$row['rider_earning'],'order_total'=>(float)$row['total'],'payment_method'=>(string)$row['payment_method'],'payment_status'=>(string)$row['payment_status'],'cod_collected'=>$row['payment_method']==='cod'?(float)$row['total']:0.0,'delivered_at'=>(string)$row['delivered_at']];}}catch(Throwable $error){$financeLog('pharmacy-deliveries',$error);}
usort($deliveries,fn($a,$b)=>strcmp((string)$b['delivered_at'],(string)$a['delivered_at']));$deliveries=array_slice($deliveries,0,60);

$rem=[];try{$rh=$pdo->prepare("SELECT id,amount,status,rider_note,admin_note,submitted_at,reviewed_at FROM rider_cod_remittances WHERE rider_id=? ORDER BY id DESC LIMIT 30");$rh->execute([$riderId]);foreach($rh->fetchAll() as $row)$rem[]=['id'=>(int)$row['id'],'amount'=>(float)$row['amount'],'status'=>(string)$row['status'],'rider_note'=>$row['rider_note']!==null?(string)$row['rider_note']:null,'admin_note'=>$row['admin_note']!==null?(string)$row['admin_note']:null,'submitted_at'=>(string)$row['submitted_at'],'reviewed_at'=>$row['reviewed_at']!==null?(string)$row['reviewed_at']:null];}catch(Throwable $error){$financeLog('remittance-history',$error);}

$gcash=['gcash_name'=>null,'gcash_number'=>null];try{$gcashStmt=$pdo->prepare('SELECT gcash_name,gcash_number FROM riders WHERE id=? LIMIT 1');$gcashStmt->execute([$riderId]);$gcash=$gcashStmt->fetch()?:$gcash;}catch(Throwable $error){$financeLog('gcash-profile',$error);}

$fallbackEarnings=(float)($o['total_earnings']??0)+(float)($p['total_earnings']??0)+(float)($ph['total_earnings']??0);
$payoutBalance=['available'=>$fallbackEarnings,'paid'=>0.0,'reserved'=>0.0];try{$payoutBalance=ayooRiderFinanceBalance($pdo,$riderId);}catch(Throwable $error){$financeLog('payout-balance',$error);}
$minimumPayout=max(500.0,ayooSettingFloat($pdo,'rider_min_payout',500.0));
require_once dirname(__DIR__,2).'/_phase6_settlement.php';$phase6=null;try{if(ayooP6Enabled()){$phase6=ayooP6Summary($pdo,'rider',$riderId);$phase6['accounting_eligible_amount']=$phase6['available_for_request'];$payoutBalance['available']=0.0;$payoutBalance['funded_wallet_balance_excluded']=true;}}catch(Throwable $error){$financeLog('settlement-summary',$error);}
$payouts=[];try{$payoutStmt=$pdo->prepare('SELECT id,amount,payout_method,payout_account,status,admin_note,requested_at,reviewed_at,paid_at FROM rider_payout_requests WHERE rider_id=? AND livemode=? ORDER BY id DESC LIMIT 20');$payoutStmt->execute([$riderId,ayooFinancialLivemode()]);$payouts=$payoutStmt->fetchAll();}catch(Throwable $error){$financeLog('payout-history',$error);}

$phase5Cod=null;
// Capacity is read-only and useful in both DEMO/LIVE and TEST. Keep Phase 5
// mutation endpoints environment-gated, but always expose the rider's balance
// when the COD ledger tables are available.
try{$phase5Cod=ayooP5Summary($pdo,$riderId);}catch(Throwable $ignored){$phase5Cod=null;}
if($phase5Cod!==null){
  $cash=(float)$phase5Cod['collected_cod_outstanding'];
  $pending=(float)$phase5Cod['pending_remittances'];
  $requestable=(float)$phase5Cod['requestable_remittance'];
  $cod=(float)$phase5Cod['collected_cod_outstanding'];
}
if(ayooP5Enabled()&&$phase5Cod!==null){
 try{
  $q=$pdo->prepare('SELECT id,amount,status,rider_note,admin_note,submitted_at_utc submitted_at,reviewed_at_utc reviewed_at,method,transaction_reference FROM ayoo_phase5_cod_remittances WHERE rider_id=? ORDER BY id DESC LIMIT 40');$q->execute([$riderId]);$rem=$q->fetchAll(PDO::FETCH_ASSOC);
  $confirmedQ=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM ayoo_phase5_cod_remittances WHERE rider_id=? AND status='confirmed'");$confirmedQ->execute([$riderId]);$confirmed=(float)$confirmedQ->fetchColumn();
 }catch(Throwable $error){$financeLog('phase5-remittances',$error);}
}
$grossToday=(float)($o['today_earnings']??0)+(float)($p['today_earnings']??0)+(float)($ph['today_earnings']??0);
$grossWeek=(float)($o['week_earnings']??0)+(float)($p['week_earnings']??0)+(float)($ph['week_earnings']??0);
$grossMonth=(float)($o['month_earnings']??0)+(float)($p['month_earnings']??0)+(float)($ph['month_earnings']??0);
$grossTotal=(float)($o['total_earnings']??0)+(float)($p['total_earnings']??0)+(float)($ph['total_earnings']??0);
$offsets=['today'=>0.0,'week'=>0.0,'month'=>0.0,'total'=>0.0];$offsetByDelivery=[];
try{
 $q=$pdo->prepare("SELECT amount,transaction_reference,reviewed_at_utc FROM ayoo_phase5_cod_remittances WHERE rider_id=? AND method='earnings_offset' AND status='confirmed'");$q->execute([$riderId]);
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){$amount=(float)$row['amount'];$offsets['total']+=$amount;$day=substr((string)($row['reviewed_at_utc']??''),0,10);if($day===gmdate('Y-m-d'))$offsets['today']+=$amount;if($day>=gmdate('Y-m-d',strtotime('monday this week')))$offsets['week']+=$amount;if(substr($day,0,7)===gmdate('Y-m'))$offsets['month']+=$amount;if(preg_match('/^EARN-(order|pabili|pharmacy)-(\d+)$/',(string)$row['transaction_reference'],$m))$offsetByDelivery[$m[1].':'.$m[2]]=$amount;}
 foreach($deliveries as &$delivery){$applied=(float)($offsetByDelivery[$delivery['service'].':'.$delivery['id']]??0);$delivery['earnings_applied_to_cod']=$applied;$delivery['withdrawable_earning']=max(0.0,(float)$delivery['delivery_fee']-$applied);}unset($delivery);
}catch(Throwable $error){$financeLog('earnings-offset-breakdown',$error);foreach($deliveries as &$delivery){$delivery['earnings_applied_to_cod']=0.0;$delivery['withdrawable_earning']=(float)$delivery['delivery_fee'];}unset($delivery);}
// A delivered COD rider already holds the ride earning in physical cash.
// This display-only figure is NOT an extra GCash cashout entitlement.
$codRetained=['today'=>0.0,'week'=>0.0,'month'=>0.0,'total'=>0.0];
foreach([
 ['orders','updated_at',$moneyOrder,$visibleOrder],
 ['pabili_requests','delivered_at',$moneyPabili,$visiblePabili],
 ['pharmacy_requests','delivered_at',$moneyPharmacy,$visiblePharmacy]
] as [$table,$date,$financialScope,$trashScope]){
 try{
   $q=$pdo->prepare("SELECT
    COALESCE(SUM(CASE WHEN DATE($date)=CURDATE() THEN LEAST(GREATEST(total,0),GREATEST(rider_earning,0)) ELSE 0 END),0) today,
    COALESCE(SUM(CASE WHEN DATE($date)>=DATE_SUB(CURDATE(),INTERVAL WEEKDAY(CURDATE()) DAY) THEN LEAST(GREATEST(total,0),GREATEST(rider_earning,0)) ELSE 0 END),0) week,
    COALESCE(SUM(CASE WHEN YEAR($date)=YEAR(CURDATE()) AND MONTH($date)=MONTH(CURDATE()) THEN LEAST(GREATEST(total,0),GREATEST(rider_earning,0)) ELSE 0 END),0) month,
    COALESCE(SUM(LEAST(GREATEST(total,0),GREATEST(rider_earning,0))),0) total
    FROM $table WHERE rider_id=? AND status='delivered' AND payment_method='cod'
      AND $financialScope AND $trashScope");
   $q->execute([$riderId]);$r=$q->fetch(PDO::FETCH_ASSOC)?:[];
   foreach($codRetained as $period=>$_)$codRetained[$period]+=(float)($r[$period]??0);
 }catch(Throwable $error){$financeLog('cod-retained-'.$table,$error);}
}
// Legacy confirmed "earnings_offset" records may overlap COD earnings already
// held in cash. Conservatively show the larger, not a duplicated sum.
// Cashout still uses the authoritative, separately cleared payout_available.
foreach($offsets as $period=>$previous)
 $offsets[$period]=max($previous,$codRetained[$period]);

$cashAdvances=ayooSpCashFinanceSummary($pdo,$riderId);
ayooJson(['success'=>true,'data'=>['summary'=>[
 'today_earnings'=>$grossToday,'week_earnings'=>$grossWeek,'month_earnings'=>$grossMonth,'total_earnings'=>$grossTotal,'today_earnings_applied_to_cod'=>$offsets['today'],'week_earnings_applied_to_cod'=>$offsets['week'],'month_earnings_applied_to_cod'=>$offsets['month'],'total_earnings_applied_to_cod'=>$offsets['total'],'today_withdrawable_earnings'=>max(0.0,$grossToday-$offsets['today']),'week_withdrawable_earnings'=>max(0.0,$grossWeek-$offsets['week']),'month_withdrawable_earnings'=>max(0.0,$grossMonth-$offsets['month']),'total_withdrawable_earnings'=>max(0.0,$grossTotal-$offsets['total']),'total_deliveries'=>(int)($o['total_deliveries']??0)+(int)($p['total_deliveries']??0)+(int)($ph['total_deliveries']??0),'rider_rating'=>$riderRating,'rating_count'=>$ratingCount,'accepted_jobs'=>$accepted,'declined_jobs'=>$declined,'cancelled_jobs'=>$cancelled,'acceptance_rate'=>$rate,'cod_collected'=>$cod,'cod_remitted'=>$confirmed,'cod_pending'=>$pending,'cash_on_hand'=>$cash,'requestable_remittance'=>$requestable,'phase6_settlement'=>$phase6,'payout_available'=>(float)$payoutBalance['available'],'payout_paid'=>(float)$payoutBalance['paid'],'payout_reserved'=>(float)$payoutBalance['reserved'],'minimum_payout'=>$minimumPayout, 'phase5_cod'=>$phase5Cod], 'gcash_name'=>$gcash['gcash_name']!==null?(string)$gcash['gcash_name']:null,'gcash_number'=>$gcash['gcash_number']!==null?(string)$gcash['gcash_number']:null,'deliveries'=>$deliveries,'remittances'=>$rem,'payouts'=>$payouts,'cash_advances'=>$cashAdvances]]);
