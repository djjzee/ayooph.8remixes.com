<?php
declare(strict_types=1);
require_once __DIR__.'/_admin.php';
require_once __DIR__.'/_operations_monitor.php';
$admin=requireAdminPermission('monitoring.manage');$pdo=adminDb();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Method not allowed.');}verifyCsrf();
if(!ayooEnvironmentIsTest()){http_response_code(403);exit('Phase 11 changes are restricted to TEST until production activation is approved.');}
$action=(string)($_POST['operation_action']??'');
try{
 if($action==='alert_update'){
  $id=(int)($_POST['alert_id']??0);$next=(string)($_POST['status']??'');$note=trim((string)($_POST['notes']??''));$assignee=(int)($_POST['assigned_admin_id']??0);
  $pdo->beginTransaction();$alert=opsApplyAlertTransition($pdo,$id,(int)$admin['id'],$next,$note,$assignee,adminHasPermission('monitoring.finance',$admin));
  $pdo->prepare('INSERT INTO admin_audit_logs(admin_user_id,action,entity_type,entity_id,details_json,ip_address) VALUES(?,?,?,?,?,?)')->execute([(int)$admin['id'],'monitoring.alert.updated','operational_alert',$id,json_encode(['from'=>$alert['status'],'to'=>$next,'assignee'=>$assignee?:null],JSON_THROW_ON_ERROR),substr((string)($_SERVER['REMOTE_ADDR']??''),0,64)]);$pdo->commit();flash('success','Alert updated.');
 }elseif($action==='settings_save'){
  if(!adminHasPermission('monitoring.settings',$admin)||!in_array((string)$admin['admin_level'],['master','ceo'],true))throw new RuntimeException('Monitoring settings require Master/CEO authorization.');
  $spec=['monitor_vendor_acceptance_minutes'=>[1,1440],'monitor_preparation_delay_minutes'=>[1,1440],'monitor_rider_assignment_minutes'=>[1,1440],'monitor_pickup_delay_minutes'=>[1,1440],'monitor_delivery_delay_minutes'=>[1,2880],'monitor_stuck_status_minutes'=>[1,2880],'monitor_cod_warning_hours'=>[0,168],'monitor_stale_gps_minutes'=>[1,1440],'monitor_critical_escalation_minutes'=>[1,1440],'monitor_reminder_minutes'=>[5,1440],'monitor_max_repeat_notifications'=>[0,20],'monitor_quiet_hours_start'=>[0,23],'monitor_quiet_hours_end'=>[0,23]];
  $values=[];foreach($spec as $key=>[$min,$max]){$v=filter_var($_POST[$key]??null,FILTER_VALIDATE_INT);if($v===false||$v<$min||$v>$max)throw new InvalidArgumentException('Invalid monitoring threshold: '.$key);$values[$key]=(string)$v;}
  foreach(['monitor_in_app_enabled','monitor_email_enabled','monitor_push_enabled'] as $key)$values[$key]=isset($_POST[$key])?'1':'0';
  $severity=(string)($_POST['monitor_severity_threshold']??'warning');if(!in_array($severity,['info','warning','critical'],true))throw new InvalidArgumentException('Invalid severity threshold.');$values['monitor_severity_threshold']=$severity;
  if($values['monitor_email_enabled']==='1'||$values['monitor_push_enabled']==='1')throw new RuntimeException('Email/push delivery is not configured. Keep external channels disabled.');
  $pdo->beginTransaction();$current=opsSettings($pdo);$batch=bin2hex(random_bytes(16));$ins=$pdo->prepare('INSERT INTO ayoo_phase1_financial_versions(setting_key,setting_value,old_value,effective_at_utc,changed_by,ip_address,batch_id,changed_at_utc) VALUES(?,?,?,UTC_TIMESTAMP(6),?,?,?,UTC_TIMESTAMP(6))');$changed=[];
  foreach($values as $key=>$value){$old=(string)($current[$key]??'');if($old===$value)continue;$ins->execute([$key,$value,$old,(int)$admin['id'],substr((string)($_SERVER['REMOTE_ADDR']??''),0,64),$batch]);$changed[$key]=['old'=>$old,'new'=>$value];}
  $pdo->prepare('INSERT INTO admin_audit_logs(admin_user_id,action,entity_type,details_json,ip_address) VALUES(?,?,?,?,?)')->execute([(int)$admin['id'],'monitoring.settings.saved','ayoo_phase1_financial_settings',json_encode(['environment'=>ayooEnvironmentMode(),'changes'=>$changed],JSON_THROW_ON_ERROR),substr((string)($_SERVER['REMOTE_ADDR']??''),0,64)]);$pdo->commit();flash('success',count($changed).' monitoring setting(s) updated and audited.');
 }else throw new InvalidArgumentException('Unknown monitoring action.');
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('error',$e->getMessage());}
header('Location: operations.php'.($action==='settings_save'?'?view=settings':''));
