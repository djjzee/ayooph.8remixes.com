<?php
declare(strict_types=1);
require_once __DIR__ . '/_stage2.php';
require_once dirname(__DIR__).'/api/v1/_vendor_visibility.php';
require_once dirname(__DIR__).'/api/v1/_store_organizer_dispatch.php';
require_once __DIR__ . '/_map_live_entities.php';
require_once __DIR__ . '/_trash.php';
require_once dirname(__DIR__).'/api/v1/_phase2_delivery.php';
require_once dirname(__DIR__).'/api/v1/_order_display.php';

function ccRows(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function ccOne(PDO $pdo, string $sql, array $params = []): array
{
    $rows = ccRows($pdo, $sql, $params);
    return $rows[0] ?? [];
}

function ccScalar(PDO $pdo, string $sql, array $params = []): float
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (float)$stmt->fetchColumn();
}

function ccDisplayOrderReferences(PDO $pdo,array $rows):array
{
    foreach($rows as &$row)if(($row['service_type']??'')==='order'&&isset($row['id']))$row['reference_no']='Order #'.ayooOrderDisplayNumber($pdo,(int)$row['id']);
    unset($row);
    return $rows;
}

function ccDateBounds(string $period): array
{
    $today = new DateTimeImmutable('today');
    return match ($period) {
        'week' => [$today->modify('monday this week')->format('Y-m-d 00:00:00'), $today->modify('monday next week')->format('Y-m-d 00:00:00')],
        'month' => [$today->modify('first day of this month')->format('Y-m-d 00:00:00'), $today->modify('first day of next month')->format('Y-m-d 00:00:00')],
        default => [$today->format('Y-m-d 00:00:00'), $today->modify('+1 day')->format('Y-m-d 00:00:00')],
    };
}

