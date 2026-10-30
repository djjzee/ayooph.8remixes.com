<?php
/**
 * AYOO Finance training: prepare a manual TEST payout batch only.
 * This endpoint intentionally never calls payment provider dispatch functions.
 * It fails closed in LIVE, regardless of what POST data is supplied.
 */
declare(strict_types=1);
require_once __DIR__.'/_stage2.php';
$admin=requireAdminPermission('payouts.manage');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);exit('POST required.');}
verifyCsrf();
if(!ayooPaymentIsTest()){http_response_code(403);exit('Practice payouts are unavailable while payment provider LIVE payments are active.');}
$pdo=adminDb();
$vendorId=max(0,(int)($_POST['vendor_id']??0));
$action=(string)($_POST['practice_action']??'');
try{
    if($action!=='create_test_batch'||$vendorId<1)throw new RuntimeException('Invalid practice request.');
    $expected=(string)($_POST['expected_amount']??'');
    if(!preg_match('/^\d{1,12}\.\d{2}$/D',$expected))throw new RuntimeException('Expected amount is invalid; refresh the page.');
    foreach(['ayoo_phase6_settlements','ayoo_phase6_payout_batches','ayoo_vendor_payout_accounts'] as $table){
        if(!adminTableExists($pdo,$table))throw new RuntimeException('TEST payout tables are not available.');
    }
    require_once dirname(__DIR__).'/api/v1/_phase6_paymongo.php';
    // Server-side checks always re-evaluate the eligible, unreserved settlements.
    $q=$pdo->prepare("SELECT id FROM ayoo_phase6_settlements WHERE party_type='vendor' AND party_id=? AND status='eligible' AND eligible_at_utc<=UTC_TIMESTAMP(6) ORDER BY id");
    $q->execute([$vendorId]);$ids=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
    if(!$ids)throw new RuntimeException('Vendor has no eligible settlements left to batch.');
    $amountQuery=$pdo->prepare("SELECT COALESCE(SUM(net_amount),0) FROM ayoo_phase6_settlements WHERE party_type='vendor' AND party_id=? AND status='eligible' AND eligible_at_utc<=UTC_TIMESTAMP(6)");
    $amountQuery->execute([$vendorId]);$current=(float)$amountQuery->fetchColumn();
    if(abs($current-(float)$expected)>0.009)throw new RuntimeException('Balance changed; refresh and review the new total before proceeding.');
    if($current<=0)throw new RuntimeException('Eligible payout must be positive.');
    $verified=$pdo->prepare("SELECT COUNT(*) FROM ayoo_vendor_payout_accounts WHERE vendor_id=? AND status='verified'");
    $verified->execute([$vendorId]);if(!(int)$verified->fetchColumn())throw new RuntimeException('Verified vendor payout account required.');
    if(adminTableExists($pdo,'ayoo_phase1_financial_settings')){
        $minimum=$pdo->query("SELECT default_value FROM ayoo_phase1_financial_settings WHERE setting_key='vendor_min_payout_php' LIMIT 1")->fetchColumn();
        if($minimum!==false&&$current+0.001<(float)$minimum)throw new RuntimeException('Amount is below the configured minimum payout.');
    }
    if(!ayooPaymentIsTest())throw new RuntimeException('Practice cannot run while payment provider LIVE payments are active.');
    // The TEST batch is internal. No ayooP6DispatchVendorBatch(), external API, or money transfer is called.
    $key='practice-'.gmdate('YmdHis').'-'.$vendorId.'-'.bin2hex(random_bytes(8));
    $batch=ayooP6RequestBatch($pdo,'vendor',$vendorId,$ids,(int)$admin['id'],'admin',$key,'manual_test');
    adminAudit($pdo,(int)$admin['id'],'money_practice.test_batch_created','vendor',$vendorId,[
        'batch_id'=>(int)$batch['id'],'expected_amount'=>$expected,'mode'=>'manual_test'
    ]);
    flash('success','TEST batch #'.(int)$batch['id'].' created. No real funds were sent. Review and reconcile its status in the existing settlement controls.');
}catch(Throwable $ex){
    if($pdo->inTransaction())$pdo->rollBack();
    error_log('AYOO Money practice: '.$ex->getMessage());
    flash('danger',$ex->getMessage()?:'Could not create TEST payout batch.');
}
$from=preg_match('/^\d{4}-\d{2}-\d{2}$/D',(string)($_POST['from']??''))?(string)$_POST['from']:date('Y-m-01');
$to=preg_match('/^\d{4}-\d{2}-\d{2}$/D',(string)($_POST['to']??''))?(string)$_POST['to']:date('Y-m-d');
header('Location: money_management.php?tab=payouts&vendor_id='.$vendorId.'&from='.rawurlencode($from).'&to='.rawurlencode($to));
exit;
