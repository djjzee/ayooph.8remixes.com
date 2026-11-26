<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/config/environment.php';
function ppDb():PDO {
    static $p;
    return $p ??= require dirname(__DIR__,2).'/config/database.php';
}
function ppReady(PDO $p):bool {
    try { foreach(['accounts','media','categories','products','attempts'] as $t)$p->query('SELECT 1 FROM ayoo_pp_'.$t.' LIMIT 0');return true; }
    catch(PDOException $e){return false;}
}
function ppSession():void {
    if(session_status()===PHP_SESSION_ACTIVE)return;
    session_name('ayoo_pabili_partner_'.ayooEnvironmentMode());
    session_set_cookie_params(['path'=>'/pabili/partner/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    session_start();
}
function ppEsc(mixed $s):string{return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function ppCsrf():string{return $_SESSION['pp_csrf']??=bin2hex(random_bytes(32));}
function ppCheckCsrf():void{if(!is_string($_POST['csrf']??null)||!hash_equals(ppCsrf(),$_POST['csrf']))throw new RuntimeException('Session expired. Reload the page.');}
function ppText(string $key,int $limit,bool $required=true):string{
    $s=trim(is_string($_POST[$key]??null)?$_POST[$key]:'');
    if(($required&&$s==='')||mb_strlen($s)>$limit)throw new RuntimeException('Check '.str_replace('_',' ',$key).'.');
    return $s;
}
function ppPoint():array{
    $lat=filter_var($_POST['latitude']??null,FILTER_VALIDATE_FLOAT);$lng=filter_var($_POST['longitude']??null,FILTER_VALIDATE_FLOAT);
    if($lat===false||$lng===false||!is_finite($lat)||!is_finite($lng)||$lat<4||$lat>22||$lng<116||$lng>128)throw new RuntimeException('Pin your exact store pickup location in the Philippines.');
    return [$lat,$lng];
}
function ppThrottle(PDO $p,string $action,int $limit):void{
    $key=hash('sha256',$action.'|'.($_SERVER['REMOTE_ADDR']??'unknown'));$now=time();
    $q=$p->prepare('INSERT INTO ayoo_pp_attempts(throttle_key,window_started,attempts) VALUES(?,?,1) ON DUPLICATE KEY UPDATE attempts=IF(window_started<=?-900,1,attempts+1),window_started=IF(window_started<=?-900,?,window_started)');
    $q->execute([$key,$now,$now,$now,$now]);
    $q=$p->prepare('SELECT attempts FROM ayoo_pp_attempts WHERE throttle_key=?');$q->execute([$key]);
    if((int)$q->fetchColumn()>$limit)throw new RuntimeException('Too many attempts. Try again in 15 minutes.');
}
function ppImage(PDO $p,string $field):string{
    $f=$_FILES[$field]??null;
    if(!is_array($f)||($f['error']??null)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name'])||$f['size']>5*1024*1024)throw new RuntimeException('Upload a JPG, PNG or WebP photo up to 5 MB.');
    if(!extension_loaded('gd'))throw new RuntimeException('Image processing is unavailable. Contact AYOO.');
    $info=@getimagesize($f['tmp_name']);
    if(!$info||!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)||$info[0]*$info[1]>16000000)throw new RuntimeException('Unsupported photo or photo too large.');
    $src=@imagecreatefromstring(file_get_contents($f['tmp_name']));
    if(!$src)throw new RuntimeException('Invalid photo.');
    if($info[2]===IMAGETYPE_JPEG&&function_exists('exif_read_data')){
        $orientation=(int)(@exif_read_data($f['tmp_name'])['Orientation']??1);
        if(in_array($orientation,[2,5,7],true))imageflip($src,IMG_FLIP_HORIZONTAL);
        if($orientation===4)imageflip($src,IMG_FLIP_VERTICAL);
        $angle=match($orientation){3=>180,5,8=>90,6,7=>-90,default=>0};
        if($angle){$rot=imagerotate($src,$angle,0);if($rot){imagedestroy($src);$src=$rot;}}
    }
    $dst=imagecreatetruecolor(800,800);imagefill($dst,0,0,imagecolorallocate($dst,255,255,255));
    $w=imagesx($src);$h=imagesy($src);$size=min($w,$h);
    imagecopyresampled($dst,$src,0,0,(int)(($w-$size)/2),(int)(($h-$size)/2),800,800,$size,$size);
    ob_start();imagejpeg($dst,null,85);$bytes=ob_get_clean();imagedestroy($dst);imagedestroy($src);
    if(!$bytes)throw new RuntimeException('Unable to process photo.');
    $token=bin2hex(random_bytes(24));$q=$p->prepare('INSERT INTO ayoo_pp_media(token,image_data) VALUES(?,?)');$q->execute([$token,$bytes]);return $token;
}
function ppAccount(PDO $p):?array{
    $id=(int)($_SESSION['pp_id']??0);if(!$id)return null;
    $q=$p->prepare("SELECT * FROM ayoo_pp_accounts WHERE id=? AND status<>'suspended'");$q->execute([$id]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function ppLogin(int $id):void{session_regenerate_id(true);$_SESSION=['pp_id'=>$id,'pp_csrf'=>bin2hex(random_bytes(32))];}
function ppRedirect():never{header('Location: /pabili/partner/');exit;}
function ppCatalogLinkReady(PDO $p):bool{
    try{$p->query('SELECT partner_id FROM ayoo_pp_catalog_links LIMIT 0');return true;}catch(PDOException $e){return false;}
}
function ppCatalogLink(PDO $p,int $id):?array{
    $q=$p->prepare('SELECT brand_slug,branch_key,synced_at FROM ayoo_pp_catalog_links WHERE partner_id=?');$q->execute([$id]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function ppLockAccount(PDO $p,int $id):void{
    if(!$p->inTransaction())throw new LogicException('Partner update transaction required.');
    $q=$p->prepare("SELECT id FROM ayoo_pp_accounts WHERE id=? AND status<>'suspended' FOR UPDATE");$q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeException('Partner account unavailable.');
}
function ppMapRows(PDO $p):array{
    if(!ppReady($p))return [];
    return $p->query("SELECT id,business_name,address,latitude,longitude,logo_token,status FROM ayoo_pp_accounts WHERE status<>'suspended' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
}

/** Caller must hold the partner account lock. Default category is reserved per store. */
function ppUncategorized(PDO $p,int $id,bool $create=false):int{
    $q=$p->prepare("SELECT id FROM ayoo_pp_categories WHERE partner_id=? AND name='Uncategorized'");$q->execute([$id]);$cat=(int)$q->fetchColumn();
    if(!$cat&&$create){
        if(!$p->inTransaction())throw new LogicException('Default category creation requires a transaction.');
        $p->prepare("INSERT INTO ayoo_pp_categories(partner_id,name) VALUES(?,'Uncategorized')")->execute([$id]);$cat=(int)$p->lastInsertId();
    }
    return $cat;
}
function ppCategoryTarget(PDO $p,int $id,int $category):int{
    if(!$p->inTransaction())throw new LogicException('Category change requires a transaction.');
    if($category===0)return ppUncategorized($p,$id,true);
    $q=$p->prepare('SELECT id FROM ayoo_pp_categories WHERE partner_id=? AND id=? FOR UPDATE');$q->execute([$id,$category]);
    if(!$q->fetchColumn())throw new RuntimeException('Select a category belonging to your store.');
    return $category;
}
function ppCategoryName(PDO $p,int $id,string $name):string{
    if(mb_strtolower(trim($name))==='uncategorized')throw new RuntimeException('Uncategorized is a reserved category.');
    return $name;
}

/** Store only a confirmed square crop, without a second destructive crop or JPEG conversion. */
function ppProductPhoto(PDO $p):string{
    if(!$p->inTransaction())throw new LogicException('Product photo requires a transaction.');
    $f=$_FILES['photo']??null;
    if(!is_array($f)||($f['error']??null)!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name'])||filesize($f['tmp_name'])>5*1024*1024)throw new RuntimeException('Choose a photo and confirm the square crop.');
    $info=@getimagesize($f['tmp_name']);
    if(!$info||$info[2]!==IMAGETYPE_WEBP||$info[0]!==720||$info[1]!==720)throw new RuntimeException('Confirm the 1:1 product crop before saving.');
    if(!function_exists('imagecreatefromstring')||!function_exists('imagewebp'))throw new RuntimeException('WebP image processing unavailable.');
    $img=@imagecreatefromstring(file_get_contents($f['tmp_name']));if(!$img)throw new RuntimeException('Invalid product image.');
    // Re-encode validated pixels to strip extraneous data and preserve the chosen crop.
    ob_start();$ok=imagewebp($img,null,85);$bytes=ob_get_clean();imagedestroy($img);
    if(!$ok||!$bytes)throw new RuntimeException('Unable to optimize product image.');
    $token=bin2hex(random_bytes(24));$p->prepare('INSERT INTO ayoo_pp_media(token,image_data) VALUES(?,?)')->execute([$token,$bytes]);return $token;
}
