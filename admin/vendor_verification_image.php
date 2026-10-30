<?php
declare(strict_types=1);
require_once __DIR__.'/_admin.php';requireAdminPermission('vendors.view');
$userId=(int)($_GET['user_id']??0);$type=(string)($_GET['type']??'');$columns=['business_permit'=>'business_permit_path','owner_id_front'=>'owner_id_front_path','owner_id_back'=>'owner_id_back_path','storefront'=>'storefront_path'];
if($userId<1||!isset($columns[$type])){http_response_code(404);exit;}
$pdo=adminDb();try{$s=$pdo->prepare('SELECT '.$columns[$type].' FROM vendor_verification_documents WHERE user_id=? LIMIT 1');$s->execute([$userId]);$relative=trim((string)$s->fetchColumn());}catch(Throwable $e){http_response_code(404);exit;}
if(!str_starts_with($relative,'uploads/private_vendor_verification/')){http_response_code(404);exit;}
$root=dirname(__DIR__);$private=realpath($root.'/uploads/private_vendor_verification');$file=realpath($root.'/'.$relative);if(!$private||!$file||!str_starts_with($file,$private.DIRECTORY_SEPARATOR)||!is_file($file)){http_response_code(404);exit;}
$mime=(new finfo(FILEINFO_MIME_TYPE))->file($file)?:'application/octet-stream';header('Content-Type: '.$mime);header('Content-Length: '.filesize($file));header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');readfile($file);