function ccSummary(PDO $pdo): array
{
    [$from, $to] = ccDateBounds('today');
    $orderVisible=adminTrashNotDeleted('order','o');
    $pabiliVisible=adminTrashNotDeleted('pabili','p');
    $pharmacyVisible=adminTrashNotDeleted('pharmacy','pr');
    $bookings = ccOne($pdo, "SELECT
        (SELECT COUNT(*) FROM orders o WHERE {$orderVisible} AND o.created_at>=? AND o.created_at<?)
      + (SELECT COUNT(*) FROM pabili_requests p WHERE {$pabiliVisible} AND p.created_at>=? AND p.created_at<?)
      + (SELECT COUNT(*) FROM pharmacy_requests pr WHERE {$pharmacyVisible} AND pr.created_at>=? AND pr.created_at<?) AS today_bookings,
        (SELECT COUNT(*) FROM orders o WHERE {$orderVisible} AND o.status NOT IN ('delivered','cancelled'))
      + (SELECT COUNT(*) FROM pabili_requests p WHERE {$pabiliVisible} AND p.status NOT IN ('delivered','cancelled'))
      + (SELECT COUNT(*) FROM pharmacy_requests pr WHERE {$pharmacyVisible} AND pr.status NOT IN ('delivered','rejected','cancelled')) AS active_bookings,
        (SELECT COUNT(*) FROM orders o WHERE {$orderVisible} AND o.status='delivered' AND o.updated_at>=? AND o.updated_at<?)
      + (SELECT COUNT(*) FROM pabili_requests p WHERE {$pabiliVisible} AND p.status='delivered' AND p.updated_at>=? AND p.updated_at<?)
      + (SELECT COUNT(*) FROM pharmacy_requests pr WHERE {$pharmacyVisible} AND pr.status='delivered' AND pr.updated_at>=? AND pr.updated_at<?) AS completed_today,
        (SELECT COUNT(*) FROM orders o WHERE {$orderVisible} AND o.status='cancelled' AND o.updated_at>=? AND o.updated_at<?)
      + (SELECT COUNT(*) FROM pabili_requests p WHERE {$pabiliVisible} AND p.status='cancelled' AND p.updated_at>=? AND p.updated_at<?)
      + (SELECT COUNT(*) FROM pharmacy_requests pr WHERE {$pharmacyVisible} AND pr.status IN ('cancelled','rejected') AND pr.updated_at>=? AND pr.updated_at<?) AS cancelled_today,
        (SELECT COUNT(*) FROM orders o WHERE {$orderVisible} AND o.rider_id IS NULL AND o.status IN ('accepted','preparing','ready_for_pickup'))
      + (SELECT COUNT(*) FROM pabili_requests p WHERE {$pabiliVisible} AND p.rider_id IS NULL AND p.status='pending')
      + (SELECT COUNT(*) FROM pharmacy_requests pr WHERE {$pharmacyVisible} AND pr.rider_id IS NULL AND pr.status IN ('quoted','ready_for_rider')) AS waiting_rider",
        [$from,$to,$from,$to,$from,$to,$from,$to,$from,$to,$from,$to,$from,$to,$from,$to,$from,$to]
    );

    $money = ccOne($pdo, "SELECT
        (SELECT COALESCE(SUM(o.total),0) FROM orders o WHERE {$orderVisible} AND o.status='delivered' AND o.updated_at>=? AND o.updated_at<?)
      + (SELECT COALESCE(SUM(p.total),0) FROM pabili_requests p WHERE {$pabiliVisible} AND p.status='delivered' AND p.updated_at>=? AND p.updated_at<?)
      + (SELECT COALESCE(SUM(pr.total),0) FROM pharmacy_requests pr WHERE {$pharmacyVisible} AND pr.status='delivered' AND pr.updated_at>=? AND pr.updated_at<?) AS gmv_today,
        (SELECT COALESCE(SUM(o.platform_commission),0) FROM orders o WHERE {$orderVisible} AND o.status='delivered' AND o.updated_at>=? AND o.updated_at<?)
      + (SELECT COALESCE(SUM(p.platform_commission),0) FROM pabili_requests p WHERE {$pabiliVisible} AND p.status='delivered' AND p.updated_at>=? AND p.updated_at<?)
      + (SELECT COALESCE(SUM(pr.platform_commission),0) FROM pharmacy_requests pr WHERE {$pharmacyVisible} AND pr.status='delivered' AND pr.updated_at>=? AND pr.updated_at<?) AS revenue_today",
        [$from,$to,$from,$to,$from,$to,$from,$to,$from,$to,$from,$to]
    );

    $riders = ccOne($pdo, "SELECT
        SUM(online_status='online') AS available_riders,
        SUM(online_status='busy') AS busy_riders,
        SUM(online_status IN ('online','busy')) AS online_riders,
        SUM(online_status IN ('online','busy') AND (last_location_at IS NULL OR last_location_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE))) AS stale_riders
        FROM riders");

    return array_merge([
        'today_bookings'=>0,'active_bookings'=>0,'completed_today'=>0,'cancelled_today'=>0,'waiting_rider'=>0,
        'gmv_today'=>0,'revenue_today'=>0,'available_riders'=>0,'busy_riders'=>0,'online_riders'=>0,'stale_riders'=>0,
    ], $bookings, $money, $riders);
}

