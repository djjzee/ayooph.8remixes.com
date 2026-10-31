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
            // Use the delivered status event, never a later financial-reconciliation
            // timestamp. Same local clock convention as the Admin order history.
            'delivered_at'=>(string)($r['delivered_at']??''),
            'customer_total_cents'=>$final,
            'retail_cents'=>$actual,
            'delivery_fee_cents'=>$delivery,
            'rider_earning_cents'=>$rider,
            'tip_cents'=>$tip,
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
          'incentive_cents'=>0,'developer_share_cents'=>0,'secure_fee_cents'=>0,
          'customer_total_cents'=>0,'retail_cents'=>0,'delivery_fee_cents'=>0,
          'rider_earning_cents'=>0,'tip_cents'=>0,
          'all_rows'=>[], 'error'=>false,'limited'=>false];
    if (ayooFinancialLivemode()!==0 || !ayooSpOperationalReady($pdo)) return $out;
    try {
        $expenseSql=adminTableExists($pdo,'ayoo_phase2_operating_expenses')
            ?"(SELECT COALESCE(SUM(e.amount),0) FROM ayoo_phase2_operating_expenses e WHERE e.order_id=o.id)"
            :"0";
        $deliveredSql=adminTableExists($pdo,'order_status_history')
            ?"(SELECT MIN(h.created_at) FROM order_status_history h WHERE h.order_id=o.id AND h.status='delivered')"
            :"NULL";
        $sql="SELECT o.id,o.status,o.payment_status,o.financial_livemode,
                     COALESCE({$deliveredSql},o.updated_at) AS delivered_at,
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
            foreach(['handling_cents','rider_commission_cents','gross_cents','estimated_net_cents',
                     'incentive_cents','developer_share_cents','secure_fee_cents',
                     'customer_total_cents','retail_cents','delivery_fee_cents',
                     'rider_earning_cents','tip_cents'] as $k)
                $out[$k]+=$a[$k];
            $out['all_rows'][]=$a;
            if(count($out['rows'])<12)$out['rows'][]=$a;
        }
    }catch(Throwable $e){
        // Nonessential preview cannot take down the real Admin Dashboard.
        error_log('[AYOO TEST earnings preview] '.$e->getMessage());
        $out['error']=true;
        $out['rows']=[];$out['count']=0;$out['skipped']=0;
        $out['all_rows']=[];
        foreach(['handling_cents','rider_commission_cents','gross_cents','estimated_net_cents',
                 'incentive_cents','developer_share_cents','secure_fee_cents',
                 'customer_total_cents','retail_cents','delivery_fee_cents',
                 'rider_earning_cents','tip_cents'] as $k)$out[$k]=0;
    }
    return $out;
}

/**
 * Financial periods use order delivery timestamp (first delivered status
 * event, otherwise orders.updated_at), not the later TEST reconciliation date.
 * Date bounds are PHP Asia/Manila and end-exclusive for correct midnight cases.
 */
function adminTestEarningsPreviewPeriod(array $preview,DateTimeImmutable $from,DateTimeImmutable $to):array
{
    $period=['count'=>0,'gross_cents'=>0,'estimated_net_cents'=>0,
             'handling_cents'=>0,'rider_commission_cents'=>0,
             'incentive_cents'=>0,'developer_share_cents'=>0,'secure_fee_cents'=>0,
             'customer_total_cents'=>0,'retail_cents'=>0,'delivery_fee_cents'=>0,
             'rider_earning_cents'=>0,'tip_cents'=>0,
             'undated_count'=>0,'rows'=>[]];
    foreach($preview['all_rows']??[] as $row){
        $raw=substr((string)($row['delivered_at']??''),0,19);
        $dt=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$raw,$from->getTimezone());
        if(!$dt || $dt->format('Y-m-d H:i:s')!==$raw){
            $period['undated_count']++;
            continue;
        }
        if($dt<$from || $dt>=$to)continue;
        $period['count']++;
        $period['rows'][]=$row;
        foreach(['gross_cents','estimated_net_cents','handling_cents','rider_commission_cents',
                 'incentive_cents','developer_share_cents','secure_fee_cents',
                 'customer_total_cents','retail_cents','delivery_fee_cents',
                 'rider_earning_cents','tip_cents'] as $key)
            $period[$key]+=(int)$row[$key];
    }
    return $period;
}


/**
 * Read-only TEST pipeline. A rider completing COD is not the same thing as a
 * cleared AYOO settlement. Never post wallet funds or recognized income here.
 * Compare immutable checkout amounts to final COD to flag historical fee bugs.
 */
