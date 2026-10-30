<?php
declare(strict_types=1);
/** Shared Organizer domain. No authentication/bootstrap side effects or schema writes. */
const AYOO_SO_OFFER_OFFSET=1000000000000;
const AYOO_SO_RIDER_MESSAGE='Sorry! Walang available AYOO Rider na kayang mag-pickup sa store na ito sa ngayon. Subukan muli mamaya.';
function ayooSoReady(PDO $p):bool {
    try{return (bool)$p->query('SELECT 1 FROM ayoo_brand_directory_versions WHERE version=10')->fetchColumn();}catch(PDOException $e){return false;}
}
function ayooSoRevision(PDO $p):int {
    $p->exec('INSERT INTO ayoo_so_revisions() VALUES()');$id=(int)$p->lastInsertId();
    if($id>2147483647)throw new RuntimeException('Catalog revision capacity requires review.');return $id;
}
function ayooSoKey(string $name):string {return preg_replace('/[\s.\-\x{2013}\x{2014}]+/u','',mb_strtolower(trim($name)))??trim($name);}
function ayooSoJson(?string $json):array {$r=json_decode($json??'',true);return is_array($r)?$r:[];}
function ayooSoCategory(PDO $p,string $brand,string $name):int {
    $name=trim($name)?:'Needs category review';if(mb_strlen($name)>100)throw new InvalidArgumentException('Category name is too long.');
    $p->prepare('INSERT IGNORE INTO ayoo_so_categories(brand_slug,name) VALUES(?,?)')->execute([$brand,$name]);$q=$p->prepare('SELECT id FROM ayoo_so_categories WHERE brand_slug=? AND name=?');$q->execute([$brand,$name]);return (int)$q->fetchColumn();
}
function ayooSoCategoryName(string $name,string $legacy):string {
    if($legacy!==''&&$legacy!=='Foodpanda reference estimates')return $legacy;
    foreach(['Chickenjoy'=>'Chickenjoy','Burger Steak'=>'Burger Steak','Yumburger'=>'Burgers','Champ'=>'Burgers','Spaghetti'=>'Jolly Spaghetti & Palabok','Palabok'=>'Jolly Spaghetti & Palabok','Peach Mango'=>'Desserts','Fries'=>'Fries & Sides','Soft Drink'=>'Beverages'] as $word=>$category)if(stripos($name,$word)!==false)return $category;
    return 'Needs category review';
}
function ayooSoReview(PDO $p,string $brand,string $source,string $reason,array $details):void {
    $p->prepare('INSERT IGNORE INTO ayoo_so_review_queue(brand_slug,source_key,reason,details_json) VALUES(?,?,?,?)')->execute([$brand,$source,$reason,json_encode($details,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
}
function ayooSoBrand(PDO $p,string $brand):?array {
    if(!ayooSoReady($p))return null;$q=$p->prepare('SELECT s.*,b.display_name,b.logo_path,b.primary_cuisine,t.name type_name,t.type_key,t.service_kind,t.active type_active FROM ayoo_so_brands s JOIN ayoo_food_brands b ON b.slug=s.brand_slug JOIN ayoo_so_store_types t ON t.id=s.type_id WHERE s.brand_slug=?');$q->execute([$brand]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function ayooSoBranches(PDO $p,?string $brand=null):array {
    if(!ayooSoReady($p))return [];
    $sql='SELECT s.*,c.branch_name,c.address_text,c.city,c.province,c.latitude,c.longitude,c.reference_url,b.display_name,COALESCE(s.logo_path,b.logo_path) effective_logo,br.status brand_status,br.defaults_json,t.id store_type_id,t.type_key,t.name store_type_name,t.service_kind,t.active type_active FROM ayoo_so_branches s JOIN ayoo_food_branch_candidates c ON c.branch_key=s.branch_key JOIN ayoo_food_brands b ON b.slug=s.brand_slug JOIN ayoo_so_brands br ON br.brand_slug=s.brand_slug JOIN ayoo_so_store_types t ON t.id=br.type_id';
    $q=$p->prepare($sql.($brand!==null?' WHERE s.brand_slug=?':'').' ORDER BY b.display_name,c.branch_name');$q->execute($brand!==null?[$brand]:[]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function ayooSoBranch(PDO $p,string $key):?array {
    if(!ayooSoReady($p))return null;$q=$p->prepare('SELECT brand_slug FROM ayoo_so_branches WHERE branch_key=?');$q->execute([$key]);$brand=$q->fetchColumn();if($brand===false)return null;
    foreach(ayooSoBranches($p,(string)$brand) as $r)if($r['branch_key']===$key)return $r;return null;
}
function ayooSoBranchVendor(PDO $p,int $vendor):?array {
    if(!ayooSoReady($p)||$vendor<1)return null;$q=$p->prepare('SELECT branch_key FROM ayoo_so_branches WHERE vendor_id=?');$q->execute([$vendor]);$key=$q->fetchColumn();return $key===false?null:ayooSoBranch($p,(string)$key);
}
function ayooSoIsMaster(PDO $p,int $product):bool {
    if(!ayooSoReady($p))return false;$q=$p->prepare('SELECT 1 FROM ayoo_so_products WHERE product_id=?');$q->execute([$product]);return (bool)$q->fetchColumn();
}
function ayooSoOwnerSql(PDO $p,string $alias='v'):string {
    if(!preg_match('/^[a-z][a-z0-9_]*$/D',$alias))throw new LogicException('Invalid vendor alias.');
    return ayooSoReady($p)?"NOT EXISTS(SELECT 1 FROM ayoo_so_brands so WHERE so.catalog_vendor_id=$alias.id)":'1=1';
}
function ayooSoIsCatalogVendor(PDO $p,int $vendor):bool {
    if(!ayooSoReady($p))return false;$q=$p->prepare('SELECT 1 FROM ayoo_so_brands WHERE catalog_vendor_id=?');$q->execute([$vendor]);return (bool)$q->fetchColumn();
}
function ayooSoOwner(PDO $p,string $brand):int {
    if(!$p->inTransaction())throw new LogicException('Catalog owner creation requires a transaction.');
    $q=$p->prepare('SELECT catalog_vendor_id FROM ayoo_so_brands WHERE brand_slug=? FOR UPDATE');$q->execute([$brand]);$v=$q->fetchColumn();if($v===false)throw new OutOfBoundsException('Brand not found.');if($v)return (int)$v;
    $b=ayooSoBrand($p,$brand);$p->prepare("INSERT INTO users(role,name,password_hash,status) VALUES('vendor','AYOO Brand Catalog Service',?,'active')")->execute([password_hash(bin2hex(random_bytes(48)),PASSWORD_DEFAULT)]);$uid=(int)$p->lastInsertId();
    $p->prepare("INSERT INTO vendors(user_id,business_name,business_type,address,is_open) VALUES(?,?,?,'Internal catalog; not a pickup store',0)")->execute([$uid,'AYOO Catalog · '.$b['display_name'],$b['service_kind']]);$v=(int)$p->lastInsertId();
    $p->prepare('INSERT INTO vendor_profiles(vendor_id,subtitle) VALUES(?,?)')->execute([$v,'Central brand catalog — Admin only']);$p->prepare('UPDATE ayoo_so_brands SET catalog_vendor_id=? WHERE brand_slug=?')->execute([$v,$brand]);return $v;
}
function ayooSoAssignments(PDO $p,string $branch):array {
    $q=$p->prepare("SELECT a.*,m.product_id,m.category_id,m.stable_key,m.price_known master_price_known,m.review_required,c.name category_name,c.active category_active,p.name,p.description,p.image_url,p.price,p.base_price_minor,p.publication_status,p.catalog_version,p.product_type,p.is_available master_available,p.service_type,p.sale_unit,p.quantity_step,p.max_order_quantity,p.regulatory_status,p.pabili_price_mode,p.created_at product_created_at,p.updated_at product_updated_at,
      (SELECT MIN(v.price_minor) FROM product_variants v WHERE v.product_id=p.id AND v.status='active') from_price_minor,
      (SELECT COUNT(*) FROM product_variants v WHERE v.product_id=p.id AND v.status<>'archived') variant_count,
      (SELECT COUNT(*) FROM product_modifier_groups g WHERE g.product_id=p.id AND g.status='active') modifier_count,
      (SELECT COUNT(*) FROM product_modifier_groups g WHERE g.product_id=p.id AND g.status='active' AND g.is_required=1) required_modifier_count
      FROM ayoo_so_assignments a JOIN ayoo_so_products m ON m.id=a.master_id JOIN ayoo_so_categories c ON c.id=m.category_id JOIN products p ON p.id=m.product_id WHERE a.branch_key=? ORDER BY c.sort_order,m.sort_order,p.name");$q->execute([$branch]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function ayooSoVariantKey(array $v):string {
    $values=[];foreach($v['values']??[] as $value)$values[]=[$value['attribute'],$value['value']];usort($values,fn($a,$b)=>strcmp(json_encode($a),json_encode($b)));return hash('sha256',json_encode($values?:[['title',$v['title']??'']],JSON_UNESCAPED_UNICODE));
}
function ayooSoOptionKey(string $group,string $option):string {return hash('sha256',json_encode([$group,$option],JSON_UNESCAPED_UNICODE));}
function ayooSoMasterChanged(PDO $p,int $product):void {
    if(!ayooSoIsMaster($p,$product))return;
    $q=$p->prepare('SELECT m.id,m.brand_slug,p.category,p.price,p.catalog_version,p.image_url FROM ayoo_so_products m JOIN products p ON p.id=m.product_id WHERE m.product_id=?');$q->execute([$product]);$m=$q->fetch(PDO::FETCH_ASSOC);$category=ayooSoCategory($p,$m['brand_slug'],$m['category']??'');
    $p->prepare('UPDATE ayoo_so_products SET category_id=?,price_known=? WHERE id=?')->execute([$category,(float)$m['price']>0?1:0,$m['id']]);$revision=ayooSoRevision($p);
    $p->prepare('UPDATE ayoo_so_assignments SET revision=? WHERE master_id=?')->execute([$revision,$m['id']]);
    $p->prepare('UPDATE ayoo_pabili_catalog_stores ps JOIN ayoo_so_branches b ON b.branch_key=ps.branch_key JOIN ayoo_so_assignments a ON a.branch_key=b.branch_key SET ps.revision=ps.revision+1 WHERE a.master_id=?')->execute([$m['id']]);
    $p->prepare('INSERT INTO ayoo_brand_directory_audit(actor_id,action,branch_key,details_json) VALUES(?,?,NULL,?)')->execute([!empty($_SESSION['vendor_admin_id'])?(int)$_SESSION['vendor_admin_id']:null,'organizer.master.changed',json_encode(['brand'=>$m['brand_slug'],'master_id'=>(int)$m['id'],'product_id'=>$product,'catalog_version'=>(int)$m['catalog_version'],'image_url'=>$m['image_url'],'assignment_revision'=>$revision],JSON_THROW_ON_ERROR)]);
}
/** Existing full catalog editor can add products directly to the internal catalog owner. */
function ayooSoProductSaved(PDO $p,int $product,int $vendor):void {
    if(!ayooSoReady($p))return;
    $q=$p->prepare('SELECT brand_slug FROM ayoo_so_brands WHERE catalog_vendor_id=?');$q->execute([$vendor]);$brand=$q->fetchColumn();if($brand===false)return;
    if(!ayooSoIsMaster($p,$product)){
        $q=$p->prepare('SELECT category,price FROM products WHERE id=? AND vendor_id=?');$q->execute([$product,$vendor]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)throw new LogicException('Saved catalog product not found.');
        $p->prepare('INSERT INTO ayoo_so_products(brand_slug,category_id,product_id,stable_key,price_known) VALUES(?,?,?,?,?)')->execute([$brand,ayooSoCategory($p,(string)$brand,$r['category']??''),$product,'product-'.$product,(float)$r['price']>0?1:0]);
    }ayooSoMasterChanged($p,$product);
}
/** Runs inside the existing reviewed fulfillment-switch transaction. */
function ayooSoFulfillmentChanged(PDO $p,int $vendor,string $model,int $actor):void {
    if(!ayooSoReady($p))return;
    $q=$p->prepare('SELECT branch_key,model FROM ayoo_so_branches WHERE vendor_id=? FOR UPDATE');$q->execute([$vendor]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row||$row['model']===$model)return;
    $p->prepare("UPDATE ayoo_so_branches SET model=?,status='inactive',revision=? WHERE branch_key=?")->execute([$model,ayooSoRevision($p),$row['branch_key']]);
    $p->prepare('UPDATE ayoo_pabili_catalog_stores SET checkout_enabled=0,revision=revision+1 WHERE branch_key=?')->execute([$row['branch_key']]);
    $p->prepare('INSERT INTO ayoo_brand_directory_audit(actor_id,action,branch_key,details_json) VALUES(?,?,?,?)')->execute([$actor,'organizer.model.changed',$row['branch_key'],json_encode(['previous'=>$row['model'],'model'=>$model,'requires_branch_review'=>true],JSON_THROW_ON_ERROR)]);
}
/** Preserve inherited and legacy image files while any catalog still references them. */
function ayooSoImageCanRetire(PDO $p,string $path,int $product,?int $variant=null):bool {
    if(!preg_match('~^/uploads/vendor-products/(?:variants/)?[a-zA-Z0-9_-]+\.webp$~D',$path)||ayooSoIsMaster($p,$product))return false;
    try{
    $q=$p->prepare('SELECT 1 FROM products WHERE image_url=? AND id<>? LIMIT 1');$q->execute([$path,$product]);if($q->fetchColumn())return false;
    $q=$p->prepare('SELECT 1 FROM product_variants WHERE image_url=? AND id<>? LIMIT 1');$q->execute([$path,$variant??0]);if($q->fetchColumn())return false;
    $q=$p->prepare('SELECT 1 FROM product_media WHERE media_url=? LIMIT 1');$q->execute([$path]);return !$q->fetchColumn();
    }catch(PDOException $e){return false;}
}
