<?php
declare(strict_types=1);

require_once __DIR__.'/_order_conversation.php';
require_once __DIR__.'/_customer_push.php';

/**
 * Advances GPS-owned food delivery milestones while the caller owns a transaction.
 * Manual vendor handover remains required before the rider can mark an order picked up.
 */
function ayooAutomateFoodDeliveryByGps(PDO $pdo,int $riderId,int $riderUserId,float $latitude,float $longitude,array $input):array
{
    $accuracy=filter_var($input['accuracy_meters']??null,FILTER_VALIDATE_FLOAT);
    $recordedAt=filter_var($input['recorded_at']??null,FILTER_VALIDATE_INT);
    $result=['rider_arrived_order_ids'=>[],'delivery_started_order_ids'=>[]];
    // Emulator/mock providers sometimes report the fix creation time instead of
    // the upload time. Accept a wider freshness window; the authenticated GPS
    // endpoint still writes the authoritative server timestamp on every update.
    if($accuracy===false||$accuracy<=0)$accuracy=25.0;
    if($accuracy>100||$recordedAt===false||$recordedAt<time()-300||$recordedAt>time()+60)return $result;

    $orders=$pdo->prepare("SELECT o.id,o.order_no,o.customer_id,o.vendor_id,o.status,v.latitude pickup_latitude,v.longitude pickup_longitude
        FROM orders o JOIN vendors v ON v.id=o.vendor_id
        WHERE o.rider_id=? AND o.status IN('rider_assigned','picked_up')
        ORDER BY o.id FOR UPDATE");
    $orders->execute([$riderId]);
    foreach($orders->fetchAll(PDO::FETCH_ASSOC) as $order){
        if($order['pickup_latitude']===null||$order['pickup_longitude']===null)continue;
        $orderId=(int)$order['id'];
        $distance=ayooGeoDistanceMeters($latitude,$longitude,(float)$order['pickup_latitude'],(float)$order['pickup_longitude']);

        if((string)$order['status']==='rider_assigned'&&$distance<=80.0){
            $seen=$pdo->prepare("SELECT 1 FROM order_status_history WHERE order_id=? AND status='rider_assigned' AND note IN('Rider arrived at store.','Rider arrived at pickup automatically within 80 meters.') LIMIT 1");
            $seen->execute([$orderId]);
            if(!$seen->fetchColumn()){
                $pdo->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'rider_assigned',?,'Rider arrived at pickup automatically within 80 meters.')")->execute([$orderId,$riderUserId]);
                ayooOrderRiderArrivedStoreMessage($pdo,$orderId);
            }
            $result['rider_arrived_order_ids'][]=$orderId;
            continue;
        }

        if((string)$order['status']==='picked_up'&&$distance>=20.0){
            $changed=$pdo->prepare("UPDATE orders SET status='on_the_way' WHERE id=? AND rider_id=? AND status='picked_up'");
            $changed->execute([$orderId,$riderId]);
            if($changed->rowCount()!==1)continue;
            $pdo->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'on_the_way',?,'Delivery started automatically after the rider moved 20 meters from pickup.')")->execute([$orderId,$riderUserId]);
            ayooOrderStatusSystemMessage($pdo,$orderId,'on_the_way');
            ayooPushOrderMilestone($pdo,(int)$order['customer_id'],$orderId,$riderId,'on_the_way');
            $result['delivery_started_order_ids'][]=$orderId;
        }
    }
    return $result;
}
