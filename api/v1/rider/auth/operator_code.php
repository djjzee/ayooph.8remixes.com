<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/_bootstrap.php';
require_once dirname(__DIR__,2).'/_operators.php';
header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$in=ayooInput();$code=$in['operator_code']??'';
try{if(!is_string($code))throw new RuntimeException('Enter a valid operator code.');$o=ayooOperatorFind(ayooDb(),$code);ayooJson(['success'=>true,'data'=>['display_name'=>$o['display_name'],'city'=>$o['city']]]);}
catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e instanceof RuntimeException&&!$e instanceof PDOException?$e->getMessage():'Operator verification is temporarily unavailable.'],422);}
