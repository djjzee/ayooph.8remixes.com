<?php
declare(strict_types=1);

require_once __DIR__.'/_customer_push.php';

function ayooRiderPushCategories(): array {
    return ['booking_offers'=>1,'booking_updates'=>1,'chat_messages'=>1,'cod_alerts'=>1,'payout_updates'=>1,'account_alerts'=>1,'announcements'=>1];
}
function ayooRiderPushTable(PDO $db,string $table): bool {
    static $cache=[];$key=spl_object_id($db).':'.$table;
    if(!array_key_exists($key,$cache)){$s=$db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$s->execute([$table]);$cache[$key]=(bool)$s->fetchColumn();}
    return $cache[$key];
}
function ayooRiderPushPreferences(PDO $db,int $userId): array {
    $s=$db->prepare('SELECT * FROM rider_notification_preferences WHERE rider_user_id=?');$s->execute([$userId]);
    return array_intersect_key($s->fetch(PDO::FETCH_ASSOC)?:[],ayooRiderPushCategories())+ayooRiderPushCategories();
}
function ayooRiderPushEvent(PDO $db,int $userId,int $riderId,string $key,string $type,string $title,string $message,string $category,?string $service=null,?int $serviceId=null,?int $offerId=null,?int $withdrawalId=null,?int $contentId=null,array $metadata=[],int $ttlSeconds=86400): void {
    require_once __DIR__.'/_booking_cleanup.php';
    if($service&&$serviceId&&in_array($category,['booking_offers','booking_updates','chat_messages'],true)&&ayooBookingTerminal($db,$service,$serviceId))return;
    $db->prepare('INSERT IGNORE INTO rider_push_events(event_key,rider_user_id,rider_id,event_type,title,message,category,service,service_id,offer_id,withdrawal_id,content_id,metadata_json,created_at,expires_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? SECOND))')
        ->execute([$key,$userId,$riderId,mb_substr($type,0,48),mb_substr($title,0,180),mb_substr($message,0,500),$category,$service,$serviceId,$offerId,$withdrawalId,$contentId,$metadata?json_encode($metadata,JSON_THROW_ON_ERROR):null,max(30,$ttlSeconds)]);
}
function ayooRiderPushAuth(PDO $db): array {
    $raw=ayooBearerToken();if(!$raw)ayooJson(['success'=>false,'message'=>'Authentication required.'],401);
    $s=$db->prepare("SELECT u.id,u.role,u.status,t.id token_id,r.id rider_id FROM api_tokens t JOIN users u ON u.id=t.user_id JOIN riders r ON r.user_id=u.id WHERE t.token_hash=? AND t.expires_at>NOW() AND u.role='rider' LIMIT 1");
    $s->execute([hash('sha256',$raw)]);$u=$s->fetch(PDO::FETCH_ASSOC);if(!$u)ayooJson(['success'=>false,'message'=>'Session expired. Please log in again.'],401);return $u;
}
function ayooRiderPushBooking(PDO $db,string $service,int $id): ?array {
    if(ayooRecordIsDeleted($db,$service,$id))return null;
    if($service==='order'){
        $s=$db->prepare("SELECT o.id,o.order_no reference_no,o.status,o.rider_id,o.delivery_address dropoff_address,o.rider_earning,v.business_name pickup_name,v.address pickup_address,COALESCE(o.rider_earning,o.delivery_fee) rider_earning FROM orders o JOIN vendors v ON v.id=o.vendor_id WHERE o.id=?");
    }elseif($service==='pabili'){
        $s=$db->prepare("SELECT id,request_no reference_no,status,rider_id,delivery_address dropoff_address,buy_from pickup_name,buy_from pickup_address,delivery_fee rider_earning FROM pabili_requests WHERE id=?");
    }elseif($service==='pharmacy'){
        $s=$db->prepare("SELECT id,request_no reference_no,status,rider_id,delivery_address dropoff_address,COALESCE(NULLIF(pharmacy_name,''),'Pharmacy') pickup_name,pharmacy_address pickup_address,delivery_fee rider_earning FROM pharmacy_requests WHERE id=?");
    }else return null;
    $s->execute([$id]);return $s->fetch(PDO::FETCH_ASSOC)?:null;
}
function ayooRiderPushResolve(PDO $db,int $userId,array $event,bool $forDelivery=false): ?array {
    if((int)$event['rider_user_id']!==$userId)return null;
    $s=$db->prepare('SELECT r.id,u.status FROM riders r JOIN users u ON u.id=r.user_id WHERE r.id=? AND r.user_id=?');$s->execute([(int)$event['rider_id'],$userId]);$account=$s->fetch(PDO::FETCH_ASSOC);if(!$account)return null;
    if($forDelivery){$now=(string)$db->query('SELECT UTC_TIMESTAMP()')->fetchColumn();if($event['expires_at']<=$now||!empty($event['read_at'])||!(int)(ayooRiderPushPreferences($db,$userId)[$event['category']]??0))return null;}
    $type=(string)$event['event_type'];$route=['notification_id'=>(string)$event['id'],'type'=>$type,'target'=>'notification_detail','title'=>(string)$event['title'],'message'=>(string)$event['message']];
    if($type==='TEST_PUSH')return $route+['target'=>'test'];
    if($type==='AYOO_RIDER_ANNOUNCEMENT'){
        $c=ayooPushContent($db,(int)$event['content_id']);if(!$c||!ayooPushContentAvailable($db,$c)||!in_array((string)($c['target_audience']??'customers'),['riders','all'],true))return null;
        return $route+['target'=>'announcement','content_id'=>(string)$c['id'],'title'=>(string)$c['title'],'message'=>(string)$c['push_message'],'body_html'=>ayooPushCleanHtml((string)$c['body_html'])];
    }
    if(in_array($type,['COD_ALLOCATION_ALERT','EARNINGS_PAYOUT_UPDATE','ACCOUNT_VERIFICATION','ACCOUNT_WARNING_SUSPENSION'],true)){
        $target=match($type){'COD_ALLOCATION_ALERT'=>'cod_allocation','EARNINGS_PAYOUT_UPDATE'=>'earnings','ACCOUNT_VERIFICATION'=>'verification',default=>'account_status'};
        return $route+['target'=>$target];
    }
    $service=(string)($event['service']??'');$serviceId=(int)($event['service_id']??0);$booking=$serviceId?ayooRiderPushBooking($db,$service,$serviceId):null;if(!$booking||in_array($booking['status'],['delivered','cancelled','rejected'],true))return null;
    $belongs=(int)($booking['rider_id']??0)===(int)$event['rider_id'];
    if($type==='NEW_BOOKING_OFFER'){
        $s=$db->prepare("SELECT * FROM ayoo_dispatch_offers WHERE id=? AND rider_id=? AND service=? AND service_id=?");$s->execute([(int)$event['offer_id'],(int)$event['rider_id'],$service,$serviceId]);$offer=$s->fetch(PDO::FETCH_ASSOC);if(!$offer)return null;
        $secondsStatement=$db->prepare('SELECT GREATEST(0,TIMESTAMPDIFF(SECOND,UTC_TIMESTAMP(),?))');$secondsStatement->execute([(string)$offer['expires_at_utc']]);$seconds=max(0,(int)$secondsStatement->fetchColumn());
        if($forDelivery&&($offer['state']!=='offered'||$seconds<=0))return null;
        $message=(string)$booking['pickup_name'].' → '.(string)$booking['dropoff_address'].' · est. ₱'.number_format((float)$booking['rider_earning'],2);
        return $route+['target'=>'booking_offer','title'=>'New booking offer','message'=>$message,'offer_id'=>(string)$offer['id'],'service'=>$service,'service_id'=>(string)$serviceId,'reference_no'=>(string)$booking['reference_no'],'pickup_name'=>(string)$booking['pickup_name'],'pickup_address'=>(string)$booking['pickup_address'],'dropoff_address'=>(string)$booking['dropoff_address'],'rider_earning'=>(string)$booking['rider_earning'],'seconds_remaining'=>(string)$seconds,'assignment_mode'=>(string)$offer['assignment_mode'],'target_state'=>(string)$offer['target_state']];
    }
    if($type==='NEW_CHAT_MESSAGE'&&(!$belongs||$service!=='order'))return null;
    if($type==='ORDER_READY_PICKUP'&&(!$belongs||!in_array((string)$booking['status'],['ready_for_pickup','rider_assigned','picked_up','on_the_way'],true)))return null;
    $target=match($type){'NEW_CHAT_MESSAGE'=>'chat','ORDER_READY_PICKUP'=>'pickup',default=>'booking_details'};
    return $route+['target'=>$target,'service'=>$service,'service_id'=>(string)$serviceId,'reference_no'=>(string)$booking['reference_no'],'status'=>(string)$booking['status'],'pickup_name'=>(string)$booking['pickup_name'],'pickup_address'=>(string)$booking['pickup_address'],'dropoff_address'=>(string)$booking['dropoff_address'],'rider_earning'=>(string)$booking['rider_earning']];
}