function ccUnifiedBookings(PDO $pdo, ?int $limit = 100, bool $activeOnly = false): array
{
    $limitSql = $limit === null ? '' : ' LIMIT '.max(1, min(250, $limit));
    $orderWhere = 'WHERE '.adminTrashNotDeleted('order','o');
    $pabiliWhere = 'WHERE '.adminTrashNotDeleted('pabili','p');
    $pharmacyWhere = 'WHERE '.adminTrashNotDeleted('pharmacy','pr');
    if($activeOnly){
        $orderWhere .= " AND o.status NOT IN ('delivered','cancelled','rejected')";
        $pabiliWhere .= " AND p.status NOT IN ('delivered','cancelled','rejected')";
        $pharmacyWhere .= " AND pr.status NOT IN ('delivered','rejected','cancelled')";
    }
    $sql = "SELECT * FROM (
        SELECT 'order' service_type,o.id,o.order_no reference_no,o.status,o.total,o.payment_method,o.created_at,o.updated_at,
               c.id customer_id,c.name customer_name,v.business_name merchant_name,o.rider_id,ru.name rider_name,
               v.latitude pickup_latitude,v.longitude pickup_longitude,COALESCE(cl.latitude,o.delivery_latitude) delivery_latitude,COALESCE(cl.longitude,o.delivery_longitude) delivery_longitude,o.delivery_address,
               (cl.user_id IS NOT NULL) customer_gps_live,cl.last_location_at customer_gps_at
        FROM orders o JOIN users c ON c.id=o.customer_id JOIN vendors v ON v.id=o.vendor_id
        LEFT JOIN user_live_locations cl ON cl.user_id=o.customer_id AND cl.role='customer' AND cl.last_location_at>=DATE_SUB(NOW(),INTERVAL 90 SECOND)
        LEFT JOIN riders r ON r.id=o.rider_id LEFT JOIN users ru ON ru.id=r.user_id {$orderWhere}
        UNION ALL
        SELECT 'pabili',p.id,p.request_no,p.status,p.total,p.payment_method,p.created_at,p.updated_at,
               c.id,c.name,p.buy_from,p.rider_id,ru.name,p.pickup_latitude,p.pickup_longitude,COALESCE(cl.latitude,p.delivery_latitude),COALESCE(cl.longitude,p.delivery_longitude),p.delivery_address,
               (cl.user_id IS NOT NULL),cl.last_location_at
        FROM pabili_requests p JOIN users c ON c.id=p.customer_id
        LEFT JOIN user_live_locations cl ON cl.user_id=p.customer_id AND cl.role='customer' AND cl.last_location_at>=DATE_SUB(NOW(),INTERVAL 90 SECOND)
        LEFT JOIN riders r ON r.id=p.rider_id LEFT JOIN users ru ON ru.id=r.user_id {$pabiliWhere}
        UNION ALL
        SELECT 'pharmacy',pr.id,pr.request_no,pr.status,pr.total,pr.payment_method,pr.created_at,pr.updated_at,
               c.id,c.name,v.business_name,pr.rider_id,ru.name,v.latitude,v.longitude,COALESCE(cl.latitude,pr.delivery_latitude),COALESCE(cl.longitude,pr.delivery_longitude),pr.delivery_address,
               (cl.user_id IS NOT NULL),cl.last_location_at
        FROM pharmacy_requests pr JOIN users c ON c.id=pr.customer_id JOIN vendors v ON v.id=pr.vendor_id
        LEFT JOIN user_live_locations cl ON cl.user_id=pr.customer_id AND cl.role='customer' AND cl.last_location_at>=DATE_SUB(NOW(),INTERVAL 90 SECOND)
        LEFT JOIN riders r ON r.id=pr.rider_id LEFT JOIN users ru ON ru.id=r.user_id {$pharmacyWhere}
    ) x ORDER BY x.created_at DESC{$limitSql}";
    $rows=ccRows($pdo,$sql);foreach($rows as &$row){if($row['service_type']!=='order')continue;$context=ayooSoOrderContext($pdo,['service'=>'order','id'=>$row['id']]);if($context){$row['pickup_latitude']=$context['latitude'];$row['pickup_longitude']=$context['longitude'];$row['merchant_name']=$context['name'];$row['organizer_branch_key']=$context['branch_key'];if(array_key_exists('delivery_latitude',$context)){$row['delivery_latitude']=$context['delivery_latitude'];$row['delivery_longitude']=$context['delivery_longitude'];$row['customer_gps_live']=false;}}}unset($row);return ccDisplayOrderReferences($pdo,$rows);
}

