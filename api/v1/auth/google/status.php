<?php
declare(strict_types=1);
require __DIR__.'/_google.php';
header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
ayooJson(['success'=>true,'data'=>['available'=>ayooGoogleReady(ayooGoogleConfig())]]);
