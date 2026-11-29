<?php
declare(strict_types=1);

/**
 * Rider-funded store purchases for secure Smart Pabili V3.
 *
 * A declaration is NOT a verified merchant payment or automatic payout. It
 * freezes all other purchase methods and allows camera evidence to be captured.
 * Finance separately reviews the receipt and records an external reimbursement.
 * All values are integer centavos; ledger postings are idempotent and balanced.
 */

function ayooSpCashReady(PDO $pdo): bool {
    try {
        return (bool)$pdo->query("SHOW TABLES LIKE 'ayoo_sp_rider_cash_advances'")->fetchColumn();
    } catch (Throwable $e) { return false; }
}

/** Admin-only, outside an open transaction: DDL would implicitly commit MySQL. */
function ayooSpCashInstall(PDO $pdo): void {
    if ($pdo->inTransaction()) throw new LogicException('Install cash schema outside a transaction.');
    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS ayoo_sp_rider_cash_advances (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  rider_id BIGINT UNSIGNED NOT NULL,
  livemode TINYINT UNSIGNED NOT NULL,
  amount_cents BIGINT UNSIGNED NOT NULL,
  request_key VARCHAR(100) NOT NULL,
  status ENUM('declared','approved','rejected','reimbursed') NOT NULL DEFAULT 'declared',
  declared_at_utc DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  reviewed_at_utc DATETIME(6) DEFAULT NULL,
  reviewed_by BIGINT UNSIGNED DEFAULT NULL,
  review_note VARCHAR(1000) DEFAULT NULL,
  reimbursed_at_utc DATETIME(6) DEFAULT NULL,
  reimbursed_by BIGINT UNSIGNED DEFAULT NULL,
  reimbursement_reference VARCHAR(160) DEFAULT NULL,
  reimbursement_note VARCHAR(1000) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cash_advance_order (order_id),
  UNIQUE KEY uq_cash_advance_request (request_key),
  UNIQUE KEY uq_cash_advance_reimbursement (reimbursement_reference),
  KEY idx_cash_advance_rider (rider_id,livemode,status),
  KEY idx_cash_advance_status (livemode,status,declared_at_utc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
}

function ayooSpCashClaimRow(PDO $pdo,int $order,bool $lock=false): ?array {
    if (!ayooSpCashReady($pdo)) return null;
    $q=$pdo->prepare('SELECT * FROM ayoo_sp_rider_cash_advances WHERE order_id=?'.($lock?' FOR UPDATE':''));
    $q->execute([$order]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

function ayooSpCashClaimed(PDO $pdo,int $order): bool {
    return ayooSpCashClaimRow($pdo,$order)!==null;
}

/** Personal e-wallet transfers happen outside AYOO. A unique provider reference
 * identifies a declaration, not a verified payment or a company disbursement. */
function ayooSpPersonalWalletKey(string $provider,string $reference):string {
    $provider=strtolower(trim($provider));$reference=strtoupper(trim($reference));
    if(!in_array($provider,['gcash','maya'],true)||!preg_match('/^[A-Z0-9-]{8,64}$/D',$reference))throw new RuntimeException('Enter the genuine GCash or Maya transaction reference (8–64 characters).');
    return 'personal_'.$provider.'_'.$reference;
}
function ayooSpPersonalWalletSource(array $claim):string {
    foreach(['gcash','maya'] as $provider)if(str_starts_with((string)($claim['request_key']??''),'personal_'.$provider.'_'))return 'personal_'.$provider;
    return 'rider_cash';
}
function ayooSpPersonalWalletEnabled(PDO $pdo):bool {
    require_once __DIR__.'/_pricing.php';
    return ayooSpCashReady($pdo)&&ayooSettingFloat($pdo,'master_personal_ewallet_enabled',0)>=0.5;
}
/** External rider wallet declarations follow the existing personal cash route.
 * This does not authorize an outgoing provider transfer or mark a payment verified. */
function ayooSpPersonalWalletOrderEligible(array $o):bool {
    if((int)($o['financial_livemode']??-1)!==1||($o['status']??'')!=='rider_assigned')return false;
    if(ayooSpV3LiveCashCodOrder($o))return true;
    return in_array((string)($o['payment_method']??''),['wallet','gcash','maya','shopeepay','qrph','card','bpi','ubp'],true)
        && ($o['payment_status']??'')==='paid'
        && !empty($o['prepaid_verified_at_utc'])
        && trim((string)($o['prepaid_provider_reference']??''))!=='';
}
/** Rider explicitly confirms cash has ALREADY been handed to the cashier. */
function ayooSpCashDeclare(PDO $pdo,int $order,int $actor,string $device,string $requestKey,string $personalProvider='',string $paymentReference=''): array {
    if (!$pdo->inTransaction()) throw new LogicException('Cash declaration requires locked order transaction.');
    if (!ayooSpCashReady($pdo)) throw new RuntimeException('cash_advance_not_enabled: Ask AYOO Finance to install Cash Advance from Secure Pabili Admin.');
    if (!preg_match('/^[A-Za-z0-9_-]{16,100}$/D',$requestKey)) throw new RuntimeException('A persistent cash-payment request key is required.');
    $o=ayooSpV3Context($pdo,$order,$actor,$device,true,true);
    if($personalProvider!==''){
        if(!ayooSpPersonalWalletOrderEligible($o)||!ayooSpPersonalWalletEnabled($pdo))throw new RuntimeException('Personal e-wallet declarations are not enabled for this order.');
        $requestKey=ayooSpPersonalWalletKey($personalProvider,$paymentReference);
    }elseif(str_starts_with(strtolower($requestKey),'personal_'))throw new RuntimeException('Reserved payment reference prefix.');
    if ($o['status']!=='rider_assigned') throw new RuntimeException('Cash store payment is only available before pickup.');
    $already=ayooSpCashClaimRow($pdo,$order,true);
    if ($already) {
        if (hash_equals((string)$already['request_key'],$requestKey)
            && (int)$already['rider_id']===(int)$o['rider_id']) return ayooSpCashPublicRow($already);
        throw new RuntimeException('cash_advance_locked: This order already has a cash declaration. Ask Finance to review it.');
    }
    $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_attempts WHERE order_id=? AND status NOT IN('failed','blocked') LIMIT 1 FOR UPDATE");
    $q->execute([$order]);
    if ($q->fetchColumn()) throw new RuntimeException('qr_payment_hold: An outgoing QR payment may already have been sent. Resolve its provider status first; never double pay.');
    if (ayooSpV2PaidByFloat($pdo,$order)) throw new RuntimeException('purchase_float_paid: AYOO Purchase Float already paid this store.');
    $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_incidents WHERE order_id=? AND status<>'closed' LIMIT 1");
    $q->execute([$order]);
    if ($q->fetchColumn()) throw new RuntimeException('Finance incident hold prevents cash payment.');
    $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_requests WHERE order_id=? AND status='pending' LIMIT 1");
    $q->execute([$order]);
    if ($q->fetchColumn()) throw new RuntimeException('Resolve pending customer decisions before paying the cashier.');
    // Rider-funded cash works at any store on the assigned Smart Pabili order:
    // approved merchant, ordinary unregistered branch, or pending enrollment.
    // ayoo_sp_v3_stores enrollment/recipient verification is exclusively for
    // company-funded QR payouts, not for a rider's out-of-pocket purchase.
    // The assigned rider, verified customer payment, GPS/device, incident,
    // approved quote, cashier amount, daily cap and proof checks above/below
    // remain mandatory. Never bypass QR merchant checks for outgoing funds.

    $cash=ayooSpV2Cashier($pdo,$order);
    if (!$cash || (int)$cash['amount_cents']<1)
        throw new RuntimeException('Save the actual cashier total and prepare the purchase before selecting cash.');
    $amount=(int)$cash['amount_cents'];
    $items=$pdo->prepare('SELECT * FROM ayoo_sp_items WHERE order_id=?');
    $items->execute([$order]);
    if (ayooSpV2Actual($pdo,$order,$items->fetchAll(PDO::FETCH_ASSOC))!==$amount)
        throw new RuntimeException('Cashier amount does not equal the approved shopping items.');

    $total=$amount+ayooSpV2CheckoutHandling($o,$o)
        +ayooSpCents($o['delivery_fee'])+ayooSpCents($o['tip_amount']);
    if ($o['purchase_authorized_total_cents']===null || $total>(int)$o['purchase_authorized_total_cents'])
        throw new RuntimeException('customer_approval_required: Prepare the final authorized cashier total before cash payment.');
    // Do not let a COD rider spend cash that the customer's final total cannot
    // reimburse together with their already promised delivery earning.
    if($o['payment_method']==='cod')
        ayooSpCashCodSplit($total,$amount,ayooSpCents($o['rider_earning']??'0'));
    $cap=max(10000,min(1000000,(int)ayooEnv('AYOO_RIDER_CASH_ADVANCE_MAX_CENTS','300000')));
    if ($amount>$cap) throw new RuntimeException('Cash advance exceeds the pilot single-purchase limit. Use QR or contact AYOO Finance.');
    $dailyCap=max($cap,(int)ayooEnv('AYOO_RIDER_CASH_ADVANCE_DAILY_CAP_CENTS','600000'));
    $q=$pdo->prepare("SELECT COALESCE(SUM(amount_cents),0) FROM ayoo_sp_rider_cash_advances WHERE rider_id=? AND livemode=? AND status<>'rejected' AND declared_at_utc>=UTC_DATE()");
    $q->execute([(int)$o['rider_id'],ayooFinancialLivemode()]);
    if ((int)$q->fetchColumn()+$amount>$dailyCap)
        throw new RuntimeException('Daily personal cash advance limit reached; contact AYOO Finance.');

    $pdo->prepare("INSERT INTO ayoo_sp_rider_cash_advances(order_id,rider_id,livemode,amount_cents,request_key,status) VALUES(?,?,?,?,?,'declared')")
        ->execute([$order,(int)$o['rider_id'],ayooFinancialLivemode(),$amount,$requestKey]);
    // Cash paid by the rider needs NO outgoing AYOO QR transfer. Release the
    // still-held purchase-fund reservation (no money moved), otherwise company
    // Purchase Fund capacity stays falsely reserved for this order.
    $pdo->prepare("UPDATE ayoo_sp_v3_reservations SET state='released',updated_at_utc=UTC_TIMESTAMP(6) WHERE order_id=? AND state='held'")
        ->execute([$order]);
    // An unconsumed authorization must never be confirmed after cash was declared.
    $pdo->prepare("UPDATE ayoo_sp_v3_authorizations SET state='revoked' WHERE order_id=? AND state='authorized'")
        ->execute([$order]);
    $pdo->prepare("UPDATE ayoo_sp_orders SET secure_state='RIDER_CASH_DECLARED',updated_at_utc=UTC_TIMESTAMP(6) WHERE order_id=?")
        ->execute([$order]);
    return ayooSpCashPublicRow((array)ayooSpCashClaimRow($pdo,$order));
}

function ayooSpCashPublicRow(array $r): array {
    return [
      'id'=>(int)$r['id'],'amount_cents'=>(int)$r['amount_cents'],
      'status'=>(string)$r['status'],'source'=>'rider_cash','funding_source'=>ayooSpPersonalWalletSource($r),
      'declared_at_utc'=>(string)$r['declared_at_utc'],
      'reviewed_at_utc'=>$r['reviewed_at_utc'],
      'reimbursed_at_utc'=>$r['reimbursed_at_utc'],
      'reimbursement_due'=>in_array((string)$r['status'],['declared','approved'],true),
      'not_earnings'=>true,
      'simulated'=>(int)$r['livemode']===0,
    ];
}

/**
 * Pure integer-centavo split for a personally-funded store and customer COD.
 * No AYOO payout is owed for the retail or rider earnings already kept in cash.
 */
function ayooSpCashCodSplit(int $customerCod,int $retail,int $riderEarning):array {
    if(min($customerCod,$retail,$riderEarning)<0||$retail+$riderEarning>$customerCod)
        throw new InvalidArgumentException('Cash COD breakdown is unbalanced.');
    return [
        'customer_cod_cents'=>$customerCod,
        'retail_retained_cents'=>$retail,
        'rider_cash_earnings_cents'=>$riderEarning,
        'ayoo_net_remittance_cents'=>$customerCod-$retail-$riderEarning
    ];
}

/**
 * Cash-to-cash settlement: physically collected customer COD covers the same
 * rider-paid retail amount and cash-retained rider earning. There is NO external
 * AYOO reimbursement or rider wallet credit. Only remaining AYOO net COD is due.
 * This runs in the exact same transaction as the rider's COD RECEIVED action.
 */
function ayooSpCashApplyCodOffset(PDO $pdo,int $order,int $rider,int $actor,int $collectedCents):void {
    if(!$pdo->inTransaction())throw new LogicException('Cash COD offset requires the delivery transaction.');
    $cash=ayooSpCashClaimRow($pdo,$order,true);
    if(!$cash)return; // QR/Float deliveries stay unchanged.
    if((int)$cash['rider_id']!==$rider||$cash['status']==='rejected')
        throw new RuntimeException('Cash advance claim is disputed or belongs to another rider.');
    $reference='COD-RETAINED-'.$order;
    if($cash['status']==='reimbursed'){
        if((string)$cash['reimbursement_reference']===$reference)return;
        throw new RuntimeException('The store advance has already been reimbursed externally. Contact Finance.');
    }
    if($cash['status']!=='declared')
        throw new RuntimeException('Cash advance has an existing Finance settlement. Contact Finance.');
    $q=$pdo->prepare("SELECT o.payment_method,o.fulfillment_mode,o.rider_earning,o.rider_id,
        s.actual_cents,s.final_total_cents,s.state
        FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id
        WHERE o.id=? FOR UPDATE");
    $q->execute([$order]);$o=$q->fetch(PDO::FETCH_ASSOC)?:[];
    if(($o['payment_method']??'')!=='cod'||($o['fulfillment_mode']??'')!=='smart_pabili'
       ||(int)($o['rider_id']??0)!==$rider)
        throw new RuntimeException('Rider own-cash COD offset is only allowed for assigned Smart Pabili COD orders.');
    $retail=(int)$cash['amount_cents'];
    $final=(int)($o['final_total_cents']??0);
    $riderEarning=ayooSpCents($o['rider_earning']??'0');
    if(!in_array((string)($o['state']??''),['purchase_completed','completed'],true)
       ||$retail!==(int)($o['actual_cents']??-1)||$final<1
       ||$retail+$riderEarning>$final||$collectedCents!==$final)
        throw new RuntimeException('Retail cost, earned cash, and exact customer COD must balance before a cash offset.');
    if(!ayooSpV3HasProof($pdo,$order,'receipt')
       ||!ayooSpV3HasProof($pdo,$order,'pickup_items')
       ||!ayooSpV3HasProof($pdo,$order,'dropoff_package'))
        throw new RuntimeException('Receipt and both package camera photos are required for cash COD recovery.');
    $split=ayooSpCashCodSplit($final,$retail,$riderEarning);
    $net=$split['ayoo_net_remittance_cents'];
    $q=$pdo->prepare("SELECT state,approved_amount,outstanding_amount FROM ayoo_phase5_cod_obligations
        WHERE service='order' AND service_id=? AND rider_id=? FOR UPDATE");
    $q->execute([$order,$rider]);$ob=$q->fetch(PDO::FETCH_ASSOC)?:[];
    if(($ob['state']??'')!=='collected'
       ||ayooP5Money($ob['approved_amount']??0)!==$final
       ||ayooP5Money($ob['outstanding_amount']??0)!==$net)
        throw new RuntimeException('Rider COD obligation does not match the net AYOO commission.');
    $pdo->prepare("UPDATE ayoo_sp_rider_cash_advances
        SET status='reimbursed',reimbursed_at_utc=UTC_TIMESTAMP(6),
            reimbursement_reference=?,reimbursement_note=?
        WHERE id=? AND status='declared'")
       ->execute([$reference,'Recovered personally from the customer COD cash; no AYOO payout and no rider wallet credit.',(int)$cash['id']]);
    // This journal is an expense/contra-recovery MEMO: neither AYOO cash
    // balance nor the rider's wallet is credited. Do not post cash-out.
    ayooWalletPost($pdo,'sp:cash:cod-retained:'.$order,[
       'system:sp_retail_expense'=>$retail,
       'system:sp_customer_cod_retail_retained'=>-$retail
    ],'Rider recovered personal store purchase from customer COD; external reimbursement not required');
    ayooP5Audit($pdo,$rider,'cod.cash_purchase_offset',null,null,'rider',$actor,[
       'order_id'=>$order,'retail_kept'=>ayooP5Php($retail),
       'rider_earning_kept'=>ayooP5Php($riderEarning),
       'ayoo_net_to_remit'=>ayooP5Php($net),'external_payout'=>false
    ]);
}

/** Only confirmed net COD remittances unblock this cash-to-cash order settlement. */
function ayooSpCashCodRemittanceReady(PDO $pdo,array $o):bool {
    if(($o['payment_method']??'')!=='cod'||(int)($o['rider_id']??0)<1
       ||($o['status']??'')!=='delivered'||empty($o['rider_cod_confirmed_at_utc']))return false;
    $id=(int)($o['id']??0);$cash=ayooSpCashClaimRow($pdo,$id);
    if(!$cash||$cash['status']!=='reimbursed'
       ||(string)$cash['reimbursement_reference']!=='COD-RETAINED-'.$id)return false;
    $retail=(int)$cash['amount_cents'];$final=(int)($o['final_total_cents']??0);
    $earnings=ayooSpCents($o['rider_earning']??'0');
    if($final<1||$retail!==(int)($o['actual_cents']??-1))return false;
    try{$net=ayooSpCashCodSplit($final,$retail,$earnings)['ayoo_net_remittance_cents'];}
    catch(InvalidArgumentException $e){return false;}
    $q=$pdo->prepare("SELECT id,state,approved_amount,outstanding_amount FROM ayoo_phase5_cod_obligations
        WHERE service='order' AND service_id=? AND rider_id=?");
    $q->execute([$id,(int)$o['rider_id']]);$ob=$q->fetch(PDO::FETCH_ASSOC)?:[];
    if(($ob['state']??'')!=='settled'
       ||ayooP5Money($ob['outstanding_amount']??'0')!==0
       ||ayooP5Money($ob['approved_amount']??'0')!==$final)return false;
    $q=$pdo->prepare("SELECT COALESCE(SUM(a.allocated_amount),0)
       FROM ayoo_phase5_cod_allocations a
       JOIN ayoo_phase5_cod_remittances r ON r.id=a.remittance_id
       WHERE a.obligation_id=? AND r.rider_id=? AND r.status='confirmed'");
    $q->execute([(int)$ob['id'],(int)$o['rider_id']]);
    return ayooP5Money($q->fetchColumn()?:'0')===$net;
}

/**
 * After a gateway or manually verified COD remittance commits, reconcile only
 * the cash-funded COD orders whose net obligations that receipt cleared.
 * Never undo a verified remittance if an individual receipt is under review.
 */
function ayooSpCashAfterVerifiedCodRemittance(PDO $pdo,int $remittanceId):void {
    if($remittanceId<1||$pdo->inTransaction()||!ayooSpCashReady($pdo))return;
    try{
        $q=$pdo->prepare("SELECT DISTINCT b.service_id
            FROM ayoo_phase5_cod_allocations a
            JOIN ayoo_phase5_cod_obligations b ON b.id=a.obligation_id
            JOIN ayoo_phase5_cod_remittances r ON r.id=a.remittance_id
            JOIN ayoo_sp_rider_cash_advances c ON c.order_id=b.service_id AND c.rider_id=b.rider_id
            WHERE a.remittance_id=? AND b.service='order' AND r.status='confirmed'
              AND c.livemode=? AND c.status='reimbursed'
              AND c.reimbursement_reference=CONCAT('COD-RETAINED-',b.service_id)");
        $q->execute([$remittanceId,ayooFinancialLivemode()]);
        $ids=$q->fetchAll(PDO::FETCH_COLUMN);
    }catch(Throwable $e){error_log('[AYOO cash COD remittance lookup] '.$e->getMessage());return;}
    require_once __DIR__.'/_smart_pabili.php';
    foreach($ids as $id){
        try {
            $pdo->beginTransaction();
            if(ayooSpV3Order($pdo,(int)$id))ayooSpV3Settle($pdo,(int)$id);
            $pdo->commit();
        }catch(Throwable $e){
            if($pdo->inTransaction())$pdo->rollBack();
            error_log('[AYOO cash COD settlement order #'.(int)$id.'] '.$e->getMessage());
        }
    }
}

/** Admin Finance verifies photos/amount; another Finance actor records actual external payout. */
function ayooSpCashFinanceDecision(PDO $pdo,int $claimId,int $actor,string $decision,string $note,string $reference=''):void {
    if (!$pdo->inTransaction()||!ayooSpV3Finance($pdo,$actor))
        throw new RuntimeException('finance_review_required: Authorized Finance approval required.');
    $note=trim($note);
    if (mb_strlen($note)<12 || mb_strlen($note)>1000)
        throw new RuntimeException('Record what you verified (at least 12 characters).');
    if (!in_array($decision,['approve','reject','reimburse'],true)) throw new RuntimeException('Unsupported cash advance decision.');
    if (!ayooSpCashReady($pdo)) throw new RuntimeException('Cash advance ledger is not installed.');
    $q=$pdo->prepare('SELECT c.*,o.status order_status,s.actual_cents FROM ayoo_sp_rider_cash_advances c JOIN orders o ON o.id=c.order_id JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE c.id=? AND c.livemode=? FOR UPDATE');
    $q->execute([$claimId,ayooFinancialLivemode()]);
    $c=$q->fetch(PDO::FETCH_ASSOC);
    if (!$c) throw new RuntimeException('Cash advance record not found in this payment mode.');
    $id=(int)$c['order_id'];$amount=(int)$c['amount_cents'];
    if ($decision==='reject') {
        if ($c['status']!=='declared') throw new RuntimeException('Only an unapproved cash claim can be rejected.');
        $pdo->prepare("UPDATE ayoo_sp_rider_cash_advances SET status='rejected',reviewed_by=?,reviewed_at_utc=UTC_TIMESTAMP(6),review_note=? WHERE id=?")
            ->execute([$actor,$note,$claimId]);
        ayooSpV3Incident($pdo,$id,$actor,'rider_cash_disputed','Rider cash advance denied. Investigate possible merchant payment and recovery. '.$note);
        return;
    }
    if ($decision==='approve') {
        if ($c['status']!=='declared') throw new RuntimeException('Only a declared cash claim can be approved.');
        if ($c['order_status']!=='delivered') throw new RuntimeException('Finish verified delivery before cash advance approval.');
        if ((int)$c['actual_cents']!==$amount) throw new RuntimeException('Final receipt and rider cash declaration differ.');
        foreach (['receipt','pickup_items','dropoff_package'] as $kind) {
            if (!ayooSpV3HasProof($pdo,$id,$kind,true))
                throw new RuntimeException('Finance must review all three camera proofs before approving reimbursement.');
        }
        $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_incidents WHERE order_id=? AND status<>'closed' LIMIT 1");
        $q->execute([$id]);if ($q->fetchColumn()) throw new RuntimeException('Resolve active Finance incidents first.');
        // A payable is a LIABILITY, not spendable AYOO Pay, rider earnings or COD capacity.
        ayooWalletPost($pdo,'sp:cash:payable:'.$id,[
            'system:sp_rider_cash_advance_payable'=>-$amount,
            'system:sp_retail_expense'=>$amount
        ],'Finance verified rider-funded store purchase, order #'.$id);
        $pdo->prepare("UPDATE ayoo_sp_rider_cash_advances SET status='approved',reviewed_by=?,reviewed_at_utc=UTC_TIMESTAMP(6),review_note=? WHERE id=?")
            ->execute([$actor,$note,$claimId]);
        return;
    }
    if ($c['status']!=='approved'||(int)$c['reviewed_by']===$actor)
        throw new RuntimeException('A different Finance reviewer must verify the actual external reimbursement.');
    if ($c['order_status']!=='delivered') throw new RuntimeException('Cannot reimburse an undelivered order without independent recovery review.');
    $reference=trim($reference);
    if (mb_strlen($reference)<8||mb_strlen($reference)>160)
        throw new RuntimeException('Enter an authentic verified bank/GCash payout transaction reference.');
    // This is a Finance-attested external transfer, NOT an automatic PayMongo disbursement.
    ayooWalletPost($pdo,'sp:cash:reimbursement:'.$id,[
       'system:sp_rider_cash_advance_payable'=>$amount,
       'system:sp_purchase_fund_cash'=>-$amount
    ],'Verified external cash advance reimbursement #'.$id.' · '.$reference);
    $pdo->prepare("UPDATE ayoo_sp_rider_cash_advances SET status='reimbursed',reimbursed_by=?,reimbursed_at_utc=UTC_TIMESTAMP(6),reimbursement_reference=?,reimbursement_note=? WHERE id=?")
        ->execute([$actor,$reference,$note,$claimId]);
}

/** Read-only per-rider advances; never include in withdrawable earnings. */
function ayooSpCashFinanceSummary(PDO $pdo,int $rider):array {
    $empty=['pending_cents'=>0,'approved_cents'=>0,'reimbursed_cents'=>0,'cod_offset_cents'=>0,'rows'=>[]];
    if (!ayooSpCashReady($pdo)) return $empty;
    $q=$pdo->prepare("SELECT c.id,c.order_id,c.amount_cents,c.status,c.reimbursement_reference,c.declared_at_utc,c.reimbursed_at_utc FROM ayoo_sp_rider_cash_advances c WHERE c.rider_id=? AND c.livemode=? ORDER BY c.id DESC LIMIT 25");
    $q->execute([$rider,ayooFinancialLivemode()]);
    $rows=$q->fetchAll(PDO::FETCH_ASSOC);
    $q=$pdo->prepare("SELECT status,COALESCE(SUM(amount_cents),0) amount FROM ayoo_sp_rider_cash_advances WHERE rider_id=? AND livemode=? GROUP BY status");
    $q->execute([$rider,ayooFinancialLivemode()]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $amount=(int)$r['amount'];
        if ($r['status']==='declared') $empty['pending_cents']+=$amount;
        elseif ($r['status']==='approved') $empty['approved_cents']+=$amount;
        elseif ($r['status']==='reimbursed') $empty['reimbursed_cents']+=$amount;
    }
    // COD-retained cash is not an AYOO reimbursement or outgoing bank transfer.
    // Show it separately even if the rider has >25 historic advances.
    $q=$pdo->prepare("SELECT COALESCE(SUM(amount_cents),0) FROM ayoo_sp_rider_cash_advances WHERE rider_id=? AND livemode=? AND status='reimbursed' AND reimbursement_reference LIKE 'COD-RETAINED-%'");
    $q->execute([$rider,ayooFinancialLivemode()]);
    $empty['cod_offset_cents']=(int)$q->fetchColumn();
    $empty['reimbursed_cents']=max(0,$empty['reimbursed_cents']-$empty['cod_offset_cents']);
    $empty['rows']=array_map(static fn($r)=>[
        'id'=>(int)$r['id'],'order_id'=>(int)$r['order_id'],
        'amount_cents'=>(int)$r['amount_cents'],
        'status'=>($r['status']==='reimbursed'&&str_starts_with((string)($r['reimbursement_reference']??''),'COD-RETAINED-'))?'cod_offset':(string)$r['status'],
        'declared_at_utc'=>(string)$r['declared_at_utc'],
        'reimbursed_at_utc'=>$r['reimbursed_at_utc']
    ],$rows);
    return $empty;
}
