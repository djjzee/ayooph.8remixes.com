<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/config/environment.php';

function opsTable(PDO $pdo,string $table):bool {
 static $cache=[];$key=spl_object_id($pdo).':'.$table;if(isset($cache[$key]))return $cache[$key];
 $q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$q->execute([$table]);return $cache[$key]=(int)$q->fetchColumn()>0;
}
function opsScalar(PDO $pdo,string $sql,array $params=[]):float { $q=$pdo->prepare($sql);$q->execute($params);return (float)$q->fetchColumn(); }
function opsRows(PDO $pdo,string $sql,array $params=[]):array { $q=$pdo->prepare($sql);$q->execute($params);return $q->fetchAll(PDO::FETCH_ASSOC); }
function opsSettings(PDO $pdo):array {
 $out=[];if(!opsTable($pdo,'ayoo_phase1_financial_settings'))return $out;
 $rows=opsRows($pdo,"SELECT d.setting_key,COALESCE((SELECT v.setting_value FROM ayoo_phase1_financial_versions v WHERE v.setting_key=d.setting_key AND v.effective_at_utc<=UTC_TIMESTAMP(6) ORDER BY v.effective_at_utc DESC,v.id DESC LIMIT 1),d.default_value) setting_value FROM ayoo_phase1_financial_settings d WHERE d.setting_group='monitoring'");
 foreach($rows as $r)$out[(string)$r['setting_key']]=(string)$r['setting_value'];return $out;
}
function opsInt(array $settings,string $key,int $fallback,int $min=0,int $max=10080):int { return max($min,min($max,(int)($settings[$key]??$fallback))); }
function opsFingerprint(string $type,string $refType,string|int $refId):string { return hash('sha256',ayooEnvironmentMode().'|'.$type.'|'.$refType.'|'.$refId); }
function opsCategoryIsFinancial(string $category):bool { return in_array($category,['cod','payment','settlement'],true); }
function opsNotifyAdmins(PDO $pdo,int $alertId,string $category,string $severity):void {
 $settings=opsSettings($pdo);if(($settings['monitor_in_app_enabled']??'1')!=='1')return;
 $rank=['info'=>0,'warning'=>1,'critical'=>2];$threshold=(string)($settings['monitor_severity_threshold']??'warning');if(($rank[$severity]??0)<($rank[$threshold]??1))return;
 $financial=opsCategoryIsFinancial($category);
 $sql="SELECT DISTINCT u.id FROM users u JOIN admin_profiles ap ON ap.user_id=u.id LEFT JOIN admin_role_permissions rp ON rp.role_id=ap.role_id WHERE u.role='admin' AND u.status='active' AND (ap.admin_level='master' OR rp.permission_key=".($financial?"'monitoring.finance'":"'monitoring.view'").')';
 $ins=$pdo->prepare("INSERT IGNORE INTO ayoo_operational_alert_notifications(alert_id,admin_user_id,delivery_channel,last_notified_at_utc) VALUES(?,?,'in_app',UTC_TIMESTAMP(6))");
 foreach($pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN) as $id)$ins->execute([$alertId,(int)$id]);
}
function opsUpsert(PDO $pdo,string $type,string $category,string $severity,string $refType,string|int $refId,string $description,array $metadata=[]):array {
 if(!in_array($category,['order','rider','vendor','cod','payment','settlement','system'],true)||!in_array($severity,['info','warning','critical'],true))throw new InvalidArgumentException('Invalid alert classification.');
 $fp=opsFingerprint($type,$refType,$refId);$prior=$pdo->prepare('SELECT id FROM ayoo_operational_alerts WHERE active_fingerprint=? LIMIT 1');$prior->execute([$fp]);$old=(int)($prior->fetchColumn()?:0);
 $sql="INSERT INTO ayoo_operational_alerts(environment,alert_type,category,severity,reference_type,reference_id,description,fingerprint,metadata_json) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id),severity=VALUES(severity),description=VALUES(description),metadata_json=VALUES(metadata_json),last_detected_at_utc=UTC_TIMESTAMP(6),occurrence_count=occurrence_count+1";
 $q=$pdo->prepare($sql);$q->execute([ayooEnvironmentMode(),$type,$category,$severity,$refType,(string)$refId,mb_substr($description,0,500),$fp,$metadata?json_encode($metadata,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE):null]);
 $id=$old>0?$old:(int)$pdo->lastInsertId();
 $h=$pdo->prepare("INSERT INTO ayoo_operational_alert_history(alert_id,action,safe_note) VALUES(?,?,?)");$h->execute([$id,$old?'detected':'created',$old?'Condition detected again':'Monitoring condition opened']);
 if(!$old)opsNotifyAdmins($pdo,$id,$category,$severity);
 return ['id'=>$id,'fingerprint'=>$fp,'created'=>$old===0];
}
function opsResolveMissing(PDO $pdo,array $types,array $seen,string $note):int {
 if(!$types)return 0;$typeMarks=implode(',',array_fill(0,count($types),'?'));$params=[ayooEnvironmentMode(),...$types];
 $sql="SELECT id,status FROM ayoo_operational_alerts WHERE environment=? AND status IN ('open','acknowledged','in_progress') AND alert_type IN ($typeMarks)";
 if($seen){$marks=implode(',',array_fill(0,count($seen),'?'));$sql.=" AND fingerprint NOT IN ($marks)";$params=[...$params,...$seen];}
 $rows=opsRows($pdo,$sql,$params);$up=$pdo->prepare("UPDATE ayoo_operational_alerts SET status='resolved',resolution_notes=?,resolved_at_utc=UTC_TIMESTAMP(6) WHERE id=? AND status IN ('open','acknowledged','in_progress')");
 $hist=$pdo->prepare("INSERT INTO ayoo_operational_alert_history(alert_id,action,from_status,to_status,safe_note) VALUES(?,'resolved',?,'resolved',?)");$n=0;
 foreach($rows as $r){$up->execute([$note,(int)$r['id']]);if($up->rowCount()){ $hist->execute([(int)$r['id'],$r['status'],$note]);$n++; }}return $n;
}
function opsApplyAlertTransition(PDO $pdo,int $id,int $adminId,string $next,string $note,int $assignee,bool $financeAuthorized):array {
 if($id<1||$adminId<1||!in_array($next,['acknowledged','in_progress','resolved','dismissed'],true))throw new InvalidArgumentException('Invalid alert update.');
 $q=$pdo->prepare('SELECT * FROM ayoo_operational_alerts WHERE id=? AND environment=? FOR UPDATE');$q->execute([$id,ayooEnvironmentMode()]);$alert=$q->fetch(PDO::FETCH_ASSOC);if(!$alert)throw new RuntimeException('Alert not found.');
 if(opsCategoryIsFinancial((string)$alert['category'])&&!$financeAuthorized)throw new RuntimeException('Finance alert permission is required.');
 if(in_array($next,['resolved','dismissed'],true)&&mb_strlen(trim($note))<8)throw new InvalidArgumentException('Resolution or dismissal requires at least 8 characters of notes.');
 if($assignee>0){$a=$pdo->prepare("SELECT u.id FROM users u JOIN admin_profiles ap ON ap.user_id=u.id WHERE u.id=? AND u.role='admin' AND u.status='active'");$a->execute([$assignee]);if(!$a->fetchColumn())throw new InvalidArgumentException('Choose an active staff account.');}
 $ack=$next==='acknowledged'?'UTC_TIMESTAMP(6)':'acknowledged_at_utc';$resolved=in_array($next,['resolved','dismissed'],true)?'UTC_TIMESTAMP(6)':'NULL';
 $pdo->prepare("UPDATE ayoo_operational_alerts SET status=?,assigned_admin_id=?,resolution_notes=?,acknowledged_at_utc=$ack,resolved_at_utc=$resolved WHERE id=?")->execute([$next,$assignee?:null,$note!==''?mb_substr($note,0,1000):null,$id]);
 $histAction=match($next){'acknowledged'=>'acknowledged','in_progress'=>'started','resolved'=>'resolved',default=>'dismissed'};$pdo->prepare('INSERT INTO ayoo_operational_alert_history(alert_id,action,from_status,to_status,actor_admin_id,safe_note) VALUES(?,?,?,?,?,?)')->execute([$id,$histAction,$alert['status'],$next,$adminId,$note!==''?mb_substr($note,0,1000):null]);
 $pdo->prepare("UPDATE ayoo_operational_alert_notifications SET is_read=1,read_at_utc=UTC_TIMESTAMP(6) WHERE alert_id=? AND admin_user_id=?")->execute([$id,$adminId]);return $alert;
}
function opsRecordPaymentWebhookIssue(PDO $pdo,string $eventId,string $eventType,string $kind):void {
 if(!opsTable($pdo,'ayoo_operational_alerts'))return;$eventId=mb_substr(trim($eventId)!==''?$eventId:'unknown',0,96);$eventType=mb_substr($eventType,0,80);
 if($kind==='duplicate')opsUpsert($pdo,'duplicate_webhook_attempt','payment','info','webhook_event',$eventId,'A previously processed signed webhook event was received again.',['event_type'=>$eventType]);
 elseif($kind==='failed')opsUpsert($pdo,'webhook_processing_failed','payment','critical','webhook_event',$eventId,'A verified payment webhook could not be processed; reconciliation is required.',['event_type'=>$eventType]);
}
function opsRunMonitor(PDO $pdo,string $jobKey='phase11_monitor'):array {
 if(!ayooEnvironmentIsTest())throw new RuntimeException('Phase 11 monitoring activation is restricted to TEST until separately approved.');
 if(!opsTable($pdo,'ayoo_operational_alerts'))throw new RuntimeException('Import migration 043 first.');
 if((int)opsScalar($pdo,"SELECT GET_LOCK(CONCAT('ayoo:',DATABASE(),':phase11-monitor'),0)")!==1)return ['status'=>'skipped','detected'=>0,'resolved'=>0,'message'=>'Another monitor run owns the lock.'];
 $run=bin2hex(random_bytes(16));$pdo->prepare("INSERT INTO ayoo_monitor_job_runs(environment,job_key,run_key,status) VALUES(?,?,?,'running')")->execute([ayooEnvironmentMode(),$jobKey,$run]);$runId=(int)$pdo->lastInsertId();
 $detected=0;$resolved=0;$settings=opsSettings($pdo);
 try {
  $groups=[];
  $orderSpecs=[
   ['vendor_acceptance_delay','warning',"status='pending'",opsInt($settings,'monitor_vendor_acceptance_minutes',5),'Vendor has not accepted this order'],
   ['preparation_delay','warning',"status IN ('accepted','preparing')",opsInt($settings,'monitor_preparation_delay_minutes',30),'Order preparation exceeds its warning window'],
   ['rider_assignment_delay','warning',"status='ready_for_pickup' AND rider_id IS NULL",opsInt($settings,'monitor_rider_assignment_minutes',10),'Ready order is still waiting for a rider'],
   ['pickup_delay','warning',"status IN ('ready_for_pickup','rider_assigned') AND rider_id IS NOT NULL",opsInt($settings,'monitor_pickup_delay_minutes',15),'Assigned rider pickup is delayed'],
   ['delivery_delay','critical',"status IN ('picked_up','on_the_way')",opsInt($settings,'monitor_delivery_delay_minutes',60),'Delivery progress exceeds its warning window'],
   ['stuck_order_status','warning',"status NOT IN ('delivered','cancelled')",opsInt($settings,'monitor_stuck_status_minutes',90),'Order status has not changed within the configured window'],
  ];
  foreach($orderSpecs as [$type,$severity,$where,$minutes,$text]){$seen=[];$rows=opsRows($pdo,"SELECT id,order_no,status,TIMESTAMPDIFF(MINUTE,updated_at,NOW()) age_minutes FROM orders WHERE $where AND updated_at<DATE_SUB(NOW(),INTERVAL ? MINUTE) ORDER BY id LIMIT 500",[$minutes]);foreach($rows as $r){$a=opsUpsert($pdo,$type,'order',$severity,'order',(int)$r['id'],$text.' ('.(int)$r['age_minutes'].' minutes).',['order_no'=>$r['order_no'],'status'=>$r['status'],'threshold_minutes'=>$minutes]);$seen[]=$a['fingerprint'];$detected++;}$resolved+=opsResolveMissing($pdo,[$type],$seen,'Underlying order condition cleared.');}

  $gpsType='stale_rider_gps';$seen=[];$gps=opsInt($settings,'monitor_stale_gps_minutes',5);foreach(opsRows($pdo,"SELECT id,TIMESTAMPDIFF(MINUTE,last_location_at,NOW()) age_minutes FROM riders WHERE online_status IN ('online','busy') AND (last_location_at IS NULL OR last_location_at<DATE_SUB(NOW(),INTERVAL ? MINUTE)) ORDER BY id LIMIT 500",[$gps]) as $r){$a=opsUpsert($pdo,$gpsType,'rider','warning','rider',(int)$r['id'],'Online rider GPS is stale; use the last-known timestamp only.',['age_minutes'=>$r['age_minutes'],'threshold_minutes'=>$gps]);$seen[]=$a['fingerprint'];$detected++;}$resolved+=opsResolveMissing($pdo,[$gpsType],$seen,'Rider GPS freshness recovered.');

  if(opsTable($pdo,'ayoo_phase5_cod_obligations')){
   $warningHours=opsInt($settings,'monitor_cod_warning_hours',2,0,168);
   foreach([['cod_deadline_approaching','warning',"due_at_utc>UTC_TIMESTAMP() AND due_at_utc<=DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? HOUR)",'COD remittance deadline is approaching'],['cod_remittance_overdue','critical',"due_at_utc<=UTC_TIMESTAMP()",'Collected COD is overdue for remittance']] as [$type,$severity,$where,$text]){$seen=[];$params=$type==='cod_deadline_approaching'?[$warningHours]:[];$rows=opsRows($pdo,"SELECT id,rider_id,outstanding_amount,due_at_utc,state FROM ayoo_phase5_cod_obligations WHERE outstanding_amount>0 AND state IN ('collected','partial','disputed','investigation') AND $where ORDER BY due_at_utc LIMIT 500",$params);foreach($rows as $r){$a=opsUpsert($pdo,$type,'cod',$severity,'cod_obligation',(int)$r['id'],$text.'.',['rider_id'=>(int)$r['rider_id'],'outstanding_amount'=>$r['outstanding_amount'],'due_at_utc'=>$r['due_at_utc']]);$seen[]=$a['fingerprint'];$detected++;}$resolved+=opsResolveMissing($pdo,[$type],$seen,'COD obligation no longer meets this alert condition.');}
  }
  if(opsTable($pdo,'browser_payment_sessions')){
   foreach([['payment_failed','critical',"status='failed'",'Payment session failed'],['payment_verification_timeout','warning',"status IN ('pending','awaiting_payment') AND created_at<DATE_SUB(NOW(),INTERVAL 30 MINUTE)",'Payment verification is still pending']] as [$type,$severity,$where,$text]){$seen=[];foreach(opsRows($pdo,"SELECT id,checkout_ref,status,last_error FROM browser_payment_sessions WHERE $where ORDER BY id DESC LIMIT 500") as $r){$a=opsUpsert($pdo,$type,'payment',$severity,'payment_session',(int)$r['id'],$text.'.',['checkout_ref'=>$r['checkout_ref'],'status'=>$r['status']]);$seen[]=$a['fingerprint'];$detected++;}$resolved+=opsResolveMissing($pdo,[$type],$seen,'Payment exception cleared or reconciled.');}
  }
  foreach([['vendor_payout_requests','vendor_payout_delay','vendor'],['rider_payout_requests','rider_payout_delay','rider']] as [$table,$type,$party])if(opsTable($pdo,$table)){$seen=[];foreach(opsRows($pdo,"SELECT id,status,requested_at FROM $table WHERE status IN ('pending','approved') AND requested_at<DATE_SUB(NOW(),INTERVAL 48 HOUR) ORDER BY id LIMIT 500") as $r){$a=opsUpsert($pdo,$type,'settlement','warning',$party.'_payout',(int)$r['id'],ucfirst($party).' payout has remained '.$r['status'].' beyond 48 hours.',['status'=>$r['status']]);$seen[]=$a['fingerprint'];$detected++;}$resolved+=opsResolveMissing($pdo,[$type],$seen,'Payout is no longer delayed.');}

  $escalate=opsInt($settings,'monitor_critical_escalation_minutes',15,1,1440);$esc=$pdo->prepare("INSERT IGNORE INTO ayoo_operational_alert_escalations(alert_id,escalation_level,reason) SELECT id,1,'Critical alert exceeded configured escalation delay' FROM ayoo_operational_alerts WHERE environment=? AND severity='critical' AND status IN ('open','acknowledged','in_progress') AND triggered_at_utc<DATE_SUB(UTC_TIMESTAMP(),INTERVAL ? MINUTE)");$esc->execute([ayooEnvironmentMode(),$escalate]);
  $reminder=opsInt($settings,'monitor_reminder_minutes',30,5,1440);$maxRepeat=opsInt($settings,'monitor_max_repeat_notifications',3,0,20);$hour=(int)(new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->format('G');$quietStart=opsInt($settings,'monitor_quiet_hours_start',22,0,23);$quietEnd=opsInt($settings,'monitor_quiet_hours_end',7,0,23);$quiet=$quietStart>$quietEnd?($hour>=$quietStart||$hour<$quietEnd):($hour>=$quietStart&&$hour<$quietEnd);
  $hasCritical=(int)opsScalar($pdo,"SELECT COUNT(*) FROM ayoo_operational_alerts WHERE environment=? AND severity='critical' AND status IN ('open','acknowledged','in_progress')",[ayooEnvironmentMode()]);
  if($maxRepeat>0&&(!$quiet||$hasCritical>0)){$pdo->prepare("UPDATE ayoo_operational_alert_notifications n JOIN ayoo_operational_alerts a ON a.id=n.alert_id SET n.repeat_count=n.repeat_count+1,n.last_notified_at_utc=UTC_TIMESTAMP(6) WHERE a.environment=? AND a.status IN ('open','acknowledged','in_progress') AND n.delivery_channel='in_app' AND n.is_read=0 AND n.repeat_count<? AND n.last_notified_at_utc<DATE_SUB(UTC_TIMESTAMP(),INTERVAL ? MINUTE) AND (?=0 OR a.severity='critical')")->execute([ayooEnvironmentMode(),$maxRepeat,$reminder,$quiet?1:0]);}
  $pdo->prepare("UPDATE ayoo_monitor_job_runs SET status='succeeded',detected_count=?,resolved_count=?,safe_message='Monitoring completed',finished_at_utc=UTC_TIMESTAMP(6) WHERE id=?")->execute([$detected,$resolved,$runId]);
  return ['status'=>'succeeded','detected'=>$detected,'resolved'=>$resolved,'run_key'=>$run];
 } catch(Throwable $e){$pdo->prepare("UPDATE ayoo_monitor_job_runs SET status='failed',detected_count=?,resolved_count=?,safe_message=?,finished_at_utc=UTC_TIMESTAMP(6) WHERE id=?")->execute([$detected,$resolved,mb_substr($e->getMessage(),0,500),$runId]);throw $e;}
 finally {$pdo->query("SELECT RELEASE_LOCK(CONCAT('ayoo:',DATABASE(),':phase11-monitor'))");}
}

function opsMetrics(PDO $pdo,string $from,string $to):array {
 $m=[];$m['generated_at_utc']=gmdate('c');$m['orders_today']=(int)opsScalar($pdo,'SELECT COUNT(*) FROM orders WHERE created_at>=? AND created_at<?',[$from,$to]);
 foreach(['pending','accepted','preparing','ready_for_pickup','rider_assigned','picked_up','on_the_way','delivered','cancelled'] as $s)$m['orders_'.$s]=(int)opsScalar($pdo,'SELECT COUNT(*) FROM orders WHERE status=? AND created_at>=? AND created_at<?',[$s,$from,$to]);
 $m['active_orders']=(int)opsScalar($pdo,"SELECT COUNT(*) FROM orders WHERE status NOT IN ('delivered','cancelled')");$m['online_riders']=(int)opsScalar($pdo,"SELECT COUNT(*) FROM riders WHERE online_status IN ('online','busy')");$m['busy_riders']=(int)opsScalar($pdo,"SELECT COUNT(*) FROM riders WHERE online_status='busy'");$m['available_riders']=(int)opsScalar($pdo,"SELECT COUNT(*) FROM riders WHERE online_status='online'");$m['offline_riders']=(int)opsScalar($pdo,"SELECT COUNT(*) FROM riders WHERE online_status='offline'");
 $m['active_vendors']=(int)opsScalar($pdo,"SELECT COUNT(*) FROM vendors v JOIN users u ON u.id=v.user_id WHERE u.status='active'");$m['open_stores']=(int)opsScalar($pdo,'SELECT COUNT(*) FROM vendors WHERE is_open=1');$m['closed_stores']=(int)opsScalar($pdo,'SELECT COUNT(*) FROM vendors WHERE is_open=0');
 $m['gmv']=(float)opsScalar($pdo,"SELECT COALESCE(SUM(subtotal),0) FROM orders WHERE status='delivered' AND updated_at>=? AND updated_at<?",[$from,$to]);$m['legacy_revenue']=(float)opsScalar($pdo,"SELECT COALESCE(SUM(platform_commission),0) FROM orders WHERE status='delivered' AND updated_at>=? AND updated_at<?",[$from,$to]);
 $m['ayoo_revenue']=opsTable($pdo,'ayoo_phase3_order_financials')?(float)opsScalar($pdo,"SELECT COALESCE(SUM(f.ayoo_gross_revenue),0) FROM ayoo_phase3_order_financials f JOIN orders o ON o.id=f.order_id WHERE o.status='delivered' AND o.updated_at>=? AND o.updated_at<?",[$from,$to]):$m['legacy_revenue'];
 $m['open_alerts']=(int)opsScalar($pdo,"SELECT COUNT(*) FROM ayoo_operational_alerts WHERE environment=? AND status IN ('open','acknowledged','in_progress')",[ayooEnvironmentMode()]);$m['critical_alerts']=(int)opsScalar($pdo,"SELECT COUNT(*) FROM ayoo_operational_alerts WHERE environment=? AND severity='critical' AND status IN ('open','acknowledged','in_progress')",[ayooEnvironmentMode()]);
 $m['cod_outstanding']=$m['cod_overdue']=null;if(opsTable($pdo,'ayoo_phase5_cod_obligations')){$m['cod_outstanding']=(float)opsScalar($pdo,"SELECT COALESCE(SUM(outstanding_amount),0) FROM ayoo_phase5_cod_obligations WHERE state IN ('collected','partial','disputed','investigation')");$m['cod_overdue']=(float)opsScalar($pdo,"SELECT COALESCE(SUM(outstanding_amount),0) FROM ayoo_phase5_cod_obligations WHERE outstanding_amount>0 AND due_at_utc<=UTC_TIMESTAMP() AND state IN ('collected','partial','disputed','investigation')");}
 $m['vendor_payables']=$m['rider_payables']=null;if(opsTable($pdo,'ayoo_phase6_settlements')){$m['vendor_payables']=(float)opsScalar($pdo,"SELECT COALESCE(SUM(net_amount),0) FROM ayoo_phase6_settlements WHERE party_type='vendor' AND status IN ('pending','eligible','in_process','approved')");$m['rider_payables']=(float)opsScalar($pdo,"SELECT COALESCE(SUM(net_amount),0) FROM ayoo_phase6_settlements WHERE party_type='rider' AND status IN ('pending','eligible','in_process','approved')");}
 return $m;
}
