<?php
declare(strict_types=1);
require_once __DIR__.'/_core.php';
require_once __DIR__.'/_payment.php';
require_once __DIR__.'/_settings.php';
$adminPreview=isset($_GET['admin_view']);$previewId=0;
if($adminPreview){
    require_once dirname(__DIR__,2).'/admin/_admin.php';
    $actor=adminUser();if(!$actor){header('Location: /admin/login.php');exit;}
    if(!adminHasPermission('vendors.manage',$actor)){http_response_code(403);exit('Store access restricted.');}
    if(!in_array(($_SERVER['REQUEST_METHOD']??'GET'),['GET','POST'],true)){http_response_code(405);exit('Unsupported request.');}
    $previewId=filter_var($_GET['admin_view'],FILTER_VALIDATE_INT);if(!$previewId||$previewId<1){http_response_code(404);exit;}
}else ppSession();
header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');header('Referrer-Policy: strict-origin-when-cross-origin');
$error='';$mode=($_GET['view']??'')==='login'?'login':'register';
try{$p=ppDb();if(!ppReady($p)||!ppPaymentReady($p)||!ppCatalogLinkReady($p))throw new RuntimeException('Partner portal setup is not yet available.');}
catch(Throwable $e){http_response_code(503);exit('AYOO Pabili Partner portal setup is not yet available.');}
$account=null;if($adminPreview){$q=$p->prepare('SELECT id,business_name,address,latitude,longitude,logo_token,status FROM ayoo_pp_accounts WHERE id=?');$q->execute([$previewId]);$account=$q->fetch(PDO::FETCH_ASSOC);if(!$account){http_response_code(404);exit;} }else $account=ppAccount($p);$tab=(string)($_GET['tab']??'products');if(!in_array($tab,['products','categories','settings'],true))$tab='products';$settingsTab=(string)($_GET['section']??'location');$settingsTabs=['location'=>'Location','hours'=>'Operating Hours','branding'=>'Brandings','personal'=>'Personal Account'];if($adminPreview)unset($settingsTabs['personal']);if(!isset($settingsTabs[$settingsTab]))$settingsTab='location';$settingsReady=ppSettingsReady($p);$draft=$account?ppSettings($p,(int)$account['id']):null;
if(isset($_GET['draft_image'])){
    $bytes=$account&&$draft?ppDraftImage($draft,(string)$_GET['draft_image']):null;
    if(!$bytes){http_response_code(404);exit;}header('Content-Type: image/webp');echo $bytes;exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        $action=$_POST['action']??'';
        if($adminPreview){
            $sent=$_POST['csrf']??null;
            if(!is_string($sent)||!hash_equals(ppAdminStoreCsrf($previewId),$sent))throw new RuntimeException('Admin store session expired. Reload this store.');
            if(!in_array($action,['category','edit_category','delete_category','move_product','product','edit_product','location','settings_hours','settings_branding'],true))throw new RuntimeException('This action is not available in Admin store management.');
            if(in_array($action,['category','edit_category','delete_category','move_product','product','edit_product'],true)&&!adminHasPermission('products.manage',$actor))throw new RuntimeException('Product management permission required.');
            require_once dirname(__DIR__,2).'/admin/_pabili_partner_catalog_bridge.php';
        }else ppCheckCsrf();
        if($action==='register'&&!$account){
            ppThrottle($p,'register',8);$name=ppText('business_name',180);$address=ppText('address',600);$city=ppText('city',120);$province=ppText('province',120);[$lat,$lng]=ppPoint();
            $owner=ppText('owner_name',180);$phone=ppText('phone',40);
            if(!preg_match('/^[+0-9 ()-]{7,40}$/D',$phone))throw new RuntimeException('Enter a valid contact number.');
            $email=strtolower(ppText('email',190));if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Enter a valid email.');
            $fb=ppText('facebook_url',500,false);if($fb!==''&&(!filter_var($fb,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($fb,PHP_URL_SCHEME)),['http','https'],true)||!preg_match('/(^|\.)facebook\.com$/i',(string)parse_url($fb,PHP_URL_HOST))))throw new RuntimeException('Enter a Facebook page URL.');
            $password=$_POST['password']??'';if(!is_string($password)||strlen($password)<10||strlen($password)>72||$password!==($_POST['confirm_password']??null))throw new RuntimeException('Use 10–72 password characters and matching passwords.');
            if(!isset($_POST['consent']))throw new RuntimeException('Confirm the registration notice.');
            $payment=ppPaymentInput($_POST);$p->beginTransaction();$logo=ppImage($p,'logo');$q=$p->prepare('INSERT INTO ayoo_pp_accounts(business_name,address,latitude,longitude,owner_name,phone,email,facebook_url,password_hash,logo_token) VALUES(?,?,?,?,?,?,?,?,?,?)');
            $q->execute([$name,$address,$lat,$lng,$owner,$phone,$email,$fb?:null,password_hash($password,PASSWORD_DEFAULT),$logo]);$id=(int)$p->lastInsertId();ppSavePayment($p,$id,$payment);ppSaveLocationParts($p,$id,$city,$province);$p->commit();ppLogin($id);ppRedirect();
        }
        if($action==='login'&&!$account){
            $mode='login';ppThrottle($p,'login',20);$email=strtolower(ppText('email',190));$password=$_POST['password']??'';
            $q=$p->prepare("SELECT id,password_hash,status FROM ayoo_pp_accounts WHERE email=?");$q->execute([$email]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if(!is_string($password)||strlen($password)>72||!$row||!password_verify($password,$row['password_hash'])||$row['status']==='suspended')throw new RuntimeException('Invalid email or password, or account unavailable.');
            ppLogin((int)$row['id']);ppRedirect();
        }
        if(!$account)throw new RuntimeException('Please sign in.');
        $id=(int)$account['id'];
        if($action==='logout'){$_SESSION=[];session_destroy();ppRedirect();}
        if(in_array($action,['category','edit_category','delete_category'],true)){
            $tab='categories';$p->beginTransaction();ppLockAccount($p,$id);$fallback=ppUncategorized($p,$id,true);$changed=[];
            if($action==='category'){
                $p->prepare('INSERT INTO ayoo_pp_categories(partner_id,name) VALUES(?,?)')->execute([$id,ppCategoryName($p,$id,ppText('category_name',100))]);
            }else{
                $category=ppCategoryTarget($p,$id,(int)($_POST['category_id']??0));
                if($category===$fallback)throw new RuntimeException('Uncategorized cannot be renamed or deleted.');
                $q=$p->prepare('SELECT id FROM ayoo_pp_products WHERE partner_id=? AND category_id=? ORDER BY id FOR UPDATE');$q->execute([$id,$category]);$changed=$q->fetchAll(PDO::FETCH_COLUMN);
                if($action==='edit_category'){
                    $p->prepare('UPDATE ayoo_pp_categories SET name=? WHERE partner_id=? AND id=?')->execute([ppCategoryName($p,$id,ppText('category_name',100)),$id,$category]);
                }else{
                    // Preserve all products, photos, prices and availability before deleting category.
                    $p->prepare('UPDATE ayoo_pp_products SET category_id=? WHERE partner_id=? AND category_id=?')->execute([$fallback,$id,$category]);
                    $p->prepare('DELETE FROM ayoo_pp_categories WHERE partner_id=? AND id=?')->execute([$id,$category]);
                }
            }
            if($changed){require_once dirname(__DIR__,2).'/admin/_pabili_partner_catalog_bridge.php';if($adminPreview)ppSellerPublishCategoryChanges($p,$id,$changed,$actor);else ppSellerPublishCategoryChanges($p,$id,$changed);}
            if($adminPreview)ppAdminStoreAudit($p,$actor,$id,$action);$p->commit();header('Location: '.ppPortalNav('tab=categories&saved=1'),true,303);exit;
        }
        if($action==='move_product'){
            $tab='products';$pid=(int)($_POST['product_id']??0);$p->beginTransaction();ppLockAccount($p,$id);
            $category=ppCategoryTarget($p,$id,(int)($_POST['category_id']??0));
            $q=$p->prepare('SELECT id FROM ayoo_pp_products WHERE partner_id=? AND id=? FOR UPDATE');$q->execute([$id,$pid]);if(!$q->fetchColumn())throw new RuntimeException('Product not found.');
            $p->prepare('UPDATE ayoo_pp_products SET category_id=? WHERE partner_id=? AND id=?')->execute([$category,$id,$pid]);
            require_once dirname(__DIR__,2).'/admin/_pabili_partner_catalog_bridge.php';if($adminPreview)ppSellerPublishCategoryChanges($p,$id,[$pid],$actor);else ppSellerPublishCategoryChanges($p,$id,[$pid]);
            if($adminPreview)ppAdminStoreAudit($p,$actor,$id,$action);$p->commit();header('Location: '.ppPortalNav('tab=products&saved=1'),true,303);exit;
        }
        if($action==='product'||$action==='edit_product'){
            $tab='products';$category=(int)($_POST['category_id']??0);
            $name=ppText('product_name',180);$description=ppText('description',3000);$price=ppText('price',12);if(!preg_match('/^\d{1,8}(\.\d{1,2})?$/D',$price)||(float)$price<=0)throw new RuntimeException('Enter a valid positive peso price.');
            $p->beginTransaction();ppLockAccount($p,$id);$category=ppCategoryTarget($p,$id,$category);
            if($action==='product'){
                $photo=ppProductPhoto($p);$p->prepare('INSERT INTO ayoo_pp_products(partner_id,category_id,name,description,price,photo_token,available) VALUES(?,?,?,?,?,?,?)')->execute([$id,$category,$name,$description,$price,$photo,isset($_POST['available'])?1:0]);$pid=(int)$p->lastInsertId();
            }else{
                $pid=(int)($_POST['product_id']??0);$q=$p->prepare('SELECT photo_token FROM ayoo_pp_products WHERE id=? AND partner_id=? FOR UPDATE');$q->execute([$pid,$id]);$old=$q->fetchColumn();if(!$old)throw new RuntimeException('Product not found.');
                $photo=($_FILES['photo']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE?$old:ppProductPhoto($p);
                $p->prepare('UPDATE ayoo_pp_products SET category_id=?,name=?,description=?,price=?,photo_token=?,available=? WHERE id=? AND partner_id=?')->execute([$category,$name,$description,$price,$photo,isset($_POST['available'])?1:0,$pid,$id]);
                if($old!==$photo)$p->prepare('DELETE FROM ayoo_pp_media WHERE token=?')->execute([$old]);
            }
            require_once dirname(__DIR__,2).'/admin/_pabili_partner_catalog_bridge.php';if($adminPreview)ppSellerPublish($p,$id,$pid,$actor);else ppSellerPublish($p,$id,$pid);
            if($adminPreview)ppAdminStoreAudit($p,$actor,$id,$action);$p->commit();header('Location: '.ppPortalNav('tab=products&saved=1'),true,303);exit;
        }
        if($action==='location'){
            $tab='settings';$settingsTab='location';[$lat,$lng]=ppPoint();$address=ppText('address',600);$city=ppText('city',120);$province=ppText('province',120);
            $p->beginTransaction();ppLockAccount($p,$id);
            if(ppCatalogLink($p,$id)){
                ppDraftInit($p,$id);$p->prepare('UPDATE ayoo_pp_settings SET pickup_address=?,pickup_latitude=?,pickup_longitude=?,revision=revision+1 WHERE partner_id=?')->execute([$address,$lat,$lng,$id]);ppSaveLocationParts($p,$id,$city,$province,true);
            }else{ $p->prepare("UPDATE ayoo_pp_accounts SET address=?,latitude=?,longitude=?,status='pending' WHERE id=?")->execute([$address,$lat,$lng,$id]);ppSaveLocationParts($p,$id,$city,$province);}
            if($adminPreview)ppAdminStoreAudit($p,$actor,$id,$action);$p->commit();header('Location: '.ppPortalNav('tab=settings&section=location&saved=1'),true,303);exit;
        }
        if(in_array($action,['settings_hours','settings_branding','settings_payment'],true)){
            $tab='settings';$settingsTab=match($action){'settings_hours'=>'hours','settings_branding'=>'branding',default=>'personal'};ppThrottle($p,'settings-'.$id,40);
            $p->beginTransaction();ppLockAccount($p,$id);
            if($action==='settings_payment')ppAddReceivingAccount($p,$id,$_POST);
            else{
                ppDraftInit($p,$id);
                if($action==='settings_hours'){
                    $hours=$_POST['hours']??null;if(!is_array($hours))throw new RuntimeException('Complete all seven days.');
                    $p->prepare('UPDATE ayoo_pp_settings SET hours_json=?,revision=revision+1 WHERE partner_id=?')->execute([json_encode(ppDraftHours($hours),JSON_THROW_ON_ERROR),$id]);
                }else{
                    // Save both selected crops in one transaction. Missing files preserve previous images.
                    $updates=[];$values=[];
                    foreach(['banner','poster'] as $kind){
                        $file=$_FILES[$kind]??null;if($file===null||($file['error']??null)===UPLOAD_ERR_NO_FILE)continue;
                        $updates[]=$kind.'_webp=?';$values[]=ppDraftBanner($kind,$file);
                    }
                    if(!$updates)throw new RuntimeException('Choose and confirm at least one banner crop.');
                    $values[]=$id;$p->prepare('UPDATE ayoo_pp_settings SET '.implode(',',$updates).',revision=revision+1 WHERE partner_id=?')->execute($values);
                }
                require_once dirname(__DIR__,2).'/admin/_pabili_partner_catalog_bridge.php';$published=$adminPreview?ppSellerPublish($p,$id,null,$actor):ppSellerPublish($p,$id);
            }
            if($adminPreview)ppAdminStoreAudit($p,$actor,$id,$action);$p->commit();header('Location: '.ppPortalNav('tab=settings&section='.$settingsTab.'&saved=1'.(!empty($published)?'&published=1':'')),true,303);exit;
        }
        throw new RuntimeException('Unsupported action.');
    }catch(Throwable $e){if($p->inTransaction())$p->rollBack();$error=$e instanceof PDOException?'Unable to save. Check for duplicate email or category.':($e instanceof RuntimeException?$e->getMessage():'Unable to complete request.');}
}
$cats=$products=[];$edit=null;$fallbackId=0;$categoryCounts=[];$categoryEdit=null;$groupedProducts=[];$receiving=[];$personalAccounts=[];$hours=[];$linked=null;$liveMedia=[];$storeLive=false;
if($account){
    $linked=ppCatalogLink($p,(int)$account['id']);$parts=ppLocationParts($p,(int)$account['id']);
    if($linked&&empty($parts['city'])){try{$q=$p->prepare('SELECT city,province FROM ayoo_food_branch_candidates WHERE branch_key=?');$q->execute([$linked['branch_key']]);$existingParts=$q->fetch(PDO::FETCH_ASSOC)?:[];foreach(['city','province'] as $field)if(empty($parts[$field]))$parts[$field]=$existingParts[$field]??'';}catch(PDOException $e){}}
    $account['city']=$parts['city']??'';$account['province']=$parts['province']??'';
    if($linked){try{$q=$p->prepare("SELECT b.status,b.vendor_id,m.banner_path,m.poster_path FROM ayoo_so_branches b LEFT JOIN ayoo_pabili_branch_media m ON m.branch_key COLLATE utf8mb4_bin=b.branch_key COLLATE utf8mb4_bin WHERE b.branch_key=? AND b.brand_slug=? AND b.model='smart_pabili'");$q->execute([$linked['branch_key'],$linked['brand_slug']]);$liveMedia=$q->fetch(PDO::FETCH_ASSOC)?:[];$storeLive=$account['status']==='verified'&&($liveMedia['status']??'')==='active';}catch(PDOException $e){}}
    if(!$adminPreview){$q=$p->prepare('SELECT account_type,provider,holder_name,mobile_number,status FROM ayoo_pp_payment_accounts WHERE partner_id=?');$q->execute([$account['id']]);$receiving=$q->fetch(PDO::FETCH_ASSOC)?:[];$personalAccounts=ppPersonalAccounts($p,(int)$account['id']);}
    if($draft&&$draft['hours_json'])$hours=json_decode($draft['hours_json'],true)?:[];
    elseif($linked){try{$q=$p->prepare('SELECT weekday,opens_at,closes_at,is_closed,is_24_hours FROM ayoo_brand_branch_hours WHERE branch_key=?');$q->execute([$linked['branch_key']]);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $h)$hours[(int)$h['weekday']]=$h['is_closed']?['closed'=>1]:($h['is_24_hours']?['all_day'=>1]:['open'=>substr((string)$h['opens_at'],0,5),'close'=>substr((string)$h['closes_at'],0,5)]);}catch(PDOException $e){}}
    $q=$p->prepare('SELECT * FROM ayoo_pp_categories WHERE partner_id=? ORDER BY name');$q->execute([$account['id']]);$cats=$q->fetchAll(PDO::FETCH_ASSOC);$fallbackId=ppUncategorized($p,(int)$account['id']);if(!$fallbackId)$cats[]=['id'=>0,'name'=>'Uncategorized'];
    if($tab==='categories')foreach($cats as $cat)if((int)$cat['id']!==$fallbackId&&(int)$cat['id']===(int)($_GET['edit_category']??0))$categoryEdit=$cat;
    $q=$p->prepare('SELECT p.*,c.name category_name FROM ayoo_pp_products p JOIN ayoo_pp_categories c ON c.id=p.category_id AND c.partner_id=p.partner_id WHERE p.partner_id=? ORDER BY p.id DESC');$q->execute([$account['id']]);$products=$q->fetchAll(PDO::FETCH_ASSOC);
    foreach($products as $product){$cid=(int)$product['category_id'];$categoryCounts[$cid]=($categoryCounts[$cid]??0)+1;$groupedProducts[$cid][]=$product;if((int)$product['id']===(int)($_GET['edit']??0))$edit=$product;}
}
function ppAdminStoreCsrf(int $id):string{return hash_hmac('sha256','pabili-admin-store:'.$id,csrfToken());}
function ppAdminStoreAudit(PDO $p,array $actor,int $id,string $action):void{
    $link=ppCatalogLink($p,$id);
    ayooBrandAudit($p,(int)$actor['id'],'pabili_partner.admin_portal_edit',$link['branch_key']??null,['partner_id'=>$id,'operation'=>$action,'payment_authorized'=>false]);
}
function ppHidden(string $action):void{global $adminPreview,$previewId;echo '<input type="hidden" name="csrf" value="'.ppEsc($adminPreview?ppAdminStoreCsrf($previewId):ppCsrf()).'"><input type="hidden" name="action" value="'.ppEsc($action).'">';}
function ppField(string $name,string $label,string $type='text',string $value='',bool $required=true):void{echo '<label>'.ppEsc($label).'<input name="'.ppEsc($name).'" type="'.ppEsc($type).'" value="'.ppEsc($value).'" '.($required?'required':'').'></label>';}
function ppLocation(?array $account):void{
    echo '<div class="pp-location-fields">';ppField('address','Street, building / house no. and barangay','text',$account['address']??'');ppField('city','City / Municipality','text',$account['city']??'');ppField('province','Province / Region','text',$account['province']??'');echo '</div>';
    echo '<label>Pin your exact store entrance</label><div id="pp-map"></div><button type="button" class="secondary" id="pp-gps">Use current location</button><p id="pp-point" role="status" hidden></p><input type="hidden" name="latitude" id="pp-lat" value="'.ppEsc($account['latitude']??'').'"><input type="hidden" name="longitude" id="pp-lng" value="'.ppEsc($account['longitude']??'').'">';
}
function ppPortalNav(string $query=''):string{global $adminPreview,$previewId;return $adminPreview?'?admin_view='.$previewId.($query!==''?'&'.$query:''):($query!==''?'?'.$query:'./');}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AYOO Pabili Partner</title><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/maplibre-gl@5.16.0/dist/maplibre-gl.css"><link rel="stylesheet" href="portal.css?v=9"></head><body class="<?=$account?'pp-dashboard':'pp-auth'?>">
<?php if($account):?><div class="pp-app-shell"><aside class="pp-sidebar" id="pp-sidebar" aria-label="Partner navigation"><a class="pp-brand" href="<?=ppEsc(ppPortalNav())?>"><img src="/admin/assets/ayoo-logo-full.webp" alt="AYOO"><span>Pabili Partner</span></a><div class="pp-sidebar-store"><img src="media.php?id=<?=ppEsc($account['logo_token'])?>" alt=""><div><b><?=ppEsc($account['business_name'])?></b><small><?=ppEsc(ucfirst($account['status']))?></small></div></div><nav class="pp-nav" aria-label="Main navigation"><span class="pp-nav-label">STORE MANAGEMENT</span><a href="<?=ppEsc(ppPortalNav())?>" class="<?=$tab==='products'?'active':''?>" <?=$tab==='products'?'aria-current="page"':''?>><span aria-hidden="true">▦</span> Products</a><a href="<?=ppEsc(ppPortalNav('tab=categories'))?>" class="<?=$tab==='categories'?'active':''?>" <?=$tab==='categories'?'aria-current="page"':''?>><span aria-hidden="true">▤</span> Categories</a><a href="<?=ppEsc(ppPortalNav('tab=settings'))?>" class="<?=$tab==='settings'?'active':''?>" <?=$tab==='settings'?'aria-current="page"':''?>><span aria-hidden="true">⚙</span> Settings</a><div class="pp-nav-sub"><?php foreach($settingsTabs as $key=>$label):?><a href="<?=ppEsc(ppPortalNav('tab=settings&section='.$key))?>" class="<?=$tab==='settings'&&$settingsTab===$key?'active':''?>" <?=$tab==='settings'&&$settingsTab===$key?'aria-current="page"':''?>><?=ppEsc($label)?></a><?php endforeach;?></div></nav><?php if($adminPreview):?><?php if(adminHasPermission('contacts.private.view',$actor)):?><a class="pp-action" href="/admin/pabili_partner_payment_review.php?id=<?=$previewId?>" target="_blank" rel="noopener">Personal GCash Review</a><?php endif;?><a class="pp-sidebar-logout pp-action" href="/admin/pabili_partners.php">Back to Admin</a><?php else:?><form method="post" class="pp-sidebar-logout"><?php ppHidden('logout');?><button class="secondary">Log out</button></form><?php endif;?></aside><button class="pp-scrim" data-pp-menu-close type="button" aria-label="Close navigation" hidden></button><div class="pp-workspace"><?php endif;?>
<header><?php if($account):?><button type="button" class="pp-menu-button secondary" data-pp-menu aria-controls="pp-sidebar" aria-expanded="false" aria-label="Open navigation">☰</button><?php endif;?><a href="/"><img src="/admin/assets/ayoo-logo-full.webp" alt="AYOO"></a><b><?=$account?ppEsc($account['business_name']):'Pabili Partner'?></b><?php if(!$account):?><a href="?view=login">Partner login</a><?php endif;?></header>
<?php if($adminPreview):?><div style="padding:10px 20px;background:#fef3c7;color:#92400e;font-weight:700">Admin Store Management</div><?php endif;?><main><?php if($error):?><p class="error" role="alert"><?=ppEsc($error)?></p><?php endif;?>
<?php if(!$account&&$mode==='register'):?>
<section class="panel"><h1>Become a Pabili Partner</h1><p>Manage your own catalog. AYOO riders purchase at your store and deliver to customers.</p><form method="post" enctype="multipart/form-data"><?php ppHidden('register');ppField('business_name','Business name');ppLocation(null);?>
<label>Business logo<input name="logo" type="file" accept="image/jpeg,image/png,image/webp" required></label>
<?php ppField('owner_name','Business owner full name');ppField('phone','Business contact number','tel');ppField('email','Business email address','email');ppField('facebook_url','Business Facebook page (optional)','url','',false);ppField('password','Password (10–72 characters)','password');ppField('confirm_password','Re-enter password','password');ppPaymentForm();?>
<label class="check"><input type="checkbox" name="consent" required>I confirm this business information is accurate and authorize AYOO to review the store and pickup location. See the <a href="/privacy/">Privacy Policy</a>.</label>
<button>Become a Pabili Partner</button><p>Already registered? <a href="?view=login">Log in</a></p></form></section>
<?php elseif(!$account):?><section class="panel"><h1>Partner login</h1><form method="post"><?php ppHidden('login');ppField('email','Business email','email');ppField('password','Password','password');?><button>Log in</button><a href="./">Become a Pabili Partner</a></form></section>
<?php else:?>
<div class="pp-page-head"><span>STORE MANAGEMENT</span><h1><?=$tab==='settings'?'Settings':($tab==='categories'?'Categories':'Products')?></h1><p><?=$tab==='settings'?'Manage your store details and receiving accounts.':($tab==='categories'?'Organize your product catalog.':'Manage your product catalog.')?></p></div>
<?php if($storeLive&&!empty($liveMedia['vendor_id'])):$publicStoreUrl='https://ayooph.8remixes.com/store/?id='.(int)$liveMedia['vendor_id'];?><section class="panel"><h2>Share your store</h2><p>Send your public AYOO store link to customers. The normal store availability and service-area checks still apply.</p><input type="url" aria-label="Public store link" readonly value="<?=ppEsc($publicStoreUrl)?>" onclick="this.select()"><a class="pp-action" href="<?=ppEsc($publicStoreUrl)?>" target="_blank" rel="noopener">Open public store</a> <button type="button" onclick="const field=this.parentElement.querySelector('input');field.select();if(navigator.clipboard)navigator.clipboard.writeText(field.value).then(()=>this.textContent='Copied').catch(()=>{});">Copy link</button></section><?php endif;?>

