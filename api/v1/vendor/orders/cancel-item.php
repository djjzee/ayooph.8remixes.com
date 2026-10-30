<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_vendor.php';
require_once dirname(__DIR__, 2) . '/_catalog.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();
$ctx=ayooVendorContext($pdo);
$vendorId=(int)$ctx['vendor']['vendor_id'];
$userId=(int)$ctx['user']['id'];
$in=ayooInput();
$orderId=(int)($in['order_id']??0);
$itemId=(int)($in['order_item_id']??0);
$reason=trim((string)($in['reason']??''));
if($orderId<=0||$itemId<=0||$reason===''||mb_strlen($reason)>180) ayooJson(['success'=>false,'message'=>'Order item and a cancellation reason are required.'],422);

try {
    $pdo->beginTransaction();
    ayooSpAssertVendorOrder($pdo,(int)($in['order_id']??0));
    $order=$pdo->prepare("SELECT id,status,payment_status,subtotal,delivery_fee,tip_amount,discount_amount,platform_commission_rate FROM orders WHERE id=? AND vendor_id=? FOR UPDATE");
    $order->execute([$orderId,$vendorId]);
    $o=$order->fetch(PDO::FETCH_ASSOC);
    if(!$o) throw new OutOfBoundsException('Order not found.');
    if(!in_array((string)$o['status'],['pending','accepted'],true)) throw new RuntimeException('Items can only be cancelled before preparation starts.');
    $item=$pdo->prepare('SELECT id,product_id,item_name,quantity,line_total FROM order_items WHERE id=? AND order_id=? FOR UPDATE');
    $item->execute([$itemId,$orderId]);
    $row=$item->fetch(PDO::FETCH_ASSOC);
    if(!$row) throw new OutOfBoundsException('Order item was already removed.');
    $count=$pdo->prepare('SELECT COUNT(*) FROM order_items WHERE order_id=?');$count->execute([$orderId]);
    if((int)$count->fetchColumn()<=1) throw new RuntimeException('Use Cancel order when there is only one item left.');
    if($row['product_id']!==null){
        $restock=$pdo->prepare('UPDATE products SET stock_quantity=stock_quantity+?,is_available=1 WHERE id=? AND vendor_id=? AND stock_quantity IS NOT NULL');
        $restock->execute([(int)$row['quantity'],(int)$row['product_id'],$vendorId]);
    }
    $pdo->prepare('DELETE FROM order_items WHERE id=? AND order_id=?')->execute([$itemId,$orderId]);
    $subtotal=round(max(0,(float)$o['subtotal']-(float)$row['line_total']),2);
    $commission=round($subtotal*(float)$o['platform_commission_rate']/100,2);
    $total=round(max(0,$subtotal+(float)$o['delivery_fee']+(float)$o['tip_amount']-(float)$o['discount_amount']),2);
    $pdo->prepare('UPDATE orders SET subtotal=?,platform_commission=?,total=?,updated_at=NOW() WHERE id=?')->execute([$subtotal,$commission,$total,$orderId]);
    try {$pdo->prepare('UPDATE ayoo_phase2_order_financials SET vendor_commission=?,vendor_net=? WHERE order_id=?')->execute([$commission,round($subtotal-$commission,2),$orderId]);} catch(Throwable $ignored) {}
    try {$pdo->prepare('UPDATE ayoo_phase3_order_financials SET merchandise_subtotal=?,vendor_commission=?,vendor_net=?,customer_total=? WHERE order_id=?')->execute([$subtotal,$commission,round($subtotal-$commission,2),$total,$orderId]);} catch(Throwable $ignored) {}
    $note='Item cancelled by store: '.mb_substr((string)$row['item_name'],0,100).' — '.$reason;
    $pdo->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?, 'item_cancelled', ?, ?)")->execute([$orderId,$userId,mb_substr($note,0,255)]);
    $pdo->commit();
    ayooJson(['success'=>true,'message'=>'Item removed from the order.','data'=>['order_id'=>$orderId,'subtotal'=>$subtotal,'total'=>$total]]);
} catch(Throwable $e) {
    if($pdo->inTransaction())$pdo->rollBack();
    $business=$e instanceof RuntimeException||$e instanceof OutOfBoundsException||$e instanceof InvalidArgumentException;
    ayooJson(['success'=>false,'message'=>$business?$e->getMessage():'Unable to cancel this item right now.'],$e instanceof OutOfBoundsException?404:($business?409:500));
}
