<?php
declare(strict_types=1);
require_once __DIR__.'/_stage2.php';
require_once __DIR__.'/_store_organizer_actions.php';
require_once dirname(__DIR__).'/pabili/partner/_core.php';
require_once dirname(__DIR__).'/pabili/partner/_settings.php';

/** Initial store approval activates an existing Smart Pabili branch. Never authorizes payments. */
function ppBridgeReady(PDO $p):bool{
    try{$p->query('SELECT partner_id FROM ayoo_pp_catalog_links LIMIT 0');return ayooSoReady($p)&&ayooPcReady($p);}
    catch(PDOException $e){return false;}
}
function ppBridgePhoto(PDO $p,string $token,array &$created):string{
    $q=$p->prepare('SELECT image_data FROM ayoo_pp_media WHERE token=?');$q->execute([$token]);$bytes=$q->fetchColumn();
    if(!is_string($bytes)||$bytes==='')throw new RuntimeException('Seller photo is missing.');
    $webp=ayooWebpBytes($bytes,800,82,'Partner photo');
    $relative='uploads/brand_shared/pp-'.hash('sha256',$webp).'.webp';
    $root=dirname(__DIR__);$dir=$root.'/uploads/brand_shared';
    if(!is_dir($dir)&&!mkdir($dir,0755,true))throw new RuntimeException('Photo directory unavailable.');
    if(is_link($dir)||is_link($root.'/'.$relative))throw new RuntimeException('Unsafe photo path.');
    // Content-addressed public copies are immutable. Never delete a shared or previously published image.
    if(!is_file($root.'/'.$relative)){
        $tmp=tempnam($dir,'pp-');if($tmp===false)throw new RuntimeException('Cannot stage photo.');
        if(file_put_contents($tmp,$webp,LOCK_EX)!==strlen($webp)||!chmod($tmp,0644)||!rename($tmp,$root.'/'.$relative)){@unlink($tmp);throw new RuntimeException('Cannot publish photo.');}
    }
    return $relative;
}
function ppBridgeImport(PDO $p,array $admin,int $id,array $in):string{
    if(!adminHasPermission('vendors.manage',$admin)||!adminHasPermission('products.manage',$admin))throw new RuntimeException('Store and product management permissions required.');
    if(!ppBridgeReady($p))throw new RuntimeException('Apply the partner bridge and Organizer migrations first.');
    if(empty($in['confirm_review']))throw new RuntimeException('Confirm the store identity and pickup pin.');
    $actor=(int)$admin['id'];$created=[];
    return ayooSoAtomic($p,function()use($p,$admin,$id,$in,$actor,&$created){
        $q=$p->prepare("SELECT * FROM ayoo_pp_accounts WHERE id=? AND status<>'suspended' FOR UPDATE");$q->execute([$id]);$a=$q->fetch(PDO::FETCH_ASSOC);
        if(!$a||!ayooBrandPoint($a['latitude'],$a['longitude']))throw new RuntimeException('Partner or pickup pin is invalid.');
        $q=$p->prepare('SELECT * FROM ayoo_pp_catalog_links WHERE partner_id=? FOR UPDATE');$q->execute([$id]);$link=$q->fetch(PDO::FETCH_ASSOC);
        $brand='pp-'.$id;$key=$brand.'-pickup';
        if($link){
            $brand=$link['brand_slug'];$key=$link['branch_key'];
            $branch=ayooSoWorkspaceBranch($p,$brand,$key);
            if(!$branch||$branch['model']!=='smart_pabili')throw new RuntimeException('Linked Organizer branch is no longer Smart Pabili.');
            if($branch['status']!=='inactive')throw new RuntimeException('For safety, set the linked branch inactive in Store Organizer before importing updated products.');
            if($branch['vendor_id']){$q=$p->prepare("SELECT id FROM orders WHERE vendor_id=? AND status NOT IN ('delivered','cancelled','rejected') LIMIT 1 FOR UPDATE");$q->execute([$branch['vendor_id']]);if($q->fetchColumn())throw new RuntimeException('Finish active orders before importing catalog changes.');}
            // Pickup changes are managed in Organizer after initial link.
            if($a['address']!==$branch['address_text']||(float)$a['latitude']!==(float)$branch['latitude']||(float)$a['longitude']!==(float)$branch['longitude'])throw new RuntimeException('Pickup address differs; reconcile it in Store Organizer before importing.');
        }else{
            $type=(int)($in['type_id']??0);$city=ayooSoText($in,'city',120,true);$province=ayooSoText($in,'province',120,true);
            if(ppLocationPartsReady($p))ppSaveLocationParts($p,$id,$city,$province);
            $q=$p->prepare("SELECT id FROM ayoo_so_store_types WHERE id=? AND active=1 AND service_kind IN ('food','mart')");$q->execute([$type]);if(!$q->fetchColumn())throw new RuntimeException('Choose an active Food or Mart store type.');
            $q=$p->prepare('SELECT slug FROM ayoo_food_brands WHERE slug=? OR display_name=? FOR UPDATE');$q->execute([$brand,mb_substr($a['business_name'],0,160)]);if($q->fetchColumn())throw new RuntimeException('A matching brand exists; review it manually to prevent duplicate stores.');
            $logo=ppBridgePhoto($p,$a['logo_token'],$created);
            $p->prepare("INSERT INTO ayoo_food_brands(slug,display_name,primary_cuisine,logo_path) VALUES(?,?,'',?)")->execute([$brand,mb_substr($a['business_name'],0,160),$logo]);
            $p->prepare("INSERT INTO ayoo_so_brands(brand_slug,type_id,status) VALUES(?,?,'active')")->execute([$brand,$type]);
            $p->prepare("INSERT INTO ayoo_food_branch_candidates(branch_key,brand_slug,branch_name,address_text,city,province,latitude,longitude,research_basis,location_status,review_status,allow_public_display) VALUES(?,?,?,?,?,?,?,?,'admin_store_organizer','needs_pin_verification','candidate',0)")->execute([$key,$brand,'Main Store',$a['address'],$city,$province,$a['latitude'],$a['longitude']]);
            $p->prepare("INSERT INTO ayoo_so_branches(branch_key,brand_slug,model,status,coverage_km,pickup_eta_minutes,revision) VALUES(?,?,'smart_pabili','inactive',7,20,?)")->execute([$key,$brand,ayooSoRevision($p)]);
            $p->prepare('INSERT INTO ayoo_brand_branch_reviews(branch_key) VALUES(?)')->execute([$key]);
            $kind=ayooSoBrand($p,$brand)['service_kind'];
            $p->prepare('INSERT INTO ayoo_pabili_catalog_stores(branch_key,category,listed,pickup_verified,checkout_enabled,updated_by) VALUES(?,?,0,0,0,?)')->execute([$key,$kind,$actor]);
            for($day=1;$day<=7;$day++)$p->prepare("INSERT INTO ayoo_brand_branch_hours(branch_key,weekday,is_closed,is_24_hours,source_kind) VALUES(?,?,1,0,'admin')")->execute([$key,$day]);
            $p->prepare('INSERT INTO ayoo_pp_catalog_links(partner_id,brand_slug,branch_key) VALUES(?,?,?)')->execute([$id,$brand,$key]);
        }
        ppBridgeSyncProducts($p,$id,$brand,$key,$actor);
        $p->prepare("UPDATE ayoo_pp_accounts SET status='verified' WHERE id=?")->execute([$id]);
        $p->prepare('UPDATE ayoo_pp_catalog_links SET synced_at=CURRENT_TIMESTAMP WHERE partner_id=?')->execute([$id]);
        // Initial explicit admin approval also publishes the store through the existing secure activation path.
        $activation=ayooSoActivateSmartBranch($p,$key,$actor);
        if($activation!=='activated')throw new RuntimeException('Store activation failed: '.$activation.'. Complete existing Organizer setup and retry.');
        ppPublishStorePresentation($p,$id,$key,$actor);
        ayooBrandAudit($p,$actor,'pabili_partner.store_approved',$key,['partner_id'=>$id,'ordering_enabled_by_import'=>true,'personal_payments_enabled'=>false]);
        return $key;
    });
}

