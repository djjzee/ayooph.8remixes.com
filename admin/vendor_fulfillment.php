<?php
declare(strict_types=1);
require_once __DIR__.'/_stage2.php';
require_once dirname(__DIR__).'/api/v1/_smart_pabili.php';
$admin=requireAdminPermission('vendors.manage');$pdo=adminDb();
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);exit;}
verifyCsrf();$id=(int)($_POST['vendor_id']??0);$uid=0;
try{
 $q=$pdo->prepare('SELECT user_id FROM vendors WHERE id=?');$q->execute([$id]);$uid=(int)$q->fetchColumn();
 if(!$uid||!ayooSpReady($pdo))throw new RuntimeException('Install the Smart Pabili SQL migration first.');
 ayooSpSwitch($pdo,$id,(int)$admin['id'],(string)($_POST['fulfillment_mode']??''),trim((string)($_POST['reason']??'')),(string)($_POST['previous_mode']??''));
 adminAudit($pdo,(int)$admin['id'],'vendor.fulfillment_changed','vendor',$id,['mode'=>$_POST['fulfillment_mode'],'reason'=>$_POST['reason']]);
 flash('success','Operating model updated. Existing orders keep their original model.');
}catch(Throwable $e){flash('error',$e instanceof PDOException?'Unable to update operating model.':$e->getMessage());}
header('Location: '.($uid?'vendor_details.php?user_id='.$uid:'index.php?section=vendors'));exit;
