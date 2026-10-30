<?php
declare(strict_types=1);
require_once __DIR__ . '/_pharmacy.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$rid=(int)$ctx['rider']['rider_id'];$st=$pdo->prepare(ayooPharmacyBaseQuery().' WHERE pr.rider_id=? AND '.ayooTrashPredicate($pdo,'pharmacy','pr').' ORDER BY pr.id DESC LIMIT 60');$st->execute([$rid]);$rows=[];foreach($st->fetchAll() as $row)$rows[]=ayooRiderPharmacyPayload($row);ayooJson(['success'=>true,'data'=>['requests'=>$rows]]);