/** Apply reviewed seller drafts only to their own linked Smart Pabili branch. */
function ppApplySellerSettings(PDO $p,array $admin,int $id,int $revision):void{
    if(!adminHasPermission('vendors.manage',$admin))throw new RuntimeException('Store management permission required.');
    ayooSoAtomic($p,function()use($p,$admin,$id,$revision){
        ppLockAccount($p,$id);$draft=ppSettings($p,$id,true);$link=ppCatalogLink($p,$id);
        if(!$draft||!$link||(int)$draft['revision']!==$revision)throw new RuntimeException('Settings changed. Reload and review again.');
        $q=$p->prepare("SELECT a.status FROM ayoo_pp_accounts a WHERE a.id=?");$q->execute([$id]);if($q->fetchColumn()!=='verified')throw new RuntimeException('Review the store first.');
        $key=$link['branch_key'];$brand=$link['brand_slug'];$actor=(int)$admin['id'];
        $q=$p->prepare("SELECT b.pin_verified,c.address_text,c.city,c.province,c.latitude,c.longitude FROM ayoo_so_branches b JOIN ayoo_food_branch_candidates c ON c.branch_key COLLATE utf8mb4_bin=b.branch_key COLLATE utf8mb4_bin WHERE b.branch_key=? AND b.brand_slug=? AND b.model='smart_pabili' FOR UPDATE");$q->execute([$key,$brand]);$branch=$q->fetch(PDO::FETCH_ASSOC);
        if(!$branch)throw new RuntimeException('Linked Smart Pabili branch unavailable.');
        if($draft['pickup_address']===null)throw new RuntimeException('No pending pickup change.');
        if($draft['pickup_address']!==null){
            $parts=ppLocationParts($p,$id);
            if(!empty($parts['pending_city'])&&($branch['city']!==$parts['pending_city']||$branch['province']!==$parts['pending_province']))throw new RuntimeException('Match the requested city and province in Store Organizer first.');
            if(!(int)$branch['pin_verified']||$branch['address_text']!==$draft['pickup_address']||abs((float)$branch['latitude']-(float)$draft['pickup_latitude'])>0.0000001||abs((float)$branch['longitude']-(float)$draft['pickup_longitude'])>0.0000001)throw new RuntimeException('Verify and update the requested pickup in Store Organizer first, then apply these settings.');
            $p->prepare('UPDATE ayoo_pp_accounts SET address=?,latitude=?,longitude=? WHERE id=?')->execute([$draft['pickup_address'],$draft['pickup_latitude'],$draft['pickup_longitude'],$id]);
            if(ppLocationPartsReady($p))ppSaveLocationParts($p,$id,(string)$branch['city'],(string)$branch['province']);
        }
        $p->prepare('UPDATE ayoo_pp_settings SET pickup_address=NULL,pickup_latitude=NULL,pickup_longitude=NULL,revision=revision+1 WHERE partner_id=?')->execute([$id]);
        ayooBrandAudit($p,$actor,'pabili_partner.settings_reviewed',$key,['partner_id'=>$id,'ordering_changed'=>false,'payment_authorized'=>false]);
    });
}