function ccActiveJobMap(PDO $pdo): array
{
    $orderVisible=adminTrashNotDeleted('order','o');
    $pabiliVisible=adminTrashNotDeleted('pabili','p');
    $pharmacyVisible=adminTrashNotDeleted('pharmacy','pr');
    $rows = ccRows($pdo, "SELECT * FROM (
        SELECT o.rider_id,'order' service_type,o.id,o.order_no reference_no,o.status,v.business_name pickup_name,o.delivery_address,o.updated_at
        FROM orders o JOIN vendors v ON v.id=o.vendor_id WHERE {$orderVisible} AND o.rider_id IS NOT NULL AND o.status NOT IN ('delivered','cancelled')
        UNION ALL
        SELECT p.rider_id,'pabili',p.id,p.request_no,p.status,p.buy_from,p.delivery_address,p.updated_at
        FROM pabili_requests p WHERE {$pabiliVisible} AND p.rider_id IS NOT NULL AND p.status NOT IN ('delivered','cancelled')
        UNION ALL
        SELECT pr.rider_id,'pharmacy',pr.id,pr.request_no,pr.status,v.business_name,pr.delivery_address,pr.updated_at
        FROM pharmacy_requests pr JOIN vendors v ON v.id=pr.vendor_id WHERE {$pharmacyVisible} AND pr.rider_id IS NOT NULL AND pr.status NOT IN ('delivered','rejected','cancelled')
    ) x ORDER BY x.updated_at DESC");
    $rows=ccDisplayOrderReferences($pdo,$rows);
    $map=[];
    $queued=[];try{$q=$pdo->query("SELECT rider_id,service,service_id FROM ayoo_dispatch_assignments WHERE state='queued'");foreach($q->fetchAll(PDO::FETCH_ASSOC) as $a)$queued[$a['service'].':'.$a['service_id']]=true;}catch(Throwable $ignored){}
    foreach($rows as $r){ $rid=(int)$r['rider_id']; if($rid>0&&!isset($queued[$r['service_type'].':'.$r['id']])&&!isset($map[$rid]))$map[$rid]=$r; }
    return $map;
}

function ccQueuedJobMap(PDO $pdo):array
{
    try{$rows=ccRows($pdo,"SELECT a.rider_id,a.service service_type,a.service_id,a.pickup_eta_seconds,CASE a.service WHEN 'order' THEN (SELECT order_no FROM orders WHERE id=a.service_id) WHEN 'pabili' THEN (SELECT request_no FROM pabili_requests WHERE id=a.service_id) ELSE (SELECT request_no FROM pharmacy_requests WHERE id=a.service_id) END reference_no FROM ayoo_dispatch_assignments a WHERE a.state='queued' AND NOT EXISTS (SELECT 1 FROM deleted_data dd WHERE dd.entity_type=a.service AND dd.entity_id=a.service_id)");}catch(Throwable $ignored){return[];}
    foreach($rows as &$r)if(($r['service_type']??'')==='order')$r['reference_no']='Order #'.ayooOrderDisplayNumber($pdo,(int)$r['service_id']);unset($r);
    $map=[];foreach($rows as $r)$map[(int)$r['rider_id']]=$r;return $map;
}

function ccLiveRiders(PDO $pdo, bool $onlineOnly = true): array
{
    $sql = "SELECT r.id,r.user_id,u.name,u.phone,r.vehicle_type,r.vehicle_plate,r.online_status,
                   r.current_latitude,r.current_longitude,r.last_location_at
            FROM riders r JOIN users u ON u.id=r.user_id WHERE u.status='active'";
    if($onlineOnly) $sql .= " AND r.online_status IN ('online','busy')";
    $sql .= " ORDER BY FIELD(r.online_status,'busy','online','offline'),u.name";
    $rows = ccRows($pdo,$sql);
    $jobs=ccActiveJobMap($pdo);$queues=ccQueuedJobMap($pdo);
    $now=time();
    foreach($rows as &$r){
        $rid=(int)$r['id'];
        $last=!empty($r['last_location_at'])?strtotime((string)$r['last_location_at']):0;
        $r['location_age_seconds']=$last>0?max(0,$now-$last):null;
        $r['location_stale']=$last===0 || ($now-$last)>300;
        $r['active_job']=$jobs[$rid]??null;
        $r['queued_job']=$queues[$rid]??null;
        $r['dispatch_status']=$r['queued_job']?'Active + Queued Delivery':($r['active_job']?'Active Delivery':($r['online_status']==='online'?'Available':($r['online_status']==='offline'?'Offline':'Suspended/Unavailable')));
    }
    unset($r);
    return $rows;
}

