<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_operator_portal.php';
opPortalHeaders();opPortalSessionStart();$pdo=require dirname(__DIR__).'/config/database.php';
$op=opPortalReady($pdo)?opPortalCurrent($pdo):null;
if(!$op||(int)$op['must_change']!==0){http_response_code(403);exit('Sign in to an authorized operator account.');}
$rid=filter_var($_GET['rider']??null,FILTER_VALIDATE_INT);$type=is_string($_GET['type']??null)?$_GET['type']:'';
if(!$rid||!in_array($type,['or','cr'],true)){http_response_code(404);exit;}
try{
 $file=opPortalDocumentPath($pdo,(int)$op['id'],$rid,$type);
 if(!$file){http_response_code(404);exit;}
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file);
 if($mime!=='image/webp'){http_response_code(404);exit;}
 opPortalAudit($pdo,(int)$op['id'],$rid,'operator',(int)$op['id'],'document_view_'.$type);
 header('Content-Type: image/webp');header('Content-Length: '.filesize($file));header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");header('Content-Disposition: inline');
 readfile($file);
}catch(Throwable $e){http_response_code(503);exit('Document temporarily unavailable.');}
