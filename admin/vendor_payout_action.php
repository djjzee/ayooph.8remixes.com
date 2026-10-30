<?php
declare(strict_types=1);
require_once __DIR__.'/_stage2.php';
$admin=requireAdminPermission('payouts.manage');
$pdo=adminDb();
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);exit('Method not allowed.');}
verifyCsrf();
try{
    require_once dirname(__DIR__).'/api/v1/_phase6_paymongo.php';
    foreach(['ayoo_phase6_settlements','ayoo_phase6_payout_batches','ayoo_vendor_payout_accounts'] as $table){
        if(!adminTableExists($pdo,$table))throw new RuntimeException('Production settlement tables are not installed yet.');
    }
    $action=(string)($_POST['payout_action']??'');
    if($action==='refresh_queue'){
        $last=0;$accrued=0;
        do{
            $q=$pdo->prepare("SELECT o.id FROM orders o LEFT JOIN ayoo_phase6_settlements s ON s.service='order' AND s.service_id=o.id AND s.party_type='vendor' WHERE o.id>? AND o.status='delivered' AND o.payment_status='paid' AND s.id IS NULL ORDER BY o.id LIMIT 250");
            $q->execute([$last]);$ids=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
            foreach($ids as $orderId){$last=$orderId;try{ayooP6AccrueOrder($pdo,$orderId,(int)$admin['id']);$accrued++;}catch(Throwable $ignored){}}
        }while(count($ids)===250);
        $after=0;$refreshed=0;do{$state=ayooP6Refresh($pdo,500,$after);$after=(int)$state['last_id'];$refreshed+=(int)$state['processed'];}while((int)$state['processed']===500);
        adminAudit($pdo,(int)$admin['id'],'vendor_payout.queue_refreshed','settlement',0,['accrued'=>$accrued,'refreshed'=>$refreshed]);
        flash('success','Payout queue refreshed. '.$accrued.' new delivered order(s) were recorded.');
    }elseif($action==='reconcile'){
        $batchId=(int)($_POST['batch_id']??0);if($batchId<1)throw new RuntimeException('Invalid payout batch.');
        $batch=ayooP6ReconcileVendorBatch($pdo,$batchId);
        adminAudit($pdo,(int)$admin['id'],'vendor_payout.reconciled','payout_batch',$batchId,['status'=>$batch['status']??'unknown']);
        flash('success','payment provider payout status updated: '.(string)($batch['status']??'processing').'.');
    }elseif($action==='send_vendor'){
        $vendorId=(int)($_POST['vendor_id']??0);if($vendorId<1)throw new RuntimeException('Invalid vendor.');
        $q=$pdo->prepare("SELECT id FROM ayoo_phase6_settlements WHERE party_type='vendor' AND party_id=? AND status='eligible' AND eligible_at_utc<=UTC_TIMESTAMP(6) ORDER BY id");
        $q->execute([$vendorId]);$ids=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));if(!$ids)throw new RuntimeException('This vendor has no payout due now.');
        // Guard the new table action against a stale screen when a new settlement arrives.
        // Legacy controls remain unchanged; this check runs only when submitted from Money Management.
        if(($_POST['return_money']??'')==='1'){
            $expected=(string)($_POST['expected_amount']??'');
            if(!preg_match('/^\d{1,12}\.\d{2}$/D',$expected))throw new RuntimeException('Invalid payout confirmation amount. Refresh Money Management.');
            $amountQuery=$pdo->prepare("SELECT COALESCE(SUM(net_amount),0) FROM ayoo_phase6_settlements WHERE party_type='vendor' AND party_id=? AND status='eligible' AND eligible_at_utc<=UTC_TIMESTAMP(6)");
            $amountQuery->execute([$vendorId]);$current=(float)$amountQuery->fetchColumn();
            if(abs($current-(float)$expected)>0.009)throw new RuntimeException('Vendor payout amount changed. Refresh the table and review before sending.');
            $acctQuery=$pdo->prepare("SELECT COUNT(*) FROM ayoo_vendor_payout_accounts WHERE vendor_id=? AND status='verified'");
            $acctQuery->execute([$vendorId]);if((int)$acctQuery->fetchColumn()<1)throw new RuntimeException('Vendor payout account is not verified.');
        }
        $mode=ayooPaymentIsTest()?'manual_test':'paymongo_live';
        $key='admin-'.gmdate('YmdHis').'-'.$vendorId.'-'.bin2hex(random_bytes(4));
        $batch=ayooP6RequestBatch($pdo,'vendor',$vendorId,$ids,(int)$admin['id'],'admin',$key,$mode);
        if($mode==='paymongo_live'){
            $batch=ayooP6DispatchVendorBatch($pdo,(int)$batch['id']);
            $message='Vendor payout sent to payment provider. Current status: '.(string)($batch['status']??'processing').'.';
        }else{
            $message='TEST payout batch created. No real money was sent; review it in Finance & Settlements.';
        }
        adminAudit($pdo,(int)$admin['id'],'vendor_payout.sent','vendor',$vendorId,['batch_id'=>(int)$batch['id'],'mode'=>$mode]);
        flash('success',$message);
    }else throw new RuntimeException('Unknown payout action.');
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('danger',$e->getMessage()?:'Unable to process vendor payout.');}
$from=preg_match('/^\d{4}-\d{2}-\d{2}$/D',(string)($_POST['from']??''))?(string)$_POST['from']:date('Y-m-01');
$to=preg_match('/^\d{4}-\d{2}-\d{2}$/D',(string)($_POST['to']??''))?(string)$_POST['to']:date('Y-m-d');
if(($_POST['return_money']??'')==='1'){header('Location: money_management.php?tab=vendors&from='.rawurlencode($from).'&to='.rawurlencode($to));exit;}
header('Location: index.php?section=reports&from='.rawurlencode($from).'&to='.rawurlencode($to));exit;
