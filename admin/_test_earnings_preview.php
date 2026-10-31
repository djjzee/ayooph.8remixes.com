<?php
declare(strict_types=1);

/**
 * Display-only TEST simulation. Never creates settlement_json, wallet events,
 * spendable funds, or recognized income. The real posted ledger stays separate.
 * Returns NULL for incomplete/inconsistent source data, not a fabricated zero.
 */
function adminTestEarningsPreviewRow(array $r): ?array
{
    if ((int)($r['financial_livemode']??-1)!==0
        || ($r['financial_state']??'')!=='test_reconciled'
        || ($r['status']??'')!=='delivered'
        || ($r['payment_status']??'')!=='paid'
        || !empty($r['settlement_json'])) return null;

    foreach (['id','actual_cents','handling_cents','final_total_cents',
              'developer_share_bp','secure_fee_cents'] as $field) {
        if (!isset($r[$field]) || !ctype_digit((string)$r[$field])) return null;
    }
    foreach (['delivery_fee','rider_earning','tip_amount','pickup_expense'] as $field) {
        if (!isset($r[$field]) || !is_numeric($r[$field])) return null;
    }

    try {
        $actual=(int)$r['actual_cents'];
        $handling=(int)$r['handling_cents'];
        $final=(int)$r['final_total_cents'];
        $delivery=ayooSpCents($r['delivery_fee']);
        $rider=ayooSpCents($r['rider_earning']);
        $tip=ayooSpCents($r['tip_amount']);
        $incentive=ayooSpCents($r['pickup_expense']);
        $secureFee=(int)$r['secure_fee_cents'];
        if ($final<1 || $actual+$handling+$delivery+$tip!==$final) return null;
        $a=ayooSpSettlementAllocation(
            $actual,$handling,$delivery,$tip,$rider,$incentive,
            (int)$r['developer_share_bp']
        );
        return [
            'order_id'=>(int)$r['id'],
            'handling_cents'=>$a['handling_cents'],
            'rider_commission_cents'=>$a['delivery_commission_cents'],
            'gross_cents'=>$a['ayoo_gross_cents'],
            'estimated_net_cents'=>$a['platform_net_cents']-$secureFee,
            'incentive_cents'=>$a['pickup_expense_cents'],
            'developer_share_cents'=>$a['developer_share_cents'],
            'secure_fee_cents'=>$secureFee,
        ];
    } catch (Throwable $e) {
        return null;
    }
}

/** Read-only TEST-mode simulation forecast, never the cash-backed ledger. */
function adminTestEarningsPreview(PDO $pdo): array
{
    $out=['rows'=>[], 'count'=>0, 'skipped'=>0,'handling_cents'=>0,
          'rider_commission_cents'=>0,'gross_cents'=>0,'estimated_net_cents'=>0,
          'error'=>false,'limited'=>false];
    if (ayooFinancialLivemode()!==0 || !ayooSpOperationalReady($pdo)) return $out;
    try {
        $expenseSql=adminTableExists($pdo,'ayoo_phase2_operating_expenses')
            ?"(SELECT COALESCE(SUM(e.amount),0) FROM ayoo_phase2_operating_expenses e WHERE e.order_id=o.id)"
            :"0";
        $sql="SELECT o.id,o.status,o.payment_status,o.financial_livemode,
                     o.delivery_fee,o.rider_earning,o.tip_amount,
                     s.financial_state,s.settlement_json,s.actual_cents,
                     s.handling_cents,s.final_total_cents,s.developer_share_bp,
                     s.secure_fee_cents,{$expenseSql} AS pickup_expense
                FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id
                WHERE o.financial_livemode=0 AND o.status='delivered'
                  AND o.payment_status='paid' AND s.financial_state='test_reconciled'
                  AND s.settled_at_utc IS NOT NULL
                  AND s.execution_mode IN ('operational','secure_v3')
                  AND NOT EXISTS(
                    SELECT 1 FROM ayoo_wallet_events ev
                    WHERE ev.livemode=0 AND ev.event_key IN(
                      CONCAT('sp:v3:settlement:',o.id),
                      CONCAT('sp:settlement:',o.id)
                    )
                  )
                ORDER BY o.id DESC LIMIT 501";
        $q=$pdo->query($sql);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        $out['limited']=count($rows)>500;
        foreach(array_slice($rows,0,500) as $r){
            $a=adminTestEarningsPreviewRow($r);
            if($a===null){$out['skipped']++;continue;}
            $out['count']++;
            foreach(['handling_cents','rider_commission_cents','gross_cents','estimated_net_cents'] as $k)
                $out[$k]+=$a[$k];
            if(count($out['rows'])<12)$out['rows'][]=$a;
        }
    }catch(Throwable $e){
        // Nonessential preview cannot take down the real Admin Dashboard.
        error_log('[AYOO TEST earnings preview] '.$e->getMessage());
        $out['error']=true;
        $out['rows']=[];$out['count']=0;$out['skipped']=0;
        foreach(['handling_cents','rider_commission_cents','gross_cents','estimated_net_cents'] as $k)$out[$k]=0;
    }
    return $out;
}
