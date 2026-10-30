<?php
declare(strict_types=1);
require_once __DIR__ . '/_admin.php';
requireAdminPermission('pharmacy.view');
$pdo = adminDb();
$id=(int)($_GET['id']??0);
$st=$pdo->prepare('SELECT prescription_image_url FROM pharmacy_requests WHERE id=? LIMIT 1');
$st->execute([$id]);
$row=$st->fetch();
if(!$row){ http_response_code(404); exit('Prescription request not found.'); }
$stored=trim((string)$row['prescription_image_url']);
$root=dirname(__DIR__);
$path=null;
if($stored!=='' && !str_contains($stored,'/') && !str_contains($stored,'\\')){
    $candidate=$root.'/storage/private/pharmacy/'.basename($stored);
    if(is_file($candidate))$path=$candidate;
}elseif(str_starts_with($stored,'/uploads/pharmacy/')){
    $candidate=$root.$stored;
    if(is_file($candidate))$path=$candidate;
}
if($path===null){ http_response_code(404); exit('Prescription image not found.'); }
$mime=(new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
header('Content-Type: '.$mime);
header('Content-Length: '.(string)filesize($path));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
