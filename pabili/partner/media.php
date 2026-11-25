<?php
declare(strict_types=1);
require_once __DIR__.'/_core.php';
$token=$_GET['id']??'';
if(!is_string($token)||!preg_match('/^[a-f0-9]{48}$/D',$token)){http_response_code(404);exit;}
try{$q=ppDb()->prepare('SELECT image_data FROM ayoo_pp_media WHERE token=?');$q->execute([$token]);$data=$q->fetchColumn();}
catch(Throwable $e){$data=false;}
if($data===false){http_response_code(404);exit;}
header('Content-Type: image/jpeg');header('X-Content-Type-Options: nosniff');header('Cache-Control: public, max-age=86400');echo $data;
