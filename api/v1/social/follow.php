<?php
declare(strict_types=1);require_once __DIR__ . '/_social.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$u=ayooSocialCustomer($pdo);$in=ayooInput();$vendorId=(int)($in['vendor_id']??0);
if($vendorId<=0) ayooJson(['success'=>false,'message'=>'Vendor is required.'],422);
if(($u['role']??'')==='vendor'){ $self=$pdo->prepare('SELECT id FROM vendors WHERE user_id=? LIMIT 1');$self->execute([(int)$u['id']]);if((int)$self->fetchColumn()===$vendorId) ayooJson(['success'=>false,'message'=>'You cannot follow your own store.'],422); }
try{$pdo->beginTransaction();$st=$pdo->prepare('SELECT 1 FROM social_follows WHERE customer_id=? AND vendor_id=? FOR UPDATE');$st->execute([(int)$u['id'],$vendorId]);$following=!(bool)$st->fetchColumn();
 if($following)$pdo->prepare('INSERT INTO social_follows(customer_id,vendor_id) VALUES(?,?)')->execute([(int)$u['id'],$vendorId]);else $pdo->prepare('DELETE FROM social_follows WHERE customer_id=? AND vendor_id=?')->execute([(int)$u['id'],$vendorId]);
 if(($u['role']??'')==='customer'){if($following)$pdo->prepare('INSERT IGNORE INTO customer_store_favorites(user_id,vendor_id) VALUES(?,?)')->execute([(int)$u['id'],$vendorId]);else $pdo->prepare('DELETE FROM customer_store_favorites WHERE user_id=? AND vendor_id=?')->execute([(int)$u['id'],$vendorId]);}
 $pdo->commit();ayooJson(['success'=>true,'data'=>['following'=>$following]]);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>'Unable to follow this store. Please try again.'],422);}
