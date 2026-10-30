<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_image.php';
require_once dirname(__DIR__).'/api/v1/_pabili_catalog.php';

function ayooBrandAssetsReady(PDO $pdo): bool {
    try{return (bool)$pdo->query('SELECT 1 FROM ayoo_brand_directory_versions WHERE version=3')->fetchColumn();}
    catch(PDOException $e){return false;}
}
/** Formatting aliases only: never collapse solo, drinks, size or meal contents. */
function ayooBrandImageKey(string $name): string {
    return preg_replace('/[\s.\x{2013}\-]+/u','',mb_strtolower($name))??$name;
}
/** Existing image encoder, with limits checked before any decoder is invoked. */
function ayooBrandAssetBytes(array $file): string {
    if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new RuntimeException('Choose a JPG, PNG or WebP image up to 5 MB.');
    $tmp=(string)($file['tmp_name']??'');
    if(!$tmp||!is_uploaded_file($tmp))throw new RuntimeException('Invalid image upload.');
    $size=filesize($tmp);
    if(!$size||$size>5*1024*1024)throw new RuntimeException('Image must be at most 5 MB.');
    $bytes=file_get_contents($tmp);if($bytes===false)throw new RuntimeException('Unable to read image.');
    ayooBrandValidateImage($bytes);
    return $bytes;
}
function ayooBrandValidateImage(string $bytes): void {
    $info=@getimagesizefromstring($bytes);
    if(!$info||!in_array($info['mime']??'',['image/jpeg','image/png','image/webp'],true))throw new RuntimeException('Use a JPG, PNG or WebP image.');
    if($info[0]>8000||$info[1]>8000||$info[0]*$info[1]>16000000)throw new RuntimeException('Image dimensions are too large (maximum 16 megapixels).');
}
/** Caller owns transaction; only explicit brand/vendor and branch/product links are used. */
function ayooBrandSyncAsset(PDO $pdo,string $brand,string $kind,string $product,string $path,int $actor): void {
    $q=$pdo->prepare('SELECT slug FROM ayoo_food_brands WHERE slug=? FOR UPDATE');$q->execute([$brand]);
    if(!$q->fetchColumn())throw new RuntimeException('Brand not found.');
    if($kind==='logo') {
        $pdo->prepare('UPDATE ayoo_food_brands SET logo_path=? WHERE slug=?')->execute([$path,$brand]);
        $pdo->prepare('UPDATE vendors v JOIN ayoo_food_brand_vendor_links l ON l.vendor_id=v.id JOIN ayoo_food_branch_candidates c ON c.branch_key=l.branch_key JOIN ayoo_brand_branch_reviews r ON r.branch_key=c.branch_key AND r.vendor_id=v.id SET v.logo_path=? WHERE l.brand_slug=? AND c.brand_slug=l.brand_slug')->execute([$path,$brand]);
        if(ayooPcReady($pdo))$pdo->prepare('UPDATE vendors v JOIN ayoo_pabili_catalog_stores s ON s.vendor_id=v.id JOIN ayoo_food_branch_candidates c ON c.branch_key=s.branch_key SET v.logo_path=? WHERE c.brand_slug=?')->execute([$path,$brand]);
    } elseif($kind==='product') {
        $q=$pdo->prepare('SELECT 1 FROM ayoo_food_brand_menu_starters WHERE brand_slug=? AND product_name=?');$q->execute([$brand,$product]);
        if(!$q->fetchColumn())throw new RuntimeException('Select a shared menu item from this brand.');
        $templates=$pdo->prepare('SELECT product_name FROM ayoo_food_brand_menu_starters WHERE brand_slug=?');$templates->execute([$brand]);
        $aliases=array_values(array_filter($templates->fetchAll(PDO::FETCH_COLUMN),fn($name)=>ayooBrandImageKey($name)===ayooBrandImageKey($product)));
        foreach($aliases as $alias){
            $pdo->prepare('INSERT INTO ayoo_brand_shared_images(brand_slug,product_name,image_path,updated_by) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE image_path=VALUES(image_path),updated_by=VALUES(updated_by)')->execute([$brand,$alias,$path,$actor]);
            $pdo->prepare('UPDATE ayoo_food_branch_menu_drafts d JOIN ayoo_food_branch_candidates c ON c.branch_key=d.branch_key SET d.image_path=? WHERE c.brand_slug=? AND d.product_name=?')->execute([$path,$brand,$alias]);
            $pdo->prepare('UPDATE products p JOIN ayoo_brand_menu_products m ON m.product_id=p.id JOIN ayoo_brand_branch_reviews r ON r.branch_key=m.branch_key AND r.vendor_id=p.vendor_id JOIN ayoo_food_branch_candidates c ON c.branch_key=m.branch_key SET p.image_url=?,p.catalog_version=p.catalog_version+1 WHERE c.brand_slug=? AND m.product_name=?')->execute([$path,$brand,$alias]);
            if(ayooPcReady($pdo)){
                $pdo->prepare('UPDATE ayoo_pabili_catalog_items i JOIN ayoo_food_branch_candidates c ON c.branch_key=i.branch_key SET i.image_path=? WHERE c.brand_slug=? AND i.name=?')->execute([$path,$brand,$alias]);
                $pdo->prepare('UPDATE products p JOIN ayoo_pabili_catalog_items i ON i.product_id=p.id JOIN ayoo_pabili_catalog_stores s ON s.branch_key=i.branch_key AND s.vendor_id=p.vendor_id JOIN ayoo_food_branch_candidates c ON c.branch_key=i.branch_key SET p.image_url=?,p.catalog_version=p.catalog_version+1 WHERE c.brand_slug=? AND i.name=?')->execute([$path,$brand,$alias]);
            }
        }
    } else throw new RuntimeException('Unsupported image type.');
    ayooBrandAudit($pdo,$actor,'brand.'.$kind.'_uploaded',null,['brand'=>$brand,'product'=>$kind==='product'?$product:null,'path'=>$path]);
}
function ayooBrandUploadAsset(PDO $pdo,array $admin): void {
    if(!adminHasPermission('vendors.manage',$admin))throw new RuntimeException('Vendor management permission required.');
    if(!ayooBrandAssetsReady($pdo))throw new RuntimeException('Apply SQL patch 003 first.');
    if(function_exists('ayooSoBrand')&&ayooSoReady($pdo)&&!empty(ayooSoBrand($pdo,(string)($_POST['brand']??''))['catalog_vendor_id']))throw new RuntimeException('Upload shared branding and product images in Store Organizer.');
    $kind=(string)($_POST['kind']??'');
    if(!in_array($kind,['logo','product','pabili_banner','pabili_poster'],true))throw new RuntimeException('Invalid image type.');
    $pabiliMedia=in_array($kind,['pabili_banner','pabili_poster'],true);
    if($pabiliMedia&&!ayooPcMediaReady($pdo))throw new RuntimeException('Apply SQL patch 008 to enable Pabili banners and posters.');
    if($kind==='product'&&!adminHasPermission('products.manage',$admin))throw new RuntimeException('Product management permission required.');
    $rate=$_SESSION['brand_uploads']??['at'=>time(),'count'=>0];if(time()-$rate['at']>60)$rate=['at'=>time(),'count'=>0];
    if($rate['count']>=10)throw new RuntimeException('Please wait a minute before uploading more images.');$rate['count']++;$_SESSION['brand_uploads']=$rate;
    $bytes=ayooBrandAssetBytes($_FILES['image']??[]);
    // Encode before transaction: the shared helper can terminate on missing GD/Imagick.
    $webp=$pabiliMedia
        ?ayooFrameWebpBytes($bytes,$kind==='pabili_banner'?1080:960,$kind==='pabili_banner'?360:540,80,'Store image')
        :ayooWebpBytes($bytes,$kind==='logo'?720:1400,82,'Brand image');
    $dir=dirname(__DIR__).'/uploads/brand_shared';
    if(!is_dir($dir)&&!mkdir($dir,0755,true))throw new RuntimeException('Cannot create image storage.');
    $path='uploads/brand_shared/'.bin2hex(random_bytes(16)).'.webp';$absolute=dirname(__DIR__).'/'.$path;
    if(file_put_contents($absolute,$webp,LOCK_EX)!==strlen($webp))throw new RuntimeException('Unable to save image.');
    chmod($absolute,0644);
    try{$pdo->beginTransaction();
        if($pabiliMedia)ayooPcSyncMedia($pdo,(string)($_POST['brand']??''),(string)($_POST['branch_key']??''),(string)($_POST['asset_scope']??''),$kind,$path,(int)$admin['id']);
        else ayooBrandSyncAsset($pdo,(string)($_POST['brand']??''),$kind,trim((string)($_POST['shared_product']??'')),$path,(int)$admin['id']);
        $pdo->commit();}
    catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();unlink($absolute);throw $e;}
}

