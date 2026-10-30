<?php
declare(strict_types=1);
require_once dirname(__DIR__,2) . '/_bootstrap.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$user=ayooAuthUser($pdo);if(($user['role']??'')!=='customer')ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
$in=ayooInput();$type=strtolower(trim((string)($in['type']??'')));$target=(int)($in['target_id']??0);if(!in_array($type,['store','product'],true)||$target<=0)ayooJson(['success'=>false,'message'=>'Invalid favorite item.'],422);
$uid=(int)$user['id'];$table=$type==='store'?'customer_store_favorites':'customer_product_favorites';$column=$type==='store'?'vendor_id':'product_id';
try{$pdo->beginTransaction();$exists=$pdo->prepare("SELECT 1 FROM $table WHERE user_id=? AND $column=? FOR UPDATE");$exists->execute([$uid,$target]);$favorite=!(bool)$exists->fetchColumn();
 if($favorite)$pdo->prepare("INSERT INTO $table(user_id,$column) VALUES(?,?)")->execute([$uid,$target]);else $pdo->prepare("DELETE FROM $table WHERE user_id=? AND $column=?")->execute([$uid,$target]);
 if($type==='store'){if($favorite)$pdo->prepare('INSERT IGNORE INTO social_follows(customer_id,vendor_id) VALUES(?,?)')->execute([$uid,$target]);else $pdo->prepare('DELETE FROM social_follows WHERE customer_id=? AND vendor_id=?')->execute([$uid,$target]);}
 $pdo->commit();ayooJson(['success'=>true,'data'=>['favorite'=>$favorite]]);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>'Item is unavailable.'],404);}
