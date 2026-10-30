<?php
declare(strict_types=1);
require_once __DIR__.'/_admin.php';requireAdminPermission('vendors.manage');
$pdo=adminDb();$id=(int)($_GET['order_id']??0);
$q=$pdo->prepare('SELECT receipt_path,receipt_sha256 FROM ayoo_sp_orders WHERE order_id=?');$q->execute([$id]);$receipt=$q->fetch(PDO::FETCH_ASSOC);
if(!$receipt||!preg_match('/^\d+-[a-f0-9]{24}\.webp$/D',(string)$receipt['receipt_path'])){http_response_code(404);exit;}
$path=dirname(__DIR__).'/storage/smart-pabili-receipts/'.$receipt['receipt_path'];
if(!is_file($path)||!hash_equals((string)$receipt['receipt_sha256'],hash_file('sha256',$path))){http_response_code(404);exit;}
header('Content-Type: image/webp');header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');readfile($path);