function ccRiderMetricMap(PDO $pdo, string $from, string $to): array
{
    $orderVisible=adminTrashNotDeleted('order','o');
    $pabiliVisible=adminTrashNotDeleted('pabili','p');
    $pharmacyVisible=adminTrashNotDeleted('pharmacy','pr');
    $deliveryRows=ccRows($pdo,"SELECT rider_id,COUNT(*) completed,COALESCE(SUM(rider_earning),0) earnings FROM (
        SELECT o.rider_id,o.rider_earning,o.updated_at FROM orders o WHERE {$orderVisible} AND o.rider_id IS NOT NULL AND o.status='delivered'
        UNION ALL SELECT p.rider_id,p.rider_earning,p.updated_at FROM pabili_requests p WHERE {$pabiliVisible} AND p.rider_id IS NOT NULL AND p.status='delivered'
        UNION ALL SELECT pr.rider_id,pr.rider_earning,pr.updated_at FROM pharmacy_requests pr WHERE {$pharmacyVisible} AND pr.rider_id IS NOT NULL AND pr.status='delivered'
    ) d WHERE updated_at>=? AND updated_at<? GROUP BY rider_id",[$from,$to]);
    $eventRows=ccRows($pdo,"SELECT rider_id,
        SUM(event_type='accepted') accepted,SUM(event_type='declined') declined,SUM(event_type='cancelled') cancelled
        FROM (
          SELECT e.rider_id,e.event_type,e.created_at FROM rider_job_events e WHERE NOT EXISTS (SELECT 1 FROM deleted_data dd WHERE dd.entity_type='order' AND dd.entity_id=e.order_id)
          UNION ALL SELECT e.rider_id,e.event_type,e.created_at FROM rider_pabili_job_events e WHERE NOT EXISTS (SELECT 1 FROM deleted_data dd WHERE dd.entity_type='pabili' AND dd.entity_id=e.pabili_id)
          UNION ALL SELECT e.rider_id,e.event_type,e.created_at FROM rider_pharmacy_job_events e WHERE NOT EXISTS (SELECT 1 FROM deleted_data dd WHERE dd.entity_type='pharmacy' AND dd.entity_id=e.pharmacy_request_id)
        ) e WHERE created_at>=? AND created_at<? GROUP BY rider_id",[$from,$to]);
    $out=[];
    foreach($deliveryRows as $r){$id=(int)$r['rider_id'];$out[$id]=['completed'=>(int)$r['completed'],'earnings'=>(float)$r['earnings'],'accepted'=>0,'declined'=>0,'cancelled'=>0];}
    foreach($eventRows as $r){$id=(int)$r['rider_id'];$out[$id]??=['completed'=>0,'earnings'=>0.0,'accepted'=>0,'declined'=>0,'cancelled'=>0];$out[$id]['accepted']=(int)$r['accepted'];$out[$id]['declined']=(int)$r['declined'];$out[$id]['cancelled']=(int)$r['cancelled'];}
    return $out;
}

function ccRiderPerformance(PDO $pdo, int $limit = 200): array
{
    $base=ccRows($pdo,"SELECT r.id,r.user_id,u.name,u.phone,r.vehicle_type,r.vehicle_plate,r.online_status,r.last_location_at FROM riders r JOIN users u ON u.id=r.user_id WHERE u.status='active' ORDER BY u.name LIMIT ".max(1,min(500,$limit)));
    $maps=[]; foreach(['today','week','month'] as $p){[$f,$t]=ccDateBounds($p);$maps[$p]=ccRiderMetricMap($pdo,$f,$t);} $jobs=ccActiveJobMap($pdo);
    foreach($base as &$r){$id=(int)$r['id'];foreach(['today','week','month'] as $p){$r[$p]=$maps[$p][$id]??['completed'=>0,'earnings'=>0.0,'accepted'=>0,'declined'=>0,'cancelled'=>0];}$r['active_job']=$jobs[$id]??null;}
    unset($r);
    usort($base,fn($a,$b)=>(($b['today']['completed']<=>$a['today']['completed']) ?: ($b['today']['accepted']<=>$a['today']['accepted']) ?: strcmp($a['name'],$b['name'])));
    return $base;
}

function ccVendorMetricMap(PDO $pdo, string $from, string $to): array
{
    $orderVisible=adminTrashNotDeleted('order','o');
    $pharmacyVisible=adminTrashNotDeleted('pharmacy','pr');
    $rows=ccRows($pdo,"SELECT vendor_id,
        SUM(created_at>=? AND created_at<?) bookings,
        SUM(status='delivered' AND updated_at>=? AND updated_at<?) completed,
        SUM(status IN ('cancelled','rejected') AND updated_at>=? AND updated_at<?) cancelled,
        COALESCE(SUM(CASE WHEN status='delivered' AND updated_at>=? AND updated_at<? THEN gross ELSE 0 END),0) sales,
        COALESCE(SUM(CASE WHEN status='delivered' AND updated_at>=? AND updated_at<? THEN commission ELSE 0 END),0) commission
        FROM (
          SELECT o.vendor_id,o.status,o.total gross,o.platform_commission commission,o.created_at,o.updated_at FROM orders o WHERE {$orderVisible}
          UNION ALL
          SELECT pr.vendor_id,pr.status,pr.total gross,pr.platform_commission commission,pr.created_at,pr.updated_at FROM pharmacy_requests pr WHERE {$pharmacyVisible}
        ) x GROUP BY vendor_id",[$from,$to,$from,$to,$from,$to,$from,$to,$from,$to]);
    $out=[];foreach($rows as $r){$out[(int)$r['vendor_id']]=['bookings'=>(int)$r['bookings'],'completed'=>(int)$r['completed'],'cancelled'=>(int)$r['cancelled'],'sales'=>(float)$r['sales'],'commission'=>(float)$r['commission']];}return $out;
}

function ccVendorPerformance(PDO $pdo, int $limit = 300): array
{
    $base=ccRows($pdo,"SELECT v.id,v.user_id,v.business_name,v.business_type,v.is_open,v.address,u.name owner_name,u.phone,u.status FROM vendors v JOIN users u ON u.id=v.user_id WHERE u.status<>'suspended' AND ".ayooSoOwnerSql($pdo)." ORDER BY v.business_name LIMIT ".max(1,min(500,$limit)));
    $maps=[];foreach(['today','week','month'] as $p){[$f,$t]=ccDateBounds($p);$maps[$p]=ccVendorMetricMap($pdo,$f,$t);} foreach($base as &$r){$id=(int)$r['id'];foreach(['today','week','month'] as $p){$r[$p]=$maps[$p][$id]??['bookings'=>0,'completed'=>0,'cancelled'=>0,'sales'=>0.0,'commission'=>0.0];}}unset($r);
    usort($base,fn($a,$b)=>(($b['today']['sales']<=>$a['today']['sales']) ?: ($b['today']['bookings']<=>$a['today']['bookings']) ?: strcmp($a['business_name'],$b['business_name'])));return $base;
}

function ccVendorRecentActivity(PDO $pdo, int $vendorId, int $limit=25): array
{
    if($vendorId<=0)return[];$limit=max(1,min(100,$limit));$orderVisible=adminTrashNotDeleted('order','o');$pharmacyVisible=adminTrashNotDeleted('pharmacy','pr');return ccDisplayOrderReferences($pdo,ccRows($pdo,"SELECT * FROM (
      SELECT 'order' service_type,o.id,o.order_no reference_no,o.status,o.total,o.created_at,c.name customer_name,ru.name rider_name
      FROM orders o JOIN users c ON c.id=o.customer_id LEFT JOIN riders r ON r.id=o.rider_id LEFT JOIN users ru ON ru.id=r.user_id WHERE {$orderVisible} AND o.vendor_id=?
      UNION ALL
      SELECT 'pharmacy',pr.id,pr.request_no,pr.status,pr.total,pr.created_at,c.name,ru.name
      FROM pharmacy_requests pr JOIN users c ON c.id=pr.customer_id LEFT JOIN riders r ON r.id=pr.rider_id LEFT JOIN users ru ON ru.id=r.user_id WHERE {$pharmacyVisible} AND pr.vendor_id=?
    ) x ORDER BY created_at DESC LIMIT {$limit}",[$vendorId,$vendorId]));
}

function ccRiderRecentActivity(PDO $pdo, int $riderId, int $limit=30): array
{
    if($riderId<=0)return[];$limit=max(1,min(100,$limit));$orderVisible=adminTrashNotDeleted('order','o');$pabiliVisible=adminTrashNotDeleted('pabili','p');$pharmacyVisible=adminTrashNotDeleted('pharmacy','pr');return ccDisplayOrderReferences($pdo,ccRows($pdo,"SELECT * FROM (
      SELECT 'order' service_type,o.id,o.order_no reference_no,o.status,o.total,o.rider_earning,o.updated_at,c.name customer_name,v.business_name merchant_name
      FROM orders o JOIN users c ON c.id=o.customer_id JOIN vendors v ON v.id=o.vendor_id WHERE {$orderVisible} AND o.rider_id=?
      UNION ALL
      SELECT 'pabili',p.id,p.request_no,p.status,p.total,p.rider_earning,p.updated_at,c.name,p.buy_from
      FROM pabili_requests p JOIN users c ON c.id=p.customer_id WHERE {$pabiliVisible} AND p.rider_id=?
      UNION ALL
      SELECT 'pharmacy',pr.id,pr.request_no,pr.status,pr.total,pr.rider_earning,pr.updated_at,c.name,v.business_name
      FROM pharmacy_requests pr JOIN users c ON c.id=pr.customer_id JOIN vendors v ON v.id=pr.vendor_id WHERE {$pharmacyVisible} AND pr.rider_id=?
    ) x ORDER BY updated_at DESC LIMIT {$limit}",[$riderId,$riderId,$riderId]));
}

function ccAlerts(PDO $pdo): array
{
    $alerts=[];
    $orderVisible=adminTrashNotDeleted('order','o');
    $pabiliVisible=adminTrashNotDeleted('pabili','p');
    $pharmacyVisible=adminTrashNotDeleted('pharmacy','pr');
    try{
        $notReceived=(int)ccScalar($pdo,"SELECT COUNT(*) FROM ayoo_order_receipts receipt JOIN orders o ON o.id=receipt.order_id WHERE {$orderVisible} AND receipt.status='not_received'");
        if($notReceived>0)$alerts[]=['level'=>'danger','title'=>$notReceived.' delivered order'.($notReceived===1?' is':'s are').' disputed by customer','detail'=>'Customer selected Not yet. Review the open delivery issue before settlement.','target'=>'bookings'];
    }catch(Throwable $ignored){}
    $waiting=(int)ccScalar($pdo,"SELECT
      (SELECT COUNT(*) FROM orders o WHERE {$orderVisible} AND o.rider_id IS NULL AND o.status IN ('accepted','preparing','ready_for_pickup'))+
      (SELECT COUNT(*) FROM pabili_requests p WHERE {$pabiliVisible} AND p.rider_id IS NULL AND p.status='pending')+
      (SELECT COUNT(*) FROM pharmacy_requests pr WHERE {$pharmacyVisible} AND pr.rider_id IS NULL AND pr.status IN ('quoted','ready_for_rider'))");
    if($waiting>0)$alerts[]=['level'=>'warning','title'=>$waiting.' booking'.($waiting===1?'':'s').' waiting for a rider','detail'=>'Dispatch should review unassigned active bookings.','target'=>'bookings'];
    // Phase 2 TEST: raise a visible Admin alert after the rider search has exhausted its radius.
    if(ayooEnvironmentIsTest())try{
        $secs=ayooPhase2NoRiderSeconds(ayooPhase2Settings($pdo));
        $waitingP2=(int)ccScalar($pdo,"SELECT COUNT(*) FROM ayoo_phase2_dispatch d JOIN orders o ON o.id=d.order_id WHERE {$orderVisible} AND o.status='ready_for_pickup' AND o.rider_id IS NULL AND d.first_offer_at < DATE_SUB(UTC_TIMESTAMP(),INTERVAL ? SECOND)",[$secs]);
        if($waitingP2>0)$alerts[]=['level'=>'danger','title'=>$waitingP2.' Phase 2 order(s) still lack a rider','detail'=>'Rider offers have expanded; review the waiting deliveries and contact the customer if a rider cannot be assigned.','target'=>'bookings'];
    }catch(Throwable $ignored){}
    $stale=(int)ccScalar($pdo,"SELECT COUNT(*) FROM riders WHERE online_status IN ('online','busy') AND (last_location_at IS NULL OR last_location_at<DATE_SUB(NOW(),INTERVAL 5 MINUTE))");
    if($stale>0)$alerts[]=['level'=>'danger','title'=>$stale.' online rider'.($stale===1?' has':'s have').' stale GPS','detail'=>'Last location update is older than 5 minutes.','target'=>'map'];
    $delayed=(int)ccScalar($pdo,"SELECT
      (SELECT COUNT(*) FROM orders o WHERE {$orderVisible} AND o.status NOT IN ('delivered','cancelled') AND o.created_at<DATE_SUB(NOW(),INTERVAL 45 MINUTE))+
      (SELECT COUNT(*) FROM pabili_requests p WHERE {$pabiliVisible} AND p.status NOT IN ('delivered','cancelled') AND p.created_at<DATE_SUB(NOW(),INTERVAL 60 MINUTE))+
      (SELECT COUNT(*) FROM pharmacy_requests pr WHERE {$pharmacyVisible} AND pr.status NOT IN ('delivered','rejected','cancelled') AND pr.created_at<DATE_SUB(NOW(),INTERVAL 60 MINUTE))");
    if($delayed>0)$alerts[]=['level'=>'warning','title'=>$delayed.' long-running active booking'.($delayed===1?'':'s'),'detail'=>'These bookings have been active longer than the operational threshold.','target'=>'bookings'];
    if(!$alerts)$alerts[]=['level'=>'success','title'=>'Operations look normal','detail'=>'No dispatch or rider-location alerts are currently detected.','target'=>'overview'];
    return $alerts;
}


function ccMapVendors(PDO $pdo, int $limit = 500): array
{
    $limit=max(1,min(1000,$limit));
    $orderVisible=adminTrashNotDeleted('order','o');
    $pharmacyVisible=adminTrashNotDeleted('pharmacy','pr');
    $visibility=ayooVendorPublicSql($pdo,'v');
    try{
        return ccRows($pdo,"SELECT v.id,v.business_name,v.business_type,v.address,v.latitude,v.longitude,v.is_open,u.name owner_name,
          ((SELECT COUNT(*) FROM orders o WHERE {$orderVisible} AND o.vendor_id=v.id AND o.status NOT IN ('delivered','cancelled'))+
           (SELECT COUNT(*) FROM pharmacy_requests pr WHERE {$pharmacyVisible} AND pr.vendor_id=v.id AND pr.status NOT IN ('delivered','rejected','cancelled'))) active_bookings
          FROM vendors v JOIN users u ON u.id=v.user_id
          WHERE u.status='active' AND {$visibility} AND v.latitude IS NOT NULL AND v.longitude IS NOT NULL
          ORDER BY v.is_open DESC,v.business_name ASC LIMIT {$limit}");
    }catch(Throwable $e){
        return [];
    }
}

function ccMapCenter(PDO $pdo): array
{
    try{$r=ccOne($pdo,"SELECT center_latitude,center_longitude,display_name FROM service_cities WHERE is_active=1 AND center_latitude IS NOT NULL AND center_longitude IS NOT NULL ORDER BY id LIMIT 1");if($r)return['lat'=>(float)$r['center_latitude'],'lng'=>(float)$r['center_longitude'],'label'=>(string)($r['display_name']?:'Service area')];}catch(Throwable $e){}
    return ['lat'=>8.2280,'lng'=>124.2452,'label'=>'AYOO service area'];
}

function ccMoney(float|int|string|null $value): string
{
    return '₱'.number_format((float)$value,2);
}

function ccAgeLabel(?int $seconds): string
{
    if($seconds===null)return 'No GPS yet';
    if($seconds<60)return $seconds.'s ago';
    if($seconds<3600)return floor($seconds/60).'m ago';
    return floor($seconds/3600).'h ago';
}
