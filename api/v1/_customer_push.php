<?php
declare(strict_types=1);
// Shared by API, Admin and CLI. Does not start sessions or emit HTTP headers.
require_once dirname(__DIR__, 2).'/config/environment.php';
require_once __DIR__.'/_service_area.php';

function ayooPushCategories(): array { return ['order_updates'=>1,'rider_arrival'=>1,'chat_messages'=>1,'payment_alerts'=>1,'vendor_deals'=>0,'ayoo_promotions'=>0,'ayoo_news'=>0]; }
function ayooPushDeleted(PDO $db,string $type,int $id): bool {
    static $ready=[];$key=spl_object_id($db);
    if(!array_key_exists($key,$ready))$ready[$key]=(bool)$db->query("SHOW TABLES LIKE 'deleted_data'")->fetchColumn();
    if(!$ready[$key])return false;
    $s=$db->prepare('SELECT 1 FROM deleted_data WHERE entity_type=? AND entity_id=? LIMIT 1');$s->execute([$type,$id]);return (bool)$s->fetchColumn();
}
function ayooPushPreferences(PDO $db,int $customer): array {
    $s=$db->prepare('SELECT * FROM customer_notification_preferences WHERE customer_id=?');$s->execute([$customer]);
    return array_intersect_key($s->fetch(PDO::FETCH_ASSOC)?:[],ayooPushCategories())+ayooPushCategories();
}
function ayooPushAudit(PDO $db,?int $actor,?int $content,string $action,array $details=[]): void {
    $db->prepare('INSERT INTO customer_push_audit(actor_user_id,content_id,action,details,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())')->execute([$actor,$content,$action,json_encode($details,JSON_THROW_ON_ERROR)]);
}
function ayooPushEvent(PDO $db,int $customer,string $key,string $type,string $title,string $message,string $category,?int $order=null,?int $rider=null,?int $content=null): void {
    // Keep notification storage ephemeral even when a customer has not opened
    // the app recently. Run at most once per request/process that emits pushes.
    static $expiredCleaned=false;
    if(!$expiredCleaned){$db->exec('DELETE FROM customer_push_events WHERE created_at<UTC_TIMESTAMP()-INTERVAL 1 DAY');$expiredCleaned=true;}
    $title=mb_substr($title,0,180);$message=mb_substr($message,0,500);
    require_once __DIR__.'/_booking_cleanup.php';
    if($category==='chat_messages'&&$order&&ayooBookingTerminal($db,'order',$order))return;
    $db->prepare('INSERT IGNORE INTO customer_push_events(event_key,customer_id,event_type,title,message,category,order_id,rider_id,content_id,created_at,expires_at) VALUES(?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP()+INTERVAL 1 DAY)')->execute([$key,$customer,$type,$title,$message,$category,$order,$rider,$content]);
}
function ayooPushOrderMilestone(PDO $db,int $customer,int $order,int $rider,string $status): void {
    if($status==='picked_up'){
        ayooPushEvent($db,$customer,'order:'.$order.':picked_up','ORDER_PICKED_UP','Order picked up','Your rider has picked up your order from the store.','order_updates',$order,$rider);
    } elseif($status==='on_the_way'){
        ayooPushEvent($db,$customer,'order:'.$order.':on_the_way','DELIVERY_STARTED','Delivery started','Your order is now on the way to your delivery address.','order_updates',$order,$rider);
    }
}
function ayooPushDeliveryPolicy(int $http,string $code,int $attempt): array {
    $retry=($http===0||in_array($http,[401,429,500,502,503,504],true))&&$attempt<7;
    return ['status'=>$http===200?'sent':($retry?'pending':'failed'),'disable_token'=>$code==='UNREGISTERED',
        'delay'=>max($http===429?60:0,min(3600,30*(2**min(6,$attempt))+random_int(0,20)))];
}
function ayooPushCleanHtml(string $html): string {
    // Deliberately small rich-text vocabulary. Strip all attributes, URLs and active content.
    $html=preg_replace('#<(script|style|iframe|object)\b[^>]*>.*?</\1\s*>#is','',$html)??'';
    $html=strip_tags($html,'<p><br><b><strong><i><em><u><ul><ol><li><h2><h3><blockquote>');
    return preg_replace('/<(\/?)([a-z0-9]+)\b[^>]*>/i','<$1$2>',$html)??'';
}
function ayooPushContent(PDO $db,int $id): ?array {
    $s=$db->prepare('SELECT c.*,v.business_name AS vendor_name FROM customer_push_content c LEFT JOIN vendors v ON v.id=c.vendor_id WHERE c.id=?');$s->execute([$id]);return $s->fetch(PDO::FETCH_ASSOC)?:null;
}
function ayooPushContentAvailable(PDO $db,array $c): bool {
    if($c['status']!=='published'||!(int)$c['approved']||empty($c['published_at']))return false;
    $now=(string)$db->query('SELECT UTC_TIMESTAMP()')->fetchColumn();
    if((!empty($c['starts_at'])&&$c['starts_at']>$now)||(!empty($c['expires_at'])&&$c['expires_at']<=$now))return false;
    if(!empty($c['product_id'])) {
        $s=$db->prepare("SELECT p.*,v.business_type,u.status AS vendor_status FROM products p JOIN vendors v ON v.id=p.vendor_id JOIN users u ON u.id=v.user_id WHERE p.id=? AND p.vendor_id=?");$s->execute([$c['product_id'],$c['vendor_id']]);$p=$s->fetch(PDO::FETCH_ASSOC);
        if(!$p||$p['business_type']!=='food'||$p['vendor_status']!=='active'||!(int)$p['is_available']||!(int)$p['is_limited_deal']||($p['stock_quantity']!==null&&(float)$p['stock_quantity']<=0)||!($p['promo_price']>0&&$p['promo_price']<$p['price']))return false;
        if(isset($p['publication_status'])&&$p['publication_status']!=='published')return false;
        if(ayooPushDeleted($db,'product',(int)$p['id'])||ayooPushDeleted($db,'vendor',(int)$c['vendor_id']))return false;
    }
    return true;
}
function ayooPushAudience(PDO $db,array $c,int $customer): bool {
    if(($c['audience']??'all')==='all')return true;
    $ids=json_decode((string)($c['service_city_ids']??'[]'),true)?:[];
    $s=$db->prepare('SELECT latitude,longitude FROM user_addresses WHERE user_id=? AND is_default=1 ORDER BY id DESC LIMIT 1');$s->execute([$customer]);$a=$s->fetch(PDO::FETCH_ASSOC);
    if(!$a||$a['latitude']===null||$a['longitude']===null)return false;
    $city=ayooFindServiceCityByPoint($db,(float)$a['latitude'],(float)$a['longitude'],'customer');
    return $city&&in_array((int)$city['id'],array_map('intval',$ids),true);
}
function ayooPushVendorAllowed(PDO $db,int $vendor): bool {
    $s=$db->prepare('SELECT broadcast_allowed FROM customer_push_vendor_permissions WHERE vendor_id=?');$s->execute([$vendor]);return (bool)$s->fetchColumn();
}
function ayooPushPublish(PDO $db,int $id,int $actor): void {
    // Caller owns the transaction; publication and durable broadcast job are atomic.
    $s=$db->prepare('SELECT * FROM customer_push_content WHERE id=? FOR UPDATE');$s->execute([$id]);$c=$s->fetch(PDO::FETCH_ASSOC);
    if(!$c)throw new InvalidArgumentException('Content not found.');
    if(!(int)$c['approved'])throw new InvalidArgumentException('Approval is required.');
    $db->prepare("UPDATE customer_push_content SET status='published',published_at=COALESCE(published_at,UTC_TIMESTAMP()),updated_by=? WHERE id=?")->execute([$actor?:null,$id]);
    $c=ayooPushContent($db,$id);
    if(!ayooPushContentAvailable($db,$c))throw new InvalidArgumentException('This content is expired, not yet valid, or its product is unavailable.');
    if((int)$c['push_enabled']) {
        if($c['kind']==='vendor_deal'&&!ayooPushVendorAllowed($db,(int)$c['vendor_id']))throw new InvalidArgumentException('Vendor broadcast permission is disabled.');
        $target=(string)($c['target_audience']??'customers');
        if(in_array($target,['customers','all'],true))$db->prepare('INSERT IGNORE INTO customer_push_broadcast_jobs(content_id,publication_key) VALUES(?,?)')->execute([$id,'publication:'.$id]);
        if(in_array($target,['riders','all'],true)) {
            if($c['kind']!=='announcement')throw new InvalidArgumentException('Rider broadcasts must use the Announcement type.');
            $db->prepare('INSERT IGNORE INTO rider_push_broadcast_jobs(content_id,publication_key) VALUES(?,?)')->execute([$id,'rider-publication:'.$id]);
        }
    }
    ayooPushAudit($db,$actor?:null,$id,'published');
}
function ayooPushResolve(PDO $db,int $customer,array $e,bool $forDelivery=false): ?array {
    if((int)$e['customer_id']!==$customer||ayooPushDeleted($db,'customer',$customer))return null;
    if($forDelivery) {
        $now=(string)$db->query('SELECT UTC_TIMESTAMP()')->fetchColumn();
        if($e['expires_at']<=$now||!empty($e['read_at'])||!(int)(ayooPushPreferences($db,$customer)[$e['category']]??0))return null;
    }
    $type=$e['event_type'];$route=['notification_id'=>(string)$e['id'],'type'=>$type];
    if($type==='TEST_PUSH')return $route;
    if(!empty($e['order_id'])) {
        $s=$db->prepare('SELECT * FROM orders WHERE id=? AND customer_id=?');$s->execute([$e['order_id'],$customer]);$o=$s->fetch(PDO::FETCH_ASSOC);
        if(!$o)return null;
        if($e['category']==='chat_messages'&&in_array($o['status'],['delivered','cancelled','rejected'],true))return null;
        if(ayooPushDeleted($db,'order',(int)$o['id']))return null;
        if($forDelivery&&$type==='ORDER_ACCEPTED'&&in_array($o['status'],['pending','cancelled','delivered'],true))return null;
        if($forDelivery&&$type==='ORDER_CANCELLED'&&$o['status']!=='cancelled')return null;
        if($forDelivery&&$type==='PAYMENT_ISSUE_REFUND'&&!in_array($o['payment_status'],['failed','refunded'],true))return null;
        if($forDelivery&&in_array($type,['RIDER_ASSIGNED','RIDER_500M_AWAY','RIDER_100M_AWAY'],true)&&(!in_array($o['status'],['rider_assigned','picked_up','on_the_way'],true)||(int)$o['rider_id']!==(int)$e['rider_id']))return null;
        if($forDelivery&&in_array($type,['RIDER_500M_AWAY','RIDER_100M_AWAY'],true)&&$o['status']!=='on_the_way')return null;
        $route+=['order_id'=>(string)$o['id'],'order_no'=>(string)$o['order_no'],'conversation_id'=>(string)$o['id']];
    } elseif(!empty($e['content_id'])) {
        $c=ayooPushContent($db,(int)$e['content_id']);
        if(!$c||!ayooPushContentAvailable($db,$c)||!ayooPushAudience($db,$c,$customer))return null;
        if($forDelivery&&$c['kind']==='vendor_deal'&&!ayooPushVendorAllowed($db,(int)$c['vendor_id']))return null;
        $route+=['content_id'=>(string)$c['id']];
        $route[match($type){'VENDOR_DEAL'=>'deal_id','AYOO_PROMO'=>'promo_id',default=>'news_id'}]=(string)$c['id'];
    } else return null;
    return $route;
}
function ayooPushDistance(float $a,float $b,float $c,float $d): float {
    $h=sin(deg2rad($c-$a)/2)**2+cos(deg2rad($a))*cos(deg2rad($c))*sin(deg2rad($d-$b)/2)**2;
    return 6371000*2*asin(sqrt(min(1,max(0,$h))));
}
function ayooPushCrossed(?float $previous,float $distance,float $accuracy,int $threshold): bool {
    // Require a prior outside reading and an uncertainty circle fully inside.
    return $previous!==null&&$previous>$threshold&&$distance+$accuracy<=$threshold;
}
function ayooPushProximity(PDO $db,int $rider,float $lat,float $lng,array $input): void {
    $accuracy=filter_var($input['accuracy_meters']??null,FILTER_VALIDATE_FLOAT);
    $at=filter_var($input['recorded_at']??null,FILTER_VALIDATE_INT);
    if($accuracy===false||$accuracy<=0||$accuracy>50||$at===false||$at<time()-45||$at>time()+10)return;
    // Lock the order while checking assignment; caller already holds the GPS transaction.
    $s=$db->prepare("SELECT * FROM orders WHERE rider_id=? AND status='on_the_way' ORDER BY id FOR UPDATE");$s->execute([$rider]);
    foreach($s->fetchAll(PDO::FETCH_ASSOC) as $o) {
        if($o['delivery_latitude']===null||$o['delivery_longitude']===null)continue;
        $id=(int)$o['id'];$distance=ayooPushDistance($lat,$lng,(float)$o['delivery_latitude'],(float)$o['delivery_longitude']);
        $db->prepare('INSERT IGNORE INTO customer_rider_proximity(order_id,rider_id) VALUES(?,?)')->execute([$id,$rider]);
        $s2=$db->prepare('SELECT * FROM customer_rider_proximity WHERE order_id=? FOR UPDATE');$s2->execute([$id]);$p=$s2->fetch(PDO::FETCH_ASSOC);
        $same=(int)$p['rider_id']===$rider;
        if($same&&$p['last_device_at']!==null&&$at<=(int)$p['last_device_at'])continue;
        $gap=$same&&$p['last_device_at']!==null?$at-(int)$p['last_device_at']:null;
        $previous=$gap!==null&&$gap<=90?$p['last_distance']:null;
        // Reject implausible GPS jumps (over 180 km/h); do not re-arm using rejected fixes.
        if($previous!==null&&$gap>0&&ayooPushDistance($lat,$lng,(float)$p['last_latitude'],(float)$p['last_longitude'])/$gap>50)continue;
        $sent500=(int)$p['sent_500'];$sent100=(int)$p['sent_100'];
        foreach([500,100] as $threshold) {
            if((int)$p['sent_'.$threshold]||!ayooPushCrossed($previous===null?null:(float)$previous,$distance,(float)$accuracy,$threshold))continue;
            ayooPushEvent($db,(int)$o['customer_id'],'proximity:'.$id.':'.$threshold,'RIDER_'.$threshold.'M_AWAY','Your rider is nearby',
                $threshold===500?'Your AYOO rider is about 500 meters away! Please get ready.':'Your AYOO rider is very close! Please prepare to receive your order.','rider_arrival',$id,$rider);
            $db->prepare('UPDATE customer_push_events SET expires_at=UTC_TIMESTAMP()+INTERVAL 3 MINUTE WHERE event_key=? AND customer_id=?')->execute(['proximity:'.$id.':'.$threshold,(int)$o['customer_id']]);
            if($threshold===500)$sent500=1;else $sent100=1;
        }
        $db->prepare('UPDATE customer_rider_proximity SET rider_id=?,last_distance=?,last_device_at=?,last_latitude=?,last_longitude=?,sent_500=?,sent_100=?,updated_at=UTC_TIMESTAMP() WHERE order_id=?')->execute([$rider,$distance,$at,$lat,$lng,$sent500,$sent100,$id]);
    }
}
