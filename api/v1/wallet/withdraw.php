<?php
declare(strict_types=1);
require_once __DIR__.'/_common.php';
require_once __DIR__.'/_rider_gcash_policy.php';
require_once dirname(__DIR__).'/_pricing.php';
require_once dirname(__DIR__).'/_phase5_cod.php';
require_once dirname(__DIR__).'/_phase6_settlement.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
try{
 $u=ayooWalletUser();if(!in_array($u['role'],['vendor','rider'],true))ayooJson(['success'=>false,'message'=>'Withdrawals are available to AYOO Vendors and Riders.'],403);
 if($u['role']==='vendor' && ayooP6Enabled())throw new RuntimeException('Vendor earnings are scheduled for the daily consolidated payout. Manual withdrawal is unavailable.');
 $pdo=ayooDb();$in=ayooInput();$amount=ayooWalletCents($in['amount']??'');$key=ayooWalletRequestKey($in);
 $provider=(string)($in['provider']??'instapay');$code=(string)($in['institution_code']??'');$name=trim((string)($in['account_name']??''));$number=trim((string)($in['account_number']??''));
 if($amount<100||$amount>($provider==='instapay'?5000000:100000000))throw new RuntimeException('Withdrawal amount is outside this transfer method’s limits.');
 $minimum=$u['role']==='vendor'?(int)round(ayooSettingFloat($pdo,'vendor_min_payout',500.0)*100):50000;
 if($amount<$minimum)throw new RuntimeException('Minimum withdrawal is ₱'.number_format($minimum/100,2).'.');
 if($name===''||mb_strlen($name)>160||!preg_match('/^[A-Za-z0-9-]{5,96}$/D',$number))throw new RuntimeException('Enter the recipient account name and account number.');
 $st=$pdo->prepare('SELECT password_hash FROM users WHERE id=?');$st->execute([(int)$u['id']]);if(!password_verify((string)($in['password']??''),(string)$st->fetchColumn()))throw new RuntimeException('Confirm your AYOO password to request a withdrawal.');
 $st=$pdo->prepare('SELECT id,amount_cents,institution_code,provider,account_name,account_number FROM ayoo_wallet_withdrawals WHERE user_id=? AND request_key=? AND livemode=?');$st->execute([(int)$u['id'],$key,ayooFinancialLivemode()]);$old=$st->fetch();
 if($old){if((int)$old['amount_cents']!==$amount||$old['institution_code']!==$code||$old['provider']!==$provider||$old['account_name']!==$name||$old['account_number']!==$number)throw new RuntimeException('This request key belongs to a different withdrawal.');ayooJson(['success'=>true,'message'=>'Withdrawal already submitted.','data'=>['id'=>(int)$old['id']]]);}
 $institution=null;foreach(ayooWalletInstitutions($provider) as $i)if($i['code']===$code)$institution=$i;
 if(!$institution)throw new RuntimeException('Choose an available payment provider receiving bank or e-wallet.');
 // Enforce recipient on the server; hiding bank choices in UI is not enough.
 if($u['role']==='rider'){
    $q=$pdo->prepare('SELECT gcash_number FROM riders WHERE user_id=? LIMIT 1');
    $q->execute([(int)$u['id']]);
    $savedNumber=(string)($q->fetchColumn()?:'');
    if(!ayooRiderGcashWithdrawalAllowed($provider,$institution,$savedNumber,$number))
        throw new RuntimeException('Rider cashouts are GCash/InstaPay only. Save your GCash number in Rider Account, then select that same GCash destination.');
 }

 ayooWalletSync($pdo,(int)$u['id']);$pdo->beginTransaction();
 if($u['role']==='rider' && ayooP5Enabled()){
  $rid=$pdo->prepare('SELECT id FROM riders WHERE user_id=?');$rid->execute([(int)$u['id']]);$riderId=(int)$rid->fetchColumn();
  if($riderId<1)throw new RuntimeException('Rider account not found.');
  $account=ayooP5LockAccount($pdo,$riderId);$cod=ayooP5Summary($pdo,$riderId,null,$account);
  $pending=$pdo->prepare("SELECT COUNT(*) FROM ayoo_phase5_cod_obligations b JOIN orders o ON o.id=b.service_id WHERE b.rider_id=? AND b.service='order' AND o.status='delivered' AND b.state='reserved'");$pending->execute([$riderId]);
  if($cod['cod_restricted'] || ayooP5Money($cod['collected_cod_outstanding'])>0 || ayooP5Money($cod['legacy_unreconciled_cod'])>0 || ayooP5Money($cod['cod_reserve_gap'])>0 || (int)$pending->fetchColumn()>0)throw new RuntimeException('Settle collected COD and restore your COD allocation before cashout.');
 }
 $reference='WITHDRAW-'.bin2hex(random_bytes(12));
 $pdo->prepare('INSERT INTO ayoo_wallet_withdrawals(reference,user_id,role,amount_cents,institution_code,institution_name,provider,account_name,account_number,livemode,request_key) VALUES(?,?,?,?,?,?,?,?,?,?,?)')->execute([$reference,(int)$u['id'],$u['role'],$amount,$code,$institution['name'],$provider,$name,$number,ayooPaymentMode()==='live'?1:0,$key]);$id=(int)$pdo->lastInsertId();
 ayooWalletPost($pdo,'withdrawal-hold:'.$id,['user:'.$u['id']=>-$amount,'system:withdrawals'=>$amount],'Withdrawal reserved · '.$institution['name']);$pdo->commit();
 ayooJson(['success'=>true,'message'=>'Withdrawal requested. AYOO covers the transfer fee; your recipient receives the full withdrawal amount.','data'=>['id'=>$id,'amount_cents'=>$amount,'user_transaction_fee_cents'=>0,'status'=>'requested']],201);
}catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}
