<?php
declare(strict_types=1);
require_once __DIR__.'/_phase4_handover.php';
/** Batch canonical operational facts shared by BOTH clients; never owns transitions. */
function ayooVendorOrderFactsBatch(PDO $pdo,int $vendorId,array $orderIds):array {
    $ids=array_values(array_unique(array_filter(array_map('intval',$orderIds),static fn(int $id):bool=>$id>0)));
    if(!$ids)return [];
    if(count($ids)>200)throw new InvalidArgumentException('Too many orders.');
    $marks=implode(',',array_fill(0,count($ids),'?'));$params=[$vendorId,...$ids];$facts=[];
    foreach($ids as $id)$facts[$id]=['history'=>[],'handover_requested'=>false,'pickup_verified'=>false,'handover_supported'=>false,'rider_arrived'=>false];
    $q=$pdo->prepare("SELECT h.order_id,h.status,h.note,h.created_at FROM order_status_history h JOIN orders o ON o.id=h.order_id WHERE o.vendor_id=? AND o.id IN ({$marks}) ORDER BY h.id DESC");$q->execute($params);
    while($row=$q->fetch(PDO::FETCH_ASSOC)){$id=(int)$row['order_id'];$note=(string)($row['note']??'');if($row['status']==='rider_assigned'&&in_array($note,['Rider arrived at store.','Rider arrived at pickup automatically within 80 meters.'],true))$facts[$id]['rider_arrived']=true;if(count($facts[$id]['history'])<50)$facts[$id]['history'][]=['status'=>(string)$row['status'],'created_at'=>(string)$row['created_at']];}
    foreach($facts as &$fact)$fact['history']=array_reverse($fact['history']);unset($fact);
    if(ayooPhase4SchemaReady($pdo)){
        foreach($facts as &$fact)$fact['handover_supported']=true;unset($fact);
        $q=$pdo->prepare("SELECT o.id,p.handed_at,p.handed_by_user_id,p.rider_id requested_rider,o.rider_id FROM ayoo_phase4_pickup_state p JOIN orders o ON o.id=p.order_id WHERE o.vendor_id=? AND o.id IN ({$marks})");$q->execute($params);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $p){$id=(int)$p['id'];$facts[$id]['pickup_verified']=!empty($p['handed_at']);$facts[$id]['handover_requested']=!$facts[$id]['pickup_verified']&&!empty($p['handed_by_user_id'])&&(int)$p['requested_rider']===(int)$p['rider_id'];}
    }
    $exists=$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='ayoo_phase3_order_financials'")->fetchColumn();
    if((int)$exists>0){
        $q=$pdo->prepare("SELECT f.order_id,f.vendor_commission_pct,f.vendor_commission,f.vendor_net FROM ayoo_phase3_order_financials f JOIN orders o ON o.id=f.order_id AND o.vendor_id=f.vendor_id WHERE o.vendor_id=? AND o.id IN ({$marks})");$q->execute($params);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){$id=(int)$row['order_id'];$facts[$id]['vendor_commission_rate']=(float)$row['vendor_commission_pct'];$facts[$id]['vendor_commission_amount']=(float)$row['vendor_commission'];$facts[$id]['vendor_net_earnings']=(float)$row['vendor_net'];}
    }
    return $facts;
}
