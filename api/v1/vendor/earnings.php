<?php
declare(strict_types=1);

require_once __DIR__ . '/_vendor.php';
require_once dirname(__DIR__) . '/_pricing.php';
require_once dirname(__DIR__) . '/_wallet.php';
require_once dirname(__DIR__) . '/_phase6_settlement.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);

function ayooVendorEarningsTable(PDO $pdo,string $table): bool
{
    static $cache=[];
    if(array_key_exists($table,$cache)) return $cache[$table];
    try {
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
        $stmt->execute([$table]);
        return $cache[$table]=(int)$stmt->fetchColumn()>0;
    } catch(Throwable $e) { return $cache[$table]=false; }
}

function ayooVendorEarningsColumn(PDO $pdo,string $table,string $column): bool
{
    static $cache=[];$key=$table.'.'.$column;
    if(array_key_exists($key,$cache)) return $cache[$key];
    try {
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
        $stmt->execute([$table,$column]);
        return $cache[$key]=(int)$stmt->fetchColumn()>0;
    } catch(Throwable $e) { return $cache[$key]=false; }
}

$pdo=ayooDb();$ctx=ayooVendorContext($pdo);$vendorId=(int)$ctx['vendor']['vendor_id'];
$reference=substr(hash('sha256',$vendorId.'|'.microtime(true).'|'.random_int(1,PHP_INT_MAX)),0,8);

