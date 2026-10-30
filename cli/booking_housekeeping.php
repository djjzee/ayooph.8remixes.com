<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/api/v1/_bootstrap.php';
require_once dirname(__DIR__).'/api/v1/_booking_cleanup.php';
require_once dirname(__DIR__).'/api/v1/_smart_dispatch.php';
$db=ayooDb();$key='ayoo_booking_housekeeping_'.(string)$db->query('SELECT DATABASE()')->fetchColumn();$q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$key]);if(!(int)$q->fetchColumn())exit;
try{
    $n=ayooBookingCleanupSweep($db,200);$files=ayooBookingPurgeFiles($db,dirname(__DIR__));
    if(ayooSharedReady($db))foreach($db->query("SELECT DISTINCT rider_id FROM ayoo_shared_trips WHERE state IN('active','exception') ORDER BY rider_id LIMIT 100")->fetchAll(PDO::FETCH_COLUMN) as $rid)try{ayooSharedReconcile($db,(int)$rid);}catch(Throwable $e){error_log('[AYOO shared-trip housekeeping] '.get_class($e));}
    echo "Completed booking communications cleaned: $n; chat attachments removed: $files.\n";
}finally{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$key]);}
