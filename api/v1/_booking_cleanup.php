<?php
declare(strict_types=1);
require_once __DIR__.'/_rider_online_session.php';

function ayooBookingTerminal(PDO $db,string $service,int $id):bool {
    $table=match($service){'order'=>'orders','pabili'=>'pabili_requests','pharmacy'=>'pharmacy_requests',default=>null};
    if(!$table)return false;$q=$db->prepare("SELECT status FROM $table WHERE id=?");$q->execute([$id]);return in_array($q->fetchColumn(),['delivered','cancelled','rejected'],true);
}
/** Runs in the delivery transaction; deletes only booking communications, never receipts/evidence. */
function ayooBookingCleanup(PDO $db,string $service,int $id):void {
    if(!ayooLifecycleTable($db,'ayoo_booking_cleanup')||!ayooBookingTerminal($db,$service,$id))return;
    if(ayooLifecycleTable($db,'rider_push_events')){
        $where="e.service=? AND e.service_id=? AND e.category IN('booking_offers','booking_updates','chat_messages')";
        if(ayooLifecycleTable($db,'rider_push_deliveries')){
            if(ayooLifecycleTable($db,'rider_push_attempts'))$db->prepare("DELETE a FROM rider_push_attempts a JOIN rider_push_deliveries d ON d.id=a.delivery_id JOIN rider_push_events e ON e.id=d.event_id WHERE $where")->execute([$service,$id]);
            $db->prepare("DELETE d FROM rider_push_deliveries d JOIN rider_push_events e ON e.id=d.event_id WHERE $where")->execute([$service,$id]);
        }
        $db->prepare("DELETE e FROM rider_push_events e WHERE $where")->execute([$service,$id]);
    }
    $q=$db->prepare('SELECT 1 FROM ayoo_booking_cleanup WHERE service=? AND service_id=?');$q->execute([$service,$id]);
    // Push generators are fenced separately. Repeat deletion is intentional for older rows.
    if($service==='order'&&ayooLifecycleTable($db,'order_messages')){
        $q=$db->prepare('SELECT image_url FROM order_messages WHERE order_id=? AND image_url IS NOT NULL');$q->execute([$id]);
        foreach($q->fetchAll(PDO::FETCH_COLUMN) as $path)if(preg_match('#^/uploads/order-messages/'.$id.'/[a-zA-Z0-9_-]+\.webp$#D',(string)$path))$db->prepare('INSERT IGNORE INTO ayoo_booking_file_purge(relative_path,queued_at_utc) VALUES(?,UTC_TIMESTAMP())')->execute([$path]);
        $db->prepare('DELETE FROM order_messages WHERE order_id=?')->execute([$id]);
        if(ayooLifecycleTable($db,'customer_push_events')){
            $where="e.order_id=? AND e.category='chat_messages'";
            if(ayooLifecycleTable($db,'customer_push_deliveries')){
                if(ayooLifecycleTable($db,'customer_push_attempts'))$db->prepare("DELETE a FROM customer_push_attempts a JOIN customer_push_deliveries d ON d.id=a.delivery_id JOIN customer_push_events e ON e.id=d.event_id WHERE $where")->execute([$id]);
                $db->prepare("DELETE d FROM customer_push_deliveries d JOIN customer_push_events e ON e.id=d.event_id WHERE $where")->execute([$id]);
            }
            $db->prepare("DELETE e FROM customer_push_events e WHERE $where")->execute([$id]);
        }
    }
    if(ayooLifecycleTable($db,'ayoo_calls')){
        // Customer/rider booking calls only. Admin support/audit is separate.
        $where="c.service=? AND c.booking_id=? AND c.caller_role IN('customer','rider') AND c.recipient_role IN('customer','rider')";
        if(ayooLifecycleTable($db,'ayoo_call_signals'))$db->prepare("DELETE s FROM ayoo_call_signals s JOIN ayoo_calls c ON c.id=s.call_id WHERE $where")->execute([$service,$id]);
        if(ayooLifecycleTable($db,'ayoo_call_locks'))$db->prepare("UPDATE ayoo_call_locks l JOIN ayoo_calls c ON c.id=l.call_id SET l.call_id=NULL WHERE $where")->execute([$service,$id]);
        $db->prepare("DELETE c FROM ayoo_calls c WHERE $where")->execute([$service,$id]);
    }
    $db->prepare('INSERT INTO ayoo_booking_cleanup(service,service_id,cleaned_at_utc) VALUES(?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE cleaned_at_utc=UTC_TIMESTAMP()')->execute([$service,$id]);
}
function ayooBookingCleanupSweep(PDO $db,int $limit=100):int {
    if(!ayooLifecycleTable($db,'ayoo_booking_cleanup'))return 0;$limit=max(1,min(500,$limit));$count=0;
    foreach(['order'=>'orders','pabili'=>'pabili_requests','pharmacy'=>'pharmacy_requests'] as $service=>$table){
        $q=$db->query("SELECT b.id FROM $table b LEFT JOIN ayoo_booking_cleanup c ON c.service='$service' AND c.service_id=b.id WHERE b.status IN('delivered','cancelled','rejected') AND c.service_id IS NULL ORDER BY b.id LIMIT $limit");
        foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id){$own=!$db->inTransaction();if($own)$db->beginTransaction();try{ayooBookingCleanup($db,$service,(int)$id);if($own)$db->commit();$count++;}catch(Throwable $e){if($own&&$db->inTransaction())$db->rollBack();throw $e;}}
    }
    return $count;
}
function ayooBookingPurgeFiles(PDO $db,string $root):int {
    $base=realpath($root.'/uploads/order-messages');if(!$base)return 0;$n=0;
    foreach($db->query('SELECT relative_path FROM ayoo_booking_file_purge ORDER BY queued_at_utc LIMIT 200')->fetchAll(PDO::FETCH_COLUMN) as $path){
        if(!preg_match('#^/uploads/order-messages/[0-9]+/[a-zA-Z0-9_-]+\.webp$#D',$path))continue;
        $file=$root.$path;$real=realpath($file);
        if($real!==false&&(!str_starts_with(str_replace('\\','/',$real),rtrim(str_replace('\\','/',$base),'/').'/')||is_link($file)))continue;
        if($real===false||@unlink($real)){$db->prepare('DELETE FROM ayoo_booking_file_purge WHERE relative_path=?')->execute([$path]);$n++;}
    }return $n;
}
