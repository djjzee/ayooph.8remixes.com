<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_rider.php';
require_once dirname(__DIR__,2) . '/_finance.php';

$pdo=ayooDb();
$ctx=ayooRiderContext($pdo);
$riderId=(int)$ctx['rider']['rider_id'];
require_once dirname(__DIR__,2).'/_phase6_settlement.php';
if(ayooP6Enabled()){
  try{
    if(($_SERVER['REQUEST_METHOD']??'')==='GET')ayooJson(['success'=>true,'data'=>['phase6'=>ayooP6Summary($pdo,'rider',$riderId),'wallet_funded'=>false]]);
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed'],405);
    ayooJson(['success'=>false,'message'=>'TEST accounting earnings are not cash-backed. Rider cashout is disabled until wallet funding and COD offsets are reconciled.'],409);
  }catch(Throwable $ex){ayooJson(['success'=>false,'message'=>$ex->getMessage()],409);}
}


$gcashStmt=$pdo->prepare('SELECT gcash_name,gcash_number FROM riders WHERE id=? LIMIT 1');
$gcashStmt->execute([$riderId]);
$gcash=$gcashStmt->fetch()?:[];
$gcashName=trim((string)($gcash['gcash_name']??''));
$gcashNumber=trim((string)($gcash['gcash_number']??''));
$minimum=max(500.0,ayooSettingFloat($pdo,'rider_min_payout',500.0));

if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'){
    $balance=ayooRiderFinanceBalance($pdo,$riderId);
    $st=$pdo->prepare('SELECT id,amount,payout_method,payout_account,note,status,admin_note,requested_at,reviewed_at,paid_at FROM rider_payout_requests WHERE rider_id=? AND livemode=? ORDER BY id DESC LIMIT 30');
    $st->execute([$riderId,ayooFinancialLivemode()]);
    ayooJson(['success'=>true,'data'=>[
        'balance'=>$balance,
        'minimum'=>$minimum,
        'gcash_name'=>$gcashName!==''?$gcashName:null,
        'gcash_number'=>$gcashNumber!==''?$gcashNumber:null,
        'requests'=>$st->fetchAll()
    ]]);
}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
require_once dirname(__DIR__,2).'/_phase5_cod.php';
if(ayooP5Enabled()){
    $cod=ayooP5Summary($pdo,$riderId);
    $pending=$pdo->prepare("SELECT COUNT(*) FROM ayoo_phase5_cod_obligations b JOIN orders o ON o.id=b.service_id WHERE b.rider_id=? AND b.service='order' AND o.status='delivered' AND b.state='reserved'");$pending->execute([$riderId]);
    if($cod['cod_restricted']||ayooP5Money($cod['collected_cod_outstanding'])>0||ayooP5Money($cod['legacy_unreconciled_cod'])>0||ayooP5Money($cod['cod_reserve_gap'])>0||(int)$pending->fetchColumn()>0)ayooJson(['success'=>false,'message'=>'Cashout unavailable. Settle COD and restore your COD allocation first.'],409);
}

$in=ayooInput();
require_once dirname(__DIR__,2).'/_wallet.php';
if(ayooWalletReady($pdo))ayooJson(['success'=>false,'message'=>'Open AYOO Pay to withdraw. Choose an available payment provider bank or e-wallet and confirm your password.','wallet_required'=>true],422);
$amount=round((float)($in['amount']??0),2);
$note=trim((string)($in['note']??''));
$balance=ayooRiderFinanceBalance($pdo,$riderId);

if($amount<$minimum) ayooJson(['success'=>false,'message'=>'Minimum cashout is ₱'.number_format($minimum,2).'.'],422);
if($amount>(float)$balance['available']+0.001) ayooJson(['success'=>false,'message'=>'Payout amount exceeds available balance.'],422);
if($gcashName===''||$gcashNumber==='') ayooJson(['success'=>false,'message'=>'Save your GCash account in Rider Account before requesting a cashout.'],422);

$account=$gcashName.' | '.$gcashNumber;
$st=$pdo->prepare("INSERT INTO rider_payout_requests (rider_id,amount,payout_method,payout_account,note,livemode) VALUES (?,?,?,?,?,?)");
$st->execute([$riderId,$amount,'GCash',$account,$note!==''?$note:null,ayooFinancialLivemode()]);
ayooJson(['success'=>true,'message'=>'Cashout request submitted to your saved GCash account.','data'=>['id'=>(int)$pdo->lastInsertId()]],201);
