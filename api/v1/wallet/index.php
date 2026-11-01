<?php
declare(strict_types=1);
require_once __DIR__.'/_common.php';
require_once dirname(__DIR__).'/_pricing.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
try{
 $user=ayooWalletUser();$pdo=ayooDb();$uid=(int)$user['id'];ayooWalletSync($pdo,$uid);
 $mode=ayooFinancialLivemode();
 $st=$pdo->prepare('SELECT e.id,e.amount_cents,e.balance_after_cents,e.created_at,j.description,j.event_key FROM ayoo_wallet_entries e JOIN ayoo_wallet_accounts a ON a.id=e.account_id JOIN ayoo_wallet_events j ON j.id=e.event_id WHERE a.user_id=? AND j.livemode=? ORDER BY e.id DESC LIMIT 100');$st->execute([$uid,$mode]);$entries=$st->fetchAll();
 foreach($entries as &$entry)$entry['description']=str_replace(['AYOO Pay','AYOO PAY'],['AYOO Pay','AYOO PAY'],(string)$entry['description']);unset($entry);
 $st=$pdo->prepare('SELECT id,reference,amount_cents,status,provider_fee_cents,created_at FROM ayoo_wallet_topups WHERE user_id=? AND livemode=? ORDER BY id DESC LIMIT 30');$st->execute([$uid,$mode]);$topups=$st->fetchAll();
 $st=$pdo->prepare('SELECT id,reference,amount_cents,institution_name,provider,account_name,RIGHT(account_number,4) account_last4,status,provider_fee_cents,error_message,created_at FROM ayoo_wallet_withdrawals WHERE user_id=? AND livemode=? ORDER BY id DESC LIMIT 30');$st->execute([$uid,$mode]);$withdrawals=$st->fetchAll();
 $st=$pdo->prepare("SELECT COALESCE(SUM(amount_cents),0) FROM ayoo_wallet_withdrawals WHERE user_id=? AND livemode=? AND status IN ('requested','dispatching','pending')");$st->execute([$uid,$mode]);$reserved=(int)$st->fetchColumn();
 require_once dirname(__DIR__).'/_customer_credit.php';
 $credit=$user['role']==='customer'?ayooCustomerCreditSummary($pdo,$uid):['outstanding_cents'=>0,'offers'=>[]];
 $balanceCents=ayooWalletBalance($pdo,$uid);
 $netPositionCents=$balanceCents-(int)$credit['outstanding_cents'];
 $defaultWithdrawal=null;if($user['role']==='rider'){$st=$pdo->prepare('SELECT gcash_name,gcash_number FROM riders WHERE user_id=?');$st->execute([$uid]);$g=$st->fetch();if($g&&trim((string)$g['gcash_name'])!==''&&trim((string)$g['gcash_number'])!=='')$defaultWithdrawal=['account_name'=>(string)$g['gcash_name'],'account_number'=>(string)$g['gcash_number'],'institution_hint'=>'gcash'];}
 ayooJson(['success'=>true,'data'=>['name'=>$user['name'],'role'=>$user['role'],'currency'=>'PHP','balance_cents'=>$balanceCents,'credit_outstanding_cents'=>(int)$credit['outstanding_cents'],'net_position_cents'=>$netPositionCents,'credit_offers'=>$credit['offers'],'reserved_cents'=>$reserved,'minimum_withdrawal_cents'=>$user['role']==='rider'?50000:(int)round(ayooSettingFloat($pdo,'vendor_min_payout',500.0)*100),'default_withdrawal'=>$defaultWithdrawal,'user_transaction_fee_cents'=>0,'fee_payer'=>'AYOO','entries'=>$entries,'topups'=>$topups,'withdrawals'=>$withdrawals]]);
}catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}
