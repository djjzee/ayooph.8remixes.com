<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_rider.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$db=ayooDb();$ctx=ayooRiderContext($db);
ayooJson(['success'=>true,'data'=>['session_valid'=>true,'rider_id'=>(int)$ctx['rider']['rider_id']]]);
