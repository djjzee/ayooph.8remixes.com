<?php
declare(strict_types=1);
require_once __DIR__ . '/_pabili.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$user=ayooPabiliCustomer($pdo);
$st=$pdo->prepare(ayooPabiliBaseQuery().' WHERE p.customer_id=? AND '.ayooTrashPredicate($pdo,'pabili','p').' ORDER BY p.id DESC LIMIT 60');$st->execute([(int)$user['id']]);
$rows=[];foreach($st->fetchAll() as $row)$rows[]=ayooPabiliPayload($row);
ayooJson(['success'=>true,'data'=>['requests'=>$rows]]);