/** Synchronize only seller-owned stable product definitions, using the existing catalog version writers. */
function ppBridgeSyncProducts(PDO $p,int $id,string $brand,string $key,int $actor,?int $onlyProduct=null):void{
    if(!$p->inTransaction()||$brand!=='pp-'.$id||$key!==$brand.'-pickup')throw new LogicException('Seller catalog scope required.');
    $created=[];
        $q=$p->prepare('SELECT p.*,c.name category_name FROM ayoo_pp_products p JOIN ayoo_pp_categories c ON c.id=p.category_id AND c.partner_id=p.partner_id WHERE p.partner_id=?'.($onlyProduct!==null?' AND p.id=?':'').' ORDER BY p.id FOR UPDATE');$q->execute($onlyProduct!==null?[$id,$onlyProduct]:[$id]);$products=$q->fetchAll(PDO::FETCH_ASSOC);
        if(($onlyProduct!==null&&!$products)||count($products)>500)throw new RuntimeException('Catalog sync requires a valid product and supports up to 500 products per initial sync.');
        foreach($products as $product){
            $stable='partner-product-'.$product['id'];$price=(string)$product['price'];$minor=ayooCatalogMoneyMinor($price);
            if($minor<1||$minor>10000000)throw new RuntimeException('A product price is outside Organizer limits.');
            $q=$p->prepare('SELECT m.*,p.product_type,p.publication_status FROM ayoo_so_products m JOIN products p ON p.id=m.product_id WHERE m.brand_slug=? AND m.stable_key=? FOR UPDATE');$q->execute([$brand,$stable]);$master=$q->fetch(PDO::FETCH_ASSOC);
            if(!$master){
                $mid=ayooSoMasterCreate($p,$brand,['stable_key'=>$stable,'name'=>$product['name'],'description'=>$product['description'],'category'=>$product['category_name'],'price'=>$price]);
                $q=$p->prepare('SELECT product_id FROM ayoo_so_products WHERE id=?');$q->execute([$mid]);$pid=(int)$q->fetchColumn();
            }else{
                if($master['product_type']!=='simple'||$master['publication_status']==='archived'||$master['review_required'])throw new RuntimeException('An imported master requires manual review before resync.');
                $mid=(int)$master['id'];$pid=(int)$master['product_id'];
                $cid=ayooSoCategory($p,$brand,$product['category_name']);
                $p->prepare('UPDATE ayoo_so_products SET category_id=?,price_known=1 WHERE id=?')->execute([$cid,$mid]);
            }
            $photo=ppBridgePhoto($p,$product['photo_token'],$created);
            $p->prepare('UPDATE products SET name=?,description=?,category=?,price=?,base_price_minor=?,image_url=?,catalog_version=catalog_version+1 WHERE id=?')->execute([$product['name'],$product['description'],$product['category_name'],$price,$minor,$photo,$pid]);
            ayooSoWorkspaceDefinitionReady($p,$brand,$mid,$actor);
            $q=$p->prepare('SELECT id,revision FROM ayoo_so_assignments WHERE branch_key=? AND master_id=? FOR UPDATE');$q->execute([$key,$mid]);$assignment=$q->fetch(PDO::FETCH_ASSOC);
            if(!$assignment){
                $p->prepare("INSERT INTO ayoo_so_assignments(branch_key,brand_slug,master_id,availability,price_known,revision) VALUES(?,?,?,'out_of_stock',0,?)")->execute([$key,$brand,$mid,ayooSoRevision($p)]);
                $assignment=['id'=>(int)$p->lastInsertId()];$q->execute([$key,$mid]);$assignment=$q->fetch(PDO::FETCH_ASSOC);
            }
            ayooSoSaveBranchProduct($p,$key,(int)$assignment['id'],['revision'=>$assignment['revision'],'price'=>$price,'availability'=>$product['available']?'available':'out_of_stock'],$actor);
            ayooSoMasterChanged($p,$pid);
        }
}