try {
    $orderCommission=ayooVendorEarningsColumn($pdo,'orders','platform_commission')?'platform_commission':'0';
    $orderUpdated=ayooVendorEarningsColumn($pdo,'orders','updated_at')?'updated_at':'created_at';
    $stmt=$pdo->prepare("SELECT
        COALESCE(SUM(CASE WHEN status='delivered' THEN subtotal ELSE 0 END),0) gross,
        COALESCE(SUM(CASE WHEN status='delivered' THEN {$orderCommission} ELSE 0 END),0) commission,
        COALESCE(SUM(CASE WHEN status='delivered' AND DATE({$orderUpdated})=CURDATE() THEN subtotal-{$orderCommission} ELSE 0 END),0) today_net,
        COALESCE(SUM(CASE WHEN status='delivered' AND YEARWEEK({$orderUpdated},1)=YEARWEEK(CURDATE(),1) THEN subtotal-{$orderCommission} ELSE 0 END),0) week_net,
        COALESCE(SUM(CASE WHEN status='delivered' AND YEAR({$orderUpdated})=YEAR(CURDATE()) AND MONTH({$orderUpdated})=MONTH(CURDATE()) THEN subtotal-{$orderCommission} ELSE 0 END),0) month_net,
        COALESCE(SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END),0) delivered_orders
        FROM orders o WHERE vendor_id=? AND ".ayooSpPartnerPredicate($pdo)." AND ".ayooFinancialModePredicate('o')." AND ".ayooTrashPredicate($pdo,'order','o'));
    $stmt->execute([$vendorId]);$orders=$stmt->fetch(PDO::FETCH_ASSOC)?:[];

    $pharmacy=['gross'=>0,'commission'=>0,'today_net'=>0,'week_net'=>0,'month_net'=>0,'delivered_orders'=>0];
    if(ayooVendorEarningsTable($pdo,'pharmacy_requests') && ayooVendorEarningsColumn($pdo,'pharmacy_requests','quoted_subtotal')) {
        $phCommission=ayooVendorEarningsColumn($pdo,'pharmacy_requests','platform_commission')?'platform_commission':'0';
        $phDate=ayooVendorEarningsColumn($pdo,'pharmacy_requests','delivered_at')?'COALESCE(delivered_at,updated_at)':'updated_at';
        $stmt=$pdo->prepare("SELECT
            COALESCE(SUM(CASE WHEN status='delivered' THEN quoted_subtotal ELSE 0 END),0) gross,
            COALESCE(SUM(CASE WHEN status='delivered' THEN {$phCommission} ELSE 0 END),0) commission,
            COALESCE(SUM(CASE WHEN status='delivered' AND DATE({$phDate})=CURDATE() THEN quoted_subtotal-{$phCommission} ELSE 0 END),0) today_net,
            COALESCE(SUM(CASE WHEN status='delivered' AND YEARWEEK({$phDate},1)=YEARWEEK(CURDATE(),1) THEN quoted_subtotal-{$phCommission} ELSE 0 END),0) week_net,
            COALESCE(SUM(CASE WHEN status='delivered' AND YEAR({$phDate})=YEAR(CURDATE()) AND MONTH({$phDate})=MONTH(CURDATE()) THEN quoted_subtotal-{$phCommission} ELSE 0 END),0) month_net,
            COALESCE(SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END),0) delivered_orders
            FROM pharmacy_requests pr WHERE vendor_id=? AND ".ayooFinancialModePredicate('pr')." AND ".ayooTrashPredicate($pdo,'pharmacy','pr'));
        $stmt->execute([$vendorId]);$pharmacy=$stmt->fetch(PDO::FETCH_ASSOC)?:$pharmacy;
    }

    $gross=(float)($orders['gross']??0)+(float)($pharmacy['gross']??0);
    $commission=(float)($orders['commission']??0)+(float)($pharmacy['commission']??0);
    $adjustment=0.0;
    if(ayooVendorEarningsTable($pdo,'financial_adjustments')) {
        $stmt=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN adjustment_type='credit' THEN amount WHEN adjustment_type IN ('debit','fee_adjustment') THEN -amount ELSE 0 END),0) FROM financial_adjustments WHERE party_type='vendor' AND party_id=? AND livemode=?");
        $stmt->execute([$vendorId,ayooFinancialLivemode()]);$adjustment=(float)$stmt->fetchColumn();
    }
    $net=max(0.0,$gross-$commission+$adjustment);$paid=0.0;$reserved=0.0;
    if(ayooVendorEarningsTable($pdo,'vendor_payout_requests')) {
        $stmt=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN status='paid' THEN amount ELSE 0 END),0) paid,COALESCE(SUM(CASE WHEN status IN ('pending','approved') THEN amount ELSE 0 END),0) reserved FROM vendor_payout_requests WHERE vendor_id=? AND livemode=?");
        $stmt->execute([$vendorId,ayooFinancialLivemode()]);$legacy=$stmt->fetch(PDO::FETCH_ASSOC)?:[];
        $paid=(float)($legacy['paid']??0);$reserved=(float)($legacy['reserved']??0);
    }
    $available=max(0.0,$net-$paid-$reserved);$userId=(int)$ctx['user']['id'];
    if(ayooWalletReady($pdo)) {
        $available=max(0.0,ayooWalletBalance($pdo,$userId)/100);
        if(ayooVendorEarningsTable($pdo,'ayoo_wallet_withdrawals')) {
            $stmt=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN status='succeeded' THEN amount_cents ELSE 0 END),0) paid,COALESCE(SUM(CASE WHEN status IN ('requested','dispatching','pending') THEN amount_cents ELSE 0 END),0) reserved FROM ayoo_wallet_withdrawals WHERE user_id=? AND livemode=?");
            $stmt->execute([$userId,ayooFinancialLivemode()]);$walletPayout=$stmt->fetch(PDO::FETCH_ASSOC)?:[];
            $paid+=(int)($walletPayout['paid']??0)/100;$reserved+=(int)($walletPayout['reserved']??0)/100;
        }
    }

    $recent=[];
    $stmt=$pdo->prepare("SELECT id,order_no,subtotal,{$orderCommission} platform_commission,payment_method,payment_status,{$orderUpdated} completed_at FROM orders o WHERE vendor_id=? AND ".ayooSpPartnerPredicate($pdo)." AND status='delivered' AND ".ayooFinancialModePredicate('o')." AND ".ayooTrashPredicate($pdo,'order','o')." ORDER BY {$orderUpdated} DESC LIMIT 40");
    $stmt->execute([$vendorId]);
    foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $recent[]=['id'=>(int)$row['id'],'order_no'=>(string)$row['order_no'],'amount'=>(float)$row['subtotal']-(float)$row['platform_commission'],'gross_amount'=>(float)$row['subtotal'],'commission'=>(float)$row['platform_commission'],'payment_method'=>(string)$row['payment_method'],'payment_status'=>(string)$row['payment_status'],'completed_at'=>(string)$row['completed_at']];

    $payouts=[];
    if(ayooVendorEarningsTable($pdo,'vendor_payout_requests')) {
        $stmt=$pdo->prepare('SELECT id,amount,payout_method,payout_account,status,admin_note,requested_at,reviewed_at,paid_at FROM vendor_payout_requests WHERE vendor_id=? AND livemode=? ORDER BY id DESC LIMIT 20');
        $stmt->execute([$vendorId,ayooFinancialLivemode()]);$payouts=$stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    $minimum=500.0;try{$minimum=ayooSettingFloat($pdo,'vendor_min_payout',500.0);}catch(Throwable $ignored){}
    $daily=null;
    if(ayooP6Enabled() && ayooVendorEarningsTable($pdo,'ayoo_phase6_vendor_pending')){
        $pending=$pdo->prepare("SELECT COALESCE(SUM(p.net_amount),0) FROM ayoo_phase6_vendor_pending p LEFT JOIN ayoo_phase6_settlements s ON s.service='order' AND s.service_id=p.order_id AND s.party_type='vendor' AND s.livemode=p.livemode WHERE p.vendor_id=? AND p.livemode=? AND s.id IS NULL");
        $pending->execute([$vendorId,ayooFinancialLivemode()]);
        $daily=ayooP6Summary($pdo,'vendor',$vendorId);
        $daily['handover_pending_amount']=(string)$pending->fetchColumn();
        $daily['next_payout_hour_pht']=(int)(ayooPhase1Settings($pdo)['vendor_payout_cutoff_hour']??11);
        $daily['test_mode_only']=ayooPaymentIsTest();
        $daily['live_payout_enabled']=!ayooPaymentIsTest() && ayooEnv('AYOO_PHASE6_LIVE_ENABLED','0')==='1';
    }
    ayooJson(['success'=>true,'data'=>['summary'=>[
        'total_sales'=>$net,'gross_sales'=>$gross,'platform_commission'=>$commission,
        'today_sales'=>(float)($orders['today_net']??0)+(float)($pharmacy['today_net']??0),
        'week_sales'=>(float)($orders['week_net']??0)+(float)($pharmacy['week_net']??0),
        'month_sales'=>(float)($orders['month_net']??0)+(float)($pharmacy['month_net']??0),
        'delivered_orders'=>(int)($orders['delivered_orders']??0)+(int)($pharmacy['delivered_orders']??0),
        'payout_paid'=>$paid,'payout_reserved'=>$reserved,'payout_available'=>$available,'minimum_payout'=>$minimum,
    ],'recent'=>$recent,'payouts'=>$payouts,'daily_settlement'=>$daily,'note'=>'Net store earnings after AYOO platform commission. Delivery fees are excluded.']]);
} catch(Throwable $e) {
    error_log('[AYOO vendor earnings '.$reference.'] '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine());
    ayooJson(['success'=>false,'message'=>'Store earnings could not load. Reference: '.$reference],500);
}