<?php if($tab==='categories'):?>
<?php if(isset($_GET['saved'])):?><p class="pp-success" role="status">Category saved. Products are preserved.</p><?php endif;?>
<section class="panel"><h2><?=$categoryEdit?'Edit category':'Add category'?></h2><form method="post" class="pp-category-form"><?php ppHidden($categoryEdit?'edit_category':'category');if($categoryEdit):?><input type="hidden" name="category_id" value="<?=(int)$categoryEdit['id']?>"><?php endif;ppField('category_name','Category name','text',$categoryEdit['name']??'');?><div class="pp-category-actions"><button><?=$categoryEdit?'Update Category':'+ Add Category'?></button><?php if($categoryEdit):?><a class="pp-action" href="<?=ppEsc(ppPortalNav('tab=categories'))?>">Cancel</a><?php endif;?></div></form></section>
<section class="panel"><h2>Product categories</h2><p>Deleting a category moves its products to Uncategorized. No products are deleted.</p><div class="pp-category-list"><?php foreach($cats as $c):$cid=(int)$c['id'];$reserved=$cid===$fallbackId;?><div class="pp-category-row"><div><b><?=ppEsc($c['name'])?></b><small><?=($categoryCounts[$cid]??0)?> product(s)<?=$reserved?' · Default category':''?></small></div><div class="pp-category-actions"><?php if(!$reserved):?><a class="pp-action" href="<?=ppEsc(ppPortalNav('tab=categories&edit_category='.$cid))?>">Edit</a><form method="post" data-delete-category><?php ppHidden('delete_category');?><input type="hidden" name="category_id" value="<?=$cid?>"><button class="pp-danger" type="submit">Delete</button></form><?php else:?><span class="pp-category-default">Protected</span><?php endif;?></div></div><?php endforeach;?></div></section>

