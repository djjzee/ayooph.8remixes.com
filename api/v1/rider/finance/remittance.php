<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_rider.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$riderId=(int)$ctx['rider']['rider_id'];$in=ayooInput();
if(ayooP5Enabled()){
 try{
   $method=strtolower(trim((string)($in['method']??'cash')));
   $reference=trim((string)($in['transaction_reference']??''));$note=trim((string)($in['note']??''));
   // Legacy Rider app callers lack request_key; derive a stable conservative key.
   // Portal sends a UUID to safely retry explicit submissions.
   $key=trim((string)($in['request_key']??''));
   if($key==='')$key='legacy-'.substr(hash('sha256',$riderId.'|'.($in['amount']??'').'|'.$method.'|'.$reference.'|'.$note.'|'.gmdate('Y-m-d')),0,40);
   $pdo->beginTransaction();$entry=ayooP5Submit($pdo,$riderId,$in['amount']??'0',$method,$reference,$key,substr($note,0,500),(int)$ctx['user']['id']);$pdo->commit();
   ayooJson(['success'=>true,'message'=>'Remittance submitted for verification. COD liability remains until confirmed receipt.','data'=>['remittance'=>$entry,'cod'=>ayooP5Summary($pdo,$riderId)]]);
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e instanceof InvalidArgumentException||$e instanceof RuntimeException?$e->getMessage():'Remittance submission failed.'],409);}
}
$amount=round((float)($in['amount'] ?? 0),2);$note=trim((string)($in['note'] ?? ''));
if($amount<=0) ayooJson(['success'=>false,'message'=>'Enter a valid remittance amount.'],422);

$cod=$pdo->prepare("SELECT COALESCE(SUM(total),0) FROM orders WHERE rider_id=? AND status='delivered' AND payment_method='cod'");
$cod->execute([$riderId]);$collected=(float)$cod->fetchColumn();
$rem=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN status='confirmed' THEN amount ELSE 0 END),0) confirmed,COALESCE(SUM(CASE WHEN status='pending' THEN amount ELSE 0 END),0) pending FROM rider_cod_remittances WHERE rider_id=?");
$rem->execute([$riderId]);$rr=$rem->fetch() ?: [];
$requestable=max(0.0,$collected-(float)($rr['confirmed']??0)-(float)($rr['pending']??0));
if($amount>$requestable+0.001) ayooJson(['success'=>false,'message'=>'Amount is higher than your available COD for remittance.'],409);
$pdo->prepare('INSERT INTO rider_cod_remittances (rider_id,amount,rider_note) VALUES (?,?,?)')
    ->execute([$riderId,$amount,$note!==''?$note:null]);
ayooJson(['success'=>true,'message'=>'COD remittance submitted for admin confirmation.']);