/** Publish saved hours and images without any second approval. Caller owns transaction. */
function ppPublishStorePresentation(PDO $p,int $id,string $key,int $actor):void{
    if(!$p->inTransaction()||$key!=='pp-'.$id.'-pickup')throw new LogicException('Seller presentation scope required.');
    $draft=ppSettings($p,$id,true);if(!$draft)return;
        if($draft['hours_json']){
            $hours=json_decode($draft['hours_json'],true,512,JSON_THROW_ON_ERROR);ayooBrandSaveWeek($p,$key,$hours,$actor);
        }
        foreach(['banner'=>'banner_path','poster'=>'poster_path'] as $kind=>$field){
            $bytes=ppDraftImage($draft,$kind);if(!$bytes)continue;
            if(!ayooPcMediaReady($p))throw new RuntimeException('Complete Organizer branding setup.');
            $info=@getimagesizefromstring($bytes);[$w,$h]=$kind==='banner'?[1080,360]:[960,540];
            if(!$info||$info[2]!==IMAGETYPE_WEBP||$info[0]!==$w||$info[1]!==$h)throw new RuntimeException('Invalid optimized banner. Ask partner to upload again.');
            $dir=dirname(__DIR__).'/uploads/brand_shared';if(!is_dir($dir)&&!mkdir($dir,0755,true))throw new RuntimeException('Image storage unavailable.');
            $relative='uploads/brand_shared/pp-banner-'.hash('sha256',$bytes).'.webp';$absolute=dirname(__DIR__).'/'.$relative;
            if(is_link($dir)||is_link($absolute))throw new RuntimeException('Unsafe image path.');
            if(!is_file($absolute)){
                $tmp=tempnam($dir,'pp-');if($tmp===false)throw new RuntimeException('Unable to stage image.');
                if(file_put_contents($tmp,$bytes,LOCK_EX)!==strlen($bytes)||!chmod($tmp,0644)||!rename($tmp,$absolute)){@unlink($tmp);throw new RuntimeException('Unable to publish image.');}
            }
            $p->prepare("INSERT INTO ayoo_pabili_branch_media(branch_key,$field,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE $field=VALUES($field),updated_by=VALUES(updated_by)")->execute([$key,$relative,$actor]);
        }

    $p->prepare('UPDATE ayoo_pp_settings SET hours_json=NULL,banner_webp=NULL,poster_webp=NULL,revision=revision+1 WHERE partner_id=?')->execute([$id]);
    ayooBrandAudit($p,$actor,'pabili_partner.presentation_published',$key,['partner_id'=>$id,'payment_authorized'=>false]);
}
/** Seller writes use the internal catalog service principal, not an impersonated admin.
 * Never enables, reactivates, or changes payment authorization for a store.
 */
