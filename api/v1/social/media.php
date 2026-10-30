<?php
declare(strict_types=1);
require_once __DIR__ . '/_social.php';
$pdo=ayooDb();$id=(int)($_GET['id']??0);
$st=$pdo->prepare("SELECT media_path,media_mime FROM social_posts WHERE id=? AND status='published' LIMIT 1");$st->execute([$id]);$r=$st->fetch();
if(!$r){http_response_code(404);exit;}
$root=dirname(__DIR__,3);$path=$root.(string)$r['media_path'];
if(!is_file($path)){http_response_code(404);exit;}
header_remove('Content-Type');header('Content-Type: '.(string)$r['media_mime']);header('Cache-Control: public, max-age=300');header('Content-Length: '.filesize($path));readfile($path);exit;
