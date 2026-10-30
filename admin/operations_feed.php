<?php
declare(strict_types=1);
require_once __DIR__.'/_admin.php';require_once __DIR__.'/_operations_monitor.php';
$admin=requireAdminPermission('monitoring.view');$pdo=adminDb();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
$from=gmdate('Y-m-d 00:00:00');$to=gmdate('Y-m-d 00:00:00',strtotime('+1 day'));
$finance=adminHasPermission('monitoring.finance',$admin)||in_array((string)$admin['admin_level'],['master','ceo'],true);
$where=$finance?'':' AND category NOT IN (\'cod\',\'payment\',\'settlement\')';
$alerts=opsRows($pdo,"SELECT id,alert_type,category,severity,reference_type,reference_id,description,status,triggered_at_utc,last_detected_at_utc FROM ayoo_operational_alerts WHERE environment=? AND status IN ('open','acknowledged','in_progress')$where ORDER BY FIELD(severity,'critical','warning','info'),last_detected_at_utc DESC LIMIT 50",[ayooEnvironmentMode()]);
echo json_encode(['ok'=>true,'generated_at'=>gmdate('c'),'metrics'=>opsMetrics($pdo,$from,$to),'alerts'=>$alerts],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_NUMERIC_CHECK);
