<?php
declare(strict_types=1);
require_once __DIR__.'/_phase6_settlement.php';
require_once __DIR__.'/_wallet_paymongo.php';

function ayooP6MoneyCents(string $amount):int{
 if(!preg_match('/^(\d{1,10})\.(\d{2})$/D',$amount,$m))throw new RuntimeException('Invalid payout amount.');
 return (int)$m[1]*100+(int)$m[2];
}
function ayooP6DispatchVendorBatch(PDO $pdo,int $batchId):array{
 ayooP6Assert();if(ayooPaymentIsTest())throw new RuntimeException('Real vendor payout dispatch is unavailable while payment provider is in TEST mode.');
 if(ayooEnv('AYOO_PHASE6_LIVE_ENABLED','0')!=='1')throw new RuntimeException('LIVE settlement kill switch is off.');
 $source=ayooWalletSourceAccount();$pdo->beginTransaction();
 try{
  $q=$pdo->prepare("SELECT b.*,a.id account_id,a.provider,a.institution_code,a.institution_name,a.account_name,a.account_number FROM ayoo_phase6_payout_batches b JOIN ayoo_vendor_payout_accounts a ON a.vendor_id=b.party_id AND a.status='verified' WHERE b.id=? AND b.party_type='vendor' FOR UPDATE");$q->execute([$batchId]);$b=$q->fetch(PDO::FETCH_ASSOC);
  if(!$b||!in_array($b['status'],['requested','failed'],true)||$b['payout_method']!=='paymongo_live')throw new RuntimeException('Vendor payout is not ready for dispatch or has no verified account.');
  if(!empty($b['provider_transfer_id']))throw new RuntimeException('Existing provider transfer must be reconciled, never resent.');
  $pdo->prepare("UPDATE ayoo_phase6_payout_batches SET status='dispatching',payout_account_id=?,provider_error=NULL,dispatched_at_utc=UTC_TIMESTAMP(6) WHERE id=?")->execute([(int)$b['account_id'],$batchId]);
  $pdo->prepare("UPDATE ayoo_phase6_settlements SET status='dispatching' WHERE payout_batch_id=? AND status IN ('in_process','approved','failed')")->execute([$batchId]);$pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 try{
  $amount=ayooP6MoneyCents((string)$b['amount']);$body=['transfers'=>[['provider'=>$b['provider'],'amount'=>$amount,'currency'=>'PHP','purpose'=>'Disbursement','description'=>'AYOO daily vendor payout','reference_number'=>$b['reference'],'source_account'=>$source,'destination_account'=>['number'=>$b['account_number'],'name'=>$b['account_name'],'bic'=>$b['institution_code']],'metadata'=>['ayoo_phase6_batch_id'=>(string)$batchId]]]];
  $json=ayooPaymongoApi('POST','/v2/batch_transfers',$body,null,'ayoo-vendor-'.$b['reference']);$data=$json['data']??[];$items=$data['transfers']??$data['attributes']['transfers']??[];$transfer=$items[0]??[];
  if(empty($transfer['id']))throw new RuntimeException('payment provider did not return a transfer ID. Hold for reconciliation.');
  $pdo->prepare("UPDATE ayoo_phase6_payout_batches SET provider_transfer_id=?,provider_batch_id=?,status='processing' WHERE id=? AND status='dispatching'")->execute([(string)$transfer['id'],(string)($data['id']??''),$batchId]);
  $pdo->prepare("UPDATE ayoo_phase6_settlements SET status='processing' WHERE payout_batch_id=? AND status='dispatching'")->execute([$batchId]);
  return ayooP6ReconcileVendorBatch($pdo,$batchId);
 }catch(Throwable $e){
  $reason=mb_substr($e->getMessage(),0,500);$definitive=in_array((int)$e->getCode(),[400,401,403,404,422],true);
  $pdo->beginTransaction();try{
   $q=$pdo->prepare('SELECT status,provider_transfer_id FROM ayoo_phase6_payout_batches WHERE id=? FOR UPDATE');$q->execute([$batchId]);$state=$q->fetch(PDO::FETCH_ASSOC);
   if($definitive&&$state&&$state['status']==='dispatching'&&empty($state['provider_transfer_id'])){
    $pdo->prepare("UPDATE ayoo_phase6_payout_batches SET status='failed',provider_error=?,reconciled_at_utc=UTC_TIMESTAMP(6) WHERE id=?")->execute([$reason,$batchId]);
    $pdo->prepare("UPDATE ayoo_phase6_settlements SET status='eligible',payout_batch_id=NULL WHERE payout_batch_id=? AND status='dispatching'")->execute([$batchId]);
   }else $pdo->prepare('UPDATE ayoo_phase6_payout_batches SET provider_error=? WHERE id=?')->execute([$reason,$batchId]);
   $pdo->commit();
  }catch(Throwable $ignored){if($pdo->inTransaction())$pdo->rollBack();}
  throw $e;
 }
}
function ayooP6ReconcileVendorBatch(PDO $pdo,int $batchId):array{
 $q=$pdo->prepare('SELECT * FROM ayoo_phase6_payout_batches WHERE id=?');$q->execute([$batchId]);$b=$q->fetch(PDO::FETCH_ASSOC);if(!$b)throw new RuntimeException('Payout batch not found.');
 if(in_array($b['status'],['paid','failed','rejected'],true))return $b;if(empty($b['provider_transfer_id']))throw new RuntimeException('Transfer ID is missing; manual payment provider reconciliation is required.');
 $json=ayooPaymongoApi('GET','/v2/transfers/'.rawurlencode((string)$b['provider_transfer_id']));$t=$json['data']['attributes']??$json['data']??[];
 if((string)($t['reference_number']??'')!==$b['reference']||ayooP6MoneyCents((string)$b['amount'])!==(int)($t['amount']??0)||strtoupper((string)($t['currency']??''))!=='PHP')throw new RuntimeException('payment provider transfer does not match this payout batch.');
 $providerStatus=strtolower((string)($t['status']??'pending'));if(!in_array($providerStatus,['succeeded','failed'],true))return $b;
 $pdo->beginTransaction();try{
  $q=$pdo->prepare('SELECT * FROM ayoo_phase6_payout_batches WHERE id=? FOR UPDATE');$q->execute([$batchId]);$locked=$q->fetch(PDO::FETCH_ASSOC);if(in_array($locked['status'],['paid','failed'],true)){$pdo->commit();return $locked;}
  $fee=max(0,(int)($t['fee']??0));$amount=ayooP6MoneyCents((string)$locked['amount']);
  if($providerStatus==='succeeded'){
   $pdo->prepare("UPDATE ayoo_phase6_payout_batches SET status='paid',provider_fee_cents=?,provider_error=NULL,confirmed_at_utc=UTC_TIMESTAMP(6),reconciled_at_utc=UTC_TIMESTAMP(6) WHERE id=?")->execute([$fee,$batchId]);
   $pdo->prepare("UPDATE ayoo_phase6_settlements SET status='paid' WHERE payout_batch_id=? AND status IN ('dispatching','processing','approved','in_process')")->execute([$batchId]);
   ayooP6Post($pdo,'p6:batch:'.$batchId.':paid','payout_paid',[['liability:vendor',$amount,0],['clearing:paymongo',0,$amount]],'batch',$batchId,'admin',null,['provider_transfer_id'=>$locked['provider_transfer_id'],'fee_cents'=>$fee]);
  }else{
   $reason=mb_substr((string)($t['failure_message']??$t['failure_code']??'payment provider transfer failed.'),0,500);
   $pdo->prepare("UPDATE ayoo_phase6_payout_batches SET status='failed',provider_fee_cents=?,provider_error=?,reconciled_at_utc=UTC_TIMESTAMP(6) WHERE id=?")->execute([$fee,$reason,$batchId]);
   $pdo->prepare("UPDATE ayoo_phase6_settlements SET status='eligible',payout_batch_id=NULL WHERE payout_batch_id=? AND status IN ('dispatching','processing','approved','in_process')")->execute([$batchId]);
  }
  $pdo->commit();$q=$pdo->prepare('SELECT * FROM ayoo_phase6_payout_batches WHERE id=?');$q->execute([$batchId]);return $q->fetch(PDO::FETCH_ASSOC);
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
