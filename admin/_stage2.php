<?php
declare(strict_types=1);
require_once __DIR__ . '/_admin.php';
require_once dirname(__DIR__).'/api/v1/_smart_pabili.php';
require_once dirname(__DIR__).'/api/v1/_financial_mode.php';

function adminSettings(PDO $pdo): array
{
    $out=[];
    foreach($pdo->query('SELECT setting_key,setting_value,setting_group,description FROM system_settings ORDER BY setting_group,setting_key')->fetchAll() as $r){$out[(string)$r['setting_key']]=$r;}
    return $out;
}

function adminSetting(PDO $pdo,string $key,string $fallback=''): string
{
    $st=$pdo->prepare('SELECT setting_value FROM system_settings WHERE setting_key=? LIMIT 1');$st->execute([$key]);$v=$st->fetchColumn();return $v===false?$fallback:(string)$v;
}

function adminAudit(PDO $pdo,int $adminId,string $action,?string $entityType=null,?int $entityId=null,array $details=[]): void
{
    try{$st=$pdo->prepare('INSERT INTO admin_audit_logs (admin_user_id,action,entity_type,entity_id,details_json,ip_address) VALUES (?,?,?,?,?,?)');$st->execute([$adminId,$action,$entityType,$entityId,$details?json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):null,(string)($_SERVER['REMOTE_ADDR']??'')]);}catch(Throwable $e){}
}

function adminVendorBalance(PDO $pdo,int $vendorId): array
{
    $mode=ayooFinancialLivemode();
    $st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN status='delivered' THEN subtotal-platform_commission ELSE 0 END),0) FROM orders o WHERE ".ayooSpPartnerPredicate($pdo)." AND vendor_id=? AND financial_livemode=?");$st->execute([$vendorId,$mode]);$normal=(float)$st->fetchColumn();
    $st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN status='delivered' THEN quoted_subtotal-platform_commission ELSE 0 END),0) FROM pharmacy_requests WHERE vendor_id=? AND financial_livemode=?");$st->execute([$vendorId,$mode]);$ph=(float)$st->fetchColumn();
    $st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN adjustment_type='credit' THEN amount WHEN adjustment_type IN ('debit','fee_adjustment') THEN -amount ELSE 0 END),0) FROM financial_adjustments WHERE party_type='vendor' AND party_id=? AND livemode=?");$st->execute([$vendorId,$mode]);$adjust=(float)$st->fetchColumn();
    $st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN status='paid' THEN amount ELSE 0 END),0) paid,COALESCE(SUM(CASE WHEN status IN ('pending','approved') THEN amount ELSE 0 END),0) reserved FROM vendor_payout_requests WHERE vendor_id=? AND livemode=?");$st->execute([$vendorId,$mode]);$p=$st->fetch()?:[];$earned=max(0,$normal+$ph+$adjust);return ['earned'=>$earned,'paid'=>(float)($p['paid']??0),'reserved'=>(float)($p['reserved']??0),'available'=>max(0,$earned-(float)($p['paid']??0)-(float)($p['reserved']??0))];
}

function adminRiderBalance(PDO $pdo,int $riderId): array
{
    $mode=ayooFinancialLivemode();
    $st=$pdo->prepare("SELECT COALESCE(SUM(x.e),0) FROM (SELECT rider_earning e FROM orders WHERE rider_id=? AND status='delivered' AND financial_livemode=? UNION ALL SELECT rider_earning FROM pabili_requests WHERE rider_id=? AND status='delivered' AND financial_livemode=? UNION ALL SELECT rider_earning FROM pharmacy_requests WHERE rider_id=? AND status='delivered' AND financial_livemode=?) x");$st->execute([$riderId,$mode,$riderId,$mode,$riderId,$mode]);$earned=(float)$st->fetchColumn();
    $st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN adjustment_type='credit' THEN amount WHEN adjustment_type IN ('debit','fee_adjustment') THEN -amount ELSE 0 END),0) FROM financial_adjustments WHERE party_type='rider' AND party_id=? AND livemode=?");$st->execute([$riderId,$mode]);$earned+=(float)$st->fetchColumn();
    $st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN status='paid' THEN amount ELSE 0 END),0) paid,COALESCE(SUM(CASE WHEN status IN ('pending','approved') THEN amount ELSE 0 END),0) reserved FROM rider_payout_requests WHERE rider_id=? AND livemode=?");$st->execute([$riderId,$mode]);$p=$st->fetch()?:[];return ['earned'=>max(0,$earned),'paid'=>(float)($p['paid']??0),'reserved'=>(float)($p['reserved']??0),'available'=>max(0,$earned-(float)($p['paid']??0)-(float)($p['reserved']??0))];
}