function adminSmartPabiliPendingPreview(PDO $pdo): array
{
    $out=['count'=>0,'valid_count'=>0,'review_count'=>0,'customer_total_cents'=>0,
          'handling_cents'=>0,'delivery_commission_cents'=>0,'potential_net_cents'=>0,
          'rows'=>[],'error'=>false,'limited'=>false];
    if(ayooFinancialLivemode()!==0 || !ayooSpOperationalReady($pdo))return $out;
    try{
        $sql="SELECT o.id,o.status,o.payment_status,o.financial_livemode,o.delivery_fee,
                     o.rider_earning,o.tip_amount,o.updated_at AS delivered_at,
                     s.estimated_cents,s.actual_cents,s.handling_cents,
                     s.original_total_cents,s.final_total_cents,
                     s.financial_state,s.developer_share_bp,s.secure_fee_cents
              FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id
              WHERE o.financial_livemode=0 AND o.status='delivered'
                AND o.payment_status='paid'
                AND s.execution_mode IN ('operational','secure_v3')
                AND s.settled_at_utc IS NULL
              ORDER BY o.id DESC LIMIT 501";
        $rows=$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $out['limited']=count($rows)>500;
        foreach(array_slice($rows,0,500) as $r){
            $out['count']++;
            $base=[
              'order_id'=>(int)$r['id'],
              'delivered_at'=>(string)$r['delivered_at'],
              'financial_state'=>(string)$r['financial_state'],
              'amount_cents'=>(int)($r['final_total_cents']??0)
            ];
            try{
                foreach(['estimated_cents','actual_cents','original_total_cents',
                    'final_total_cents','developer_share_bp','secure_fee_cents'] as $key){
                    if(!isset($r[$key])||!ctype_digit((string)$r[$key]))
                        throw new RuntimeException('Incomplete money fields');
                }
                $delivery=ayooSpCents($r['delivery_fee']);
                $tip=ayooSpCents($r['tip_amount']);
                $rider=ayooSpCents($r['rider_earning']);
                $original=(int)$r['original_total_cents'];
                $estimated=(int)$r['estimated_cents'];
                $actual=(int)$r['actual_cents'];
                $final=(int)$r['final_total_cents'];
                $handling=$original-$estimated-$delivery-$tip;
                $expected=$original+$actual-$estimated;
                if($handling<0||$final!==$expected)
                    throw new RuntimeException('Final COD differs from checkout-approved pricing');
                $allocation=ayooSpSettlementAllocation(
                    $actual,$handling,$delivery,$tip,$rider,0,(int)$r['developer_share_bp']);
                $out['valid_count']++;
                $out['customer_total_cents']+=$final;
                $out['handling_cents']+=(int)$allocation['handling_cents'];
                $out['delivery_commission_cents']+=(int)$allocation['delivery_commission_cents'];
                $net=(int)$allocation['platform_net_cents']-(int)$r['secure_fee_cents'];
                $out['potential_net_cents']+=$net;
                $base['review']=false;
                $base['handling_cents']=(int)$allocation['handling_cents'];
                $base['potential_net_cents']=$net;
            }catch(Throwable $e){
                $out['review_count']++;
                $base['review']=true;
                $base['handling_cents']=null;
                $base['potential_net_cents']=null;
            }
            $out['rows'][]=$base;
        }
    }catch(Throwable $e){
        error_log('[AYOO pending TEST earnings preview] '.$e->getMessage());
        $out=['count'=>0,'valid_count'=>0,'review_count'=>0,'customer_total_cents'=>0,
              'handling_cents'=>0,'delivery_commission_cents'=>0,'potential_net_cents'=>0,
              'rows'=>[],'error'=>true,'limited'=>false];
    }
    return $out;
}

/** Filter the read-only pending pipeline by the displayed Manila delivery date. */
function adminSmartPabiliPendingPreviewPeriod(array $preview,DateTimeImmutable $from,DateTimeImmutable $to):array
{
    $out=['count'=>0,'valid_count'=>0,'review_count'=>0,
          'customer_total_cents'=>0,'handling_cents'=>0,
          'potential_net_cents'=>0,'rows'=>[]];
    foreach($preview['rows']??[] as $row){
        $date=substr((string)($row['delivered_at']??''),0,19);
        $dt=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$date,$from->getTimezone());
        if(!$dt||$dt->format('Y-m-d H:i:s')!==$date||$dt<$from||$dt>=$to)continue;
        $out['count']++;
        $out['rows'][]=$row;
        if(!empty($row['review'])){$out['review_count']++;continue;}
        $out['valid_count']++;
        $out['customer_total_cents']+=(int)$row['amount_cents'];
        $out['handling_cents']+=(int)$row['handling_cents'];
        $out['potential_net_cents']+=(int)$row['potential_net_cents'];
    }
    return $out;
}
