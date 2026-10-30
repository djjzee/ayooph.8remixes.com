<?php
declare(strict_types=1);
require_once __DIR__ . '/_vendor.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
$pdo = ayooDb();
$ctx = ayooVendorContext($pdo);
$vendor = $ctx['vendor'];
$vendorId = (int)$vendor['vendor_id'];
$stmt = $pdo->prepare("SELECT COUNT(*) total_orders,
 SUM(status='pending') pending_orders,
 SUM(status IN ('accepted','preparing','ready_for_pickup','rider_assigned','picked_up','on_the_way')) active_orders,
 COALESCE(SUM(CASE WHEN status='delivered' THEN subtotal ELSE 0 END),0) delivered_sales,
 SUM(DATE(created_at)=CURDATE()) today_orders,
 COALESCE(SUM(CASE WHEN status='delivered' AND DATE(updated_at)=CURDATE() THEN subtotal ELSE 0 END),0) today_sales
 FROM orders o WHERE vendor_id=? AND ".ayooSpPartnerPredicate($pdo)." AND ".ayooTrashPredicate($pdo,'order','o'));
$stmt->execute([$vendorId]);
$stats = $stmt->fetch() ?: [];
$phStmt = $pdo->prepare("SELECT COUNT(*) total_orders,
 SUM(status IN ('submitted','clarification_requested','quoted')) pending_orders,
 SUM(status IN ('ready_for_rider','rider_assigned','arrived_at_pharmacy','picked_up','on_the_way')) active_orders,
 COALESCE(SUM(CASE WHEN status='delivered' THEN quoted_subtotal ELSE 0 END),0) delivered_sales,
 SUM(DATE(created_at)=CURDATE()) today_orders,
 COALESCE(SUM(CASE WHEN status='delivered' AND DATE(delivered_at)=CURDATE() THEN quoted_subtotal ELSE 0 END),0) today_sales
 FROM pharmacy_requests pr WHERE vendor_id=? AND ".ayooTrashPredicate($pdo,'pharmacy','pr'));
$phStmt->execute([$vendorId]);
$ph = $phStmt->fetch() ?: [];
$productStmt = $pdo->prepare('SELECT COUNT(*) total_products, COALESCE(SUM(is_available=1),0) available_products, COALESCE(SUM(stock_quantity=0),0) sold_out_products FROM products p WHERE vendor_id=? AND '.ayooTrashPredicate($pdo,'product','p'));
$productStmt->execute([$vendorId]);
$p = ayooSoVendorProductStats($pdo,$vendorId) ?? ($productStmt->fetch() ?: []);
ayooJson(['success'=>true,'data'=>[
 'vendor'=>['fulfillment_mode'=>$vendor['fulfillment_mode'],'can_manage_catalog'=>$vendor['can_manage_catalog'],'vendor_id'=>$vendorId,'business_name'=>(string)$vendor['business_name'],'business_type'=>(string)$vendor['business_type'],'address'=>(string)($vendor['address']??''),'latitude'=>$vendor['latitude']!==null?(float)$vendor['latitude']:null,'longitude'=>$vendor['longitude']!==null?(float)$vendor['longitude']:null,'logo_url'=>!empty($vendor['logo_path']) ? '/' . ltrim((string)$vendor['logo_path'],'/') : null,'is_open'=>(int)$vendor['is_open']===1,'subtitle'=>(string)$vendor['subtitle'],'delivery_minutes'=>(string)$vendor['delivery_minutes'],'opening_time'=>$vendor['opening_time']!==null?substr((string)$vendor['opening_time'],0,5):null,'closing_time'=>$vendor['closing_time']!==null?substr((string)$vendor['closing_time'],0,5):null,'minimum_order'=>(float)$vendor['minimum_order'],'preparation_minutes'=>(int)$vendor['preparation_minutes'],'rating'=>(float)$vendor['rating'],'emoji'=>(string)$vendor['emoji']],
 'stats'=>['total_orders'=>(int)($stats['total_orders']??0)+(int)($ph['total_orders']??0),'pending_orders'=>(int)($stats['pending_orders']??0)+(int)($ph['pending_orders']??0),'active_orders'=>(int)($stats['active_orders']??0)+(int)($ph['active_orders']??0),'delivered_sales'=>(float)($stats['delivered_sales']??0)+(float)($ph['delivered_sales']??0),'today_orders'=>(int)($stats['today_orders']??0)+(int)($ph['today_orders']??0),'today_sales'=>(float)($stats['today_sales']??0)+(float)($ph['today_sales']??0),'total_products'=>(int)($p['total_products']??0),'available_products'=>(int)($p['available_products']??0),'sold_out_products'=>(int)($p['sold_out_products']??0)]
]]);
