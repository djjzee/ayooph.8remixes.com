<?php
declare(strict_types=1);
require_once __DIR__.'/_admin.php';
require_once __DIR__.'/_private_contacts.php';
require_once dirname(__DIR__).'/pabili/partner/_core.php';
$admin=requireAdminPermission('vendors.manage');$p=adminDb();$ready=ppReady($p);
header('Cache-Control: no-store');
$showContacts=adminHasPermission('contacts.private.view',$admin);
if($showContacts)adminContactAccess($p,$admin,'pabili_partners.php');
$id=(int)($_GET['id']??0);$accounts=[];$products=[];
if($ready){
 $accounts=$p->query('SELECT id,business_name,address,owner_name,phone,email,facebook_url,latitude,longitude,status,logo_token FROM ayoo_pp_accounts ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
 if($id){$q=$p->prepare('SELECT p.name,p.description,p.price,p.available,p.photo_token,c.name category_name FROM ayoo_pp_products p JOIN ayoo_pp_categories c ON c.id=p.category_id AND c.partner_id=p.partner_id WHERE p.partner_id=? ORDER BY p.id DESC');$q->execute([$id]);$products=$q->fetchAll(PDO::FETCH_ASSOC);}
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pabili Partners · AYOO Admin</title><link rel="stylesheet" href="/pabili/partner/portal.css"></head><body><header><a href="command_center.php?view=map">← Command Center</a><b>Pabili Partners</b></header><main><h1>Registered Pabili Partners</h1><p>Review seller information and exact pickup locations. This portal does not publish products or authorize payments.</p><?php if(!$ready):?><p>Apply the Pabili Partner database migration first.</p><?php endif;?><?php foreach($accounts as $a):?><section class="panel"><img class="logo" src="/pabili/partner/media.php?id=<?=ppEsc($a['logo_token'])?>" alt=""><h2><?=ppEsc($a['business_name'])?></h2><p><?=ppEsc($a['status'])?> · <?=ppEsc($a['address'])?></p><p>Pickup: <?=ppEsc($a['latitude'])?>, <?=ppEsc($a['longitude'])?></p><?php if($showContacts):?><p>Owner: <?=ppEsc($a['owner_name'])?> · <?=ppEsc($a['phone'])?> · <?=ppEsc($a['email'])?></p><?php else:?><p>Private contact access required to view owner details.</p><?php endif;?><?php if($a['facebook_url']):?><p>Facebook: <?=ppEsc($a['facebook_url'])?></p><?php endif;?><a href="?id=<?=(int)$a['id']?>">View catalog</a><?php if($id===(int)$a['id']):?><div class="products"><?php foreach($products as $product):?><article><img src="/pabili/partner/media.php?id=<?=ppEsc($product['photo_token'])?>" alt=""><h3><?=ppEsc($product['name'])?></h3><p><?=ppEsc($product['category_name'])?> · ₱<?=ppEsc($product['price'])?></p><p><?=ppEsc($product['description'])?></p><p><?=$product['available']?'Available':'Unavailable'?></p></article><?php endforeach;?></div><?php endif;?></section><?php endforeach;?></main></body></html>
