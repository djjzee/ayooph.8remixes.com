<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_bootstrap.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb(); $user=ayooAuthUser($pdo);
if (($user['role']??'')!=='customer') ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
$uid=(int)$user['id'];
$a=$pdo->prepare('SELECT id,label,address_text,latitude,longitude,is_default FROM user_addresses WHERE user_id=? ORDER BY is_default DESC,id DESC');
$a->execute([$uid]); $addresses=[];
foreach($a->fetchAll() as $row){$addresses[]=['id'=>(int)$row['id'],'label'=>(string)$row['label'],'address_text'=>(string)$row['address_text'],'latitude'=>$row['latitude']!==null?(float)$row['latitude']:null,'longitude'=>$row['longitude']!==null?(float)$row['longitude']:null,'is_default'=>(bool)$row['is_default']];}
$s=$pdo->prepare('SELECT vendor_id FROM customer_store_favorites WHERE user_id=? ORDER BY created_at DESC');$s->execute([$uid]);$storeFav=array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
$p=$pdo->prepare('SELECT product_id FROM customer_product_favorites WHERE user_id=? ORDER BY created_at DESC');$p->execute([$uid]);$productFav=array_map('intval',$p->fetchAll(PDO::FETCH_COLUMN));
$r=$pdo->prepare('SELECT query FROM customer_recent_searches WHERE user_id=? ORDER BY last_used_at DESC LIMIT 12');$r->execute([$uid]);$recent=array_values(array_map('strval',$r->fetchAll(PDO::FETCH_COLUMN)));
ayooJson(['success'=>true,'data'=>['user'=>ayooCustomerPayload($user),'addresses'=>$addresses,'favorite_store_ids'=>$storeFav,'favorite_product_ids'=>$productFav,'recent_searches'=>$recent]]);
