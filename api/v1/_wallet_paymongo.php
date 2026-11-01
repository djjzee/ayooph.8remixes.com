<?php
declare(strict_types=1);
require_once __DIR__ . '/browser/payments/_paymongo.php';
require_once __DIR__ . '/_wallet.php';
require_once __DIR__ . '/_direct_ewallet.php';

function ayooWalletMethods(): array
{
    $json=ayooPaymongoApi('GET','/v1/merchants/capabilities/payment_methods');
    $raw=$json['data']['attributes']['payment_methods']??$json['data']['attributes']['payment_method_types']??$json['data']??$json;
    if(isset($raw['payment_methods']))$raw=$raw['payment_methods'];
    $methods=[];
    foreach(is_array($raw)?$raw:[] as $method){if(is_string($method)&&preg_match('/^[a-z0-9_]+$/D',$method))$methods[]=$method;}
    if(!$methods)throw new RuntimeException('No activated payment provider top-up methods were returned.');
    // Credit/loan products are not a wallet-funding source.
    return array_values(array_diff(array_unique($methods),['billease']));
}
function ayooWalletInstitutions(string $provider='instapay'): array
{
    if(!in_array($provider,['instapay','pesonet'],true))throw new RuntimeException('Unsupported transfer provider.');
    $json=ayooPaymongoApi('GET','/v1/wallets/receiving_institutions?provider='.$provider);
    $rows=$json['data']??[];if(isset($rows['attributes']['receiving_institutions']))$rows=$rows['attributes']['receiving_institutions'];
    $result=[];
    foreach($rows as $row){if(!is_array($row))continue;$a=$row['attributes']??$row;
        if(isset($a['type'])&&is_array($a['type'])&&!in_array('receiver',$a['type'],true))continue;
        if(isset($a['is_active'])&&!$a['is_active'])continue;
        if(isset($a['status'])&&!in_array(strtolower((string)$a['status']),['active','enabled','available'],true))continue;
        $code=(string)($a['provider_code']??$a['bic']??$a['code']??'');$name=(string)($a['name']??$a['bank_name']??$a['institution_name']??'');
        if($code!==''&&$name!=='')$result[]=['code'=>$code,'name'=>$name,'provider'=>$provider];
    }
    return $result;
}
function ayooWalletSourceAccount(): array
{
    $pdo=ayooDb();
    if(ayooWalletReady($pdo)){
        $st=$pdo->prepare("SELECT meta_value FROM ayoo_wallet_meta WHERE meta_key='source_account'");$st->execute();$stored=json_decode((string)$st->fetchColumn(),true);
        if(is_array($stored)&&!empty($stored['number'])&&!empty($stored['name'])&&!empty($stored['bic']))return $stored;
    }
    $json=ayooPaymongoApi('GET','/v2/wallets');$rows=$json['data']??[];
    $configured=ayooEnv('PAYMONGO_'.strtoupper(ayooPaymentMode()).'_WALLET_ID');$sources=[];
    foreach($rows as $row){if(!is_array($row))continue;if($configured!==''&&($row['id']??'')!==$configured)continue;
        $a=$row['attributes']??$row;$source=$a['source_account']??null;
        if(!is_array($source)){foreach(($a['accounts']??[]) as $account){if(is_array($account)&&isset($account['number'])){$source=$account;break;}}}
        if(is_array($source)&&!empty($source['number'])&&!empty($source['name'])&&!empty($source['bic']))$sources[]=['number'=>(string)$source['number'],'name'=>(string)$source['name'],'bic'=>(string)$source['bic']];
    }
    if(count($sources)!==1)throw new RuntimeException('AYOO must select its payment provider source wallet in environment settings.');
    return $sources[0];
}
function ayooWalletReconcileTopup(PDO $pdo, string $checkoutId, ?callable $fetch = null): array
{
    $st=$pdo->prepare('SELECT * FROM ayoo_wallet_topups WHERE checkout_id=?');$st->execute([$checkoutId]);$topup=$st->fetch();if(!$topup)throw new RuntimeException('Top-up not found.');
    if((bool)$topup['livemode']!==(ayooPaymentMode()==='live'))throw new RuntimeException('Top-up payment mode mismatch.');
    if($topup['status']==='paid')return $topup;
    if(str_starts_with($checkoutId,'pi_')) {
        $json=($fetch??'ayooPaymongoApi')('GET','/v1/payment_intents/'.rawurlencode($checkoutId));
        $payment=ayooDirectTopupPayment($topup,$json);
        if(!$payment)return $topup;
    } else {
        // Keep already-started hosted checkouts reconcilable.
        $json=($fetch??'ayooPaymongoApi')('GET','/v1/checkout_sessions/'.rawurlencode($checkoutId));$a=$json['data']['attributes']??[];
        if((string)($a['reference_number']??'')!==$topup['reference']||(bool)($a['livemode']??false)!==(bool)$topup['livemode'])throw new RuntimeException('Top-up reference or mode mismatch.');
        $payment=null;
        foreach(($a['payments']??[]) as $p){if(($p['attributes']['status']??'')==='paid'){$payment=$p;break;}}
        if(!$payment)return $topup;
    }
    $pa=$payment['attributes'];
    if((int)($pa['amount']??0)!==(int)$topup['amount_cents']||($pa['currency']??'')!=='PHP')throw new RuntimeException('payment provider top-up amount mismatch.');
    $pid=(string)($payment['id']??'');if($pid==='')throw new RuntimeException('payment provider payment ID missing.');
    ayooWalletInit($pdo,(int)$topup['user_id']);$own=!$pdo->inTransaction();$autoCodRemittanceId=0;if($own)$pdo->beginTransaction();
    try{
        $st=$pdo->prepare('SELECT status FROM ayoo_wallet_topups WHERE id=? FOR UPDATE');$st->execute([(int)$topup['id']]);
        if($st->fetchColumn()!=='paid'){
            $amount=(int)$topup['amount_cents'];$fee=max(0,(int)($pa['fee']??0));
            if (preg_match('/^codremit_(\d+)_/', (string)$topup['request_key'], $match)) {
                require_once __DIR__.'/_phase5_cod.php';$riderId=(int)$match[1];$owner=$pdo->prepare('SELECT user_id FROM riders WHERE id=? LIMIT 1');$owner->execute([$riderId]);
                if((int)$owner->fetchColumn()!==(int)$topup['user_id'])throw new RuntimeException('COD payment rider mismatch.');
                $allocation=ayooP5ConfirmGatewayPayment($pdo,$riderId,$amount,$pid,'gateway-'.$topup['reference']);
                $autoCodRemittanceId=(int)($allocation['remittance_id']??0);
                $deltas=['system:clearing'=>-$amount];if($allocation['allocated']>0)$deltas['system:cod-receivable']=$allocation['allocated'];if($allocation['excess']>0)$deltas['user:'.(int)$topup['user_id']]=$allocation['excess'];
                ayooWalletPost($pdo,'topup:'.$topup['reference'],$deltas,'Verified PayMongo COD balance payment');
            } elseif (preg_match('/^codreserve_(\d+)_/', (string)$topup['request_key'], $match)) {
                $riderId=(int)$match[1];
                $owner=$pdo->prepare('SELECT user_id FROM riders WHERE id=? LIMIT 1');$owner->execute([$riderId]);
                if((int)$owner->fetchColumn()!==(int)$topup['user_id'])throw new RuntimeException('COD reserve top-up rider mismatch.');
                $split=ayooWalletRiderEarningSplit($pdo,$riderId,$amount);
                $deltas=['system:clearing'=>-$amount];
                if($split['reserve']>0)$deltas[ayooWalletRiderReserveKey($riderId)]=$split['reserve'];
                if($split['cashout']>0)$deltas['user:'.(int)$topup['user_id']]=$split['cashout'];
                ayooWalletPost($pdo,'topup:'.$topup['reference'],$deltas,'Rider COD reserve top-up via GCash');
            } else {
                ayooWalletPost($pdo,'topup:'.$topup['reference'],['user:'.$topup['user_id']=>$amount,'system:clearing'=>-$amount],'AYOO Pay top-up');
                // Customer Credit repayment happens only AFTER provider-confirmed
                // top-up, atomically with the wallet credit and in oldest-first order.
                require_once __DIR__.'/_customer_credit.php';
                ayooCustomerCreditApplyTopup($pdo,(int)$topup['user_id'],(int)$topup['id'],$amount);
            }
            if($fee>0)ayooWalletPost($pdo,'topup-fee:'.$topup['reference'],['system:fees'=>-$fee,'system:clearing'=>$fee],'Top-up processing fee paid by AYOO');
            $pdo->prepare("UPDATE ayoo_wallet_topups SET status='paid',payment_id=?,provider_fee_cents=?,paid_at=NOW() WHERE id=?")->execute([$pid,$fee,(int)$topup['id']]);
        }
        if($own)$pdo->commit();
        if($own && $autoCodRemittanceId>0){
            try {require_once __DIR__.'/_smart_pabili_cod_readiness.php';ayooSpAutoCodAfterGatewayRemittance($pdo,$autoCodRemittanceId);}
            catch(Throwable $postCommitError){error_log('[AYOO auto COD after provider payment] '.$postCommitError->getMessage());}
        }
        $topup['status']='paid';return $topup;
    }catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function ayooWalletReconcileWithdrawal(PDO $pdo, int $id, ?callable $fetch = null): array
{
    $st=$pdo->prepare('SELECT * FROM ayoo_wallet_withdrawals WHERE id=?');$st->execute([$id]);$w=$st->fetch();if(!$w)throw new RuntimeException('Withdrawal not found.');
    if(empty($w['transfer_id'])||in_array($w['status'],['succeeded','failed','rejected'],true))return $w;
    if((bool)$w['livemode']!==(ayooPaymentMode()==='live'))throw new RuntimeException('Withdrawal payment mode mismatch.');
    $json=($fetch??'ayooPaymongoApi')('GET','/v2/transfers/'.rawurlencode((string)$w['transfer_id']));$t=$json['data']['attributes']??$json['data']??[];
    if((string)($t['reference_number']??'')!==$w['reference']||(int)($t['amount']??0)!==(int)$w['amount_cents']||($t['currency']??'')!=='PHP')throw new RuntimeException('payment provider transfer amount or reference mismatch.');
    $state=(string)($t['status']??'pending');if(!in_array($state,['succeeded','failed'],true))return $w;
    $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();
    try{
        $st=$pdo->prepare('SELECT status FROM ayoo_wallet_withdrawals WHERE id=? FOR UPDATE');$st->execute([$id]);$current=(string)$st->fetchColumn();
        if(!in_array($current,['succeeded','failed','rejected'],true)){
            $amount=(int)$w['amount_cents'];$fee=max(0,(int)($t['fee']??0));
            if($state==='succeeded'){
                ayooWalletPost($pdo,'withdrawal-paid:'.$id,['system:withdrawals'=>-$amount,'system:clearing'=>$amount],'payment provider withdrawal completed');
                if($fee>0)ayooWalletPost($pdo,'withdrawal-fee:'.$id,['system:fees'=>-$fee,'system:clearing'=>$fee],'Withdrawal processing fee paid by AYOO');
            }else ayooWalletPost($pdo,'withdrawal-refund:'.$id,['user:'.$w['user_id']=>$amount,'system:withdrawals'=>-$amount],'Failed withdrawal returned to AYOO Pay');
            $pdo->prepare('UPDATE ayoo_wallet_withdrawals SET status=?,provider_fee_cents=?,error_message=? WHERE id=?')->execute([$state,$fee,$state==='failed'?mb_substr((string)($t['failure_message']??$t['failure_code']??'Transfer failed.'),0,500):null,$id]);
        }
        if($own)$pdo->commit();$w['status']=$state;return $w;
    }catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function ayooWalletDispatchWithdrawal(PDO $pdo, int $id, int $adminId): void
{
    $source=ayooWalletSourceAccount();
    $pdo->beginTransaction();
    try{
        $st=$pdo->prepare('SELECT * FROM ayoo_wallet_withdrawals WHERE id=? FOR UPDATE');$st->execute([$id]);$w=$st->fetch();
        if(!$w||$w['status']!=='requested')throw new RuntimeException('Only a new withdrawal request can be sent. Pending transfers must be reconciled, never resent.');
        $institutions=ayooWalletInstitutions((string)$w['provider']);$allowed=false;foreach($institutions as $i)if($i['code']===$w['institution_code'])$allowed=true;
        if(!$allowed)throw new RuntimeException('The receiving institution is no longer available.');
        $pdo->prepare("UPDATE ayoo_wallet_withdrawals SET status='dispatching',reviewed_by=? WHERE id=?")->execute([$adminId>0?$adminId:null,$id]);$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    // Persist intent before networking. An ambiguous timeout is held for review;
    // never release the balance or automatically send a second transfer.
    try{
        $cfg=ayooPaymongoSettings();$callback=ayooWalletPublicUrl().'/api/v1/wallet/transfer_callback.php?reference='.rawurlencode($w['reference']).'&token='.hash_hmac('sha256',$w['reference'],$cfg['secret_key']);
        $body=['transfers'=>[['provider'=>$w['provider'],'amount'=>(int)$w['amount_cents'],'currency'=>'PHP','purpose'=>'Disbursement','description'=>'AYOO '.$w['role'].' withdrawal','reference_number'=>$w['reference'],'source_account'=>$source,'destination_account'=>['number'=>$w['account_number'],'name'=>$w['account_name'],'bic'=>$w['institution_code']],'callback_url'=>$callback,'metadata'=>['ayoo_withdrawal_id'=>(string)$id]]]];
        $json=ayooPaymongoApi('POST','/v2/batch_transfers',$body,null,'ayoo-withdrawal-'.$w['reference']);
        $data=$json['data']??[];$transfers=$data['transfers']??$data['attributes']['transfers']??[];$transfer=$transfers[0]??[];
        if(empty($transfer['id']))throw new RuntimeException('payment provider response did not include a transfer ID. Reconcile before any retry.');
        $pdo->prepare("UPDATE ayoo_wallet_withdrawals SET transfer_id=?,batch_id=?,status='pending',error_message=NULL WHERE id=? AND status='dispatching'")->execute([(string)$transfer['id'],(string)($data['id']??''),$id]);
        ayooWalletReconcileWithdrawal($pdo,$id);
    }catch(Throwable $e){
        if(in_array($e->getCode(),[400,401,403,404,422],true)){
            $pdo->beginTransaction();
            try{
                $st=$pdo->prepare('SELECT status,transfer_id FROM ayoo_wallet_withdrawals WHERE id=? FOR UPDATE');$st->execute([$id]);$state=$st->fetch();
                if($state['status']==='dispatching'&&empty($state['transfer_id'])){
                    ayooWalletPost($pdo,'withdrawal-refund:'.$id,['user:'.$w['user_id']=>(int)$w['amount_cents'],'system:withdrawals'=>-(int)$w['amount_cents']],'payment provider rejected withdrawal · balance returned');
                    $pdo->prepare("UPDATE ayoo_wallet_withdrawals SET status='failed' WHERE id=?")->execute([$id]);
                }
                $pdo->commit();
            }catch(Throwable $ignored){if($pdo->inTransaction())$pdo->rollBack();}
        }
        $pdo->prepare('UPDATE ayoo_wallet_withdrawals SET error_message=? WHERE id=?')->execute([mb_substr($e->getMessage(),0,500),$id]);throw $e;
    }
}
