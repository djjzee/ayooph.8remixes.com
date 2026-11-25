<?php
declare(strict_types=1);
require_once __DIR__.'/_core.php';
require_once __DIR__.'/_payment.php';
ppSession();header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');header('Referrer-Policy: strict-origin-when-cross-origin');
$error='';$mode=($_GET['view']??'')==='login'?'login':'register';
try{$p=ppDb();if(!ppReady($p)||!ppPaymentReady($p)||!ppCatalogLinkReady($p))throw new RuntimeException('Partner portal setup is not yet available.');}
catch(Throwable $e){http_response_code(503);exit('AYOO Pabili Partner portal setup is not yet available.');}
$account=ppAccount($p);
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        ppCheckCsrf();$action=$_POST['action']??'';
        if($action==='register'&&!$account){
            ppThrottle($p,'register',8);$name=ppText('business_name',180);$address=ppText('address',600);[$lat,$lng]=ppPoint();
            $owner=ppText('owner_name',180);$phone=ppText('phone',40);
            if(!preg_match('/^[+0-9 ()-]{7,40}$/D',$phone))throw new RuntimeException('Enter a valid contact number.');
            $email=strtolower(ppText('email',190));if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Enter a valid email.');
            $fb=ppText('facebook_url',500,false);if($fb!==''&&(!filter_var($fb,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($fb,PHP_URL_SCHEME)),['http','https'],true)||!preg_match('/(^|\.)facebook\.com$/i',(string)parse_url($fb,PHP_URL_HOST))))throw new RuntimeException('Enter a Facebook page URL.');
            $password=$_POST['password']??'';if(!is_string($password)||strlen($password)<10||strlen($password)>72||$password!==($_POST['confirm_password']??null))throw new RuntimeException('Use 10–72 password characters and matching passwords.');
            if(!isset($_POST['consent']))throw new RuntimeException('Confirm the registration notice.');
            $payment=ppPaymentInput($_POST);$p->beginTransaction();$logo=ppImage($p,'logo');$q=$p->prepare('INSERT INTO ayoo_pp_accounts(business_name,address,latitude,longitude,owner_name,phone,email,facebook_url,password_hash,logo_token) VALUES(?,?,?,?,?,?,?,?,?,?)');
            $q->execute([$name,$address,$lat,$lng,$owner,$phone,$email,$fb?:null,password_hash($password,PASSWORD_DEFAULT),$logo]);$id=(int)$p->lastInsertId();ppSavePayment($p,$id,$payment);$p->commit();ppLogin($id);ppRedirect();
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
        if($action==='category'){
            $p->beginTransaction();ppLockAccount($p,$id);$p->prepare('INSERT INTO ayoo_pp_categories(partner_id,name) VALUES(?,?)')->execute([$id,ppText('category_name',100)]);$p->commit();ppRedirect();
        }
        if($action==='product'||$action==='edit_product'){
            $category=(int)($_POST['category_id']??0);$q=$p->prepare('SELECT id FROM ayoo_pp_categories WHERE partner_id=? AND id=?');$q->execute([$id,$category]);if(!$q->fetchColumn())throw new RuntimeException('Select one of your categories.');
            $name=ppText('product_name',180);$description=ppText('description',3000);$price=ppText('price',12);if(!preg_match('/^\d{1,8}(\.\d{1,2})?$/D',$price)||(float)$price<=0)throw new RuntimeException('Enter a valid positive peso price.');
            $p->beginTransaction();ppLockAccount($p,$id);
            if($action==='product'){
                $photo=ppImage($p,'photo');$p->prepare('INSERT INTO ayoo_pp_products(partner_id,category_id,name,description,price,photo_token,available) VALUES(?,?,?,?,?,?,?)')->execute([$id,$category,$name,$description,$price,$photo,isset($_POST['available'])?1:0]);
            }else{
                $pid=(int)($_POST['product_id']??0);$q=$p->prepare('SELECT photo_token FROM ayoo_pp_products WHERE id=? AND partner_id=? FOR UPDATE');$q->execute([$pid,$id]);$old=$q->fetchColumn();if(!$old)throw new RuntimeException('Product not found.');
                $photo=($_FILES['photo']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE?$old:ppImage($p,'photo');
                $p->prepare('UPDATE ayoo_pp_products SET category_id=?,name=?,description=?,price=?,photo_token=?,available=? WHERE id=? AND partner_id=?')->execute([$category,$name,$description,$price,$photo,isset($_POST['available'])?1:0,$pid,$id]);
                if($old!==$photo)$p->prepare('DELETE FROM ayoo_pp_media WHERE token=?')->execute([$old]);
            }
            $p->commit();ppRedirect();
        }
        if($action==='location'){
            $p->beginTransaction();ppLockAccount($p,$id);if(ppCatalogLink($p,$id))throw new RuntimeException('Your pickup is linked to Store Organizer. Contact AYOO to review location changes.');
            [$lat,$lng]=ppPoint();$p->prepare("UPDATE ayoo_pp_accounts SET address=?,latitude=?,longitude=?,status='pending' WHERE id=?")->execute([ppText('address',600),$lat,$lng,$id]);$p->commit();ppRedirect();
        }
        throw new RuntimeException('Unsupported action.');
    }catch(Throwable $e){if($p->inTransaction())$p->rollBack();$error=$e instanceof PDOException?'Unable to save. Check for duplicate email or category.':($e instanceof RuntimeException?$e->getMessage():'Unable to complete request.');}
}
$cats=$products=[];$edit=null;
if($account){
    $q=$p->prepare('SELECT * FROM ayoo_pp_categories WHERE partner_id=? ORDER BY name');$q->execute([$account['id']]);$cats=$q->fetchAll(PDO::FETCH_ASSOC);
    $q=$p->prepare('SELECT p.*,c.name category_name FROM ayoo_pp_products p JOIN ayoo_pp_categories c ON c.id=p.category_id AND c.partner_id=p.partner_id WHERE p.partner_id=? ORDER BY p.id DESC');$q->execute([$account['id']]);$products=$q->fetchAll(PDO::FETCH_ASSOC);
    foreach($products as $product)if((int)$product['id']===(int)($_GET['edit']??0))$edit=$product;
}
function ppHidden(string $action):void{echo '<input type="hidden" name="csrf" value="'.ppEsc(ppCsrf()).'"><input type="hidden" name="action" value="'.ppEsc($action).'">';}
function ppField(string $name,string $label,string $type='text',string $value='',bool $required=true):void{echo '<label>'.ppEsc($label).'<input name="'.ppEsc($name).'" type="'.ppEsc($type).'" value="'.ppEsc($value).'" '.($required?'required':'').'></label>';}
function ppLocation(?array $account):void{
    ppField('address','Business complete address (pickup location)','text',$account['address']??'');
    echo '<label>Pin your exact store entrance</label><div id="pp-map"></div><button type="button" class="secondary" id="pp-gps">Use current location</button><p id="pp-point" role="status">Tap the map or drag the pin to confirm pickup location.</p><input type="hidden" name="latitude" id="pp-lat" value="'.ppEsc($account['latitude']??'').'"><input type="hidden" name="longitude" id="pp-lng" value="'.ppEsc($account['longitude']??'').'">';
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AYOO Pabili Partner</title><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/maplibre-gl@5.16.0/dist/maplibre-gl.css"><link rel="stylesheet" href="portal.css?v=1"></head><body>
<header><a href="/"><img src="/admin/assets/ayoo-logo-full.webp" alt="AYOO"></a><b>Pabili Partner</b><?php if($account):?><form method="post"><?php ppHidden('logout')?><button class="secondary">Log out</button></form><?php else:?><a href="?view=login">Partner login</a><?php endif;?></header>
<main><?php if($error):?><p class="error" role="alert"><?=ppEsc($error)?></p><?php endif;?>
<?php if(!$account&&$mode==='register'):?>
<section class="panel"><h1>Become a Pabili Partner</h1><p>Manage your own catalog. AYOO riders purchase at your store and deliver to customers.</p><form method="post" enctype="multipart/form-data"><?php ppHidden('register');ppField('business_name','Business name');ppLocation(null);?>
<label>Business logo<input name="logo" type="file" accept="image/jpeg,image/png,image/webp" required></label>
<?php ppField('owner_name','Business owner full name');ppField('phone','Business contact number','tel');ppField('email','Business email address','email');ppField('facebook_url','Business Facebook page (optional)','url','',false);ppField('password','Password (10–72 characters)','password');ppField('confirm_password','Re-enter password','password');ppPaymentForm();?>
<label class="check"><input type="checkbox" name="consent" required>I confirm this business information is accurate and authorize AYOO to review the store and pickup location. See the <a href="/privacy/">Privacy Policy</a>.</label>
<button>Become a Pabili Partner</button><p>Already registered? <a href="?view=login">Log in</a></p></form></section>
<?php elseif(!$account):?><section class="panel"><h1>Partner login</h1><form method="post"><?php ppHidden('login');ppField('email','Business email','email');ppField('password','Password','password');?><button>Log in</button><a href="./">Become a Pabili Partner</a></form></section>
<?php else:?>
<section class="panel"><img class="logo" src="media.php?id=<?=ppEsc($account['logo_token'])?>" alt=""><h1><?=ppEsc($account['business_name'])?></h1><p>Partner status: <strong><?=ppEsc(ucfirst($account['status']))?></strong>. Your catalog is saved for AYOO review. AYOO imports reviewed updates into Store Organizer and activates the branch separately.</p><div class="stats"><b><?=count($cats)?> categories</b><b><?=count($products)?> products</b></div></section>
<div class="columns"><section class="panel"><h2>Product categories</h2><form method="post"><?php ppHidden('category');ppField('category_name','Category name');?><button>Add category</button></form><ul><?php foreach($cats as $c):?><li><?=ppEsc($c['name'])?></li><?php endforeach;?></ul></section>
<section class="panel"><h2><?=$edit?'Edit product':'Add product'?></h2><?php if(!$cats):?><p>Add a category first.</p><?php else:?><form method="post" enctype="multipart/form-data"><?php ppHidden($edit?'edit_product':'product');?><?php if($edit):?><input type="hidden" name="product_id" value="<?=(int)$edit['id']?>"><?php endif;?>
<label>Product category<select name="category_id" required><?php foreach($cats as $c):?><option value="<?=(int)$c['id']?>" <?=($edit&&(int)$edit['category_id']===(int)$c['id'])?'selected':''?>><?=ppEsc($c['name'])?></option><?php endforeach;?></select></label>
<?php ppField('product_name','Product name','text',$edit['name']??'');?><label>Product details<textarea name="description" required maxlength="3000"><?=ppEsc($edit['description']??'')?></textarea></label>
<?php ppField('price','Price (PHP)','text',$edit['price']??'');?><label>Product photo (automatically cropped to 800 × 800)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" <?=$edit?'':'required'?>></label><label class="check"><input type="checkbox" name="available" <?=!$edit||$edit['available']?'checked':''?>> Available</label><button>Save product</button><?php if($edit):?><a href="./">Cancel edit</a><?php endif;?></form><?php endif;?></section></div>
<section class="panel"><h2>My products</h2><div class="products"><?php foreach($products as $product):?><article><img src="media.php?id=<?=ppEsc($product['photo_token'])?>" alt="" loading="lazy"><h3><?=ppEsc($product['name'])?></h3><p><?=ppEsc($product['category_name'])?> · ₱<?=ppEsc($product['price'])?></p><p><?=$product['available']?'Available':'Unavailable'?></p><a href="?edit=<?=(int)$product['id']?>">Edit product</a></article><?php endforeach;?></div></section>
<section class="panel"><h2>Store pickup location</h2><form method="post"><?php ppHidden('location');ppLocation($account);?><p>Changing your pickup address requires another review.</p><button>Save location</button></form></section>
<?php endif;?></main><script src="https://cdn.jsdelivr.net/npm/maplibre-gl@5.16.0/dist/maplibre-gl.js"></script><script src="portal.js?v=3"></script></body></html>
