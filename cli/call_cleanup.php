<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/api/v1/_bootstrap.php';
require_once dirname(__DIR__).'/api/v1/calls/_calls.php';
$db=ayooDb();
try{
 $db->beginTransaction();$db->exec('INSERT IGNORE INTO ayoo_call_locks(user_id) VALUES(0)');$db->query('SELECT user_id FROM ayoo_call_locks WHERE user_id=0 FOR UPDATE')->fetch();
 callSweep($db);
 $db->exec('DELETE FROM ayoo_call_signals WHERE created_at<UTC_TIMESTAMP()-INTERVAL 2 HOUR');
 $db->exec('DELETE FROM ayoo_call_qa_bookings WHERE expires_at<UTC_TIMESTAMP()-INTERVAL 1 DAY');
 $db->exec("DELETE FROM ayoo_calls WHERE ended_at<UTC_TIMESTAMP()-INTERVAL 90 DAY AND state NOT IN ('ringing','accepted')");
 $db->commit();echo "Call lifecycle cleanup completed.\n";
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();fwrite(STDERR,"Call cleanup failed. Check migration and database connectivity.\n");exit(1);}
