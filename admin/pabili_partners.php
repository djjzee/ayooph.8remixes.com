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
$id=(int)($_GET['id']??0);$accounts=[];$products=[];$payments=[];$links=[];$types=[];$error='';$week=[];$media=[];$selected=null;
$bridgeReady=$ready&&ppBridgeReady($p);
if(isset($_GET['draft_image'])){
    $draft=ppSettings($p,$id);$bytes=$draft?ppDraftImage($draft,(string)$_GET['draft_image']):null;
    if(!$bytes){http_response_code(404);exit;}header('Content-Type: image/webp');header('X-Content-Type-Options: nosniff');echo $bytes;exit;
}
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
        }elseif($action==='apply_partner_settings'){
            if(!$bridgeReady||!ppSettingsReady($p)||empty($_POST['confirm_settings']))throw new RuntimeException('Review the submitted settings and complete Organizer setup.');
            ppApplySellerSettings($p,$admin,$id,(int)($_POST['revision']??-1));
        }elseif(in_array($action,['save_hours','save_banner'],true)){
            if(!$bridgeReady)throw new RuntimeException('Complete Store Organizer setup first.');
            $q=$p->prepare("SELECT l.brand_slug,l.branch_key FROM ayoo_pp_catalog_links l JOIN ayoo_pp_accounts a ON a.id=l.partner_id JOIN ayoo_so_branches b ON b.branch_key COLLATE utf8mb4_bin=l.branch_key COLLATE utf8mb4_bin AND b.brand_slug COLLATE utf8mb4_bin=l.brand_slug COLLATE utf8mb4_bin WHERE a.id=? AND a.status='verified' AND b.model='smart_pabili'");
            $q->execute([$id]);$target=$q->fetch(PDO::FETCH_ASSOC);if(!$target)throw new RuntimeException('Review and link this store first.');
            if($action==='save_hours'){
                $hours=$_POST['hours']??null;if(!is_array($hours))throw new RuntimeException('Complete all seven days.');
                foreach($hours as $day){if(!is_array($day)||isset($day['closed'],$day['all_day']))throw new RuntimeException('Choose either Closed or 24 hours, not both.');}
                ayooSoAtomic($p,function()use($p,$target,$hours,$admin){
                    $q=$p->prepare('SELECT branch_key FROM ayoo_so_branches WHERE branch_key=? AND brand_slug=? FOR UPDATE');$q->execute([$target['branch_key'],$target['brand_slug']]);if(!$q->fetchColumn())throw new RuntimeException('Branch not found.');
                    ayooBrandSaveWeek($p,$target['branch_key'],$hours,(int)$admin['id']);
                });
            }else{
                $kind=(string)($_POST['kind']??'');if(!in_array($kind,['banner','wide_banner'],true))throw new RuntimeException('Invalid banner format.');
                ayooSoAdminAction($p,$admin,['action'=>'asset_upload','brand'=>$target['brand_slug'],'scope'=>'branch','branch_key'=>$target['branch_key'],'kind'=>$kind]);
            }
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
    if($selected){$q=$p->prepare('SELECT p.name,p.description,p.price,p.available,p.photo_token,c.name category_name FROM ayoo_pp_products p JOIN ayoo_pp_categories c ON c.id=p.category_id AND c.partner_id=p.partner_id WHERE p.partner_id=? ORDER BY p.id DESC');$q->execute([$id]);$products=$q->fetchAll(PDO::FETCH_ASSOC);}
}
$tabs=['all'=>['All',count($accounts)],'review'=>['For Review',0],'active'=>['Active',0],'suspended'=>['Suspended',0]];$rows=[];
foreach($accounts as $a){$state=ppListState($a,$links[(int)$a['id']]??null);$tabs[$state][1]++;if($filter!=='all'&&$filter!==$state)continue;
    $hay=implode(' ',[$a['business_name'],$a['address'],$a['owner_name'],$a['phone'],$a['email']]);if($search!==''&&mb_stripos($hay,$search)===false)continue;$rows[]=$a;
}
$link=$selected?($links[$id]??null):null;$settingsReady=$selected&&$selected['status']==='verified'&&$link&&$link['model']==='smart_pabili';
$hoursReady=$settingsReady&&ayooBrandHoursReady($p);$mediaReady=$settingsReady&&ayooPcMediaReady($p);
if($hoursReady)$week=ayooBrandWeeklyHours($p,$link['branch_key']);
if($mediaReady){$q=$p->prepare('SELECT banner_path,poster_path FROM ayoo_pabili_branch_media WHERE branch_key=?');$q->execute([$link['branch_key']]);$media=$q->fetch(PDO::FETCH_ASSOC)?:[];}
$sellerDraft=$selected?ppSettings($p,$id):null;$locationParts=$selected?ppLocationParts($p,$id):[];
function ppSettingsFields(int $id,string $action):void{echo '<input type="hidden" name="csrf" value="'.ppEsc(csrfToken()).'"><input type="hidden" name="partner_id" value="'.$id.'"><input type="hidden" name="action" value="'.ppEsc($action).'">';}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pabili Partners · AYOO Admin</title><link rel="stylesheet" href="assets/admin.css?v=28"><style>.pp-settings .panel{margin-top:16px;padding:20px}.pp-settings form:not(.search){display:grid;gap:12px;max-width:760px;margin:12px 0}.pp-settings label{display:grid;gap:5px}.pp-settings .check{display:flex;align-items:center;gap:8px}.pp-settings .pp-hours{overflow:auto}.pp-settings .pp-hours table{min-width:490px}.pp-settings .pp-hours td{padding:9px}.pp-settings input:not([type=checkbox]),.pp-settings select{padding:9px;border:1px solid #ddd;border-radius:8px;max-width:100%;color:inherit;background:var(--surface,#fff)}.pp-settings .pp-banner{width:100%;max-width:480px;object-fit:cover;border-radius:8px}.pp-settings .pp-products{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px}.pp-settings .pp-products img{width:100%;aspect-ratio:1;object-fit:cover;border-radius:8px}.pp-settings .pp-products article{border:1px solid #ddd;border-radius:10px;padding:10px}.pp-settings .pp-actions{display:flex;gap:8px;flex-wrap:wrap}.pp-store-logo{width:44px;height:44px;object-fit:cover;border-radius:10px;flex-shrink:0}</style></head><body><div class="app-shell">
<?=adminSidebar($admin,'pabilipartners',[],adminRbacReady())?>
<div class="sidebar-scrim" data-menu-close></div>
<main class="main ayoo-main"><header class="topbar ayoo-topbar"><button class="menu-btn" type="button" data-menu aria-label="Open navigation">☰</button><div class="topbar-title"><span class="top-kicker">BUSINESS CONTROL</span><h1>Pabili Partners</h1><p>Manage registered Pabili stores, pickup locations and product catalogs.</p></div><div class="topbar-right"><?php if(in_array($admin['admin_level']??'',['master','ceo'],true)):?><a class="btn ghost" href="integrations.php">APIs &amp; Keys</a><?php endif;?><div class="top-admin"><div class="avatar"><?=e(strtoupper(substr((string)$admin['name'],0,1)))?></div><div><b><?=e($admin['name'])?></b><small><?=e((string)(($admin['role_name']??'')?:adminLevelLabel((string)($admin['admin_level']??''))))?></small></div></div></div></header>
<?php if($error):?><div class="alert danger"><?=ppEsc($error)?></div><?php endif;?>
<?php if(isset($_GET['saved'])):?><div class="alert success">Saved. Store visibility and payment authorization are unchanged.</div><?php endif;?>
<?php if(!$ready):?><div class="alert warning">Apply the Pabili Partner database migrations first.</div><?php elseif(!ppLocationPartsReady($p)):?><div class="alert warning">Database update required: run 20261126_pabili_partner_location_parts.sql to enable City / Province saving.</div><?php endif;?>
<nav class="department-tabs" aria-label="Pabili Partner statuses"><?php foreach($tabs as $key=>[$label,$count]):?><a class="<?=$filter===$key?'active':''?>" href="<?=ppEsc(ppListUrl($key,$search))?>"><span><?=ppEsc($label)?></span><b><?=$count?></b></a><?php endforeach;?></nav>
<div class="section-tools"><form class="search" method="get"><input type="hidden" name="status" value="<?=ppEsc($filter)?>"><input name="q" value="<?=ppEsc($search)?>" placeholder="Search stores, address or authorized contact…"><button>Search</button><?php if($search!==''):?><a href="<?=ppEsc(ppListUrl($filter))?>">Clear search</a><?php endif;?></form><span class="count-pill"><?=count($rows)?> shown</span><a class="btn ghost" href="command_center.php?view=map">Command Center map</a></div>
<section class="panel table-panel"><div class="table-wrap"><table><thead><tr><th>Store</th><th>Owner &amp; Contact</th><th>Application</th><th>Business</th><th>Payment</th><th>Account / Store</th><th>Actions</th></tr></thead><tbody>
<?php foreach($rows as $a):$aid=(int)$a['id'];$al=$links[$aid]??null;$state=ppListState($a,$al);$pay=$payments[$aid]??null;?>
<tr><td><span class="person-cell"><img class="pp-store-logo" src="/pabili/partner/media.php?id=<?=ppEsc($a['logo_token'])?>" alt="" loading="lazy"><span><b><?=ppEsc($a['business_name'])?></b><small><?=ppEsc($a['address'])?></small></span></span></td><td><?php if($showContacts):?><b><?=ppEsc($a['owner_name'])?></b><small><?=ppEsc($a['email'])?> · <?=ppEsc($a['phone'])?></small><?php else:?>Restricted<?php endif;?></td><td><span class="badge"><?=ppEsc($a['status']==='pending'?'For Review':ucfirst($a['status']))?></span><small><?=ppEsc($a['created_at'])?></small></td><td><b><?=(int)$a['product_count']?> products</b><small><?=$al?'Catalog linked':'Not yet imported'?></small></td><td><?php if($pay):?><b><?=ppEsc(strtoupper($pay['provider']))?> · <?=ppEsc($pay['account_type'])?></b><small><?=ppEsc($pay['status'])?></small><?php else:?>Not set<?php endif;?><?php $totalPersonal=($personalCounts[$aid]??0)+($pay&&$pay['account_type']==='personal'?1:0);if($totalPersonal):?><small><?=$totalPersonal?> personal GCash account(s)</small><?php endif;?></td><td><span class="badge"><?=ppEsc($tabs[$state][0])?></span><small><?=$state==='active'?'Ordering enabled (subject to hours)':($al?'Branch: '.ppEsc($al['branch_status']??'missing'):'Awaiting review')?></small></td><td><div class="row-actions"><a class="btn primary" href="<?=ppEsc(ppListUrl($filter,$search,$aid))?>#partner-settings">Review / Settings</a></div></td></tr>
<?php endforeach;if(!$rows):?><tr><td colspan="7">No Pabili Partners registered yet. No matching stores in this view.</td></tr><?php endif;?>
</tbody></table></div></section>
<?php if($selected):$a=$selected;$payment=$payments[$id]??null;?><div class="pp-settings" id="partner-settings"><section class="panel"><div class="panel-head"><div><h2><?=ppEsc($a['business_name'])?></h2><p><?=ppEsc($a['address'])?><?php if(!empty($locationParts['city'])):?> · <?=ppEsc($locationParts['city'])?>, <?=ppEsc($locationParts['province'])?><?php endif;?> · GPS <?=ppEsc($a['latitude'])?>, <?=ppEsc($a['longitude'])?></p></div><a class="btn ghost" href="<?=ppEsc(ppListUrl($filter,$search))?>">Close details</a></div>
<?php if($showContacts):?><p>Owner: <?=ppEsc($a['owner_name'])?> · <?=ppEsc($a['phone'])?> · <?=ppEsc($a['email'])?></p><?php endif;?>
<?php if($a['facebook_url']):?><p>Facebook: <?=ppEsc($a['facebook_url'])?></p><?php endif;?>
<?php if($showContacts&&(($payment&&$payment['account_type']==='personal')||!empty($personalCounts[$id]))):?><a class="btn ghost" href="pabili_partner_payment_review.php?id=<?=$id?>">Review private receiving accounts</a><?php endif;?>
<?php if($link):?><p>Last import: <?=ppEsc($link['synced_at'])?></p><a class="btn ghost" href="store_organizer.php?<?=ppEsc(http_build_query(['brand'=>$link['brand_slug'],'tab'=>'branches','branch'=>$link['branch_key']]))?>">Open Store Organizer · activation and visibility</a><?php endif;?>
<?php if($canImport&&$a['status']!=='suspended'&&(!$link||$link['branch_status']==='inactive')):?><form method="post"><?php ppSettingsFields($id,'import');?><?php if(!$link):?><label>Store type<select name="type_id" required><?php foreach($types as $type):?><option value="<?=(int)$type['id']?>"><?=ppEsc($type['name'])?></option><?php endforeach;?></select></label><label>City / municipality<input name="city" required maxlength="120" value="<?=ppEsc($locationParts['city']??'')?>"></label><label>Province / region<input name="province" required maxlength="120" value="<?=ppEsc($locationParts['province']??'')?>"></label><?php endif;?><label class="check"><input type="checkbox" name="confirm_review" required> I confirmed the store identity, pickup pin and catalog.</label><button class="btn primary">Approve &amp; Publish Store</button><small>Approves the store and publishes its catalog, saved hours and banners. Personal payment verification remains separate.</small></form><?php endif;?></section>
<?php if($sellerDraft&&($sellerDraft['hours_json']||$sellerDraft['banner_webp']||$sellerDraft['poster_webp']||$sellerDraft['pickup_address']!==null)):?><section class="panel"><h2>Saved partner settings / pickup changes</h2>
<?php if($sellerDraft['pickup_address']!==null):?><p><b>Requested pickup:</b> <?=ppEsc($sellerDraft['pickup_address'])?><?php if(!empty($locationParts['pending_city'])):?> · <?=ppEsc($locationParts['pending_city'])?>, <?=ppEsc($locationParts['pending_province'])?><?php endif;?> · <?=ppEsc($sellerDraft['pickup_latitude'])?>, <?=ppEsc($sellerDraft['pickup_longitude'])?></p><p>Review and update the physical pickup in Store Organizer first. This action will reconcile the partner address only if the verified Organizer pin and address already match. It never moves a live pickup automatically.</p><?php endif;?>
<?php if($sellerDraft['hours_json']):$submitted=json_decode($sellerDraft['hours_json'],true)?:[];?><h3>Submitted operating hours</h3><ul><?php foreach(['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $n=>$day):$h=$submitted[$n+1]??[];?><li><?=ppEsc($day)?>: <?=ppEsc(isset($h['closed'])?'Closed':(isset($h['all_day'])?'24 hours':(($h['open']??'').' – '.($h['close']??''))))?></li><?php endforeach;?></ul><?php endif;?>
<?php foreach(['banner'=>'Standard banner','poster'=>'Front poster'] as $kind=>$label):if(ppDraftImage($sellerDraft,$kind)):?><h3><?=ppEsc($label)?></h3><img class="pp-banner" src="?id=<?=$id?>&amp;draft_image=<?=$kind?>" alt="<?=ppEsc($label)?>"><?php endif;endforeach;?>
<?php if($settingsReady):?><form method="post"><?php ppSettingsFields($id,'apply_partner_settings');?><input type="hidden" name="revision" value="<?=(int)$sellerDraft['revision']?>"><label class="check"><input type="checkbox" name="confirm_settings" required> I reviewed the submitted schedule and images and independently checked any pickup change.</label><button class="btn primary">Apply saved settings</button><small>Does not activate ordering or authorize any payment.</small></form><?php else:?><p>Approve & Publish Store first.</p><?php endif;?></section><?php endif;?>
<section class="panel"><h2>Operating hours</h2><p>Monday to Sunday · Philippine time (Asia/Manila). Overnight hours are supported.</p><?php if($hoursReady):?><form method="post"><?php ppSettingsFields($id,'save_hours');?><div class="pp-hours"><table><thead><tr><th>Day</th><th>Opening</th><th>Closing</th><th>Closed</th><th>24 hours</th></tr></thead><tbody><?php foreach(['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $n=>$day):$d=$n+1;$h=$week[$d]??[];?><tr><td><?=ppEsc($day)?></td><td><input aria-label="<?=ppEsc($day)?> opening" type="time" name="hours[<?=$d?>][open]" value="<?=ppEsc(substr((string)($h['opens_at']??''),0,5))?>"></td><td><input aria-label="<?=ppEsc($day)?> closing" type="time" name="hours[<?=$d?>][close]" value="<?=ppEsc(substr((string)($h['closes_at']??''),0,5))?>"></td><td><input aria-label="<?=ppEsc($day)?> closed" type="checkbox" name="hours[<?=$d?>][closed]" <?=!isset($h['is_closed'])||$h['is_closed']?'checked':''?>></td><td><input aria-label="<?=ppEsc($day)?> 24 hours" type="checkbox" name="hours[<?=$d?>][all_day]" <?=!empty($h['is_24_hours'])?'checked':''?>></td></tr><?php endforeach;?></tbody></table></div><button class="btn primary">Save operating hours</button></form><?php else:?><p>Review and import the store catalog first, and complete the existing Organizer hours setup.</p><?php endif;?></section>
<section class="panel"><h2>Customer app store banners</h2><p>These are branch-specific images using the existing Customer catalog media fields.</p><?php if($mediaReady):foreach(['banner'=>['Standard banner','3:1 crop · saved as optimized 1080 × 360 WebP.','banner_path',3],'wide_banner'=>['Front poster','16:9 crop · saved as optimized 960 × 540 WebP.','poster_path',16/9]] as $kind=>[$label,$description,$field,$ratio]):?><form method="post" enctype="multipart/form-data"><?php ppSettingsFields($id,'save_banner');?><input type="hidden" name="kind" value="<?=ppEsc($kind)?>"><h3><?=ppEsc($label)?></h3><p><?=ppEsc($description)?></p><?php if(!empty($media[$field])):?><img class="pp-banner" src="/<?=ppEsc(ltrim($media[$field],'/'))?>" style="aspect-ratio:<?=$ratio?>" alt="<?=ppEsc($label)?>"><?php endif;?><label>Upload JPG, PNG or WebP (up to 5 MB)<input type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label><button class="btn primary">Upload <?=ppEsc($label)?></button></form><?php endforeach;else:?><p>Review and import the store catalog first, and complete existing branding setup.</p><?php endif;?></section>
<section class="panel"><h2>Submitted product catalog</h2><div class="pp-products"><?php foreach($products as $product):?><article><img src="/pabili/partner/media.php?id=<?=ppEsc($product['photo_token'])?>" alt="" loading="lazy"><h3><?=ppEsc($product['name'])?></h3><p><?=ppEsc($product['category_name'])?> · ₱<?=ppEsc($product['price'])?></p><p><?=ppEsc($product['description'])?></p><p><?=$product['available']?'Available':'Unavailable'?></p></article><?php endforeach;?></div><?php if(!$products):?><p>No products submitted yet.</p><?php endif;?></section></div><?php endif;?>
</main></div><script src="assets/admin.js?v=24"></script></body></html>
