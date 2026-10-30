<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_vendor.php';
require_once dirname(__DIR__, 2) . '/_order_conversation.php';
require_once dirname(__DIR__, 2) . '/_phase2_delivery.php';
require_once dirname(__DIR__, 2) . '/_phase4_handover.php';
require_once dirname(__DIR__, 2) . '/_delivery_merge.php';
require_once dirname(__DIR__, 2) . '/_phase5_cod.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
$pdo = ayooDb();
$ctx = ayooVendorContext($pdo);
$vendorId = (int)$ctx['vendor']['vendor_id'];
$userId = (int)$ctx['user']['id'];
$in = ayooInput();
$orderId = (int)($in['order_id'] ?? 0);
$newStatus = trim((string)($in['status'] ?? ''));
$reason = trim((string)($in['reason'] ?? ''));
if ($orderId <= 0 || $newStatus === '') ayooJson(['success' => false, 'message' => 'Order and status are required.'], 422);
if ($newStatus === 'cancelled' && ($reason === '' || mb_strlen($reason) > 180)) ayooJson(['success'=>false,'message'=>'Choose a cancellation reason.'],422);
require_once dirname(__DIR__,2).'/_vendor_order_transition.php';
try {
    $result=ayooVendorTransitionOrder($pdo,$vendorId,$userId,$orderId,$newStatus,$reason);
    $newStatus=$result['status'];
 } catch(Throwable $e) {
    if($pdo->inTransaction())$pdo->rollBack();
    $business=($e instanceof RuntimeException||$e instanceof InvalidArgumentException)&&!($e instanceof PDOException);
    if(!$business)error_log('[AYOO vendor order] '.$e->getMessage());
    $status=$e instanceof OutOfBoundsException?404:($e instanceof InvalidArgumentException?422:($business?409:500));
    ayooJson(['success'=>false,'message'=>$business?$e->getMessage():'Unable to update the order right now.'],$status);
}

ayooJson(['success'=>true,'message'=>'Order status updated.','data'=>['order_id'=>$orderId,'status'=>$newStatus,'status_label'=>ayooVendorStatusLabel($newStatus)]]);
