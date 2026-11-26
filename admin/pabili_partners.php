<?php
declare(strict_types=1);
require_once __DIR__.'/_admin.php';
require_once __DIR__.'/_sidebar.php';
require_once __DIR__.'/_private_contacts.php';
require_once dirname(__DIR__).'/pabili/partner/_core.php';
require_once dirname(__DIR__).'/pabili/partner/_payment.php';
require_once dirname(__DIR__).'/pabili/partner/_settings.php';
require_once __DIR__.'/_pabili_partner_catalog_bridge.php';
$admin=requireAdminPermission('vendors.manage');$p=adminDb();$ready=ppReady($p);
header('Cache-Control: no-store');
$showContacts=adminHasPermission('contacts.private.view',$admin);
if($showContacts)adminContactAccess($p,$admin,'pabili_partners.php');
$id=(int)($_GET['id']??0);$accounts=[];$payments=[];$links=[];$types=[];$error='';$selected=null;
$bridgeReady=$ready&&ppBridgeReady($p);
$canImport=$bridgeReady&&adminHasPermission('products.manage',$admin);
$filter=(string)($_GET['status']??'all');if(!in_array($filter,['all','review','active','suspended'],true))$filter='all';
$search=trim((string)($_GET['q']??''));
function ppListState(array $a,?array $link):string{
    if($a['status']==='suspended')return 'suspended';
    return $a['status']==='verified'&&$link&&$link['branch_status']==='active'&&(int)$link['listed']===1&&(int)$link['checkout_enabled']===1?'active':'review';
}
function ppListUrl(string $status,string $q='',int $id=0):string{return 'pabili_partners.php?'.http_build_query(array_filter(['status'=>$status,'q'=>$q,'id'=>$id],static fn($v)=>$v!==''&&$v!==0));}
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    verifyCsrf();$id=(int)($_POST['partner_id']??0);$action=(string)($_POST['action']??'import');
    try{
        if($action==='import'){
            if(!$canImport)throw new RuntimeException('Store and product management permissions and catalog setup required.');
            ppBridgeImport($p,$admin,$id,$_POST);
        }elseif($action==='apply_pickup'){
            if(!$bridgeReady||!ppSettingsReady($p)||empty($_POST['confirm_settings']))throw new RuntimeException('Verify the requested pickup location first.');
            ppApplySellerSettings($p,$admin,$id,(int)($_POST['revision']??-1));
        }else throw new RuntimeException('Invalid partner action.');
        header('Location: '.ppListUrl($filter,$search,$id).'&saved=1',true,303);exit;
    }catch(Throwable $e){$error=$e instanceof PDOException?'Save failed. Verify the database setup and retry.':$e->getMessage();}
}
// Partner links and legacy Organizer tables may use different utf8mb4 collations.
// Explicit binary collation compares the generated store identifiers consistently.
if($bridgeReady){
    foreach($p->query("SELECT l.*,b.status branch_status,b.model,s.listed,s.checkout_enabled FROM ayoo_pp_catalog_links l LEFT JOIN ayoo_so_branches b ON b.branch_key COLLATE utf8mb4_bin=l.branch_key COLLATE utf8mb4_bin AND b.brand_slug COLLATE utf8mb4_bin=l.brand_slug COLLATE utf8mb4_bin LEFT JOIN ayoo_pabili_catalog_stores s ON s.branch_key COLLATE utf8mb4_bin=l.branch_key COLLATE utf8mb4_bin")->fetchAll(PDO::FETCH_ASSOC) as $link)$links[(int)$link['partner_id']]=$link;
    $types=$p->query("SELECT id,name FROM ayoo_so_store_types WHERE active=1 AND service_kind IN ('food','mart') ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
}
$personalCounts=[];if($ready&&ppPersonalAccountsReady($p)){foreach($p->query('SELECT partner_id,COUNT(*) total FROM ayoo_pp_personal_accounts GROUP BY partner_id')->fetchAll(PDO::FETCH_ASSOC) as $c)$personalCounts[(int)$c['partner_id']]=(int)$c['total'];}
if($ready&&ppPaymentReady($p)){foreach($p->query('SELECT partner_id,account_type,provider,status FROM ayoo_pp_payment_accounts')->fetchAll(PDO::FETCH_ASSOC) as $payment)$payments[(int)$payment['partner_id']]=$payment;}
if($ready){
    $privateCols=$showContacts?'a.owner_name,a.phone,a.email,':'NULL owner_name,NULL phone,NULL email,';
    $accounts=$p->query("SELECT a.id,a.business_name,a.address,".$privateCols."a.facebook_url,a.latitude,a.longitude,a.status,a.logo_token,a.created_at,(SELECT COUNT(*) FROM ayoo_pp_products x WHERE x.partner_id=a.id) product_count FROM ayoo_pp_accounts a ORDER BY a.id DESC")->fetchAll(PDO::FETCH_ASSOC);
    foreach($accounts as $account)if((int)$account['id']===$id){$selected=$account;break;}
}
$tabs=['all'=>['All',count($accounts)],'review'=>['For Review',0],'active'=>['Active',0],'suspended'=>['Suspended',0]];$rows=[];
foreach($accounts as $a){$state=ppListState($a,$links[(int)$a['id']]??null);$tabs[$state][1]++;if($filter!=='all'&&$filter!==$state)continue;
    $hay=implode(' ',[$a['business_name'],$a['address'],$a['owner_name'],$a['phone'],$a['email']]);if($search!==''&&mb_stripos($hay,$search)===false)continue;$rows[]=$a;
}
$link=$selected?($links[$id]??null):null;$settingsReady=$selected&&$selected['status']==='verified'&&$link&&$link['model']==='smart_pabili';
$sellerDraft=null;if($selected&&ppSettingsReady($p)){$q=$p->prepare('SELECT pickup_address,pickup_latitude,pickup_longitude,revision FROM ayoo_pp_settings WHERE partner_id=?');$q->execute([$id]);$sellerDraft=$q->fetch(PDO::FETCH_ASSOC)?:null;}$locationParts=$selected?ppLocationParts($p,$id):[];
function ppSettingsFields(int $id,string $action):void{echo '<input type="hidden" name="csrf" value="'.ppEsc(csrfToken()).'"><input type="hidden" name="partner_id" value="'.$id.'"><input type="hidden" name="action" value="'.ppEsc($action).'">';}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pabili Partners · AYOO Admin</title><link rel="stylesheet" href="assets/admin.css?v=28"><style>.pp-settings .panel{margin-top:16px;padding:20px}.pp-settings form:not(.search){display:grid;gap:12px;max-width:760px;margin:12px 0}.pp-settings label{display:grid;gap:5px}.pp-settings .check{display:flex;align-items:center;gap:8px}.pp-settings .pp-hours{overflow:auto}.pp-settings .pp-hours table{min-width:490px}.pp-settings .pp-hours td{padding:9px}.pp-settings input:not([type=checkbox]),.pp-settings select{padding:9px;border:1px solid #ddd;border-radius:8px;max-width:100%;color:inherit;background:var(--surface,#fff)}.pp-settings .pp-banner{width:100%;max-width:480px;object-fit:cover;border-radius:8px}.pp-settings .pp-products{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px}.pp-settings .pp-products img{width:100%;aspect-ratio:1;object-fit:cover;border-radius:8px}.pp-settings .pp-products article{border:1px solid #ddd;border-radius:10px;padding:10px}.pp-settings .pp-actions{display:flex;gap:8px;flex-wrap:wrap}.pp-store-logo{width:44px;height:44px;object-fit:cover;border-radius:10px;flex-shrink:0}</style></head><body><div class="app-shell">
<?=adminSidebar($admin,'pabilipartners',[],adminRbacReady())?>
<div class="sidebar-scrim" data-menu-close></div>
<main class="main ayoo-main"><header class="topbar ayoo-topbar"><button class="menu-btn" type="button" data-menu aria-label="Open navigation">☰</button><div class="topbar-title"><span class="top-kicker">BUSINESS CONTROL</span><h1>Pabili Partners</h1><p>Manage store approval, pickup locations and account verification.</p></div><div class="topbar-right"><?php if(in_array($admin['admin_level']??'',['master','ceo'],true)):?><a class="btn ghost" href="integrations.php">APIs &amp; Keys</a><?php endif;?><div class="top-admin"><div class="avatar"><?=e(strtoupper(substr((string)$admin['name'],0,1)))?></div><div><b><?=e($admin['name'])?></b><small><?=e((string)(($admin['role_name']??'')?:adminLevelLabel((string)($admin['admin_level']??''))))?></small></div></div></div></header>
<?php if($error):?><div class="alert danger"><?=ppEsc($error)?></div><?php endif;?>
<?php if(isset($_GET['saved'])):?><div class="alert success">Store settings saved. Payment authorization is unchanged.</div><?php endif;?>
<?php if(!$ready):?><div class="alert warning">Apply the Pabili Partner database migrations first.</div><?php elseif(!ppLocationPartsReady($p)):?><div class="alert warning">Database update required: run 20261126_pabili_partner_location_parts.sql to enable City / Province saving.</div><?php endif;?>
<nav class="department-tabs" aria-label="Pabili Partner statuses"><?php foreach($tabs as $key=>[$label,$count]):?><a class="<?=$filter===$key?'active':''?>" href="<?=ppEsc(ppListUrl($key,$search))?>"><span><?=ppEsc($label)?></span><b><?=$count?></b></a><?php endforeach;?></nav>
<div class="section-tools"><form class="search" method="get"><input type="hidden" name="status" value="<?=ppEsc($filter)?>"><input name="q" value="<?=ppEsc($search)?>" placeholder="Search stores, address or authorized contact…"><button>Search</button><?php if($search!==''):?><a href="<?=ppEsc(ppListUrl($filter))?>">Clear search</a><?php endif;?></form><span class="count-pill"><?=count($rows)?> shown</span><a class="btn ghost" href="command_center.php?view=map">Command Center map</a></div>
<section class="panel table-panel"><div class="table-wrap"><table><thead><tr><th>Store</th><th>Owner &amp; Contact</th><th>Application</th><th>Business</th><th>Payment</th><th>Account / Store</th><th>Actions</th></tr></thead><tbody>
<?php foreach($rows as $a):$aid=(int)$a['id'];$al=$links[$aid]??null;$state=ppListState($a,$al);$pay=$payments[$aid]??null;?>
<tr><td><span class="person-cell"><img class="pp-store-logo" src="/pabili/partner/media.php?id=<?=ppEsc($a['logo_token'])?>" alt="" loading="lazy"><span><b><?=ppEsc($a['business_name'])?></b><small><?=ppEsc($a['address'])?></small></span></span></td><td><?php if($showContacts):?><b><?=ppEsc($a['owner_name'])?></b><small><?=ppEsc($a['email'])?> · <?=ppEsc($a['phone'])?></small><?php else:?>Restricted<?php endif;?></td><td><span class="badge"><?=ppEsc($a['status']==='pending'?'For Review':ucfirst($a['status']))?></span><small><?=ppEsc($a['created_at'])?></small></td><td><b><?=(int)$a['product_count']?> products</b><small><?=$al?'Catalog linked':'Not yet imported'?></small></td><td><?php if($pay):?><b><?=ppEsc(strtoupper($pay['provider']))?> · <?=ppEsc($pay['account_type'])?></b><small><?=ppEsc($pay['status'])?></small><?php else:?>Not set<?php endif;?><?php $totalPersonal=($personalCounts[$aid]??0)+($pay&&$pay['account_type']==='personal'?1:0);if($totalPersonal):?><small><?=$totalPersonal?> personal GCash account(s)</small><?php endif;?></td><td><span class="badge"><?=ppEsc($tabs[$state][0])?></span><small><?=$state==='active'?'Ordering enabled (subject to hours)':($al?'Branch: '.ppEsc($al['branch_status']??'missing'):'Awaiting review')?></small></td><td><div class="row-actions"><a class="btn primary" href="<?=ppEsc(ppListUrl($filter,$search,$aid))?>#partner-settings">Manage Store</a></div></td></tr>
<?php endforeach;if(!$rows):?><tr><td colspan="7">No Pabili Partners registered yet. No matching stores in this view.</td></tr><?php endif;?>
</tbody></table></div></section>
<?php if($selected):$a=$selected;$payment=$payments[$id]??null;?><div class="pp-settings" id="partner-settings"><section class="panel"><div class="panel-head"><div><h2>Manage Store · <?=ppEsc($a['business_name'])?></h2><p><?=ppEsc($a['address'])?><?php if(!empty($locationParts['city'])):?> · <?=ppEsc($locationParts['city'])?>, <?=ppEsc($locationParts['province'])?><?php endif;?> · GPS <?=ppEsc($a['latitude'])?>, <?=ppEsc($a['longitude'])?></p></div><a class="btn ghost" href="<?=ppEsc(ppListUrl($filter,$search))?>">Close details</a></div>
<?php if($showContacts):?><p>Owner: <?=ppEsc($a['owner_name'])?> · <?=ppEsc($a['phone'])?> · <?=ppEsc($a['email'])?></p><?php endif;?>
<?php if($a['facebook_url']):?><p>Facebook: <?=ppEsc($a['facebook_url'])?></p><?php endif;?>
<?php if($showContacts&&(($payment&&$payment['account_type']==='personal')||!empty($personalCounts[$id]))):?><a class="btn ghost" href="pabili_partner_payment_review.php?id=<?=$id?>">Review / Approve Personal GCash</a><?php endif;?>
<?php if($link):?><p>Last import: <?=ppEsc($link['synced_at'])?></p><a class="btn ghost" href="store_organizer.php?<?=ppEsc(http_build_query(['brand'=>$link['brand_slug'],'tab'=>'branches','branch'=>$link['branch_key']]))?>">Store setup · activation and visibility</a><?php endif;?>
<?php if($canImport&&$a['status']!=='suspended'&&(!$link||$link['branch_status']==='inactive')):?><form method="post"><?php ppSettingsFields($id,'import');?><?php if(!$link):?><label>Store type<select name="type_id" required><?php foreach($types as $type):?><option value="<?=(int)$type['id']?>"><?=ppEsc($type['name'])?></option><?php endforeach;?></select></label><label>City / municipality<input name="city" required maxlength="120" value="<?=ppEsc($locationParts['city']??'')?>"></label><label>Province / region<input name="province" required maxlength="120" value="<?=ppEsc($locationParts['province']??'')?>"></label><?php endif;?><label class="check"><input type="checkbox" name="confirm_review" required> I confirmed the store identity and pickup location.</label><button class="btn primary">Approve &amp; Publish Store</button><small>Approves the store. Seller content publishes automatically. Personal GCash verification is separate.</small></form><?php endif;?></section>
<?php if($sellerDraft&&$sellerDraft['pickup_address']!==null):?><section class="panel"><h2>Requested pickup location</h2><p><?=ppEsc($sellerDraft['pickup_address'])?><?php if(!empty($locationParts['pending_city'])):?> · <?=ppEsc($locationParts['pending_city'])?>, <?=ppEsc($locationParts['pending_province'])?><?php endif;?> · <?=ppEsc($sellerDraft['pickup_latitude'])?>, <?=ppEsc($sellerDraft['pickup_longitude'])?></p><p>Update and verify the physical pickup in Store Organizer first.</p>
<?php if($settingsReady):?><form method="post"><?php ppSettingsFields($id,'apply_pickup');?><input type="hidden" name="revision" value="<?=(int)$sellerDraft['revision']?>"><label class="check"><input type="checkbox" name="confirm_settings" required> I independently verified the new pickup location.</label><button class="btn primary">Confirm pickup change</button></form><?php endif;?></section><?php endif;?></div><?php endif;?>
</main></div><script src="assets/admin.js?v=24"></script></body></html>
