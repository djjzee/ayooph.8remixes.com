<?php
declare(strict_types=1);
require_once __DIR__ . '/_stage2.php';
$admin=requireAdminPermission('reports.export');$pdo=adminDb();$from=(string)($_GET['from']??date('Y-m-01'));$to=(string)($_GET['to']??date('Y-m-d'));
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$from)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$to))exit('Invalid date range.');
header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="ayoo-report-'.$from.'-to-'.$to.'.csv"');$out=fopen('php://output','w');fputcsv($out,['Service','Reference','Status','Gross Merchandise','Delivery Fee','Discount','AYOO Commission','Rider Earning','Customer Total','Completed/Updated']);
$queries=[
 ['Normal Order',"SELECT order_no ref,status,subtotal gross,delivery_fee,discount_amount,platform_commission,rider_earning,total,updated_at done_at FROM orders WHERE DATE(created_at) BETWEEN ? AND ?"],
 ['Pabili',"SELECT request_no ref,status,COALESCE(actual_purchase_amount,estimated_budget) gross,delivery_fee,discount_amount,platform_commission,rider_earning,total,updated_at done_at FROM pabili_requests WHERE DATE(created_at) BETWEEN ? AND ?"],
 ['Pharmacy',"SELECT request_no ref,status,COALESCE(quoted_subtotal,0) gross,delivery_fee,discount_amount,platform_commission,rider_earning,total,updated_at done_at FROM pharmacy_requests WHERE DATE(created_at) BETWEEN ? AND ?"]
];
foreach($queries as [$label,$sql]){$st=$pdo->prepare($sql);$st->execute([$from,$to]);foreach($st->fetchAll() as $r)fputcsv($out,[$label,$r['ref'],$r['status'],$r['gross'],$r['delivery_fee'],$r['discount_amount'],$r['platform_commission'],$r['rider_earning'],$r['total'],$r['done_at']]);}
adminAudit($pdo,(int)$admin['id'],'report_export','report',null,['from'=>$from,'to'=>$to]);fclose($out);exit;
