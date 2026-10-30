<?php
declare(strict_types=1);

/** Earlier financial-mode/calling migrations required by the existing Admin. */
function ayooFinancialSchemaColumns():array {
 return [
  'orders'=>'financial_livemode','pabili_requests'=>'financial_livemode','pharmacy_requests'=>'financial_livemode',
  'financial_adjustments'=>'livemode','vendor_payout_requests'=>'livemode','rider_payout_requests'=>'livemode',
  'ayoo_wallet_events'=>'livemode','ayoo_phase6_events'=>'livemode','ayoo_phase6_settlements'=>'livemode',
  'ayoo_phase6_payout_batches'=>'livemode','ayoo_phase6_vendor_pending'=>'livemode',
 ];
}
function ayooSchemaTable(PDO $pdo,string $table):bool {
 $q=$pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$q->execute([$table]);return (bool)$q->fetchColumn();
}
function ayooSchemaColumn(PDO $pdo,string $table,string $column):bool {
 $q=$pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');$q->execute([$table,$column]);return (bool)$q->fetchColumn();
}
function ayooAdminMissingPrerequisites(PDO $pdo):array {
 $missing=[];
 foreach(ayooFinancialSchemaColumns() as $table=>$column){
  // Optional Phase 6 tables are checked only when that earlier module exists.
  if(!ayooSchemaTable($pdo,$table)){if(!str_starts_with($table,'ayoo_phase6_'))$missing[]=$table;continue;}
  if(!ayooSchemaColumn($pdo,$table,$column))$missing[]=$table.'.'.$column;
 }
 if(!ayooSchemaTable($pdo,'ayoo_private_contact_audit'))$missing[]='ayoo_private_contact_audit';
 return $missing;
}
function ayooUnclassifiedFinancialRows(PDO $pdo):array {
 $counts=[];
 foreach(ayooFinancialSchemaColumns() as $table=>$column){
  if(!ayooSchemaTable($pdo,$table)||!ayooSchemaColumn($pdo,$table,$column))continue;
  $n=(int)$pdo->query('SELECT COUNT(*) FROM `'.$table.'` WHERE `'.$column.'` IS NULL OR `'.$column.'` NOT IN(0,1)')->fetchColumn();
  if($n)$counts[$table]=$n;
 }
 return $counts;
}
function ayooAdminRequireSchema(PDO $pdo):void {
 $missing=ayooAdminMissingPrerequisites($pdo);if(!$missing)return;
 http_response_code(503);header('Content-Type: text/html; charset=utf-8');
 $details=htmlspecialchars(implode(', ',$missing),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
 echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AYOO database update required</title><link rel="stylesheet" href="assets/admin.css"><main class="panel" style="max-width:800px;margin:48px auto;padding:24px"><h1>Database update required</h1><p>This database is missing an earlier financial-mode or contact-audit migration. No financial data has been changed.</p><p>Back up the database and apply the reviewed AYOO_ADMIN_DATABASE_PREREQUISITES.sql before continuing. MySQL installations should use the schema-aware local installer.</p><details><summary>Missing database requirements</summary><p>'.$details.'</p></details><p>Contact-audit and payment-mode protections remain enabled.</p></main></html>';exit;
}