function ppSellerLiveContext(PDO $p,int $id):?array{
    if(!$p->inTransaction())throw new LogicException('Seller write transaction required.');
    $q=$p->prepare("SELECT status FROM ayoo_pp_accounts WHERE id=? FOR UPDATE");$q->execute([$id]);if($q->fetchColumn()!=='verified')return null;
    $link=ppCatalogLink($p,$id);if(!$link)return null;
    if($link['brand_slug']!=='pp-'.$id||$link['branch_key']!==$link['brand_slug'].'-pickup')throw new RuntimeException('Store catalog link requires repair.');
    $q=$p->prepare("SELECT b.status,b.model,v.user_id FROM ayoo_so_branches b LEFT JOIN vendors v ON v.id=b.vendor_id WHERE b.branch_key=? AND b.brand_slug=? FOR UPDATE");$q->execute([$link['branch_key'],$link['brand_slug']]);$branch=$q->fetch(PDO::FETCH_ASSOC);
    if(!$branch||$branch['model']!=='smart_pabili')throw new RuntimeException('Store catalog link requires repair.');
    if($branch['status']!=='active'||!(int)$branch['user_id'])return null;
    return $link+['actor'=>(int)$branch['user_id']];
}
function ppSellerPublish(PDO $p,int $id,?int $productId=null,?array $admin=null):bool{
    $scope=ppSellerLiveContext($p,$id);if(!$scope)return false;
    if($admin!==null){if(!adminHasPermission('vendors.manage',$admin)||($productId!==null&&!adminHasPermission('products.manage',$admin)))throw new RuntimeException('Store management permission required.');$scope['actor']=(int)$admin['id'];}
    if($productId!==null)ppBridgeSyncProducts($p,$id,$scope['brand_slug'],$scope['branch_key'],$scope['actor'],$productId);
    else ppPublishStorePresentation($p,$id,$scope['branch_key'],$scope['actor']);
    if($productId!==null)$p->prepare('UPDATE ayoo_pp_catalog_links SET synced_at=CURRENT_TIMESTAMP WHERE partner_id=?')->execute([$id]);
    ayooBrandAudit($p,$scope['actor'],$admin!==null?'pabili_partner.admin_published':'pabili_partner.self_service_published',$scope['branch_key'],['partner_id'=>$id,'product_id'=>$productId,'payment_authorized'=>false]);
    return true;
}

