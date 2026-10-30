<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_vendor.php';
require_once dirname(__DIR__,2) . '/_finance.php';
require_once dirname(__DIR__,2) . '/_phase6_settlement.php';
$pdo=ayooDb();$ctx=ayooVendorContext($pdo);$vendorId=(int)$ctx['vendor']['vendor_id'];
if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'){
 $balance=ayooVendorFinance($pdo,$vendorId);$st=$pdo->prepare('SELECT id,amount,payout_method,payout_account,note,status,admin_note,requested_at,reviewed_at,paid_at FROM vendor_payout_requests WHERE vendor_id=? AND livemode=? ORDER BY id DESC LIMIT 30');$st->execute([$vendorId,ayooFinancialLivemode()]);
 ayooJson(['success'=>true,'data'=>['balance'=>$balance,'minimum'=>ayooSettingFloat($pdo,'vendor_min_payout',500.0),'requests'=>$st->fetchAll()]]);
}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
if(ayooP6Enabled())ayooJson(['success'=>false,'message'=>'Vendor earnings are scheduled for a daily consolidated payout.'],409);
$in=ayooInput();$amount=(float)($in['amount']??0);$method=trim((string)($in['payout_method']??''));$account=trim((string)($in['payout_account']??''));$note=trim((string)($in['note']??''));$minimum=ayooSettingFloat($pdo,'vendor_min_payout',500.0);$balance=ayooVendorFinance($pdo,$vendorId);
require_once dirname(__DIR__,2).'/_wallet.php';
if(ayooWalletReady($pdo))ayooJson(['success'=>false,'message'=>'Open AYOO Pay to withdraw. Choose an available payment provider bank or e-wallet and confirm your password.','wallet_required'=>true],422);
if($amount<$minimum)ayooJson(['success'=>false,'message'=>'Minimum payout is ₱'.number_format($minimum,2).'.'],422);if($amount>(float)$balance['available']+0.001)ayooJson(['success'=>false,'message'=>'Payout amount exceeds available balance.'],422);if($method===''||$account==='')ayooJson(['success'=>false,'message'=>'Payout method and account details are required.'],422);
$st=$pdo->prepare("INSERT INTO vendor_payout_requests (vendor_id,amount,payout_method,payout_account,note,livemode) VALUES (?,?,?,?,?,?)");$st->execute([$vendorId,$amount,$method,$account,$note!==''?$note:null,ayooFinancialLivemode()]);ayooJson(['success'=>true,'message'=>'Payout request submitted.','data'=>['id'=>(int)$pdo->lastInsertId()]],201);
