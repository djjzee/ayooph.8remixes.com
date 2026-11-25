<?php
declare(strict_types=1);
require_once __DIR__.'/_admin.php';
require_once __DIR__.'/_private_contacts.php';
require_once dirname(__DIR__).'/pabili/partner/_core.php';
require_once dirname(__DIR__).'/pabili/partner/_settings.php';
$admin=requireAdminPermission('vendors.manage');$p=adminDb();$id=(int)($_GET['id']??0);
adminContactAccess($p,$admin,'pabili_partner_payment_review.php',$id);
header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');
$q=$p->prepare("SELECT a.business_name,b.holder_name,b.mobile_number,b.qr_mime,b.qr_image,b.status FROM ayoo_pp_accounts a JOIN ayoo_pp_payment_accounts b ON b.partner_id=a.id WHERE a.id=? AND b.account_type='personal'");$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);$receivers=ppPersonalAccounts($p,$id);
if(!$row&&!$receivers){http_response_code(404);exit;}
if(!$row){$q=$p->prepare('SELECT business_name FROM ayoo_pp_accounts WHERE id=?');$q->execute([$id]);$row=['business_name'=>$q->fetchColumn(),'qr_mime'=>null,'qr_image'=>null];}
if(($_GET['image']??'')==='1'){
    if(!in_array($row['qr_mime'],['image/jpeg','image/png'],true)||!$row['qr_image']){http_response_code(404);exit;}
    header('Content-Type: '.$row['qr_mime']);echo $row['qr_image'];exit;
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Private payment review</title><link rel="stylesheet" href="/pabili/partner/portal.css"></head><body><main><a href="pabili_partners.php">← Partners</a><section class="panel"><h1><?=ppEsc($row['business_name'])?></h1><h2>Registered personal GCash accounts</h2><?php foreach($receivers as $receiver):?><p><b><?=ppEsc($receiver['holder_name'])?></b> · <?=ppEsc($receiver['mobile_number'])?> · <?=ppEsc($receiver['status'])?></p><?php endforeach;?><?php if($row['qr_image']):?><img style="max-width:100%;max-height:600px" src="?id=<?=$id?>&amp;image=1" alt="Submitted private receiving QR"><?php else:?><p>No optional QR image submitted.</p><?php endif;?><p>Unverified seller submission. Independently verify the registered account name and mobile number with the provider. Optional QR images are supporting evidence only, never payment authorization. No transfer can be enabled from this screen.</p></section></main></body></html>
