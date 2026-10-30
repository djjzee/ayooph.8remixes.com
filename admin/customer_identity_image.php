<?php
declare(strict_types=1);
require_once __DIR__.'/_admin.php';requireAdminPermission('customers.view');
$uid=(int)($_GET['user_id']??0);$type=(string)($_GET['type']??'');$columns=['front'=>'id_front_path','back'=>'id_back_path','selfie'=>'selfie_with_id_path'];if($uid<=0||!isset($columns[$type])){http_response_code(404);exit;}
$st=adminDb()->prepare('SELECT '.$columns[$type].' FROM customer_identity_documents WHERE user_id=? LIMIT 1');$st->execute([$uid]);$relative=trim((string)$st->fetchColumn());if(!str_starts_with($relative,'uploads/private_customer_ids/')){http_response_code(404);exit;}
$root=dirname(__DIR__);$private=realpath($root.'/uploads/private_customer_ids');$file=realpath($root.'/'.$relative);if(!$private||!$file||!str_starts_with($file,$private.DIRECTORY_SEPARATOR)||!is_file($file)){http_response_code(404);exit;}
header('Content-Type: image/webp');header('Content-Length: '.filesize($file));header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');readfile($file);exit;
