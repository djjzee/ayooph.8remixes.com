<?php
declare(strict_types=1);
require_once __DIR__.'/_operators.php';
function ayooTransferTable(PDO $pdo,string $table):bool {
 $q=$pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$table]);return (bool)$q->fetchColumn();
}
function ayooTransferReady(PDO $pdo):bool {return ayooOperatorReady($pdo)&&ayooTransferTable($pdo,'ayoo_operator_transfer_history');}
function ayooTransferInstall(PDO $pdo):void {
 if(!ayooOperatorReady($pdo)||$pdo->inTransaction())throw new RuntimeException('Install operator enrollment tables first.');
 $pdo->exec("CREATE TABLE IF NOT EXISTS ayoo_operator_transfer_history (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,rider_id BIGINT UNSIGNED NOT NULL,application_id BIGINT UNSIGNED NOT NULL,
 from_operator_id BIGINT UNSIGNED NULL,to_operator_id BIGINT UNSIGNED NULL,previous_linked_at DATETIME NULL,
 changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,actor_admin_id BIGINT UNSIGNED NOT NULL,reason VARCHAR(500) NOT NULL,
 INDEX(rider_id,id),INDEX(from_operator_id,changed_at),INDEX(to_operator_id,changed_at)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function ayooTransferAdmin(array $admin):bool {return (int)($admin['id']??0)>0&&in_array($admin['admin_level']??'',['master','ceo'],true);}
function ayooTransferNotDeleted(PDO $pdo,string $type,string $alias):string {
 return ayooTransferTable($pdo,'deleted_data')?"NOT EXISTS (SELECT 1 FROM deleted_data dd WHERE dd.entity_type=".$pdo->quote($type)." AND dd.entity_id=".$alias.".id)":"1=1";
}
function ayooTransferRows(PDO $pdo,string $sql,array $args=[]):array {$q=$pdo->prepare($sql);$q->execute($args);return $q->fetchAll(PDO::FETCH_ASSOC);}
function ayooTransferCurrent(PDO $pdo,int $rid):?array {
 $trash=ayooTransferNotDeleted($pdo,'rider','r');
 $rows=ayooTransferRows($pdo,"SELECT r.id,r.vehicle_type,r.online_status,u.name,u.status account_status,pa.id application_id,pa.status application_status,ar.operator_id,ar.linked_at,o.display_name operator_name FROM riders r JOIN users u ON u.id=r.user_id AND u.role='rider' LEFT JOIN partner_applications pa ON pa.id=(SELECT MAX(p.id) FROM partner_applications p WHERE p.user_id=u.id AND p.partner_type='rider') LEFT JOIN ayoo_operator_riders ar ON ar.rider_id=r.id LEFT JOIN ayoo_operators o ON o.id=ar.operator_id WHERE r.id=? AND $trash",[$rid]);
 return $rows[0]??null;
}
function ayooTransferValidate(array $r,int $expected,string $expectedLink,int $target,string $reason):void {
 if((int)($r['operator_id']??0)!==$expected||(string)($r['linked_at']??'')!==$expectedLink)throw new RuntimeException('Rider affiliation changed. Refresh the page before retrying.');
 if($target<0||$expected===$target)throw new RuntimeException('Choose a different operator or Direct AYOO.');
 if(($r['online_status']??'')!=='offline')throw new RuntimeException('Ask the rider to go offline before changing affiliation.');
 if(!in_array($r['account_status']??'',['active','pending'],true)||!in_array($r['application_status']??'',['approved','pending','changes_requested'],true)||empty($r['application_id']))throw new RuntimeException('An existing eligible rider application is required. Review the rider registration first.');
 if(trim($reason)===''||mb_strlen($reason)>500)throw new RuntimeException('A transfer reason is required (maximum 500 characters).');
}
function ayooTransferHasJobs(PDO $pdo,int $rid):bool {
 foreach(['orders','pabili_requests','pharmacy_requests'] as $table){
  // Fail closed on any assigned, nonterminal booking, including unrecognized future statuses.
  $q=$pdo->prepare("SELECT id FROM $table WHERE rider_id=? AND status NOT IN('delivered','cancelled','rejected','failed') LIMIT 1 FOR UPDATE");$q->execute([$rid]);if($q->fetchColumn())return true;
 }
 if(ayooTransferTable($pdo,'ayoo_dispatch_assignments')){
  $q=$pdo->prepare("SELECT id FROM ayoo_dispatch_assignments WHERE rider_id=? AND state IN('active','queued') LIMIT 1 FOR UPDATE");$q->execute([$rid]);if($q->fetchColumn())return true;
 }
 return false;
}
function ayooTransferRider(PDO $pdo,array $admin,int $rid,int $expected,string $expectedLink,int $target,string $reason):void {
 if(!ayooTransferAdmin($admin))throw new RuntimeException('Only CEO and Super Admin can change operator affiliation.');
 if(!ayooTransferReady($pdo)||$pdo->inTransaction())throw new RuntimeException('Operator transfer setup is required.');
 $reason=trim($reason);
 try{
  $pdo->beginTransaction();
  // Same rider lock as Smart Dispatch; no status/dispatch mutation is performed.
  $q=$pdo->prepare("SELECT r.id FROM riders r JOIN users u ON u.id=r.user_id AND u.role='rider' WHERE r.id=? FOR UPDATE");$q->execute([$rid]);if(!$q->fetchColumn())throw new RuntimeException('Rider not found.');
  $r=ayooTransferCurrent($pdo,$rid);if(!$r)throw new RuntimeException('Rider not found or deleted.');
  ayooTransferValidate($r,$expected,$expectedLink,$target,$reason);
  if(ayooTransferHasJobs($pdo,$rid))throw new RuntimeException('Finish all active or queued jobs before changing operator.');
  if($target){
   $q=$pdo->prepare("SELECT o.id FROM ayoo_operators o JOIN ayoo_operator_applications a ON a.id=o.application_id WHERE o.id=? AND o.status='active' AND a.status='approved' FOR UPDATE");$q->execute([$target]);if(!$q->fetchColumn())throw new RuntimeException('Target operator must be active and approved.');
  }
  $pdo->prepare('INSERT INTO ayoo_operator_transfer_history(rider_id,application_id,from_operator_id,to_operator_id,previous_linked_at,actor_admin_id,reason) VALUES(?,?,?,?,?,?,?)')->execute([$rid,(int)$r['application_id'],$expected?:null,$target?:null,$r['linked_at']??null,(int)$admin['id'],$reason]);
  if($target){
   if($expected)$pdo->prepare('UPDATE ayoo_operator_riders SET operator_id=?,application_id=?,linked_at=NOW() WHERE rider_id=?')->execute([$target,(int)$r['application_id'],$rid]);
   else $pdo->prepare('INSERT INTO ayoo_operator_riders(rider_id,operator_id,application_id,linked_at) VALUES(?,?,?,NOW())')->execute([$rid,$target,(int)$r['application_id']]);
  }else $pdo->prepare('DELETE FROM ayoo_operator_riders WHERE rider_id=?')->execute([$rid]);
  // Revoke access at both ends, including grants left over from an earlier affiliation.
  // Equipment quantities and previous attendance records are retained.
  if(ayooTransferTable($pdo,'ayoo_operator_portal_riders')){
   $pdo->prepare("UPDATE ayoo_operator_portal_riders SET contact_granted=0,grant_note='',documents_granted=0,documents_grant_note='' WHERE rider_id=? AND operator_id IN (?,?)")->execute([$rid,$expected,$target]);
  }
  if(ayooTransferTable($pdo,'ayoo_operator_activity_cursor'))$pdo->prepare('DELETE FROM ayoo_operator_activity_cursor WHERE rider_id=?')->execute([$rid]);
  $pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
