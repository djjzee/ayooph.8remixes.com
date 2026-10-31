<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_financial_mode.php';
require_once dirname(__DIR__).'/api/v1/_smart_pabili.php';
require_once __DIR__.'/_financial_allocation.php';

/** Revenue-only totals for lightweight dashboard cards. */
function adminFinancialSummary(PDO $pdo,string $from,string $to):array
{
    $summary=[
        'customer_paid'=>0.0,'customer_cod'=>0.0,'customer_ewallet'=>0.0,'customer_fee'=>0.0,
        'vendor_gross'=>0.0,'vendor_commission'=>0.0,'vendor_net'=>0.0,
        'rider_gross'=>0.0,'rider_commission'=>0.0,'rider_net'=>0.0,'ayoo_revenue'=>0.0,
    ];
    if(adminTableExists($pdo,'ayoo_phase3_order_financials')){
        $q=$pdo->prepare("SELECT
            COALESCE(SUM(f.customer_total),0) customer_paid,
            COALESCE(SUM(CASE WHEN o.payment_method='cod' THEN f.customer_total ELSE 0 END),0) customer_cod,
            COALESCE(SUM(CASE WHEN o.payment_method<>'cod' THEN f.customer_total ELSE 0 END),0) customer_ewallet,
            COALESCE(SUM(f.platform_fee),0) customer_fee,
            COALESCE(SUM(f.merchandise_subtotal),0) vendor_gross,
            COALESCE(SUM(f.vendor_commission),0) vendor_commission,
            COALESCE(SUM(f.vendor_net),0) vendor_net,
            COALESCE(SUM(f.delivery_fee),0) rider_gross,
            COALESCE(SUM(f.rider_commission),0) rider_commission,
            COALESCE(SUM(f.rider_base_earning),0) rider_net,
            COALESCE(SUM(f.ayoo_gross_revenue),0) ayoo_revenue
          FROM ayoo_phase3_order_financials f JOIN orders o ON o.id=f.order_id
          WHERE ".ayooFinancialModePredicate('o')." AND ".ayooSpPartnerPredicate($pdo,'o')." AND o.status='delivered' AND o.payment_status='paid' AND o.updated_at BETWEEN ? AND ?");
        $q->execute([$from,$to]);$summary=array_map('floatval',$q->fetch(PDO::FETCH_ASSOC)?:$summary);
    }
    // Older and manually-created orders may be valid, paid and delivered without a
    // Phase 3 snapshot. Include only those missing snapshots so nothing is counted twice.
    $hasOrderSnapshots=adminTableExists($pdo,'ayoo_phase3_order_financials');
    $snapshotJoin=$hasOrderSnapshots?' LEFT JOIN ayoo_phase3_order_financials legacy_f ON legacy_f.order_id=o.id ':'';
    $snapshotFilter=$hasOrderSnapshots?' AND legacy_f.order_id IS NULL ':'';
    $q=$pdo->prepare("SELECT
        COALESCE(SUM(o.total),0) customer_paid,
        COALESCE(SUM(CASE WHEN o.payment_method='cod' THEN o.total ELSE 0 END),0) customer_cod,
        COALESCE(SUM(CASE WHEN o.payment_method<>'cod' THEN o.total ELSE 0 END),0) customer_ewallet,
        COALESCE(SUM(GREATEST(o.total+o.discount_amount-o.subtotal-o.delivery_fee-o.tip_amount,0)),0) customer_fee,
        COALESCE(SUM(o.subtotal),0) vendor_gross,
        COALESCE(SUM(o.platform_commission),0) vendor_commission,
        COALESCE(SUM(o.subtotal-o.platform_commission),0) vendor_net,
        COALESCE(SUM(o.delivery_fee),0) rider_gross,
        COALESCE(SUM(GREATEST(o.delivery_fee-GREATEST(o.rider_earning-o.tip_amount,0),0)),0) rider_commission,
        COALESCE(SUM(GREATEST(o.rider_earning-o.tip_amount,0)),0) rider_net
      FROM orders o $snapshotJoin
      WHERE ".ayooFinancialModePredicate('o')." AND ".ayooSpPartnerPredicate($pdo,'o')." AND o.status='delivered' AND o.payment_status='paid' $snapshotFilter AND o.updated_at BETWEEN ? AND ?");
    $q->execute([$from,$to]);$legacy=$q->fetch(PDO::FETCH_ASSOC)?:[];
    foreach($legacy as $key=>$value)$summary[$key]=(float)($summary[$key]??0)+(float)$value;
    foreach([
        ['pabili_requests','p','COALESCE(p.actual_purchase_amount,p.estimated_budget)','p.delivered_at',false],
        ['pharmacy_requests','p','COALESCE(p.quoted_subtotal,0)','p.delivered_at',true],
    ] as [$table,$a,$goods,$dateColumn,$hasVendor]){
        if(!adminTableExists($pdo,$table))continue;
        $q=$pdo->prepare("SELECT
          COALESCE(SUM($a.total),0) customer_paid,
          COALESCE(SUM(CASE WHEN $a.payment_method='cod' THEN $a.total ELSE 0 END),0) customer_cod,
          COALESCE(SUM(CASE WHEN $a.payment_method<>'cod' THEN $a.total ELSE 0 END),0) customer_ewallet,
          COALESCE(SUM(GREATEST($a.total+$a.discount_amount-$goods-$a.delivery_fee,0)),0) customer_fee,
          COALESCE(SUM($a.delivery_fee),0) rider_gross,
          COALESCE(SUM(GREATEST($a.delivery_fee-$a.rider_earning,0)),0) rider_commission,
          COALESCE(SUM($a.rider_earning),0) rider_net,
          COALESCE(SUM($a.platform_commission+GREATEST($a.delivery_fee-$a.rider_earning,0)+GREATEST($a.total+$a.discount_amount-$goods-$a.delivery_fee,0)),0) ayoo_revenue".
          ($hasVendor?",COALESCE(SUM($goods),0) vendor_gross,COALESCE(SUM($a.platform_commission),0) vendor_commission,COALESCE(SUM($goods-$a.platform_commission),0) vendor_net":"").
          " FROM $table $a WHERE ".ayooFinancialModePredicate($a)." AND $a.status='delivered' AND $a.payment_status='paid' AND $dateColumn BETWEEN ? AND ?");
        $q->execute([$from,$to]);$extra=$q->fetch(PDO::FETCH_ASSOC)?:[];
        foreach($extra as $key=>$value)$summary[$key]=(float)($summary[$key]??0)+(float)$value;
    }
    $summary['unverified_smart_pabili_settlements']=0;
    if(ayooSpOperationalReady($pdo)){
        $q=$pdo->prepare("SELECT o.payment_method,o.delivery_fee,s.final_total_cents,s.settlement_json,s.financial_state FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE ".ayooFinancialModePredicate('o')." AND s.execution_mode IN ('operational','secure_v3') AND s.settled_at_utc BETWEEN ? AND ?");$q->execute([$from,$to]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
            // TEST shopping simulations are workflow demonstrations, not financially
            // posted earnings. Show them only in the separate TEST preview panel.
            if(ayooFinancialLivemode()===0 && $row['financial_state']==='test_reconciled')continue;
            $a=adminDecodeSettlementAllocation($row['settlement_json']);if($a===null){$summary['unverified_smart_pabili_settlements']++;continue;}$summary['customer_paid']+=(int)$row['final_total_cents']/100;$summary[$row['payment_method']==='cod'?'customer_cod':'customer_ewallet']+=(int)$row['final_total_cents']/100;$summary['customer_fee']+=(int)$a['handling_cents']/100;$summary['rider_gross']+=(float)$row['delivery_fee'];$summary['rider_commission']+=(int)$a['delivery_commission_cents']/100;$summary['rider_net']+=((int)$a['rider_earning_cents']-(int)$a['tip_cents']-(int)$a['pickup_expense_cents'])/100;}
    }
    // Dashboard total must reconcile exactly to the three displayed AYOO income sources.
    $summary['ayoo_revenue']=$summary['vendor_commission']+$summary['rider_commission']+$summary['customer_fee'];
    return $summary;
}

/** Dashboard management view: recorded platform income less recorded deductions. */
function adminDashboardFinancePeriod(PDO $pdo,string $from,string $to):array
{
    $income=adminFinancialSummary($pdo,$from,$to);
    $discounts=0.0;
    foreach([
        ['orders','o.updated_at'],['pabili_requests','o.delivered_at'],['pharmacy_requests','o.delivered_at'],
    ] as [$table,$dateColumn]){
        if(!adminTableExists($pdo,$table))continue;
        $q=$pdo->prepare("SELECT COALESCE(SUM(o.discount_amount),0) FROM {$table} o WHERE ".ayooFinancialModePredicate('o')." AND o.status='delivered' AND o.payment_status='paid' AND {$dateColumn} BETWEEN ? AND ?");
        $q->execute([$from,$to]);$discounts+=(float)$q->fetchColumn();
    }
    $pickup=0.0;
    if(adminTableExists($pdo,'ayoo_phase2_operating_expenses')){
        $q=$pdo->prepare("SELECT COALESCE(SUM(e.amount),0) FROM ayoo_phase2_operating_expenses e JOIN orders o ON o.id=e.order_id WHERE ".ayooFinancialModePredicate('o')." AND ".ayooSpPartnerPredicate($pdo,'o')." AND o.status='delivered' AND o.payment_status='paid' AND o.updated_at BETWEEN ? AND ?");
        $q->execute([$from,$to]);$pickup=(float)$q->fetchColumn();
    }
    $refunds=$credits=$recoveries=0.0;
    if(adminTableExists($pdo,'financial_adjustments')){
        $q=$pdo->prepare("SELECT
          COALESCE(SUM(CASE WHEN adjustment_type='refund' THEN amount ELSE 0 END),0) refunds,
          COALESCE(SUM(CASE WHEN adjustment_type='credit' THEN amount ELSE 0 END),0) credits,
          COALESCE(SUM(CASE WHEN adjustment_type IN('debit','fee_adjustment') THEN amount ELSE 0 END),0) recoveries
          FROM financial_adjustments WHERE livemode=? AND created_at BETWEEN ? AND ?");
        $q->execute([ayooFinancialLivemode(),$from,$to]);$a=$q->fetch(PDO::FETCH_ASSOC)?:[];
        $refunds=(float)($a['refunds']??0);$credits=(float)($a['credits']??0);$recoveries=(float)($a['recoveries']??0);
    }
    $developerShare=0.0;$disbursementFees=0.0;
    if(ayooSpOperationalReady($pdo)){
        $q=$pdo->prepare('SELECT s.settlement_json FROM ayoo_sp_orders s JOIN orders o ON o.id=s.order_id WHERE o.financial_livemode=? AND s.settled_at_utc BETWEEN ? AND ?');$q->execute([ayooFinancialLivemode(),$from,$to]);
        foreach($q->fetchAll(PDO::FETCH_COLUMN) as $json){$a=adminDecodeSettlementAllocation($json);if($a===null)continue;$pickup+=(int)$a['pickup_expense_cents']/100;$developerShare+=(int)$a['developer_share_cents']/100;$disbursementFees+=(int)($a['disbursement_fee_cents']??0)/100;}
    }
    $gross=(float)$income['ayoo_revenue'];
    $deductions=$refunds+$credits+$discounts+$pickup+$developerShare+$disbursementFees;
    return $income+[
        'gross_income'=>$gross,'refunds'=>$refunds,'manual_credits'=>$credits,'discounts'=>$discounts,
        'disbursement_fees'=>$disbursementFees,'pickup_incentives'=>$pickup,'developer_share'=>$developerShare,'recoveries'=>$recoveries,'deductions'=>$deductions,
        'net_income'=>$gross+$recoveries-$deductions,
    ];
}

/** Read-only financial view built from immutable order snapshots where available. */
function adminFinancialFlow(PDO $pdo,string $from,string $to):array
{
    $zero=[
        'customer_paid'=>0.0,'customer_cod'=>0.0,'customer_ewallet'=>0.0,'customer_fee'=>0.0,
        'vendor_gross'=>0.0,'vendor_commission'=>0.0,'vendor_net'=>0.0,
        'rider_gross'=>0.0,'rider_commission'=>0.0,'rider_net'=>0.0,'ayoo_revenue'=>0.0,
    ];
    $result=['summary'=>$zero,'vendors'=>[],'riders'=>[],'due_vendors'=>[],'recent_payouts'=>[],
        'settlement_ready'=>false,'automatic_enabled'=>false,'cutoff_hour'=>11,'minimum_payout'=>0.0];

    if(adminTableExists($pdo,'ayoo_phase3_order_financials')){
        $q=$pdo->prepare("SELECT
            COALESCE(SUM(f.customer_total),0) customer_paid,
            COALESCE(SUM(CASE WHEN o.payment_method='cod' THEN f.customer_total ELSE 0 END),0) customer_cod,
            COALESCE(SUM(CASE WHEN o.payment_method<>'cod' THEN f.customer_total ELSE 0 END),0) customer_ewallet,
            COALESCE(SUM(f.platform_fee),0) customer_fee,
            COALESCE(SUM(f.merchandise_subtotal),0) vendor_gross,
            COALESCE(SUM(f.vendor_commission),0) vendor_commission,
            COALESCE(SUM(f.vendor_net),0) vendor_net,
            COALESCE(SUM(f.delivery_fee),0) rider_gross,
            COALESCE(SUM(f.rider_commission),0) rider_commission,
            COALESCE(SUM(f.rider_base_earning),0) rider_net,
            COALESCE(SUM(f.ayoo_gross_revenue),0) ayoo_revenue
          FROM ayoo_phase3_order_financials f JOIN orders o ON o.id=f.order_id
          WHERE ".ayooFinancialModePredicate('o')." AND ".ayooSpPartnerPredicate($pdo,'o')." AND o.status='delivered' AND o.payment_status='paid' AND o.updated_at BETWEEN ? AND ?");
        $q->execute([$from,$to]);$result['summary']=array_map('floatval',$q->fetch(PDO::FETCH_ASSOC)?:$zero);

        $q=$pdo->prepare("SELECT v.id,v.business_name,COUNT(x.tx_id) transactions,
            COALESCE(SUM(x.gross),0) gross,COALESCE(SUM(x.commission),0) commission,COALESCE(SUM(x.net),0) net
          FROM vendors v JOIN (
            SELECT CONCAT('o-',o.id) tx_id,f.vendor_id,f.merchandise_subtotal gross,f.vendor_commission commission,f.vendor_net net
            FROM ayoo_phase3_order_financials f JOIN orders o ON o.id=f.order_id
            WHERE ".ayooFinancialModePredicate('o')." AND ".ayooSpPartnerPredicate($pdo,'o')." AND o.status='delivered' AND o.payment_status='paid' AND o.updated_at BETWEEN ? AND ?
            UNION ALL
            SELECT CONCAT('rx-',p.id),p.vendor_id,COALESCE(p.quoted_subtotal,0),p.platform_commission,COALESCE(p.quoted_subtotal,0)-p.platform_commission
            FROM pharmacy_requests p WHERE ".ayooFinancialModePredicate('p')." AND p.status='delivered' AND p.payment_status='paid' AND p.delivered_at BETWEEN ? AND ?
          ) x ON x.vendor_id=v.id GROUP BY v.id,v.business_name ORDER BY net DESC LIMIT 50");
        $q->execute([$from,$to,$from,$to]);$result['vendors']=$q->fetchAll(PDO::FETCH_ASSOC);

        $q=$pdo->prepare("SELECT r.id,u.name,COUNT(x.tx_id) deliveries,
            COALESCE(SUM(x.gross),0) gross,COALESCE(SUM(x.commission),0) commission,COALESCE(SUM(x.net),0) net
          FROM riders r JOIN users u ON u.id=r.user_id JOIN (
            SELECT CONCAT('o-',o.id) tx_id,o.rider_id,f.delivery_fee gross,f.rider_commission commission,f.rider_base_earning net
            FROM ayoo_phase3_order_financials f JOIN orders o ON o.id=f.order_id
            WHERE ".ayooFinancialModePredicate('o')." AND ".ayooSpPartnerPredicate($pdo,'o')." AND o.status='delivered' AND o.payment_status='paid' AND o.rider_id IS NOT NULL AND o.updated_at BETWEEN ? AND ?
            UNION ALL
            SELECT CONCAT('pb-',p.id),p.rider_id,p.delivery_fee,GREATEST(p.delivery_fee-p.rider_earning,0),p.rider_earning
            FROM pabili_requests p WHERE ".ayooFinancialModePredicate('p')." AND p.status='delivered' AND p.payment_status='paid' AND p.rider_id IS NOT NULL AND p.delivered_at BETWEEN ? AND ?
            UNION ALL
            SELECT CONCAT('rx-',p.id),p.rider_id,p.delivery_fee,GREATEST(p.delivery_fee-p.rider_earning,0),p.rider_earning
            FROM pharmacy_requests p WHERE ".ayooFinancialModePredicate('p')." AND p.status='delivered' AND p.payment_status='paid' AND p.rider_id IS NOT NULL AND p.delivered_at BETWEEN ? AND ?
          ) x ON x.rider_id=r.id GROUP BY r.id,u.name ORDER BY net DESC LIMIT 50");
        $q->execute([$from,$to,$from,$to,$from,$to]);$result['riders']=$q->fetchAll(PDO::FETCH_ASSOC);
    }

    // Pabili and Pharmacy still use their service snapshots. Add them without replacing
    // the immutable regular-order totals above.
    foreach([
        ['pabili_requests','p','COALESCE(p.actual_purchase_amount,p.estimated_budget)','p.delivered_at',false],
        ['pharmacy_requests','p','COALESCE(p.quoted_subtotal,0)','p.delivered_at',true],
    ] as [$table,$a,$goods,$dateColumn,$hasVendor]){
        if(!adminTableExists($pdo,$table))continue;
        $q=$pdo->prepare("SELECT
          COALESCE(SUM($a.total),0) customer_paid,
          COALESCE(SUM(CASE WHEN $a.payment_method='cod' THEN $a.total ELSE 0 END),0) customer_cod,
          COALESCE(SUM(CASE WHEN $a.payment_method<>'cod' THEN $a.total ELSE 0 END),0) customer_ewallet,
          COALESCE(SUM(GREATEST($a.total+$a.discount_amount-$goods-$a.delivery_fee,0)),0) customer_fee,
          COALESCE(SUM($a.delivery_fee),0) rider_gross,
          COALESCE(SUM(GREATEST($a.delivery_fee-$a.rider_earning,0)),0) rider_commission,
          COALESCE(SUM($a.rider_earning),0) rider_net,
          COALESCE(SUM($a.platform_commission+GREATEST($a.delivery_fee-$a.rider_earning,0)+GREATEST($a.total+$a.discount_amount-$goods-$a.delivery_fee,0)),0) ayoo_revenue".
          ($hasVendor?",COALESCE(SUM($goods),0) vendor_gross,COALESCE(SUM($a.platform_commission),0) vendor_commission,COALESCE(SUM($goods-$a.platform_commission),0) vendor_net":"").
          " FROM $table $a WHERE ".ayooFinancialModePredicate($a)." AND $a.status='delivered' AND $a.payment_status='paid' AND $dateColumn BETWEEN ? AND ?");
        $q->execute([$from,$to]);$extra=$q->fetch(PDO::FETCH_ASSOC)?:[];
        foreach($extra as $key=>$value)$result['summary'][$key]=(float)($result['summary'][$key]??0)+(float)$value;
    }
    // Keep reports and dashboard on the same reconciled summary, including safe
    // legacy-order fallback when immutable snapshots are absent.
    $result['summary']=adminFinancialSummary($pdo,$from,$to);
    if(ayooSpOperationalReady($pdo)){
        $q=$pdo->prepare('SELECT r.id,u.name,o.delivery_fee,s.settlement_json FROM ayoo_sp_orders s JOIN orders o ON o.id=s.order_id JOIN riders r ON r.id=o.rider_id JOIN users u ON u.id=r.user_id WHERE o.financial_livemode=? AND s.settled_at_utc BETWEEN ? AND ?');$q->execute([ayooFinancialLivemode(),$from,$to]);$riders=[];
        foreach($result['riders'] as $r)$riders[(int)$r['id']]=$r;
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){$id=(int)$row['id'];$a=adminDecodeSettlementAllocation($row['settlement_json']);if($a===null)continue;$riders[$id]??=['id'=>$id,'name'=>$row['name'],'deliveries'=>0,'gross'=>0,'commission'=>0,'net'=>0];$riders[$id]['deliveries']++;$riders[$id]['gross']+=(float)$row['delivery_fee'];$riders[$id]['commission']+=(int)$a['delivery_commission_cents']/100;$riders[$id]['net']+=((int)$a['rider_earning_cents']-(int)$a['tip_cents']-(int)$a['pickup_expense_cents'])/100;}
        $result['riders']=array_values($riders);usort($result['riders'],static fn($a,$b)=>(float)$b['net']<=>(float)$a['net']);
    }

    if(adminTableExists($pdo,'ayoo_phase1_financial_settings')){
        $q=$pdo->query("SELECT setting_key,default_value FROM ayoo_phase1_financial_settings WHERE setting_key IN ('automatic_real_money_payout','vendor_payout_cutoff_hour','vendor_min_payout_php')");
        $settings=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row)$settings[$row['setting_key']]=$row['default_value'];
        $result['automatic_enabled']=($settings['automatic_real_money_payout']??'0')==='1';
        $result['cutoff_hour']=max(0,min(23,(int)($settings['vendor_payout_cutoff_hour']??11)));
        $result['minimum_payout']=(float)($settings['vendor_min_payout_php']??0);
    }

    $result['settlement_ready']=adminTableExists($pdo,'ayoo_phase6_settlements')
        && adminTableExists($pdo,'ayoo_phase6_payout_batches')
        && adminTableExists($pdo,'ayoo_vendor_payout_accounts');
    if($result['settlement_ready']){
        $result['due_vendors']=$pdo->query("SELECT v.id vendor_id,v.business_name,
            COUNT(s.id) settlement_count,COALESCE(SUM(s.net_amount),0) amount,
            a.id payout_account_id,a.provider,a.institution_name,a.account_name,
            CASE WHEN a.account_number IS NULL THEN NULL ELSE RIGHT(a.account_number,4) END account_last4,
            CASE WHEN a.status='verified' THEN 1 ELSE 0 END account_verified
          FROM ayoo_phase6_settlements s JOIN vendors v ON v.id=s.party_id
          LEFT JOIN ayoo_vendor_payout_accounts a ON a.vendor_id=v.id
          WHERE s.livemode=".ayooFinancialLivemode()." AND s.party_type='vendor' AND s.status='eligible' AND s.eligible_at_utc<=UTC_TIMESTAMP(6)
          GROUP BY v.id,v.business_name,a.id,a.provider,a.institution_name,a.account_name,a.account_number,a.status
          ORDER BY amount DESC")->fetchAll(PDO::FETCH_ASSOC);
        $result['recent_payouts']=$pdo->query("SELECT b.id,b.reference,b.amount,b.status,b.provider_error,b.requested_at_utc,b.confirmed_at_utc,v.business_name
          FROM ayoo_phase6_payout_batches b JOIN vendors v ON v.id=b.party_id
          WHERE b.livemode=".ayooFinancialLivemode()." AND b.party_type='vendor' ORDER BY b.id DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
    }
    return $result;
}

function adminPayoutHourLabel(int $hour):string
{
    $hour=max(0,min(23,$hour));
    return ($hour===0?12:($hour>12?$hour-12:$hour)).':00 '.($hour<12?'AM':'PM');
}
