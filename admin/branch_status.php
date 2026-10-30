<?php
declare(strict_types=1);
require_once __DIR__.'/_admin.php';
require_once dirname(__DIR__).'/api/v1/_brand_branches.php';
requireAdminPermission('vendors.manage');$pdo=adminDb();
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');
$at=new DateTimeImmutable('now',new DateTimeZone('Asia/Manila'));$statuses=[];
foreach(ayooBrandRows($pdo) as $branch)$statuses[$branch['branch_key']]=ayooBrandOperatingStatus($pdo,$branch['branch_key'],null,null,$at);
echo json_encode(['success'=>true,'time_pht'=>$at->format('D, d M Y · h:i:s A'),'branches'=>$statuses],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
