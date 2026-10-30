<?php
declare(strict_types=1);
require_once __DIR__ . '/_pabili.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$rid=(int)$ctx['rider']['rider_id'];
$st=$pdo->prepare(ayooRiderPabiliBaseQuery().' WHERE p.rider_id=? AND '.ayooTrashPredicate($pdo,'pabili','p').' ORDER BY p.id DESC LIMIT 60');$st->execute([$rid]);
$rows=[];foreach($st->fetchAll() as $row)$rows[]=ayooRiderPabiliPayload($row);
ayooJson(['success'=>true,'data'=>['requests'=>$rows]]);
