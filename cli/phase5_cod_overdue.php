<?php
declare(strict_types=1);
/** Local cron example: php cli/phase5_cod_overdue.php (every 15 minutes).
 * Dynamic overdue blocking is already calculated at request time; this job persists
 * audit and alert rows once per overdue obligation for Admin review.
 */
if(PHP_SAPI!=='cli'){http_response_code(403);exit("CLI only\n");}
require_once dirname(__DIR__).'/config/environment.php';
require_once dirname(__DIR__).'/api/v1/_phase5_cod.php';
if(!ayooP5Enabled()){fwrite(STDERR,"COD scan disabled outside TEST.\n");exit(1);}
$pdo=require dirname(__DIR__).'/config/database.php';
$rows=$pdo->query("SELECT id,rider_id,service,service_id,outstanding_amount FROM ayoo_phase5_cod_obligations WHERE collected_at_utc IS NOT NULL AND due_at_utc<UTC_TIMESTAMP(6) AND outstanding_amount>0 AND state NOT IN ('released','settled') ORDER BY id LIMIT 1000")->fetchAll(PDO::FETCH_ASSOC);
$new=0;
foreach($rows as $ob){
  try{
    $pdo->beginTransaction();
    ayooP5LockAccount($pdo,(int)$ob['rider_id']);
    $check=$pdo->prepare('SELECT id,outstanding_amount FROM ayoo_phase5_cod_obligations WHERE id=? AND collected_at_utc IS NOT NULL AND due_at_utc<UTC_TIMESTAMP(6) AND outstanding_amount>0 FOR UPDATE');$check->execute([(int)$ob['id']]);$fresh=$check->fetch(PDO::FETCH_ASSOC);
    if($fresh){$q=$pdo->prepare("INSERT IGNORE INTO ayoo_phase5_cod_alerts(obligation_id,alert_type,rider_id) VALUES(?,'overdue',?)");$q->execute([(int)$ob['id'],(int)$ob['rider_id']]);if($q->rowCount()===1){
        ayooP5Audit($pdo,(int)$ob['rider_id'],'cod.overdue_detected',(int)$ob['id'],null,'system',null,['amount'=>$fresh['outstanding_amount'],'action'=>'New COD bookings restricted by effective-dated policy']);$new++;
    }}
    $pdo->commit();
  }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,'Overdue alert failed for obligation '.(int)$ob['id']."\n");}
}
echo "Phase 5 TEST: new overdue alerts={$new}\n";
