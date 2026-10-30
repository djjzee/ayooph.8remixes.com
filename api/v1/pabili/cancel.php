<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_wallet.php';
require_once __DIR__ . '/_pabili.php';
require_once dirname(__DIR__).'/_smart_dispatch.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$user=ayooPabiliCustomer($pdo);$in=ayooInput();$id=(int)($in['id']??0);
$pdo->beginTransaction();
try{
 $st=$pdo->prepare("SELECT id,status FROM pabili_requests WHERE id=? AND customer_id=? FOR UPDATE");$st->execute([$id,(int)$user['id']]);$r=$st->fetch();
 if(!$r)throw new RuntimeException('Pabili request not found.');
 if($r['status']!=='pending')throw new RuntimeException('You can only cancel before the active pickup starts.');
 ayooSmartDispatchReleaseQueued($pdo,'pabili',$id,'Queued Pabili request cancelled by customer.',(int)$user['id']);
 $pdo->prepare("UPDATE pabili_requests SET status='cancelled' WHERE id=?")->execute([$id]);
 $pdo->prepare("INSERT INTO pabili_status_history (pabili_id,status,actor_user_id,note) VALUES (?,'cancelled',?,'Cancelled by customer.')")->execute([$id,(int)$user['id']]);
 ayooWalletSettle($pdo,'pabili',$id);
 $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e->getMessage()],409);}
ayooJson(['success'=>true,'message'=>'Pabili request cancelled.']);
