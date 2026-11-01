<?php
declare(strict_types=1);
require_once __DIR__.'/_financial_mode.php';

/** Integer-centavo, balanced and idempotent ledger shared by apps and portals. */
function ayooWalletReady(PDO $pdo): bool
{
    try { return (bool)$pdo->query("SHOW TABLES LIKE 'ayoo_wallet_accounts'")->fetchColumn(); }
    catch (Throwable $e) { return false; }
}
function ayooWalletAssertReady(PDO $pdo): void
{
    if (!ayooWalletReady($pdo)) throw new RuntimeException('AYOO Pay needs database migration 027.');
}
function ayooWalletCents(mixed $amount): int
{
    $text = trim((string)$amount);
    if (!preg_match('/^(\d{1,8})(?:\.(\d{1,2}))?$/D', $text, $m)) throw new RuntimeException('Enter an amount with at most two decimal places.');
    return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
}
function ayooWalletRefundTotal(string $status, int $paidCents, int $previousCents, int $requestedCents): int
{
    if ($status !== 'paid') throw new RuntimeException('Only a paid transaction can be refunded.');
    if ($requestedCents < 1 || $previousCents < 0 || $previousCents + $requestedCents > $paidCents) {
        throw new RuntimeException('Refunds cannot exceed the paid transaction amount.');
    }
    return $previousCents + $requestedCents;
}
function ayooWalletPost(PDO $pdo, string $key, array $deltas, string $description): bool
{
    if (!$pdo->inTransaction()) throw new LogicException('Wallet entries require a transaction.');
    $deltas = array_filter($deltas, static fn($n) => $n !== 0);
    ksort($deltas);
    if (!$deltas || array_sum($deltas) !== 0) throw new LogicException('Wallet journal must balance.');
    foreach ($deltas as $amount) if (!is_int($amount)) throw new LogicException('Wallet amounts must be integer centavos.');
    $fingerprint = hash('sha256', json_encode($deltas, JSON_THROW_ON_ERROR));
    $livemode=ayooFinancialLivemode();
    $st = $pdo->prepare('INSERT IGNORE INTO ayoo_wallet_events(event_key,fingerprint,description,livemode) VALUES(?,?,?,?)');
    $st->execute([$key, $fingerprint, mb_substr($description,0,255),$livemode]);
    if ($st->rowCount() === 0) {
        $st = $pdo->prepare('SELECT fingerprint FROM ayoo_wallet_events WHERE event_key=?'); $st->execute([$key]);
        if (!hash_equals((string)$st->fetchColumn(), $fingerprint)) throw new RuntimeException('Wallet reference was already used for a different transaction.');
        return false;
    }
    $eventId = (int)$pdo->lastInsertId();
    $accounts = [];
    foreach ($deltas as $accountKey => $amount) {
        $uid = str_starts_with($accountKey,'user:') ? (int)substr($accountKey,5) : null;
        $pdo->prepare('INSERT IGNORE INTO ayoo_wallet_accounts(account_key,user_id) VALUES(?,?)')->execute([$accountKey,$uid]);
        $st = $pdo->prepare('SELECT id,balance_cents FROM ayoo_wallet_accounts WHERE account_key=? FOR UPDATE'); $st->execute([$accountKey]); $a=$st->fetch();
        $modeBalance=$pdo->prepare('SELECT COALESCE(SUM(e.amount_cents),0) FROM ayoo_wallet_entries e JOIN ayoo_wallet_events ev ON ev.id=e.event_id WHERE e.account_id=? AND ev.livemode=?');
        $modeBalance->execute([(int)$a['id'],$livemode]);
        $after=(int)$modeBalance->fetchColumn()+$amount;
        if ($uid !== null && $after<0) throw new RuntimeException('Insufficient AYOO Pay balance.');
        $accounts[]=[(int)$a['id'],$amount,$after];
    }
    foreach ($accounts as [$accountId,$amount,$after]) {
        $pdo->prepare('UPDATE ayoo_wallet_accounts SET balance_cents=balance_cents+? WHERE id=?')->execute([$amount,$accountId]);
        $pdo->prepare('INSERT INTO ayoo_wallet_entries(event_id,account_id,amount_cents,balance_after_cents) VALUES(?,?,?,?)')->execute([$eventId,$accountId,$amount,$after]);
    }
    return true;
}
function ayooWalletLegacyOpening(PDO $pdo, array $user): int
{
    // Preserve pre-cutover earnings, adjustments and already reserved legacy payouts.
    $cutover=(string)$pdo->query("SELECT meta_value FROM ayoo_wallet_meta WHERE meta_key='cutover_at'")->fetchColumn();
    $uid=(int)$user['id']; $role=(string)$user['role']; $earned=0.0; $partyId=0;
    if ($role==='vendor') {
        $st=$pdo->prepare('SELECT id FROM vendors WHERE user_id=?');$st->execute([$uid]);$partyId=(int)$st->fetchColumn();
        foreach ([['orders','subtotal','order'],['pharmacy_requests','quoted_subtotal','pharmacy']] as [$table,$gross,$service]) {
            $st=$pdo->prepare("SELECT COALESCE(SUM($gross-platform_commission),0) FROM $table WHERE vendor_id=? AND status='delivered' AND id IN(SELECT transaction_id FROM ayoo_wallet_legacy_deliveries WHERE service=?)");$st->execute([$partyId,$service]);$earned+=(float)$st->fetchColumn();
        }
    } elseif ($role==='rider') {
        $st=$pdo->prepare('SELECT id FROM riders WHERE user_id=?');$st->execute([$uid]);$partyId=(int)$st->fetchColumn();
        foreach ([['orders','order'],['pabili_requests','pabili'],['pharmacy_requests','pharmacy']] as [$table,$service]) {
            $st=$pdo->prepare("SELECT COALESCE(SUM(rider_earning),0) FROM $table WHERE rider_id=? AND status='delivered' AND id IN(SELECT transaction_id FROM ayoo_wallet_legacy_deliveries WHERE service=?)");$st->execute([$partyId,$service]);$earned+=(float)$st->fetchColumn();
        }
    }
    if ($partyId>0) {
        $st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN adjustment_type='credit' THEN amount WHEN adjustment_type IN ('debit','fee_adjustment') THEN -amount ELSE 0 END),0) FROM financial_adjustments WHERE party_type=? AND party_id=?");$st->execute([$role,$partyId]);$earned+=(float)$st->fetchColumn();
        $table=$role==='vendor'?'vendor_payout_requests':'rider_payout_requests';$column=$role==='vendor'?'vendor_id':'rider_id';
        $st=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM $table WHERE $column=? AND status IN ('paid','pending','approved')");$st->execute([$partyId]);$earned-=(float)$st->fetchColumn();
    }
    return max(0,(int)round($earned*100));
}
function ayooWalletRiderCodLimit(PDO $pdo,int $riderId):int
{
    $limit=200000;
    try{$st=$pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key='rider_cod_limit'");$st->execute();$v=$st->fetchColumn();if($v!==false&&is_numeric($v))$limit=max(0,(int)round((float)$v*100));}catch(Throwable $ignored){}
    try{$st=$pdo->prepare("SELECT default_value FROM ayoo_phase1_financial_settings WHERE setting_key='rider_cod_limit'");$st->execute();$v=$st->fetchColumn();if($v!==false&&is_numeric($v))$limit=max(0,(int)round((float)$v*100));}catch(Throwable $ignored){}
    try{$st=$pdo->prepare('SELECT limit_override FROM ayoo_phase5_rider_cod_accounts WHERE rider_id=?');$st->execute([$riderId]);$v=$st->fetchColumn();if($v!==false&&$v!==null&&is_numeric($v))$limit=max(0,(int)round((float)$v*100));}catch(Throwable $ignored){}
    return $limit;
}
function ayooWalletRiderReserveKey(int $riderId):string{return 'rider-cod-reserve:'.$riderId;}
function ayooWalletRiderReserveBalance(PDO $pdo,int $riderId):int
{
    if(!ayooWalletReady($pdo))return 0;
    $st=$pdo->prepare('SELECT balance_cents FROM ayoo_wallet_accounts WHERE account_key=?');$st->execute([ayooWalletRiderReserveKey($riderId)]);return max(0,(int)$st->fetchColumn());
}

/** One-time release of legacy delivery earnings that older builds parked in COD allocation. */
function ayooWalletReleaseLegacyRiderEarningReserve(PDO $pdo,int $riderId,int $userId):void
{
    if(!$pdo->inTransaction()||$riderId<1||$userId<1)return;
    $releaseKey='rider-earning-reserve-release:v1:'.$riderId;
    $seen=$pdo->prepare('SELECT id FROM ayoo_wallet_events WHERE event_key=?');$seen->execute([$releaseKey]);if($seen->fetchColumn())return;
    try{
        $active=$pdo->prepare("SELECT COUNT(*) FROM ayoo_phase5_cod_obligations WHERE rider_id=? AND state IN ('reserved','collected','partial','disputed','investigation') AND outstanding_amount>0");$active->execute([$riderId]);
        if((int)$active->fetchColumn()>0)return;
    }catch(Throwable $ignored){}
    $reserveKey=ayooWalletRiderReserveKey($riderId);
    $pdo->prepare('INSERT IGNORE INTO ayoo_wallet_accounts(account_key,user_id) VALUES(?,NULL)')->execute([$reserveKey]);
    $reserveQ=$pdo->prepare('SELECT id,balance_cents FROM ayoo_wallet_accounts WHERE account_key=? FOR UPDATE');$reserveQ->execute([$reserveKey]);$reserve=$reserveQ->fetch(PDO::FETCH_ASSOC);
    $legacyQ=$pdo->prepare("SELECT COALESCE(SUM(GREATEST(we.amount_cents,0)),0) FROM ayoo_wallet_entries we JOIN ayoo_wallet_events ev ON ev.id=we.event_id WHERE we.account_id=? AND (ev.event_key LIKE 'settlement:%' OR ev.event_key LIKE 'rider-earning:%' OR ev.event_key LIKE 'opening:%' OR ev.event_key LIKE 'rider-cod-opening-allocation:%')");$legacyQ->execute([(int)$reserve['id']]);
    $amount=min(max(0,(int)$reserve['balance_cents']),max(0,(int)$legacyQ->fetchColumn()));
    if($amount>0)ayooWalletPost($pdo,$releaseKey,[$reserveKey=>-$amount,'user:'.$userId=>$amount],'Release legacy delivery earnings from COD allocation; no active COD exposure');
    else ayooWalletPost($pdo,$releaseKey,['memo:rider-earning-release:'.$riderId=>1,'system:memo'=>-1],'Legacy rider earning reserve reconciliation checked');
}
/** Allocate an explicit COD top-up: fill the configured reserve, keep overage in AYOO Pay. */
function ayooWalletRiderEarningSplit(PDO $pdo,int $riderId,int $amount):array
{
    if(!$pdo->inTransaction())throw new LogicException('Rider earning allocation requires a transaction.');
    $key=ayooWalletRiderReserveKey($riderId);
    $pdo->prepare('INSERT IGNORE INTO ayoo_wallet_accounts(account_key,user_id) VALUES(?,NULL)')->execute([$key]);
    $st=$pdo->prepare('SELECT balance_cents FROM ayoo_wallet_accounts WHERE account_key=? FOR UPDATE');$st->execute([$key]);
    $reserve=max(0,(int)$st->fetchColumn());$gap=max(0,ayooWalletRiderCodLimit($pdo,$riderId)-$reserve);
    $toReserve=min(max(0,$amount),$gap);
    return ['reserve'=>$toReserve,'cashout'=>max(0,$amount-$toReserve)];
}

/** Apply cash-backed rider earnings to COD debt first, then reserve, then cashout. */
function ayooWalletCreditRiderSettlement(PDO $pdo,int $riderId,int $amount,string $service,int $serviceId):array
{
    if(!$pdo->inTransaction())throw new LogicException('Rider settlement requires an active transaction.');
    if($amount<1)return ['cod_offset'=>0,'reserve'=>0,'cashout'=>0];
    $eventKey='rider-earning:'.$service.':'.$serviceId;
    $seen=$pdo->prepare('SELECT id FROM ayoo_wallet_events WHERE event_key=?');$seen->execute([$eventKey]);
    if($seen->fetchColumn()){
        $prior=$pdo->prepare("SELECT id,amount FROM ayoo_phase5_cod_remittances WHERE rider_id=? AND request_key=? AND method='earnings_offset' AND status='confirmed' LIMIT 1");
        $prior->execute([$riderId,'earnings-offset-'.$service.'-'.$serviceId]);$row=$prior->fetch(PDO::FETCH_ASSOC)?:[];$oldOffset=ayooP5Money($row['amount']??'0');
        return ['cod_offset'=>$oldOffset,'reserve'=>0,'cashout'=>max(0,$amount-$oldOffset),'remittance_id'=>isset($row['id'])?(int)$row['id']:null];
    }
    $owner=$pdo->prepare('SELECT user_id FROM riders WHERE id=? FOR UPDATE');$owner->execute([$riderId]);$userId=(int)$owner->fetchColumn();
    if($userId<1)throw new RuntimeException('Rider wallet owner not found.');
    ayooWalletInit($pdo,$userId);

    $remaining=$amount;$offset=0;$remittanceId=null;
    if(function_exists('ayooP5Enabled')&&ayooP5Enabled()){
        ayooP5LockAccount($pdo,$riderId);
        $summary=ayooP5Summary($pdo,$riderId);$offsetBudget=min($remaining,ayooP5Money($summary['requestable_remittance']??'0'));
        $q=$pdo->prepare("SELECT * FROM ayoo_phase5_cod_obligations WHERE rider_id=? AND state IN ('collected','partial') AND outstanding_amount>0 ORDER BY due_at_utc ASC,id ASC FOR UPDATE");$q->execute([$riderId]);
        $obligations=$q->fetchAll(PDO::FETCH_ASSOC);
        foreach($obligations as $ob){if($offset>=$offsetBudget)break;$offset+=min($offsetBudget-$offset,ayooP5Money((string)$ob['outstanding_amount']));}
        $offset=min($offsetBudget,$offset);
        if($offset>0){
            $requestKey='earnings-offset-'.$service.'-'.$serviceId;
            $pdo->prepare("INSERT INTO ayoo_phase5_cod_remittances(rider_id,amount,method,transaction_reference,request_key,status,rider_note,admin_note,reviewed_at_utc) VALUES(?,?,?,?,?,'confirmed',?,?,UTC_TIMESTAMP(6))")
                ->execute([$riderId,ayooP5Php($offset),'earnings_offset','EARN-'.$service.'-'.$serviceId,$requestKey,'Automatic earnings offset','System-approved cash-backed net settlement']);
            $remittanceId=(int)$pdo->lastInsertId();$left=$offset;
            foreach($obligations as $ob){if($left<=0)break;$balance=ayooP5Money((string)$ob['outstanding_amount']);$used=min($left,$balance);$new=$balance-$used;
                $pdo->prepare('INSERT INTO ayoo_phase5_cod_allocations(remittance_id,obligation_id,allocated_amount) VALUES(?,?,?)')->execute([$remittanceId,(int)$ob['id'],ayooP5Php($used)]);
                $pdo->prepare('UPDATE ayoo_phase5_cod_obligations SET outstanding_amount=?,state=? WHERE id=?')->execute([ayooP5Php($new),$new===0?'settled':'partial',(int)$ob['id']]);
                ayooP5Audit($pdo,$riderId,'earnings.auto_offset',(int)$ob['id'],$remittanceId,'system',null,['amount'=>ayooP5Php($used),'service'=>$service,'service_id'=>$serviceId]);$left-=$used;
            }
            if($left!==0)throw new RuntimeException('Rider earnings offset did not fully reconcile.');
            $remaining-=$offset;
        }
    }
    // Cash-backed earnings repay already-collected COD first. Only the
    // remainder is withdrawable, and pending remittances are never funded twice.
    $split=['reserve'=>0,'cashout'=>$remaining];
    $deltas=['system:rider-earnings'=>-$amount];
    if($offset>0)$deltas['system:cod-receivable']=$offset;
    if($split['reserve']>0)$deltas[ayooWalletRiderReserveKey($riderId)]=$split['reserve'];
    if($split['cashout']>0)$deltas['user:'.$userId]=$split['cashout'];
    ayooWalletPost($pdo,$eventKey,$deltas,'Rider delivery earning with automatic COD allocation');
    return ['cod_offset'=>$offset,'reserve'=>$split['reserve'],'cashout'=>$split['cashout'],'remittance_id'=>$remittanceId];
}
function ayooWalletInit(PDO $pdo, int $userId): void
{
    ayooWalletAssertReady($pdo);
    $own=!$pdo->inTransaction(); if($own)$pdo->beginTransaction();
    try {
        $st=$pdo->prepare('SELECT id,role FROM users WHERE id=? FOR UPDATE');$st->execute([$userId]);$user=$st->fetch();if(!$user)throw new RuntimeException('Wallet account not found.');
        $pdo->prepare('INSERT IGNORE INTO ayoo_wallet_accounts(account_key,user_id) VALUES(?,?)')->execute(['user:'.$userId,$userId]);
        $st=$pdo->prepare('SELECT initialized_at FROM ayoo_wallet_accounts WHERE user_id=? FOR UPDATE');$st->execute([$userId]);
        if (!$st->fetchColumn()) {
            $opening=ayooWalletLegacyOpening($pdo,$user);
            if($opening>0){
                $deltas=['user:'.$userId=>$opening,'system:legacy'=>-$opening];
                ayooWalletPost($pdo,'opening:'.$userId,$deltas,'Opening balance from existing AYOO earnings');
            }
            $pdo->prepare('UPDATE ayoo_wallet_accounts SET initialized_at=NOW() WHERE user_id=?')->execute([$userId]);
        }
        if($user['role']==='rider'){
            $st=$pdo->prepare('SELECT id FROM riders WHERE user_id=?');$st->execute([$userId]);$riderId=(int)$st->fetchColumn();
            if($riderId>0){
                $eventKey='rider-cod-opening-allocation:'.$riderId;$st=$pdo->prepare('SELECT id FROM ayoo_wallet_events WHERE event_key=?');$st->execute([$eventKey]);
                if(!$st->fetchColumn())ayooWalletPost($pdo,$eventKey,['memo:rider-cod-opening:'.$riderId=>1,'system:memo'=>-1],'COD allocation remains rider-funded; earnings were not withheld');
                ayooWalletReleaseLegacyRiderEarningReserve($pdo,$riderId,$userId);
            }
        }
        if($own)$pdo->commit();
    } catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function ayooWalletSettle(PDO $pdo, string $service, int $id): void
{
    require_once __DIR__.'/_smart_pabili.php';
    if($service==='order'&&ayooSpIsOrder($pdo,$id)){
        if(ayooSpOperationalOrder($pdo,$id)){
            $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();
            try{ayooSpTrySettle($pdo,$id);if($own)$pdo->commit();}catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
        }
        return;
    }
    // Phase 6 TEST: legacy automatic wallet settlement must not manufacture funded cash.
    require_once __DIR__.'/_phase6_settlement.php';
    if(ayooP6Enabled()) return;
    if (!ayooWalletReady($pdo)) return;
    $table=match($service){'order'=>'orders','pharmacy'=>'pharmacy_requests','pabili'=>'pabili_requests',default=>throw new LogicException('Unknown service.')};
    $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();
    try {
        $st=$pdo->prepare("SELECT * FROM $table WHERE id=? FOR UPDATE");$st->execute([$id]);$row=$st->fetch();
        if (!$row || (int)($row['financial_livemode']??0)!==ayooFinancialLivemode()) {if($own)$pdo->commit();return;}
        $key='charge:'.$service.':'.$id; $refundKey='refund:'.$service.':'.$id;
        $st=$pdo->prepare('SELECT id FROM ayoo_wallet_events WHERE event_key=?');$st->execute([$key]);$charged=(bool)$st->fetchColumn();
        if($charged && $row['status']==='cancelled') {
            $st=$pdo->prepare('SELECT id FROM ayoo_wallet_events WHERE event_key=?');$st->execute(['settlement:'.$service.':'.$id]);
            if($st->fetchColumn())throw new RuntimeException('This completed wallet order has settled earnings. Use a reviewed financial adjustment for refunds.');
            ayooWalletInit($pdo,(int)$row['customer_id']);
            $st=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM financial_adjustments WHERE party_type='customer' AND party_id=? AND service_type=? AND transaction_id=? AND adjustment_type='refund'");$st->execute([(int)$row['customer_id'],$service,$id]);
            $cents=max(0,(int)round(((float)$row['total']-(float)$st->fetchColumn())*100));
            if($cents>0)ayooWalletPost($pdo,$refundKey,['user:'.$row['customer_id']=>$cents,'system:escrow'=>-$cents],'Cancelled order refunded to AYOO Pay');
            $pdo->prepare("UPDATE $table SET payment_status='refunded' WHERE id=?")->execute([$id]);
        }
        if($row['status']==='delivered' && $row['payment_status']==='paid') {
            $st=$pdo->prepare('SELECT transaction_id FROM ayoo_wallet_legacy_deliveries WHERE service=? AND transaction_id=?');$st->execute([$service,$id]);
            if($st->fetchColumn()){if($own)$pdo->commit();return;}
            $deltas=[];
            // COD sales are cash already collected; only digital sales credit Vendor Wallet.
            if($service!=='pabili' && $row['payment_method']!=='cod') {
                $st=$pdo->prepare('SELECT user_id FROM vendors WHERE id=?');$st->execute([(int)$row['vendor_id']]);$uid=(int)$st->fetchColumn();
                ayooWalletInit($pdo,$uid);$gross=(float)($service==='order'?$row['subtotal']:$row['quoted_subtotal']);
                $deltas['user:'.$uid]=max(0,(int)round(($gross-(float)$row['platform_commission'])*100));
            }
            if(!empty($row['rider_id'])) {
                $st=$pdo->prepare('SELECT user_id FROM riders WHERE id=?');$st->execute([(int)$row['rider_id']]);$uid=(int)$st->fetchColumn();
                ayooWalletInit($pdo,$uid);$reimbursement=$service==='pabili'&&$row['payment_method']!=='cod'?(float)($row['actual_purchase_amount']??0):0.0;
                $riderAmount=max(0,(int)round((float)$row['rider_earning']*100));
                if($riderAmount>0)ayooWalletCreditRiderSettlement($pdo,(int)$row['rider_id'],$riderAmount,$service,$id);
                $reimbursementCents=max(0,(int)round($reimbursement*100));
                if($reimbursementCents>0)$deltas['user:'.$uid]=$reimbursementCents;
            }
            if(array_sum($deltas)>0) {
                if($charged) {
                    $total=(int)round((float)$row['total']*100);
                    $earnings=array_sum($deltas);
                    $deltas['system:escrow']=-$total;
                    $deltas['system:platform']=$total-$earnings;
                } else $deltas['system:clearing']=-array_sum($deltas);
                ayooWalletPost($pdo,'settlement:'.$service.':'.$id,$deltas,'Delivery earnings · '.$service.' #'.$id);
            }
        }
        if($own)$pdo->commit();
    } catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function ayooWalletSync(PDO $pdo, int $userId): void
{
    ayooWalletInit($pdo,$userId);
    $cutover=(string)$pdo->query("SELECT meta_value FROM ayoo_wallet_meta WHERE meta_key='cutover_at'")->fetchColumn();
    foreach([['order','orders','updated_at'],['pharmacy','pharmacy_requests','delivered_at'],['pabili','pabili_requests','delivered_at']] as [$service,$table,$date]) {
        $vendorJoin=$service==='pabili'?'':"LEFT JOIN vendors v ON v.id=t.vendor_id";
        $vendorFilter=$service==='pabili'?'':' OR v.user_id=?';
        $st=$pdo->prepare("SELECT t.id FROM $table t LEFT JOIN riders r ON r.id=t.rider_id $vendorJoin WHERE t.status='delivered' AND t.payment_status='paid' AND t.financial_livemode=".ayooFinancialLivemode()." AND t.$date>=? AND (r.user_id=? $vendorFilter) ORDER BY t.id");
        $st->execute($service==='pabili'?[$cutover,$userId]:[$cutover,$userId,$userId]);
        foreach($st->fetchAll() as $row)ayooWalletSettle($pdo,$service,(int)$row['id']);
    }
}
function ayooWalletBalance(PDO $pdo, int $userId): int
{
    $st=$pdo->prepare('SELECT COALESCE(SUM(e.amount_cents),0) FROM ayoo_wallet_entries e JOIN ayoo_wallet_events ev ON ev.id=e.event_id JOIN ayoo_wallet_accounts a ON a.id=e.account_id WHERE a.user_id=? AND ev.livemode=?');
    $st->execute([$userId,ayooFinancialLivemode()]);return (int)$st->fetchColumn();
}
function ayooWalletCharge(PDO $pdo, int $userId, string $service, int $id, int $cents): void
{
    if ($cents<1) throw new RuntimeException('Wallet payment must be greater than zero.');
    ayooWalletInit($pdo,$userId);
    // Previously consented, separately recorded credit is repaid before a new
    // AYOO Pay checkout. This is the customer's existing funded wallet cash,
    // NEVER a loan against the next order and NEVER a rider deduction.
    require_once __DIR__.'/_customer_credit.php';
    ayooCustomerCreditApplyCheckout($pdo,$userId,$service,$id);
    ayooWalletPost($pdo,'charge:'.$service.':'.$id,['user:'.$userId=>-$cents,'system:escrow'=>$cents],'AYOO Pay payment · '.$service.' #'.$id);
}
function ayooWalletAdjustCharge(PDO $pdo,int $userId,int $orderId,int $difference,string $service='order'): void
{
    if($difference===0)return;
    ayooWalletPost($pdo,'payment-adjust:'.$service.':'.$orderId.':'.bin2hex(random_bytes(8)),['user:'.$userId=>-$difference,'system:escrow'=>$difference],'AYOO Pay payment adjustment · '.$service.' #'.$orderId);
}

/** Refund a cancelled paid order into the customer's AYOO Pay balance. */
function ayooWalletRefundCancelledOrder(PDO $pdo,int $orderId): void
{
    if(!ayooWalletReady($pdo))return;
    $st=$pdo->prepare('SELECT id,customer_id,status,payment_method,payment_status,total,financial_livemode FROM orders WHERE id=? FOR UPDATE');$st->execute([$orderId]);$order=$st->fetch(PDO::FETCH_ASSOC);
    if(!$order||(int)$order['financial_livemode']!==ayooFinancialLivemode()||(string)$order['status']!=='cancelled'||(string)$order['payment_status']!=='paid')return;
    $amount=max(0,(int)round((float)$order['total']*100));if($amount<1)return;
    ayooWalletInit($pdo,(int)$order['customer_id']);
    $source=(string)$order['payment_method']==='wallet'?'system:escrow':'system:refunds';
    ayooWalletPost($pdo,'refund:order:'.$orderId,['user:'.(int)$order['customer_id']=>$amount,$source=>-$amount],'Cancelled order refund credited to AYOO Pay');
    $pdo->prepare("UPDATE orders SET payment_status='refunded' WHERE id=?")->execute([$orderId]);
}
