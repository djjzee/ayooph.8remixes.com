<?php
declare(strict_types=1);
require_once __DIR__ . '/_command_center.php';
require_once dirname(__DIR__).'/api/v1/_live_route.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$admin=requireAdminPermission('commandcenter.view');
$pdo=adminDb();

function ccRouteJson(array $payload,int $status=200):never
{
    http_response_code($status);
    echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_NUMERIC_CHECK);
    exit;
}

try{
    $service=(string)($_GET['service']??'');
    $id=(int)($_GET['id']??0);
    if(!in_array($service,['order','pabili','pharmacy'],true)||$id<1)ccRouteJson(['ok'=>false,'error'=>'Invalid live route request.'],422);

    if($service==='order'){
        $row=ccOne($pdo,"SELECT o.id,o.rider_id,o.status,r.current_latitude rider_latitude,r.current_longitude rider_longitude,
            v.latitude pickup_latitude,v.longitude pickup_longitude,o.delivery_latitude,o.delivery_longitude,
            v.business_name pickup_name,c.name customer_name
          FROM orders o JOIN riders r ON r.id=o.rider_id JOIN vendors v ON v.id=o.vendor_id JOIN users c ON c.id=o.customer_id
          WHERE o.id=? AND o.status IN('rider_assigned','picked_up','on_the_way') LIMIT 1",[$id]);
        $phase=in_array((string)($row['status']??''),['picked_up','on_the_way'],true)?'dropoff':'pickup';
    }elseif($service==='pabili'){
        $row=ccOne($pdo,"SELECT p.id,p.rider_id,p.status,r.current_latitude rider_latitude,r.current_longitude rider_longitude,
            p.pickup_latitude,p.pickup_longitude,p.delivery_latitude,p.delivery_longitude,
            p.buy_from pickup_name,c.name customer_name
          FROM pabili_requests p JOIN riders r ON r.id=p.rider_id JOIN users c ON c.id=p.customer_id
          WHERE p.id=? AND p.status IN('rider_assigned','arrived_at_shop','purchased','on_the_way') LIMIT 1",[$id]);
        $phase=in_array((string)($row['status']??''),['purchased','on_the_way'],true)?'dropoff':'pickup';
    }else{
        $row=ccOne($pdo,"SELECT p.id,p.rider_id,p.status,r.current_latitude rider_latitude,r.current_longitude rider_longitude,
            v.latitude pickup_latitude,v.longitude pickup_longitude,p.delivery_latitude,p.delivery_longitude,
            v.business_name pickup_name,c.name customer_name
          FROM pharmacy_requests p JOIN riders r ON r.id=p.rider_id JOIN vendors v ON v.id=p.vendor_id JOIN users c ON c.id=p.customer_id
          WHERE p.id=? AND p.status IN('rider_assigned','arrived_at_pharmacy','picked_up','on_the_way') LIMIT 1",[$id]);
        $phase=in_array((string)($row['status']??''),['picked_up','on_the_way'],true)?'dropoff':'pickup';
    }
    if(!$row)ccRouteJson(['ok'=>false,'error'=>'This booking is no longer an active rider route.'],409);

    $jobs=ccActiveJobMap($pdo);$riderId=(int)$row['rider_id'];$job=$jobs[$riderId]??null;
    if(!$job||(string)$job['service_type']!==$service||(int)$job['id']!==$id)ccRouteJson(['ok'=>false,'error'=>'This is not the rider current active booking.'],409);

    $route=ayooSharedLiveRoute($pdo,$service,$id,$riderId);
    ccRouteJson(['ok'=>true,'route'=>$route]);
}catch(Throwable $e){
    ccRouteJson(['ok'=>false,'error'=>'Unable to build the live motorcycle route.'],500);
}