<?php elseif($tab==='products'):?><?php if(isset($_GET['saved'])):?><p class="pp-success" role="status">Product saved.</p><?php endif;?><div class="stats pp-product-stats"><b><?=count($cats)?> categories</b><b><?=count($products)?> products</b><a href="<?=ppEsc(ppPortalNav('tab=categories'))?>">Manage categories</a></div>
<section class="panel pp-my-products"><div class="pp-products-head"><h2>My Products</h2><span><?=count($products)?> items</span></div>
<?php foreach($cats as $c):$cid=(int)$c['id'];$group=$groupedProducts[$cid]??[];?><section class="pp-product-group"><div class="pp-group-head"><h3><?=ppEsc($c['name'])?></h3><span><?=count($group)?> products</span></div>
<?php if($group):?><div class="pp-product-table"><div class="pp-product-columns" aria-hidden="true"><span>Thumbnail</span><span>Product name</span><span>Availability</span><span>Move to</span><span>Price</span><span>Action</span></div>
<?php foreach($group as $product):?><article class="pp-product-row"><img class="pp-product-thumb" src="media.php?id=<?=ppEsc($product['photo_token'])?>" alt="" loading="lazy"><div class="pp-product-name"><strong><?=ppEsc($product['name'])?></strong></div><div><span class="pp-availability <?=$product['available']?'is-available':'is-unavailable'?>"><?=$product['available']?'Available':'Unavailable'?></span></div>
<form class="pp-product-move" method="post"><?php ppHidden('move_product');?><input type="hidden" name="product_id" value="<?=(int)$product['id']?>"><select name="category_id" aria-label="Move <?=ppEsc($product['name'])?> to category"><?php foreach($cats as $target):?><option value="<?=(int)$target['id']?>" <?=((int)$product['category_id']===(int)$target['id'])?'selected':''?>><?=ppEsc($target['name'])?></option><?php endforeach;?></select><button class="secondary" type="submit">Move</button></form><strong class="pp-product-price">₱<?=ppEsc($product['price'])?></strong><a class="pp-action pp-product-edit" href="<?=ppEsc(ppPortalNav('edit='.(int)$product['id']))?>">Edit Product</a></article><?php endforeach;?></div><?php endif;?>
<button class="pp-add-product-tile" type="button" data-pp-add-product data-category="<?=$cid?>" aria-label="Add product to <?=ppEsc($c['name'])?>"><span class="pp-plus-thumb" aria-hidden="true">+</span><span>Add Product</span></button></section><?php endforeach;?></section>
<dialog class="pp-product-modal" id="pp-product-modal" aria-labelledby="pp-product-modal-title" data-auto-open="<?=($edit||($error&&in_array($action??'',['product','edit_product'],true)))?'1':'0'?>"><div class="pp-modal-head"><h2 id="pp-product-modal-title">Add Product</h2><button type="button" class="secondary pp-modal-close" data-pp-product-close aria-label="Close product form">×</button></div>
<form method="post" action="<?=ppEsc(ppPortalNav('tab=products'))?>" enctype="multipart/form-data" id="pp-product-form"><?php ppHidden('product');?><input type="hidden" name="product_id" value="">
<?php if($error&&in_array($action??'',['product','edit_product'],true)):?><p class="error" role="alert"><?=ppEsc($error)?></p><?php endif;?>
<label>Product category<select name="category_id" required><?php foreach($cats as $c):?><option value="<?=(int)$c['id']?>" <?=((int)$c['id']===$fallbackId)?'selected':''?>><?=ppEsc($c['name'])?></option><?php endforeach;?></select></label>
<?php ppField('product_name','Product name');?><label>Product details<textarea name="description" required maxlength="3000"></textarea></label><?php ppField('price','Price (PHP)');?>
<label>Product photo</label><div class="pp-product-drop image-drop" data-pp-product-drop><div class="pp-product-photo-preview"><img data-product-preview alt="Product photo preview" hidden><span data-product-placeholder>+<small>Drop photo here</small></span></div><button type="button" class="secondary" data-product-browse>Browse image</button><small>1:1 square · 720 × 720 WebP · JPG, PNG or WebP up to 5 MB</small><input type="file" data-product-source accept="image/jpeg,image/png,image/webp" hidden><input type="file" name="photo" data-product-cropped accept="image/webp" hidden><p data-product-status role="status"></p></div>
<label class="check"><input type="checkbox" name="available" checked> Available</label><div class="pp-modal-actions"><button type="button" class="secondary" data-pp-product-close>Cancel</button><button type="submit" data-product-save>Save Product</button></div></form></dialog>
<script type="application/json" id="pp-product-data"><?=json_encode(array_map(static fn($x)=>['id'=>(int)$x['id'],'category_id'=>(int)$x['category_id'],'name'=>$x['name'],'description'=>$x['description'],'price'=>$x['price'],'available'=>(bool)$x['available'],'photo'=>'media.php?id='.$x['photo_token']],$products),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
<script type="application/json" id="pp-product-initial"><?=json_encode(['edit'=>$edit?(int)$edit['id']:0,'failed'=>$error&&in_array($action??'',['product','edit_product'],true)?['id'=>(int)($_POST['product_id']??0),'category_id'=>(int)($_POST['category_id']??0),'name'=>(string)($_POST['product_name']??''),'description'=>(string)($_POST['description']??''),'price'=>(string)($_POST['price']??''),'available'=>isset($_POST['available'])]:null,'default'=>$fallbackId],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
<?php else:?>
<?php if(isset($_GET['saved'])):?><p class="pp-success" role="status"><?=isset($_GET['published'])?'Saved and published.':($settingsTab==='personal'?'Account saved for verification.':($settingsTab==='location'&&$linked?'Location change submitted.':'Saved.'))?></p><?php endif;?>
<nav class="pp-tabs pp-settings-tabs" aria-label="Settings sections"><?php foreach($settingsTabs as $key=>$label):?><a class="<?=$settingsTab===$key?'active':''?>" href="<?=ppEsc(ppPortalNav('tab=settings&section='.$key))?>" <?=$settingsTab===$key?'aria-current="page"':''?>><?=ppEsc($label)?></a><?php endforeach;?></nav>
<?php if(!$settingsReady&&in_array($settingsTab,['hours','branding'],true)):?><p class="error">Banner and schedule setup is not yet installed. Contact AYOO.</p><?php endif;?>
<?php if($settingsTab==='location'):?>
<section class="panel"><h2>Store pickup location</h2><?php $pickup=$account;if($draft&&$draft['pickup_address']!==null):$pickup['address']=$draft['pickup_address'];$pickup['latitude']=$draft['pickup_latitude'];$pickup['longitude']=$draft['pickup_longitude'];$pickup['city']=$parts['pending_city']??$pickup['city'];$pickup['province']=$parts['pending_province']??$pickup['province'];?><p class="pp-pending">Pickup change submitted for AYOO review. The live pickup location is unchanged.</p><?php endif;?><form method="post"><?php ppHidden('location');ppLocation($pickup);?><button>Save location</button></form></section>
<?php elseif($settingsTab==='hours'):?><section class="panel"><h2>Operating hours</h2><p>Monday to Sunday · Philippine time. Overnight closing times are supported.</p><?php if($draft&&$draft['hours_json']):?><p class="pp-pending"><?=$storeLive?'Saved schedule not yet published. Save again to sync.':'Schedule saved; publishes when your store is approved.'?></p><?php endif;?><?php if($settingsReady):?><form method="post"><?php ppHidden('settings_hours');?><div class="pp-hours"><table><thead><tr><th>Day</th><th>Schedule</th><th>Opening</th><th>Closing</th></tr></thead><tbody><?php foreach(['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $n=>$day):$d=$n+1;$h=$hours[$d]??['closed'=>1];$mode=isset($h['closed'])?'closed':(isset($h['all_day'])?'all_day':'hours');?><tr><td><?=ppEsc($day)?></td><td><select aria-label="<?=ppEsc($day)?> schedule" name="hours[<?=$d?>][mode]"><?php foreach(['closed'=>'Closed','hours'=>'Open / close','all_day'=>'24 hours'] as $k=>$v):?><option value="<?=$k?>" <?=$mode===$k?'selected':''?>><?=$v?></option><?php endforeach;?></select></td><td><input aria-label="<?=ppEsc($day)?> opening" type="time" name="hours[<?=$d?>][open]" value="<?=ppEsc($h['open']??'')?>"></td><td><input aria-label="<?=ppEsc($day)?> closing" type="time" name="hours[<?=$d?>][close]" value="<?=ppEsc($h['close']??'')?>"></td></tr><?php endforeach;?></tbody></table></div><button>Save operating hours</button></form><?php endif;?></section>
<?php elseif($settingsTab==='branding'):?><section class="panel"><h2>Customer app banners</h2><p>Drag and drop or browse for an image, adjust the crop, then save. Approved active stores publish images automatically.</p><?php if($settingsReady):?><form method="post" enctype="multipart/form-data" class="pp-branding-form"><?php ppHidden('settings_branding');?><div class="pp-branding-grid"><?php foreach(['banner'=>['Standard banner','3:1 crop · saved as optimized 1080 × 360 WebP.'],'poster'=>['Front poster','16:9 crop · saved as optimized 960 × 540 WebP.']] as $kind=>[$label,$desc]):?><div class="pp-banner-form"><h3><?=ppEsc($label)?></h3><p><?=ppEsc($desc)?></p><?php if($draft&&ppDraftImage($draft,$kind)):?><img class="pp-banner" src="<?=ppEsc(ppPortalNav('draft_image='.$kind))?>" alt="<?=ppEsc($label)?>"><p class="pp-pending"><?=$storeLive?'Saved image not yet published. Save a crop to sync.':'Saved; publishes when your store is approved.'?></p><?php elseif(!empty($liveMedia[$kind.'_path'])):?><img class="pp-banner" src="/<?=ppEsc(ltrim($liveMedia[$kind.'_path'],'/'))?>" alt="<?=ppEsc($label)?>"><p>Current store image</p><?php elseif($linked):?><p>Upload your store image.</p><?php endif;?><div class="pp-banner-drop image-drop" data-pp-banner-drop data-kind="<?=$kind?>"><div class="pp-crop-preview" style="aspect-ratio:<?=$kind==='banner'?'3 / 1':'16 / 9'?>"><img data-crop-preview alt="Selected crop preview" hidden><span data-crop-placeholder>Drop your image here</span></div><button type="button" class="secondary" data-browse>Browse image</button><small>JPG, PNG or WebP · up to 5 MB</small><input type="file" data-source accept="image/jpeg,image/png,image/webp" hidden><input type="file" name="<?=$kind?>" data-cropped accept="image/webp" hidden><p data-crop-status role="status">Choose an image to crop.</p></div></div><?php endforeach;?></div><div class="pp-savebar"><small>Save one or both crops together. Existing images are preserved unless replaced.</small><button data-banner-submit disabled>Save Brandings</button></div></form><?php endif;?></section>
<?php else:?><section class="panel"><h2>Personal GCash accounts</h2><p>Register the receiving accounts used at this store. Each number requires independent AYOO verification. Approved account details are locked. Add a new account for review if your receiving number changes. Approval does not authorize payment.</p>
<?php if(($receiving['account_type']??'')==='merchant'):?><p>Existing merchant / cash preference: <b><?=ppEsc(strtoupper($receiving['provider']))?></b>. Merchant QR checks are unchanged.</p><?php endif;?>
<?php foreach($personalAccounts as $receiver):?><div class="pp-receiver"><div><b><?=ppEsc($receiver['holder_name'])?></b><p><?=ppEsc($receiver['mobile_number'])?></p></div><span class="pp-receiver-state pp-receiver-<?=ppEsc($receiver['status'])?>"><?=ppEsc(ucfirst($receiver['status']))?></span></div><?php endforeach;if(!$personalAccounts):?><p>No personal GCash accounts registered.</p><?php endif;?>
<?php if(ppPersonalAccountsReady($p)):?><details class="pp-add-account"><summary><span aria-hidden="true">＋</span> Add Personal GCash Account</summary><form method="post" enctype="multipart/form-data" data-pp-qr-form><?php ppHidden('settings_payment');ppField('payment_holder','GCash registered full name');ppField('payment_mobile','GCash personal account mobile number','tel');?><label>Personal GCash QR image (required)<input name="payment_qr" data-pp-qr-file type="file" accept="image/jpeg,image/png" required></label><input type="hidden" name="payment_qr_string" value=""><p data-pp-qr-status role="status">Upload the complete personal GCash QR image.</p><?php ppField('current_password','Confirm current password','password');?><button>Add account for review</button></form></details><?php else:?><p class="error">Additional GCash account setup is not installed. Contact AYOO.</p><?php endif;?>
<p>Every uploaded QR is matched to its registered account, then sent for independent AYOO Finance approval. Approved QR codes can be selected by the rider scanner when the live payment route is enabled.</p></section>
<?php endif;?>
<?php endif;?>
<?php endif;?></main><?php if($account):?></div></div><?php endif;?><script src="https://cdn.jsdelivr.net/npm/maplibre-gl@5.16.0/dist/maplibre-gl.js"></script><script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js"></script><script src="portal.js?v=10"></script></body></html>
