<?php
declare(strict_types=1);
require_once __DIR__.'/_smart_pabili.php';
/** Read-only reporting on existing order/item snapshots; NOT an accounting ledger. */
function ayooVendorReportRange(array $input,?DateTimeImmutable $now=null):array {
    $zone=new DateTimeZone('Asia/Manila');$today=($now??new DateTimeImmutable('now',$zone))->setTimezone($zone)->setTime(0,0);
    $period=(string)($input['period']??'7');
    $end=$today->modify('+1 day');
    if($period==='custom'){
        $parse=static function(string $value)use($zone):DateTimeImmutable{$d=DateTimeImmutable::createFromFormat('!Y-m-d',$value,$zone);if(!$d||$d->format('Y-m-d')!==$value)throw new InvalidArgumentException('Use valid YYYY-MM-DD dates.');return $d;};
        $start=$parse((string)($input['from']??''));$end=$parse((string)($input['to']??''))->modify('+1 day');
    }else{$start=match($period){'today'=>$today,'7'=>$today->modify('-6 days'),'30'=>$today->modify('-29 days'),'year'=>$today->setDate((int)$today->format('Y'),1,1),default=>throw new InvalidArgumentException('Invalid reporting period.')};}
    if($end<=$start||$end->getTimestamp()-$start->getTimestamp()>366*86400)throw new InvalidArgumentException('Choose an ordered range of up to 366 days.');
    return ['period'=>$period,'from'=>$start->format('Y-m-d'),'to'=>$end->modify('-1 day')->format('Y-m-d'),'start'=>$start->getTimestamp(),'end'=>$end->getTimestamp(),'timezone'=>'Asia/Manila'];
}
function ayooVendorReportHasTable(PDO $pdo,string $table):bool {
    $q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$q->execute([$table]);return (int)$q->fetchColumn()>0;
}
function ayooVendorSalesReport(PDO $pdo,int $vendorId,array $input):array {
    if($vendorId<=0)throw new InvalidArgumentException('Vendor required.');
    $range=ayooVendorReportRange($input);$zone=new DateTimeZone($range['timezone']);
    $hasSnapshot=ayooVendorReportHasTable($pdo,'ayoo_phase3_order_financials');
    $join=$hasSnapshot?' LEFT JOIN ayoo_phase3_order_financials f ON f.order_id=o.id AND f.vendor_id=o.vendor_id ':'';
    $commission=$hasSnapshot?'COALESCE(f.vendor_commission,o.platform_commission)':'o.platform_commission';
    $net=$hasSnapshot?'COALESCE(f.vendor_net,o.subtotal-o.platform_commission)':'(o.subtotal-o.platform_commission)';
    $trash=ayooVendorReportHasTable($pdo,'deleted_data')?" AND NOT EXISTS(SELECT 1 FROM deleted_data dd WHERE dd.entity_type='order' AND dd.entity_id=o.id)":'';
    $completed='COALESCE(h.completed_at,o.updated_at)';
    $base=" FROM orders o LEFT JOIN (SELECT order_id,MAX(created_at) completed_at FROM order_status_history WHERE status='delivered' GROUP BY order_id) h ON h.order_id=o.id {$join} WHERE ".ayooSpPartnerPredicate($pdo)." AND o.vendor_id=? AND o.status='delivered' AND UNIX_TIMESTAMP({$completed})>=? AND UNIX_TIMESTAMP({$completed})<? {$trash}";
    $params=[$vendorId,$range['start'],$range['end']];
    $q=$pdo->prepare("SELECT o.id,o.order_no,o.subtotal,{$commission} commission,{$net} estimated_net,o.payment_method,o.payment_status,UNIX_TIMESTAMP({$completed}) completed_epoch {$base} ORDER BY {$completed} DESC,o.id DESC");$q->execute($params);
    $gross=0;$fees=0;$estimated=0;$count=0;$recent=[];$days=[];
    $day=(new DateTimeImmutable('@'.$range['start']))->setTimezone($zone);$last=(new DateTimeImmutable('@'.$range['end']))->setTimezone($zone);
    for(;$day<$last;$day=$day->modify('+1 day'))$days[$day->format('Y-m-d')]=['date'=>$day->format('Y-m-d'),'gross_cents'=>0,'orders'=>0];
    while($row=$q->fetch(PDO::FETCH_ASSOC)){
        $g=(int)round((float)$row['subtotal']*100);$c=(int)round((float)$row['commission']*100);$n=(int)round((float)$row['estimated_net']*100);
        $gross+=$g;$fees+=$c;$estimated+=$n;$count++;
        $at=(new DateTimeImmutable('@'.(int)$row['completed_epoch']))->setTimezone($zone);$key=$at->format('Y-m-d');
        $days[$key]['gross_cents']+=$g;$days[$key]['orders']++;
        if(count($recent)<100)$recent[]=['order_no'=>(string)$row['order_no'],'gross_cents'=>$g,'commission_cents'=>$c,'estimated_net_cents'=>$n,'payment_method'=>(string)$row['payment_method'],'payment_status'=>(string)$row['payment_status'],'completed_at'=>$at->format(DateTimeInterface::ATOM)];
    }
    $items=$pdo->prepare("SELECT oi.product_id,oi.item_name,SUM(oi.quantity) units,SUM(oi.line_total) gross FROM order_items oi JOIN orders o ON o.id=oi.order_id LEFT JOIN (SELECT order_id,MAX(created_at) completed_at FROM order_status_history WHERE status='delivered' GROUP BY order_id) h ON h.order_id=o.id WHERE o.vendor_id=? AND o.status='delivered' AND UNIX_TIMESTAMP({$completed})>=? AND UNIX_TIMESTAMP({$completed})<? {$trash} GROUP BY oi.product_id,oi.item_name ORDER BY units DESC,gross DESC,oi.item_name LIMIT 10");$items->execute($params);$best=[];
    foreach($items->fetchAll(PDO::FETCH_ASSOC) as $row)$best[]=['name'=>(string)$row['item_name'],'units'=>(int)$row['units'],'gross_cents'=>(int)round((float)$row['gross']*100)];
    return ['range'=>array_intersect_key($range,array_flip(['period','from','to','timezone'])),'summary'=>['gross_cents'=>$gross,'completed_orders'=>$count,'commission_cents'=>$fees,'estimated_net_cents'=>$estimated,'average_order_cents'=>$count?(int)round($gross/$count):0],'daily'=>array_values($days),'best_sellers'=>$best,'history'=>$recent,'history_limit'=>100,'basis'=>'Delivered product orders; commission uses frozen snapshot when present. Estimated net excludes ledger adjustments/refunds and is not available payout. Pharmacy prescription quotes are excluded. Existing AYOO Pay/settlement remains authoritative.'];
}
