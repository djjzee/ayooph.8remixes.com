<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_bootstrap.php';require_once dirname(__DIR__).'/_pabili_catalog.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed'],405);
$lat=isset($_GET['delivery_latitude'])?filter_var($_GET['delivery_latitude'],FILTER_VALIDATE_FLOAT):null;$lng=isset($_GET['delivery_longitude'])?filter_var($_GET['delivery_longitude'],FILTER_VALIDATE_FLOAT):null;
if(($lat!==null||$lng!==null)&&!ayooBrandPoint($lat,$lng))ayooJson(['success'=>false,'message'=>'Choose a valid delivery pin.'],422);
try{ayooJson(['success'=>true,'data'=>ayooPcCatalog(ayooDb(),$lat,$lng)]);}catch(Throwable $e){error_log('[AYOO Pabili catalog] '.$e->getMessage());ayooJson(['success'=>false,'message'=>'Pabili catalog is temporarily unavailable.'],503);}
