<?php
declare(strict_types=1);

/** Follow-up orders keep separate accounting records but share one physical delivery. */
function ayooDeliveryMergeReady(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $ready=(bool)$pdo->query("SHOW COLUMNS FROM orders LIKE 'delivery_parent_order_id'")->fetch();
    } catch (Throwable $e) {
        $ready=false;
    }
    return $ready;
}

function ayooDeliveryMergeFind(
    PDO $pdo,
    int $customerId,
    int $vendorId,
    string $paymentMethod,
    ?float $latitude,
    ?float $longitude,
    bool $lock=false
): ?array {
    if (!ayooDeliveryMergeReady($pdo) || $latitude===null || $longitude===null) return null;
    $sql="SELECT id,status,rider_id,payment_method,delivery_latitude,delivery_longitude
          FROM orders
          WHERE customer_id=? AND vendor_id=? AND payment_method=?
            AND fulfillment_method='delivery'
            AND delivery_parent_order_id IS NULL
            AND status IN ('ready_for_pickup','rider_assigned')
            AND ABS(delivery_latitude-?)<=0.001 AND ABS(delivery_longitude-?)<=0.001
          ORDER BY FIELD(status,'rider_assigned','ready_for_pickup'),id DESC LIMIT 1";
    if ($lock) $sql.=' FOR UPDATE';
    $stmt=$pdo->prepare($sql);
    $stmt->execute([$customerId,$vendorId,$paymentMethod,$latitude,$longitude]);
    $row=$stmt->fetch(PDO::FETCH_ASSOC);
    return $row?:null;
}

function ayooDeliveryMergeAttach(PDO $pdo,int $orderId,?int $parentId): void
{
    if (!ayooDeliveryMergeReady($pdo) || !$parentId || $parentId===$orderId) return;
    $pdo->prepare('UPDATE orders SET delivery_parent_order_id=? WHERE id=? AND delivery_parent_order_id IS NULL')
        ->execute([$parentId,$orderId]);
}

function ayooDeliveryMergeRiderIds(PDO $pdo,int $leaderId): array
{
    if (!ayooDeliveryMergeReady($pdo)) return [$leaderId];
    $stmt=$pdo->prepare("SELECT id FROM orders
        WHERE (id=? OR delivery_parent_order_id=?)
          AND status IN ('ready_for_pickup','rider_assigned','picked_up','on_the_way','delivered')
          AND ".ayooTrashPredicate($pdo,'order','orders')."
        ORDER BY id");
    $stmt->execute([$leaderId,$leaderId]);
    $ids=array_map('intval',$stmt->fetchAll(PDO::FETCH_COLUMN));
    return $ids?:[$leaderId];
}

function ayooDeliveryMergeAggregateRow(PDO $pdo,array $row): array
{
    $leaderId=(int)($row['id']??0);
    if ($leaderId<1 || !ayooDeliveryMergeReady($pdo) || !empty($row['delivery_parent_order_id'])) return $row;
    $ids=ayooDeliveryMergeRiderIds($pdo,$leaderId);
    if (count($ids)<2) {
        $row['merged_order_count']=1;
        $row['merged_order_ids']=$ids;
        $row['cod_collect_amount']=((string)($row['payment_method']??'')==='cod')?(float)($row['total']??0):0.0;
        return $row;
    }
    $marks=implode(',',array_fill(0,count($ids),'?'));
    $stmt=$pdo->prepare("SELECT COALESCE(SUM(subtotal),0) subtotal,COALESCE(SUM(delivery_fee),0) delivery_fee,
        COALESCE(SUM(tip_amount),0) tip_amount,COALESCE(SUM(rider_earning),0) rider_earning,
        COALESCE(SUM(total),0) total,
        COALESCE(SUM(CASE WHEN payment_method='cod' THEN total ELSE 0 END),0) cod_collect_amount,
        COUNT(DISTINCT payment_method) payment_method_count
        FROM orders WHERE id IN ($marks)");
    $stmt->execute($ids);$sum=$stmt->fetch(PDO::FETCH_ASSOC)?:[];
    foreach(['subtotal','delivery_fee','tip_amount','rider_earning','total'] as $key)$row[$key]=(float)($sum[$key]??$row[$key]??0);
    $row['cod_collect_amount']=(float)($sum['cod_collect_amount']??0);
    $row['payment_method']=(int)($sum['payment_method_count']??1)>1?'mixed':(string)($row['payment_method']??'');
    $row['merged_order_count']=count($ids);
    $row['merged_order_ids']=$ids;
    return $row;
}

function ayooDeliveryMergeItems(PDO $pdo,int $leaderId): array
{
    require_once __DIR__.'/_catalog.php';
    $ids=ayooDeliveryMergeRiderIds($pdo,$leaderId);
    $marks=implode(',',array_fill(0,count($ids),'?'));
    $extra=ayooCatalogReady($pdo)?',oi.variant_id,oi.configuration_signature,oi.configuration_summary,oi.configuration_snapshot,oi.quantity_decimal,oi.unit_price_minor,oi.line_total_minor':'';
    $stmt=$pdo->prepare("SELECT oi.product_id,oi.item_name,oi.unit_price,oi.quantity,oi.line_total{$extra},p.image_url
        FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id
        WHERE oi.order_id IN ($marks) ORDER BY oi.order_id,oi.id");
    $stmt->execute($ids);$items=[];
    foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $item)$items[]=array_merge([
        'product_id'=>$item['product_id']!==null?(int)$item['product_id']:null,
        'name'=>(string)$item['item_name'],'unit_price'=>(float)$item['unit_price'],
        'quantity'=>(int)$item['quantity'],'line_total'=>(float)$item['line_total'],
        'image_url'=>$item['image_url']!==null?(string)$item['image_url']:null,
    ],ayooCatalogOrderItemPayload($item));
    return $items;
}

function ayooDeliveryMergeAssignReadyChildren(PDO $pdo,int $leaderId,int $riderId,int $actorUserId): array
{
    if (!ayooDeliveryMergeReady($pdo)) return [];
    $stmt=$pdo->prepare("SELECT id,payment_method,total FROM orders
        WHERE delivery_parent_order_id=? AND status='ready_for_pickup' AND rider_id IS NULL FOR UPDATE");
    $stmt->execute([$leaderId]);$children=$stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach($children as $child){
        $childId=(int)$child['id'];
        if(function_exists('ayooP5Enabled') && ayooP5Enabled() && (string)$child['payment_method']==='cod')
            ayooP5Reserve($pdo,'order',$childId,$riderId,$child['total'],$actorUserId);
        $pdo->prepare("UPDATE orders SET rider_id=?,status='rider_assigned' WHERE id=? AND status='ready_for_pickup' AND rider_id IS NULL")
            ->execute([$riderId,$childId]);
        $pdo->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'rider_assigned',?,'Follow-up order merged into the active same-store delivery.')")
            ->execute([$childId,$actorUserId]);
    }
    return array_map(static fn($row)=>(int)$row['id'],$children);
}

