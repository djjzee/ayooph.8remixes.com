<?php
declare(strict_types=1);
require_once __DIR__.'/_smart_pabili.php';
require_once __DIR__ . '/_pricing.php';
require_once __DIR__ . '/_wallet.php';

function ayooVendorFinance(PDO $pdo, int $vendorId): array
{
    $st=$pdo->prepare("SELECT
        COALESCE(SUM(CASE WHEN status='delivered' THEN subtotal ELSE 0 END),0) gross,
        COALESCE(SUM(CASE WHEN status='delivered' THEN platform_commission ELSE 0 END),0) commission
        FROM orders o WHERE vendor_id=? AND ".(ayooSpReady($pdo)?"o.fulfillment_mode='partner_vendor' AND ":'')."".ayooFinancialModePredicate('o')." AND ".ayooTrashPredicate($pdo,'order','o'));
    $st->execute([$vendorId]);$o=$st->fetch()?:[];
    $st=$pdo->prepare("SELECT
        COALESCE(SUM(CASE WHEN status='delivered' THEN quoted_subtotal ELSE 0 END),0) gross,
        COALESCE(SUM(CASE WHEN status='delivered' THEN platform_commission ELSE 0 END),0) commission
        FROM pharmacy_requests pr WHERE vendor_id=? AND ".ayooFinancialModePredicate('pr')." AND ".ayooTrashPredicate($pdo,'pharmacy','pr'));
    $st->execute([$vendorId]);$p=$st->fetch()?:[];
    $gross=(float)($o['gross']??0)+(float)($p['gross']??0);$commission=(float)($o['commission']??0)+(float)($p['commission']??0);
    $st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN adjustment_type='credit' THEN amount WHEN adjustment_type IN ('debit','fee_adjustment') THEN -amount ELSE 0 END),0) FROM financial_adjustments WHERE party_type='vendor' AND party_id=? AND livemode=?");$st->execute([$vendorId,ayooFinancialLivemode()]);$adjust=(float)$st->fetchColumn();
    $st=$pdo->prepare("SELECT
        COALESCE(SUM(CASE WHEN status='paid' THEN amount ELSE 0 END),0) paid,
        COALESCE(SUM(CASE WHEN status IN ('pending','approved') THEN amount ELSE 0 END),0) reserved
        FROM vendor_payout_requests WHERE vendor_id=? AND livemode=?");$st->execute([$vendorId,ayooFinancialLivemode()]);$payout=$st->fetch()?:[];
    $net=max(0.0,$gross-$commission+$adjust);$paid=(float)($payout['paid']??0);$reserved=(float)($payout['reserved']??0);$available=max(0.0,$net-$paid-$reserved);
    if(ayooWalletReady($pdo)){
        $st=$pdo->prepare('SELECT user_id FROM vendors WHERE id=?');$st->execute([$vendorId]);$uid=(int)$st->fetchColumn();
        ayooWalletSync($pdo,$uid);$available=ayooWalletBalance($pdo,$uid)/100;
        $st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN status='succeeded' THEN amount_cents ELSE 0 END),0) paid,COALESCE(SUM(CASE WHEN status IN ('requested','dispatching','pending') THEN amount_cents ELSE 0 END),0) reserved FROM ayoo_wallet_withdrawals WHERE user_id=? AND livemode=?");$st->execute([$uid,ayooFinancialLivemode()]);$w=$st->fetch();$paid+=(int)$w['paid']/100;$reserved+=(int)$w['reserved']/100;
    }
    return ['gross'=>$gross,'commission'=>$commission,'adjustments'=>$adjust,'net'=>$net,'paid'=>$paid,'reserved'=>$reserved,'available'=>$available];
}

function ayooRiderFinanceBalance(PDO $pdo, int $riderId): array
{
    $sql="SELECT COALESCE(SUM(x.earning),0) FROM (
        SELECT rider_earning earning FROM orders o WHERE rider_id=? AND status='delivered' AND ".ayooFinancialModePredicate('o')." AND ".ayooTrashPredicate($pdo,'order','o')."
        UNION ALL SELECT rider_earning FROM pabili_requests p WHERE rider_id=? AND status='delivered' AND ".ayooFinancialModePredicate('p')." AND ".ayooTrashPredicate($pdo,'pabili','p')."
        UNION ALL SELECT rider_earning FROM pharmacy_requests pr WHERE rider_id=? AND status='delivered' AND ".ayooFinancialModePredicate('pr')." AND ".ayooTrashPredicate($pdo,'pharmacy','pr')."
    ) x";$st=$pdo->prepare($sql);$st->execute([$riderId,$riderId,$riderId]);$earned=(float)$st->fetchColumn();
    $st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN adjustment_type='credit' THEN amount WHEN adjustment_type IN ('debit','fee_adjustment') THEN -amount ELSE 0 END),0) FROM financial_adjustments WHERE party_type='rider' AND party_id=? AND livemode=?");$st->execute([$riderId,ayooFinancialLivemode()]);$adjust=(float)$st->fetchColumn();
    $st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN status='paid' THEN amount ELSE 0 END),0) paid,COALESCE(SUM(CASE WHEN status IN ('pending','approved') THEN amount ELSE 0 END),0) reserved FROM rider_payout_requests WHERE rider_id=? AND livemode=?");$st->execute([$riderId,ayooFinancialLivemode()]);$p=$st->fetch()?:[];
    $net=max(0.0,$earned+$adjust);$paid=(float)($p['paid']??0);$reserved=(float)($p['reserved']??0);$available=max(0.0,$net-$paid-$reserved);
    if(ayooWalletReady($pdo)){
        $st=$pdo->prepare('SELECT user_id FROM riders WHERE id=?');$st->execute([$riderId]);$uid=(int)$st->fetchColumn();
        ayooWalletSync($pdo,$uid);$available=ayooWalletBalance($pdo,$uid)/100;
        $st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN status='succeeded' THEN amount_cents ELSE 0 END),0) paid,COALESCE(SUM(CASE WHEN status IN ('requested','dispatching','pending') THEN amount_cents ELSE 0 END),0) reserved FROM ayoo_wallet_withdrawals WHERE user_id=? AND livemode=?");$st->execute([$uid,ayooFinancialLivemode()]);$w=$st->fetch();$paid+=(int)$w['paid']/100;$reserved+=(int)$w['reserved']/100;
    }
    return ['earned'=>$earned,'adjustments'=>$adjust,'net'=>$net,'paid'=>$paid,'reserved'=>$reserved,'available'=>$available];
}
