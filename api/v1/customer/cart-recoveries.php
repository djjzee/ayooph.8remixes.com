<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_bootstrap.php';require_once dirname(__DIR__).'/_smart_pabili_shopping.php';require_once dirname(__DIR__).'/_catalog.php';
$p=ayooDb();$user=ayooAuthUser($p);if($user['role']!=='customer')ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
if(!ayooPabiliFlowReady($p))ayooJson(['success'=>true,'data'=>['recoveries'=>[]]]);
$method=$_SERVER['REQUEST_METHOD']??'GET';
if($method==='POST'){
 $in=ayooInput();$action=$in['action']??'';if(!in_array($action,['ack','dismiss'],true))ayooJson(['success'=>false,'message'=>'Invalid recovery action.'],422);
 $p->prepare("UPDATE ayoo_pabili_cart_recoveries r JOIN orders o ON o.id=r.order_id SET r.state=?,r.acknowledged_at_utc=UTC_TIMESTAMP(6) WHERE r.order_id=? AND r.customer_id=? AND r.state='pending' AND o.financial_livemode=?")->execute([$action==='ack'?'restored':'dismissed',(int)($in['order_id']??0),(int)$user['id'],ayooFinancialLivemode()]);
 ayooJson(['success'=>true,'message'=>'Cart recovery saved.']);
}
if($method!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$q=$p->prepare("SELECT r.*,o.order_no,v.business_name FROM ayoo_pabili_cart_recoveries r JOIN orders o ON o.id=r.order_id JOIN vendors v ON v.id=o.vendor_id WHERE r.customer_id=? AND r.state='pending' AND o.status='cancelled' AND o.financial_livemode=? ORDER BY r.created_at_utc,r.order_id LIMIT 20");$q->execute([(int)$user['id'],ayooFinancialLivemode()]);$recoveries=[];
foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){$items=[];
 foreach(json_decode($r['items_json'],true)?:[] as $raw){
  $item=$raw+['is_available'=>false,'price'=>0,'image_url'=>null];$item['store_name']=$r['business_name'];
  try{$detail=ayooCatalogDetail($p,(int)$raw['product_id'],(int)$raw['store_id'],true);$quote=ayooCatalogQuote($p,$raw,(int)$raw['store_id']);if((int)$quote['vendor_id']!==(int)$raw['store_id'])throw new RuntimeException('Branch changed.');$item['name']=$detail['product']['name'];$item['price']=$quote['unit_price'];$item['image_url']=$detail['product']['image_url'];$item['catalog_version']=$detail['product']['catalog_version'];$item['is_available']=true;$item['configuration_summary']=$quote['configuration_summary'];}
  catch(RuntimeException|InvalidArgumentException $e){$item['unavailable_message']='Review this item: price, options or branch availability changed.';}
  $items[]=$item;
 }
 $recoveries[]=['order_id'=>(int)$r['order_id'],'order_no'=>$r['order_no'],'store_name'=>$r['business_name'],'items'=>$items,'message'=>'Cancelled order items. Review current prices and availability before checking out again.'];
}
ayooJson(['success'=>true,'data'=>['recoveries'=>$recoveries]]);
