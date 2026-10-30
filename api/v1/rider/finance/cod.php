<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_rider.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
if(!ayooP5Enabled())ayooJson(['success'=>false,'message'=>'Phase 5 COD is only available in TEST mode.'],404);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$rid=(int)$ctx['rider']['rider_id'];$mode=(string)($_GET['view']??'summary');
if(!in_array($mode,['summary','history','outstanding','deadlines','remittances','capacity'],true))ayooJson(['success'=>false,'message'=>'Invalid COD view.'],422);
$summary=ayooP5Summary($pdo,$rid);$data=['summary'=>$summary];
if(in_array($mode,['history','outstanding','deadlines'],true)){
 $where=$mode==='outstanding'?' AND outstanding_amount>0':($mode==='deadlines'?' AND due_at_utc IS NOT NULL AND outstanding_amount>0':'');
 $q=$pdo->prepare('SELECT service,service_id,approved_amount,outstanding_amount,state,reserved_at_utc,collected_at_utc,due_at_utc,released_at_utc FROM ayoo_phase5_cod_obligations WHERE rider_id=?'.$where.' ORDER BY id DESC LIMIT 150');$q->execute([$rid]);$data['obligations']=$q->fetchAll(PDO::FETCH_ASSOC);
}
if($mode==='remittances'){$q=$pdo->prepare('SELECT id,amount,method,transaction_reference,status,submitted_at_utc,reviewed_at_utc,admin_note FROM ayoo_phase5_cod_remittances WHERE rider_id=? ORDER BY id DESC LIMIT 100');$q->execute([$rid]);$data['remittances']=$q->fetchAll(PDO::FETCH_ASSOC);}
ayooJson(['success'=>true,'data'=>$data]);
