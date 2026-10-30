<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_rider.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pdo = ayooDb();
ayooRiderContext($pdo);

// Use the last 24 hours so riders can see proven booking hotspots. Active
// demand and very recent bookings weigh more than older completed activity.
$sql = "SELECT v.id,v.business_name,v.latitude,v.longitude,
        COUNT(*) booking_count,
        SUM(CASE WHEN o.status IN('pending','accepted','preparing','ready_for_pickup','rider_assigned') THEN 5 WHEN o.created_at>=DATE_SUB(NOW(),INTERVAL 2 HOUR) THEN 3 ELSE 1 END) demand_score
    FROM orders o
    JOIN vendors v ON v.id=o.vendor_id
    WHERE o.fulfillment_method='delivery'
      AND o.status<>'cancelled'
      AND o.created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)
      AND v.latitude IS NOT NULL AND v.longitude IS NOT NULL
      AND ".ayooTrashPredicate($pdo,'order','o')."
    GROUP BY v.id,v.business_name,v.latitude,v.longitude
    ORDER BY demand_score DESC
    LIMIT 80";

$points=[];
foreach($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row){
    $points[]=[
        'latitude'=>(float)$row['latitude'],
        'longitude'=>(float)$row['longitude'],
        'booking_count'=>(int)$row['booking_count'],
        'demand_score'=>(int)$row['demand_score'],
        'label'=>(string)$row['business_name'],
    ];
}

ayooJson(['success'=>true,'data'=>['points'=>$points,'window_minutes'=>1440,'generated_at'=>date(DATE_ATOM)]]);
