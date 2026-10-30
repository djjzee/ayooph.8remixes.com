<?php
declare(strict_types=1);
require_once __DIR__.'/_stage2.php';
require_once __DIR__.'/_sidebar.php';
require_once __DIR__.'/_brand_branches.php';
require_once __DIR__.'/_brand_assets.php';
$admin=requireAdminPermission('vendors.manage');$pdo=adminDb();$ready=ayooBrandReady($pdo);$error='';
$brand=trim((string)($_POST['brand']??$_GET['brand']??'jollibee'));
if(!preg_match('/^[a-z0-9-]{1,80}$/D',$brand)){http_response_code(404);exit('Brand not found.');}
if(function_exists('ayooSoBrand')&&ayooSoReady($pdo)&&!empty(ayooSoBrand($pdo,$brand)['catalog_vendor_id'])){if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'){header('Location: store_organizer.php?brand='.rawurlencode($brand).'&tab=branches');exit;}http_response_code(409);exit('This brand is managed in Store Organizer. Reopen its branch there before saving.');}
header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');
if(($_SERVER['REQUEST_METHOD']??'')==='POST') {
    verifyCsrf();try {
        if(!$ready)throw new RuntimeException('Apply the Jollibee branch migration first.');
        if(($_POST['action']??'')==='upload_asset')ayooBrandUploadAsset($pdo,$admin);else ayooBrandAdminAction($pdo,$admin);
        header('Location: vendor_brand.php?brand='.rawurlencode($brand).'&branch='.rawurlencode((string)($_POST['branch_key']??'')).'&saved=1');exit;
    } catch(Throwable $e) {$error=$e instanceof PDOException?'Unable to save this branch. Check the migration and vendor mapping.':$e->getMessage();}
}
$rows=$ready?$pdo->query('SELECT c.*,b.display_name,r.vendor_id,r.approval_status,r.revision,r.service_city_id,r.max_route_km,r.menu_source,r.permission_note,p.opening_time,p.closing_time,v.is_open store_enabled,u.status account_status FROM ayoo_food_branch_candidates c JOIN ayoo_food_brands b ON b.slug=c.brand_slug JOIN ayoo_brand_branch_reviews r ON r.branch_key=c.branch_key LEFT JOIN vendor_profiles p ON p.vendor_id=r.vendor_id LEFT JOIN vendors v ON v.id=r.vendor_id LEFT JOIN users u ON u.id=v.user_id ORDER BY b.display_name,c.branch_name')->fetchAll(PDO::FETCH_ASSOC):[];
$key=(string)($_GET['branch']??($rows[0]['branch_key']??''));$selected=null;foreach($rows as $r)if($r['branch_key']===$key)$selected=$r;
$rows=array_values(array_filter($rows,fn($row)=>$row['brand_slug']===$brand));
if(!$selected||$selected['brand_slug']!==$brand){$selected=$rows[0]??null;$key=(string)($selected['branch_key']??'');}
$brandQ=$ready?$pdo->prepare('SELECT * FROM ayoo_food_brands WHERE slug=?'):null;
if($brandQ){$brandQ->execute([$brand]);$brandInfo=$brandQ->fetch(PDO::FETCH_ASSOC)?:null;}else $brandInfo=null;
if($ready&&!$brandInfo){http_response_code(404);exit('Brand not found.');}
$brandLabel=(string)($brandInfo['display_name']??'Brand');
$cities=$ready?$pdo->query('SELECT id,city_name,is_active FROM service_cities ORDER BY city_name')->fetchAll(PDO::FETCH_ASSOC):[];
function branchHidden(array $r,string $action):void {echo '<input type="hidden" name="csrf" value="'.e(csrfToken()).'"><input type="hidden" name="brand" value="'.e($r['brand_slug']).'"><input type="hidden" name="action" value="'.e($action).'"><input type="hidden" name="branch_key" value="'.e($r['branch_key']).'"><input type="hidden" name="revision" value="'.(int)$r['revision'].'">';}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($brandLabel)?> · Vendors · AYOO</title><link rel="stylesheet" href="assets/admin.css"><link rel="stylesheet" href="assets/brand-branches.css?v=vendor-hub-3"></head><body class="brand-page"><div class="app-shell">
<?=adminSidebar($admin,'vendors',[],true)?>
<button type="button" class="sidebar-scrim" data-menu-close aria-label="Close navigation"></button>
<main class="brand-main"><header class="brand-header"><button type="button" class="brand-menu-toggle" data-menu aria-label="Open navigation">☰</button><div><a href="command_center.php?view=map">← Command Center map</a><h1><?=e($brandLabel)?> · Branch setup</h1><p>One brand tile. Independent branch menus, verified prices and pickup pins. Model 1 only.</p></div></header>
<p><?=count($rows)?> branch records · <?=count(array_filter($rows,fn($b)=>$b['latitude']!==null))?> recorded map pins · <?=count(array_filter($rows,fn($b)=>$b['approval_status']==='approved'))?> approved.<br>Road routing: <?=ayooEnv('GOOGLE_ROUTES_API_KEY',ayooEnv('GOOGLE_MAPS_API_KEY'))!==''?'key configured (provider access still required)':'server key not configured — set Google Routes in APIs & Keys before customer testing'?>.</p>
<?php if($error):?><p class="brand-error" role="alert"><?=e($error)?></p><?php endif?>
<?php if(isset($_GET['saved'])):?><p role="status">Saved. Other branches and placed orders keep their own prices.</p><?php endif?>
<?php if(!$ready):?><p>Back up your database, then apply <b>001_jollibee_branches.sql</b> from the upload kit. No stores are activated by the import.</p><?php else:?>
<?php require __DIR__.'/_brand_hub_panel.php'; ?>
<div class="brand-layout"><aside class="brand-list"><?php foreach($rows as $r):?><a class="<?=$r['branch_key']===$key?'selected':''?>" href="vendor_brand.php?brand=<?=rawurlencode($brand)?>&amp;branch=<?=rawurlencode($r['branch_key'])?>"><b><?=e($r['display_name'].' · '.$r['branch_name'])?></b><small><?=e($r['address_text'])?></small><span><?=e($r['approval_status'])?> · <?=$r['latitude']===null?'Needs pickup pin':'Research pin recorded'?></span><small data-branch-hours="<?=e($r['branch_key'])?>"><?=e(ayooBrandOperatingStatus($pdo,$r['branch_key'],$r['opening_time'],$r['closing_time'],$nowPht)['operating_label'])?></small></a><?php endforeach?></aside>
<section><?php if($selected):$r=$selected;?>
<h2><?=e($r['display_name'].' · '.$r['branch_name'])?></h2>
<p><b data-branch-hours="<?=e($key)?>"><?=e(ayooBrandOperatingStatus($pdo,$key,$r['opening_time'],$r['closing_time'],$nowPht)['operating_label'])?></b> · <?=$r['approval_status']==='approved'?'Approved branch — availability still checks the store switch, menu, delivery area and rider.':'Setup incomplete — this is not yet an orderable store.'?></p>
<p>Directory research is a starting point. Verify the branch is operating and confirm the actual pickup entrance.</p>
<?php if($r['reference_url']&&preg_match('#^https?://#i',$r['reference_url'])):?><a href="<?=e($r['reference_url'])?>" target="_blank" rel="noopener noreferrer">Recorded branch source ↗</a><?php endif?>
<?php $pinQ=$pdo->prepare("SELECT details_json FROM ayoo_brand_directory_audit WHERE branch_key=? AND action='branch.research_pin' ORDER BY id DESC LIMIT 1");$pinQ->execute([$key]);$pinSource=json_decode((string)($pinQ->fetchColumn()?:'{}'),true);if(!empty($pinSource['source_url'])&&parse_url($pinSource['source_url'],PHP_URL_SCHEME)==='https'&&in_array(parse_url($pinSource['source_url'],PHP_URL_HOST),['www.openstreetmap.org','maps.me','philippines.worldplaces.me'],true)):?><p>Research pin only — building/map location, not a verified pickup entrance. <a href="<?=e($pinSource['source_url'])?>" target="_blank" rel="noopener noreferrer">Open map source ↗</a> · © OpenStreetMap contributors (ODbL).</p><?php endif?>
<a target="_blank" rel="noopener noreferrer" href="https://www.google.com/maps/search/?api=1&amp;query=<?=rawurlencode($r['display_name'].' '.$r['branch_name'].' '.$r['address_text'])?>">Find branch on Google Maps ↗</a>
<?php if(ayooBrandClosuresReady($pdo)):$temporary=ayooBrandTemporaryClosure($pdo,$key);?><details class="brand-menu"><summary>Temporary closure / holiday exception</summary><form method="post" class="brand-form"><?php branchHidden($r,'save_closure');?><p>Normal Open/Closed status follows the branch schedule automatically. This exception closes the branch until the selected time and expires automatically. All times below are Philippine time.</p><label>Reason<input name="closure_reason" maxlength="500" value="<?=e((string)($temporary['reason']??''))?>"></label><label>Closed until (PHT)<input type="datetime-local" name="closed_until" value="<?=isset($temporary['closed_until_utc'])?e((new DateTimeImmutable($temporary['closed_until_utc'],new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Manila'))->format('Y-m-d\TH:i')):''?>"></label><button>Save temporary closure</button><button name="clear_closure" value="1">Clear exception — follow schedule</button></form></details><?php endif?>
<form method="post" class="brand-form"><?php branchHidden($r,'save_branch');?>
<label>Branch name<input name="branch_name" maxlength="140" required value="<?=e($r['branch_name'])?>"></label>
<label>Confirmed street address<textarea name="address_text" maxlength="600" required><?=e($r['address_text'])?></textarea></label>
<div class="brand-fields"><label>Pickup latitude<input name="latitude" type="number" step="0.0000001" min="-90" max="90" value="<?=e((string)$r['latitude'])?>"></label><label>Pickup longitude<input name="longitude" type="number" step="0.0000001" min="-180" max="180" value="<?=e((string)$r['longitude'])?>"></label></div>
<label><input name="pin_verified" type="checkbox" <?=$r['location_status']==='pin_verified'?'checked':''?>> I verified this exact pickup pin.</label>
<label>Service city<select name="service_city_id"><option value="">Choose city</option><?php foreach($cities as $city):?><option value="<?=(int)$city['id']?>" <?=(int)$city['id']===(int)$r['service_city_id']?'selected':''?>><?=e($city['city_name'])?><?=$city['is_active']?'':' (inactive)'?></option><?php endforeach?></select></label>
<label>Maximum driving distance to drop-off (km)<input type="number" name="max_route_km" min="0.1" max="50" step="0.1" value="<?=e((string)$r['max_route_km'])?>" required></label>
<label>Exact branch vendor ID<input name="vendor_id" type="number" min="1" value="<?=e((string)$r['vendor_id'])?>"></label>
<?php if($r['vendor_id']):?><a href="index.php?section=vendors">Review vendor account approval and opening status in Vendors</a><?php endif?>
<label><input name="confirm_vendor_identity" type="checkbox"> I confirm this vendor account belongs to this exact branch.</label>
<?php $weekly=ayooBrandWeeklyHours($pdo,$key);if(ayooBrandHoursReady($pdo)):
$days=[1=>'Monday',2=>'Tuesday',3=>'Wednesday',4=>'Thursday',5=>'Friday',6=>'Saturday',7=>'Sunday'];
$fallbackOpen=substr((string)($r['opening_time']??''),0,5);$fallbackClose=substr((string)($r['closing_time']??''),0,5);
?><fieldset class="brand-hours"><legend>Opening hours · Philippine time (PHT)</legend><p>Only open branches can be recommended or checked out. AYOO ordering readiness is separate from physical opening hours. Edit each day as needed; closing after midnight belongs to the day it opens.</p>
<?php foreach($days as $day=>$label):$h=$weekly[$day]??['opens_at'=>$fallbackOpen?:null,'closes_at'=>$fallbackClose?:null,'is_closed'=>!$fallbackOpen,'is_24_hours'=>$fallbackOpen!==''&&$fallbackOpen===$fallbackClose,'source_kind'=>'not_set','source_url'=>null];?>
<div class="brand-hour-row"><b><?=e($label)?></b><label>Open<input type="time" name="hours[<?=$day?>][open]" aria-label="<?=e($label)?> opening time" value="<?=e(substr((string)$h['opens_at'],0,5))?>"></label><label>Close<input type="time" name="hours[<?=$day?>][close]" aria-label="<?=e($label)?> closing time" value="<?=e(substr((string)$h['closes_at'],0,5))?>"></label><label><input type="checkbox" name="hours[<?=$day?>][all_day]" <?=$h['is_24_hours']?'checked':''?>> 24 hours</label><label><input type="checkbox" name="hours[<?=$day?>][closed]" <?=$h['is_closed']?'checked':''?>> Closed</label></div>
<?php endforeach;$hoursSource=reset($weekly);if($hoursSource&&!empty($hoursSource['source_url'])&&preg_match('#^https://#i',$hoursSource['source_url'])):?><p><a href="<?=e($hoursSource['source_url'])?>" target="_blank" rel="noopener noreferrer">Published schedule source ↗</a> · <?=e($hoursSource['source_kind'])?>. Directory hours may vary by fulfillment method; confirm changes with the branch.</p><?php endif?>
<input type="hidden" name="opening_time" value="<?=e($fallbackOpen?:'00:00')?>"><input type="hidden" name="closing_time" value="<?=e($fallbackClose?:'00:00')?>"></fieldset>
<?php else:?><div class="brand-fields"><label>Opens (PHT)<input name="opening_time" type="time" value="<?=e(substr((string)$r['opening_time'],0,5))?>"></label><label>Closes (PHT)<input name="closing_time" type="time" value="<?=e(substr((string)$r['closing_time'],0,5))?>"></label></div><?php endif?>
<label>Authorized menu source / receipt / reference<input name="menu_source" maxlength="600" value="<?=e((string)$r['menu_source'])?>"></label>
<label>Recorded authority / consent and operating-status review<textarea name="permission_note" maxlength="1000"><?=e((string)$r['permission_note'])?></textarea></label>
<label><input name="approve" type="checkbox" <?=$r['approval_status']==='approved'?'checked':''?>> Approve this verified branch for customer availability (Model 1).</label>
<?php if($r['vendor_id']):?><input type="hidden" name="operating_control" value="1"><label><input name="store_enabled" type="checkbox" <?=$r['store_enabled']?'checked':''?>> Enable orders during the branch schedule (turn OFF for emergency closure).</label><p>Account: <?=e((string)$r['account_status'])?>. A 24-hour schedule opens all day only after branch approval and this switch is enabled. Routing, products and rider checks still apply.</p><?php endif?>
<button type="submit">Save branch review</button></form>
<?php if(!$r['vendor_id']):?><form method="post"><?php branchHidden($r,'create_draft');?><p>No existing vendor? Create a closed draft with a pending account. No invented email, phone or payout destination.</p><button>Create dormant branch record</button></form><?php endif?>
<?php require __DIR__.'/_brand_price_references.php'; ?>
<h2>Branch menu & prices</h2><p>Prices apply only to this branch. Unverified amounts are Pabili estimates, not fixed-price partner quotes. Shared photos are managed above. Starter names remain suggestions; use the vendor catalog for variants, add-ons and combos.</p>
<?php $mq=$pdo->prepare('SELECT * FROM ayoo_food_branch_menu_drafts WHERE branch_key=? ORDER BY category_name,product_name');$mq->execute([$key]);$menus=$mq->fetchAll(PDO::FETCH_ASSOC);$menus[]=['product_name'=>'','category_name'=>'','price_php'=>null,'price_source'=>'','price_status'=>'needs_confirmation','is_orderable'=>0];foreach($menus as $m):?>
<details class="brand-menu"><summary><?=e($m['product_name']?:'＋ Add branch product')?> · <?=$m['price_php']===null?'Price needed':'₱'.number_format((float)$m['price_php'],2)?> · <?=e($m['price_status'])?></summary>
<form method="post" class="brand-form"><?php branchHidden($r,'save_price');?>
<label>Product name<input name="product_name" maxlength="180" required <?=$m['product_name']?'readonly':''?> value="<?=e($m['product_name'])?>"></label>
<label>Category<input name="category_name" maxlength="100" required value="<?=e($m['category_name'])?>"></label>
<label>Existing product ID (optional; use its exact product name)<input name="existing_product_id" type="number" min="1" placeholder="Leave empty to create a new branch product"></label>
<label>Branch price (PHP)<input name="price_php" type="number" min="0.01" max="100000" step="0.01" value="<?=e((string)$m['price_php'])?>"></label>
<label>Price source<input name="price_source" maxlength="600" value="<?=e((string)$m['price_source'])?>"></label>
<label><input name="confirmed" type="checkbox" <?=$m['price_status']==='confirmed'?'checked':''?>> Verified this branch price.</label>
<label><input name="is_orderable" type="checkbox" <?=$m['is_orderable']?'checked':''?>> Make available when the branch is approved.</label><button>Save this product price</button></form></details>
<?php endforeach;endif?></section></div><?php endif?></main></div><script src="assets/admin.js?v=24" defer></script><script src="assets/branch-hours.js?v=6" defer></script></body></html>
