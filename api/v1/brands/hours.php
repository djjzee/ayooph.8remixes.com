<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_bootstrap.php';
require_once dirname(__DIR__).'/_brand_branches.php';
require_once dirname(__DIR__).'/_pabili_catalog.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
$pdo=ayooDb();$at=new DateTimeImmutable('now',new DateTimeZone('Asia/Manila'));$stores=[];
// Read schedule metadata only: polling does not request paid road routes.
$active=array_fill_keys(array_map('intval',$pdo->query("SELECT v.id FROM vendors v JOIN users u ON u.id=v.user_id WHERE u.status='active'")->fetchAll(PDO::FETCH_COLUMN)),true);
foreach(ayooBrandRows($pdo) as $branch){
    $id=(int)$branch['vendor_id'];if(!$id||!isset($active[$id])||!ayooBrandApproved($branch))continue;
    $stores[]=['id'=>(string)$id]+ayooBrandOperatingStatus($pdo,$branch['branch_key'],null,null,$at);
}
foreach(ayooPcRows($pdo) as $branch){if(!$branch['listed'])continue;$id=$branch['vendor_id']?(string)$branch['vendor_id']:'catalog:'.$branch['branch_key'];$stores[]=['id'=>$id]+ayooBrandOperatingStatus($pdo,$branch['branch_key'],null,null,$at);}
ayooJson(['success'=>true,'data'=>['stores'=>$stores,'checked_at'=>$at->format(DATE_ATOM)]]);
