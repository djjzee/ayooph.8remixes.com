<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_vendor.php';require_once dirname(__DIR__,2).'/_vendor_branding.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooVendorContext($pdo);$in=ayooInput();
try{$bytes=ayooImageBytesFromBase64((string)($in['image_base64']??''),12*1024*1024,'Store image');if(!$bytes)throw new RuntimeException('Choose a photo first.');$data=ayooSaveVendorBranding($pdo,(int)$ctx['vendor']['vendor_id'],(string)($in['kind']??''),$bytes);ayooJson(['success'=>true,'message'=>'Store image updated.','data'=>$data]);}catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e instanceof RuntimeException?$e->getMessage():'Unable to upload store image.'],422);}