/** Category-only edits preserve existing catalog IDs, price, image, availability and active orders. */
function ppSellerPublishCategoryChanges(PDO $p,int $id,array $productIds,?array $admin=null):void{
    $scope=ppSellerLiveContext($p,$id);if(!$scope)return;
    if($admin!==null){if(!adminHasPermission('vendors.manage',$admin)||!adminHasPermission('products.manage',$admin))throw new RuntimeException('Product management permission required.');$scope['actor']=(int)$admin['id'];}
    foreach(array_unique(array_map('intval',$productIds)) as $pid){
        $q=$p->prepare('SELECT c.name FROM ayoo_pp_products x JOIN ayoo_pp_categories c ON c.id=x.category_id AND c.partner_id=x.partner_id WHERE x.id=? AND x.partner_id=?');$q->execute([$pid,$id]);$category=$q->fetchColumn();
        if(!is_string($category))throw new RuntimeException('Product category not found.');
        $q=$p->prepare('SELECT m.id,m.product_id FROM ayoo_so_products m WHERE m.brand_slug=? AND m.stable_key=? FOR UPDATE');$q->execute([$scope['brand_slug'],'partner-product-'.$pid]);$master=$q->fetch(PDO::FETCH_ASSOC);
        if(!$master){ppBridgeSyncProducts($p,$id,$scope['brand_slug'],$scope['branch_key'],$scope['actor'],$pid);continue;}
        $categoryId=ayooSoCategory($p,$scope['brand_slug'],$category);
        $p->prepare('UPDATE ayoo_so_products SET category_id=? WHERE id=? AND brand_slug=?')->execute([$categoryId,$master['id'],$scope['brand_slug']]);
        $p->prepare('UPDATE products SET category=?,catalog_version=catalog_version+1 WHERE id=?')->execute([$category,$master['product_id']]);
        ayooSoMasterChanged($p,(int)$master['product_id']);
    }
    $p->prepare('UPDATE ayoo_pp_catalog_links SET synced_at=CURRENT_TIMESTAMP WHERE partner_id=?')->execute([$id]);
    ayooBrandAudit($p,$scope['actor'],'pabili_partner.categories_updated',$scope['branch_key'],['partner_id'=>$id,'products'=>count($productIds)]);
}

/** Hide/show discovery without changing checkout permissions, store status, or active orders. */
function ppSetStoreVisibility(PDO $p,array $admin,int $id,bool $visible):void{
    if(!adminHasPermission('vendors.manage',$admin))throw new RuntimeException('Store management permission required.');
    ayooSoAtomic($p,function()use($p,$admin,$id,$visible){
        ppLockAccount($p,$id);$link=ppCatalogLink($p,$id);
        if(!$link||$link['brand_slug']!=='pp-'.$id||$link['branch_key']!==$link['brand_slug'].'-pickup')throw new RuntimeException('Approve the store first.');
        $q=$p->prepare("SELECT a.status,b.status branch_status,b.model,s.pickup_verified,s.listed FROM ayoo_pp_accounts a JOIN ayoo_pp_catalog_links l ON l.partner_id=a.id JOIN ayoo_so_branches b ON b.branch_key COLLATE utf8mb4_bin=l.branch_key COLLATE utf8mb4_bin AND b.brand_slug COLLATE utf8mb4_bin=l.brand_slug COLLATE utf8mb4_bin JOIN ayoo_pabili_catalog_stores s ON s.branch_key COLLATE utf8mb4_bin=l.branch_key COLLATE utf8mb4_bin WHERE a.id=? FOR UPDATE");$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if(!$row||$row['status']!=='verified'||$row['branch_status']!=='active'||$row['model']!=='smart_pabili'||!(int)$row['pickup_verified'])throw new RuntimeException('Only approved, active stores with verified pickup can be shown or hidden.');
        $p->prepare('UPDATE ayoo_pabili_catalog_stores SET listed=?,updated_by=?,revision=revision+1 WHERE branch_key=?')->execute([$visible?1:0,(int)$admin['id'],$link['branch_key']]);
        ayooBrandAudit($p,(int)$admin['id'],'pabili_partner.visibility_changed',$link['branch_key'],['partner_id'=>$id,'listed'=>$visible,'payment_authorized'=>false]);
    });
}
