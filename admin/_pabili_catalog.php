<?php
declare(strict_types=1);
require_once __DIR__.'/_brand_branches.php';require_once __DIR__.'/_brand_assets.php';require_once dirname(__DIR__).'/api/v1/_pabili_catalog.php';
function ayooPcSyncBridge(PDO $p,array $r,int $actor,?array $itemIds=null,bool $syncAvailability=false):int {
    if(!ayooSpReady($p)||!ayooSpV3Ready($p))throw new RuntimeException('Install the existing secure Smart Pabili V3 migrations before preparing purchasing.');
    $v=(int)$r['vendor_id'];
    if(!$v){
        // Compatibility service principal for the existing orders FK; not a merchant owner/login.
        $p->prepare("INSERT INTO users(role,name,password_hash,status) VALUES('vendor','AYOO Catalog Service',?,'active')")->execute([password_hash(bin2hex(random_bytes(48)),PASSWORD_DEFAULT)]);$user=(int)$p->lastInsertId();
        $p->prepare("INSERT INTO vendors(user_id,business_name,business_type,address,latitude,longitude,is_open,fulfillment_mode,logo_path) VALUES(?,?,?,?,?,?,1,'smart_pabili',?)")->execute([$user,$r['display_name'].' · '.$r['branch_name'],$r['category'],$r['address_text'],$r['latitude'],$r['longitude'],$r['logo_path']]);$v=(int)$p->lastInsertId();
        $p->prepare('INSERT INTO vendor_profiles(vendor_id,subtitle,opening_time,closing_time) VALUES(?,?,?,?)')->execute([$v,'AYOO assisted retail purchase','00:00','00:00']);
        $p->prepare('UPDATE ayoo_pabili_catalog_stores SET vendor_id=? WHERE branch_key=?')->execute([$v,$r['branch_key']]);
        ayooBrandAudit($p,$actor,'pabili.fulfillment_prepared',$r['branch_key'],['vendor_id'=>$v,'merchant_login_created'=>false,'payout_destination_created'=>false]);
    }
    require_once dirname(__DIR__).'/api/v1/_store_organizer.php';
    if(ayooSoReady($p)&&($organized=ayooSoBranch($p,$r['branch_key']))){
        if($organized['vendor_id']&&(int)$organized['vendor_id']!==$v)throw new RuntimeException('Organizer branch identity conflicts with this compatibility record.');
        $p->prepare('UPDATE ayoo_so_branches SET vendor_id=?,revision=? WHERE branch_key=?')->execute([$v,ayooSoRevision($p),$r['branch_key']]);
        // LIVE store publication must not invoke the retired TEST registration helper.
        return $v; // Shared masters remain shared; no new per-branch product copies.
    }
    foreach(ayooPcItems($p,$r['branch_key']) as $item){
        if($itemIds!==null&&!in_array((int)$item['id'],$itemIds,true))continue;
        $id=(int)$item['product_id'];$price=(int)$item['estimate_cents']/100;
        if(!$id){$p->prepare("INSERT INTO products(vendor_id,name,category,price,base_price_minor,image_url,is_available,publication_status,service_type,product_type) VALUES(?,?,?,?,?,?,?,'published',?,'simple')")->execute([$v,$item['name'],$item['category'],$price,$item['estimate_cents'],$item['shared_image'],$item['active'],$r['category']]);$id=(int)$p->lastInsertId();$p->prepare('UPDATE ayoo_pabili_catalog_items SET product_id=? WHERE id=?')->execute([$id,$item['id']]);}
        else{
            $q=$p->prepare('SELECT vendor_id,product_type FROM products WHERE id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch(PDO::FETCH_ASSOC);if(!$old||(int)$old['vendor_id']!==$v)throw new RuntimeException('Product mapping belongs to another branch.');
            if($old['product_type']==='simple')$p->prepare("UPDATE products SET name=?,category=?,price=?,base_price_minor=?,image_url=?,catalog_version=catalog_version+1 WHERE id=? AND vendor_id=?")->execute([$item['name'],$item['category'],$price,$item['estimate_cents'],$item['shared_image'],$id,$v]);
        }
        if(!$item['active']||$syncAvailability)$p->prepare('UPDATE products SET is_available=? WHERE id=? AND vendor_id=?')->execute([$item['active'],$id,$v]);
        $q=$p->prepare('SELECT 1 FROM vendor_product_categories WHERE vendor_id=? AND name=?');$q->execute([$v,$item['category']]);if(!$q->fetchColumn())$p->prepare('INSERT INTO vendor_product_categories(vendor_id,name) VALUES(?,?)')->execute([$v,$item['category']]);
    }return $v;
}
function ayooPcAdminAction(PDO $p,array $admin):void {
    if(!adminHasPermission('vendors.manage',$admin))throw new RuntimeException('Vendor management permission required.');
    $actor=(int)$admin['id'];$action=ayooBrandText('action',40);$key=ayooBrandText('branch_key',100);
    if(ayooSoReady($p)&&$key!==''&&ayooSoBranch($p,$key))throw new RuntimeException('Manage this branch and its shared catalog in Store Organizer.');
    $rate=$_SESSION['pc_actions']??['at'=>time(),'count'=>0];if(time()-$rate['at']>60)$rate=['at'=>time(),'count'=>0];if($rate['count']++>=30)throw new RuntimeException('Please wait a minute.');$_SESSION['pc_actions']=$rate;
    $p->beginTransaction();try{
        if($action==='new_store'){
            $brand=ayooBrandText('brand_slug',80);$label=ayooBrandText('brand_name',160);$branch=ayooBrandText('branch_name',180);$city=ayooBrandText('city',120);$address=ayooBrandText('address',600);$source=ayooBrandText('source',600);$category=ayooBrandText('category',20);
            if(!preg_match('/^[a-z0-9-]{1,80}$/D',$brand)||!$label||!$branch||!$city||!$address||!$source||!in_array($category,['food','mart','pharmacy'],true))throw new RuntimeException('Complete brand, branch, city, address, source and category.');
            $duplicate=$p->prepare('SELECT branch_key FROM ayoo_food_branch_candidates WHERE brand_slug=? AND branch_name=? AND city=? LIMIT 1 FOR UPDATE');$duplicate->execute([$brand,$branch,$city]);if($duplicate->fetchColumn())throw new RuntimeException('This brand branch already exists. Open its existing record.');
            $p->prepare('INSERT IGNORE INTO ayoo_food_brands(slug,display_name,primary_cuisine) VALUES(?,?,?)')->execute([$brand,$label,$category]);
            $key='pc-'.bin2hex(random_bytes(12));$p->prepare("INSERT INTO ayoo_food_branch_candidates(branch_key,brand_slug,branch_name,address_text,city,reference_url,research_basis) VALUES(?,?,?,?,?,?,'admin_review')")->execute([$key,$brand,$branch,$address,$city,$source]);
            $p->prepare('INSERT INTO ayoo_brand_branch_reviews(branch_key) VALUES(?)')->execute([$key]);$p->prepare('INSERT INTO ayoo_pabili_catalog_stores(branch_key,category,updated_by) VALUES(?,?,?)')->execute([$key,$category,$actor]);
            for($day=1;$day<=7;$day++)$p->prepare("INSERT INTO ayoo_brand_branch_hours(branch_key,weekday,is_closed,is_24_hours,source_kind) VALUES(?,?,1,0,'admin')")->execute([$key,$day]);
            ayooBrandAudit($p,$actor,'pabili.store_created',$key,['brand'=>$brand,'listed'=>false,'checkout_enabled'=>false]);$_POST['branch_key']=$key;$p->commit();return;
        }
        if($action==='limits'){
            $before=ayooPcLimits($p);$values=[];foreach(['delivery_km','pickup_km','total_km'] as $name){$val=filter_var($_POST[$name]??null,FILTER_VALIDATE_FLOAT);if($val===false||$val<0.1||$val>50)throw new RuntimeException('Distance limits must be between 0.1 and 50 km.');$values[]=$val;}
            $p->prepare('UPDATE ayoo_pabili_catalog_settings SET delivery_km=?,pickup_km=?,total_km=?,revision=revision+1 WHERE id=1')->execute($values);ayooBrandAudit($p,$actor,'pabili.limits_changed',null,['before'=>$before,'after'=>ayooPcLimits($p)]);$p->commit();return;
        }
        if($action==='hide_test'){
            $id=(int)($_POST['vendor_id']??0);$reason=ayooBrandText('reason',500);if(!$id||mb_strlen($reason)<5||!isset($_POST['confirm_test']))throw new RuntimeException('Confirm the exact test vendor and provide a reason.');
            $q=$p->prepare('SELECT id FROM vendors WHERE id=? FOR UPDATE');$q->execute([$id]);if(!$q->fetchColumn()||ayooPcVendor($p,$id))throw new RuntimeException('Select an existing test account, not a managed Pabili branch.');
            $p->prepare('INSERT INTO ayoo_catalog_hidden_vendors(vendor_id,reason,actor_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE reason=VALUES(reason),actor_id=VALUES(actor_id)')->execute([$id,$reason,$actor]);ayooBrandAudit($p,$actor,'catalog.test_vendor_hidden',null,['vendor_id'=>$id,'reason'=>$reason,'history_preserved'=>true]);$p->commit();return;
        }
        if($action==='restore_test'){$id=(int)($_POST['vendor_id']??0);$p->prepare('DELETE FROM ayoo_catalog_hidden_vendors WHERE vendor_id=?')->execute([$id]);ayooBrandAudit($p,$actor,'catalog.test_vendor_restored',null,['vendor_id'=>$id]);$p->commit();return;}
        $q=$p->prepare('SELECT branch_key FROM ayoo_pabili_catalog_stores WHERE branch_key=? FOR UPDATE');$q->execute([$key]);if(!$q->fetchColumn())throw new RuntimeException('Pabili store not found.');
        $r=null;foreach(ayooPcRows($p) as $row)if($row['branch_key']===$key)$r=$row;
        if((int)($_POST['revision']??0)!==(int)$r['revision'])throw new RuntimeException('Branch changed. Reload and try again.');
        if($action==='store'){
            $lat=filter_var($_POST['latitude']??null,FILTER_VALIDATE_FLOAT);$lng=filter_var($_POST['longitude']??null,FILTER_VALIDATE_FLOAT);$address=ayooBrandText('address',600);$note=ayooBrandText('review_note',1000);$category=ayooBrandText('category',20);$verified=isset($_POST['pickup_verified']);$enabled=isset($_POST['checkout_enabled']);
            if(!$address||!in_array($category,['food','mart','pharmacy'],true))throw new RuntimeException('Complete address and category.');
            if(($verified||$enabled||isset($_POST['prepare']))&&(!ayooBrandPoint($lat,$lng)||mb_strlen($note)<5))throw new RuntimeException('Confirm an exact pickup entrance and record the review.');
            if($enabled&&!$verified)throw new RuntimeException('Verify the pickup entrance before enabling checkout.');
            if($r['vendor_id']){$active=$p->prepare("SELECT 1 FROM orders WHERE vendor_id=? AND status NOT IN('delivered','cancelled','rejected') LIMIT 1");$active->execute([$r['vendor_id']]);if($active->fetchColumn()&&($address!==$r['address_text']||(string)$lat!==(string)(float)$r['latitude']||(string)$lng!==(string)(float)$r['longitude']))throw new RuntimeException('A branch with active orders cannot be relocated.');}
            $p->prepare('UPDATE ayoo_food_branch_candidates SET address_text=?,latitude=?,longitude=? WHERE branch_key=?')->execute([$address,$lat===false?null:$lat,$lng===false?null:$lng,$key]);
            $p->prepare('UPDATE ayoo_pabili_catalog_stores SET category=?,listed=?,pickup_verified=?,checkout_enabled=?,review_note=?,updated_by=? WHERE branch_key=?')->execute([$category,isset($_POST['listed'])?1:0,$verified?1:0,$enabled?1:0,$note,$actor,$key]);
            if(isset($_POST['hours'])&&is_array($_POST['hours']))ayooBrandSaveWeek($p,$key,$_POST['hours'],$actor);
            $r['category']=$category;$r['latitude']=$lat;$r['longitude']=$lng;$r['address_text']=$address;
            if($enabled||isset($_POST['prepare'])){$v=ayooPcSyncBridge($p,$r,$actor);$p->prepare('UPDATE vendors SET business_type=?,address=?,latitude=?,longitude=? WHERE id=?')->execute([$category,$address,$lat,$lng,$v]);}
            ayooBrandAudit($p,$actor,'pabili.store_saved',$key,['listed'=>isset($_POST['listed']),'checkout_enabled'=>$enabled,'pickup_verified'=>$verified]);
        }elseif($action==='item'){
            if(!adminHasPermission('products.manage',$admin))throw new RuntimeException('Product management permission required.');
            $id=(int)($_POST['item_id']??0);$name=ayooBrandText('name',180);$cat=ayooBrandText('item_category',100);$source=ayooBrandText('source',600);$amount=ayooSpCents($_POST['estimate']??null);
            if(!$name||!$cat||!$source||$amount<1||$amount>10000000)throw new RuntimeException('Complete item, category, positive estimate and source.');
            if($id){$p->prepare('UPDATE ayoo_pabili_catalog_items SET name=?,category=?,estimate_cents=?,source_url=?,source_kind=\'admin\',source_seen_at=UTC_TIMESTAMP(),active=?,revision=revision+1 WHERE id=? AND branch_key=?')->execute([$name,$cat,$amount,$source,isset($_POST['active'])?1:0,$id,$key]);}
            else $p->prepare('INSERT INTO ayoo_pabili_catalog_items(branch_key,name,category,estimate_cents,source_url,source_kind,source_seen_at,active) VALUES(?,?,?,?,?,\'admin\',UTC_TIMESTAMP(),?)')->execute([$key,$name,$cat,$amount,$source,isset($_POST['active'])?1:0]);
            if(!$id)$id=(int)$p->lastInsertId();
            $p->prepare('INSERT IGNORE INTO ayoo_food_brand_menu_starters(brand_slug,category_name,product_name) VALUES(?,?,?)')->execute([$r['brand_slug'],$cat,$name]);
            if($r['vendor_id'])ayooPcSyncBridge($p,$r,$actor,[$id],true);ayooBrandAudit($p,$actor,'pabili.estimate_saved',$key,['item_id'=>$id,'name'=>$name,'estimate_cents'=>$amount,'source'=>$source]);
        }else throw new RuntimeException('Unsupported action.');
        $p->prepare('UPDATE ayoo_pabili_catalog_stores SET revision=revision+1 WHERE branch_key=?')->execute([$key]);$p->commit();
    }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