/** Parent authenticated endpoint verifies CSRF; caller owns atomic upload transaction. */
function ayooPcSyncMedia(PDO $pdo,string $brand,string $branch,string $scope,string $kind,string $path,int $actor):void {
    if(!$pdo->inTransaction())throw new LogicException('Store media requires a transaction.');
    if(!ayooPcMediaReady($pdo)||!in_array($kind,['pabili_banner','pabili_poster'],true)||!in_array($scope,['brand','branch'],true)||!ayooPcMediaUrl($path))throw new RuntimeException('Invalid store branding selection.');
    $q=$pdo->prepare('SELECT c.branch_key FROM ayoo_pabili_catalog_stores s JOIN ayoo_food_branch_candidates c ON c.branch_key=s.branch_key WHERE c.branch_key=? AND c.brand_slug=? FOR UPDATE');$q->execute([$branch,$brand]);
    if(!$q->fetchColumn())throw new RuntimeException('Choose a Pabili branch belonging to this brand.');
    $field=$kind==='pabili_banner'?'banner_path':'poster_path';
    $table=$scope==='brand'?'ayoo_pabili_brand_media':'ayoo_pabili_branch_media';$key=$scope==='brand'?'brand_slug':'branch_key';$id=$scope==='brand'?$brand:$branch;
    if($scope==='brand'){$lock=$pdo->prepare('SELECT slug FROM ayoo_food_brands WHERE slug=? FOR UPDATE');$lock->execute([$brand]);}
    $pdo->prepare("INSERT INTO $table($key,$field,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE $field=VALUES($field),updated_by=VALUES(updated_by)")->execute([$id,$path,$actor]);
    ayooBrandAudit($pdo,$actor,'pabili.'.$kind.'_uploaded',$branch,['brand'=>$brand,'scope'=>$scope,'path'=>$path]);
}
