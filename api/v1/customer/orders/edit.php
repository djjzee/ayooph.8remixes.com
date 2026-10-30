<?php
declare(strict_types=1);
require_once dirname(__DIR__,2) . '/_bootstrap.php';
require_once dirname(__DIR__,2) . '/_wallet.php';
require_once dirname(__DIR__,2) . '/_phase2_delivery.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$user=ayooAuthUser($pdo);if(($user['role']??'')!=='customer')ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
$in=ayooInput();
ayooJson(['success'=>false,'message'=>'Existing order items cannot be edited or removed. Add forgotten items through a new checkout before the vendor starts preparing.'],409);
$no=trim((string)($in['order_no']??''));$items=$in['items']??null;$newTip=isset($in['tip_amount'])?(float)$in['tip_amount']:null;
if($no===''||!is_array($items)||count($items)<1)ayooJson(['success'=>false,'message'=>'Order number and items are required.'],422);if($newTip!==null&&($newTip<0||$newTip>5000))ayooJson(['success'=>false,'message'=>'Invalid rider tip.'],422);
try{$pdo->beginTransaction();
 $q=$pdo->prepare('SELECT o.*,COALESCE(vp.minimum_order,0) minimum_order FROM orders o LEFT JOIN vendor_profiles vp ON vp.vendor_id=o.vendor_id WHERE o.order_no=? AND o.customer_id=? LIMIT 1 FOR UPDATE');$q->execute([$no,(int)$user['id']]);$o=$q->fetch();
 if(!$o){$pdo->rollBack();ayooJson(['success'=>false,'message'=>'Order not found.'],404);}if((string)$o['status']!=='pending'){$pdo->rollBack();ayooJson(['success'=>false,'message'=>'Vendor already accepted this order. It can no longer be edited.'],409);}
 $old=$pdo->prepare('SELECT product_id,quantity FROM order_items WHERE order_id=?');$old->execute([(int)$o['id']]);$restore=$pdo->prepare('UPDATE products SET stock_quantity=stock_quantity+?,is_available=1 WHERE id=? AND vendor_id=? AND stock_quantity IS NOT NULL');foreach($old->fetchAll() as $i){if($i['product_id']!==null)$restore->execute([(int)$i['quantity'],(int)$i['product_id'],(int)$o['vendor_id']]);}
 $product=$pdo->prepare("SELECT id,name,price,promo_price,stock_quantity,is_available,CASE WHEN promo_price IS NOT NULL AND promo_price>0 AND promo_price<price THEN promo_price ELSE price END effective_price FROM products WHERE id=? AND vendor_id=? LIMIT 1 FOR UPDATE");$validated=[];$subtotal=0.0;
 foreach($items as $i){$pid=(int)($i['product_id']??0);$qty=(int)($i['quantity']??0);if($pid<=0||$qty<=0||$qty>99){$pdo->rollBack();ayooJson(['success'=>false,'message'=>'Invalid product quantity.'],422);}$product->execute([$pid,(int)$o['vendor_id']]);$p=$product->fetch();if(!$p||(int)$p['is_available']!==1||($p['stock_quantity']!==null&&(int)$p['stock_quantity']<$qty)){$pdo->rollBack();ayooJson(['success'=>false,'message'=>'One or more products are unavailable or out of stock.'],409);}$unit=(float)$p['effective_price'];$line=round($unit*$qty,2);$subtotal=round($subtotal+$line,2);$validated[]=[$pid,(string)$p['name'],$unit,$qty,$line,$p['stock_quantity']!==null];}
 if($subtotal<(float)$o['minimum_order']){$pdo->rollBack();ayooJson(['success'=>false,'message'=>'Edited order is below the store minimum.'],409);}
 $phase2Fee=0.0;$phase2Order=false;
 if(ayooPhase2Enabled()){
  $pf=$pdo->prepare('SELECT platform_fee FROM ayoo_phase2_order_financials WHERE order_id=? FOR UPDATE');$pf->execute([(int)$o['id']]);$pfRow=$pf->fetch();
  if($pfRow){$phase2Order=true;$phase2Fee=(float)$pfRow['platform_fee'];}
 }
 $tip=$newTip??(float)($o['tip_amount']??0);$discount=min((float)($o['discount_amount']??0),$subtotal+(float)$o['delivery_fee']);$total=round(max(0,$subtotal+(float)$o['delivery_fee']+$phase2Fee+$tip-$discount),2);$rate=(float)($o['platform_commission_rate']??0);$commission=round($subtotal*$rate/100,2);$baseRider=max(0,(float)($o['rider_earning']??0)-(float)($o['tip_amount']??0));$riderEarning=round($baseRider+$tip,2);
 if($o['payment_method']==='wallet')ayooWalletAdjustCharge($pdo,(int)$user['id'],(int)$o['id'],(int)round(($total-(float)$o['total'])*100));
 $pdo->prepare('DELETE FROM order_items WHERE order_id=?')->execute([(int)$o['id']]);$ins=$pdo->prepare('INSERT INTO order_items(order_id,product_id,item_name,unit_price,quantity,line_total) VALUES(?,?,?,?,?,?)');$stock=$pdo->prepare('UPDATE products SET stock_quantity=stock_quantity-?,is_available=CASE WHEN stock_quantity-?<=0 THEN 0 ELSE is_available END WHERE id=? AND vendor_id=? AND stock_quantity IS NOT NULL');foreach($validated as $v){$ins->execute([(int)$o['id'],$v[0],$v[1],$v[2],$v[3],$v[4]]);if($v[5])$stock->execute([$v[3],$v[3],$v[0],(int)$o['vendor_id']]);}
 $pdo->prepare('UPDATE orders SET subtotal=?,tip_amount=?,platform_commission=?,rider_earning=?,total=?,updated_at=NOW() WHERE id=?')->execute([$subtotal,$tip,$commission,$riderEarning,$total,(int)$o['id']]);
 if($phase2Order)$pdo->prepare('UPDATE ayoo_phase2_order_financials SET vendor_commission=?,vendor_net=? WHERE order_id=?')->execute([$commission,round($subtotal-$commission,2),(int)$o['id']]);
 $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>'Unable to edit order right now.'],500);}ayooJson(['success'=>true,'message'=>'Order updated.']);
