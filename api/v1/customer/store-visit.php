<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_bootstrap.php';

$pdo=ayooDb();
$user=ayooAuthUser($pdo);
if(($user['role']??'')!=='customer') ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
if(($_SERVER['REQUEST_METHOD']??'')!=='POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);

$vendorId=(int)(ayooInput()['vendor_id']??0);
if($vendorId<1) ayooJson(['success'=>false,'message'=>'Invalid store.'],422);
$exists=$pdo->prepare("SELECT id FROM vendors WHERE id=? AND ".ayooTrashPredicate($pdo,'vendor','vendors')." LIMIT 1");
$exists->execute([$vendorId]);
if(!$exists->fetchColumn()) ayooJson(['success'=>false,'message'=>'Store not found.'],404);

try {
    $stmt=$pdo->prepare('INSERT INTO customer_store_visits(user_id,vendor_id,visit_count,last_visited_at) VALUES(?,?,1,NOW()) ON DUPLICATE KEY UPDATE visit_count=visit_count+1,last_visited_at=NOW()');
    $stmt->execute([(int)$user['id'],$vendorId]);
} catch(Throwable $e) {
    // Keep store pages usable before migration 050 is installed.
    ayooJson(['success'=>true,'data'=>['recorded'=>false,'migration_required'=>true]]);
}
ayooJson(['success'=>true,'data'=>['recorded'=>true]]);
