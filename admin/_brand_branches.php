<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_brand_branches.php';
function ayooBrandAudit(PDO $pdo,int $actor,string $action,?string $branch,array $details=[]): void {
    $pdo->prepare('INSERT INTO ayoo_brand_directory_audit(actor_id,action,branch_key,details_json) VALUES(?,?,?,?)')
        ->execute([$actor,$action,$branch,json_encode($details,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
    adminAudit($pdo,$actor,$action,'food_branch',null,['branch_key'=>$branch]+$details);
}
function ayooBrandText(string $key,int $max=600): string {
    $v=trim((string)($_POST[$key]??''));if(mb_strlen($v)>$max)throw new RuntimeException('A field is too long.');return $v;
}
function ayooBrandSyncMenu(PDO $pdo,array $branch,?string $onlyProduct=null): void {
    if(function_exists('ayooSoBranch')&&ayooSoReady($pdo)&&ayooSoBranch($pdo,(string)$branch['branch_key']))throw new RuntimeException('Use Store Organizer for this branch’s shared catalog.');
    $vendorId=(int)$branch['vendor_id'];if(!$vendorId)return;
    $q=$pdo->prepare('SELECT * FROM ayoo_food_branch_menu_drafts WHERE branch_key=?'.($onlyProduct!==null?' AND product_name=?':''));$q->execute($onlyProduct!==null?[$branch['branch_key'],$onlyProduct]:[$branch['branch_key']]);
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $menu) {
        $map=$pdo->prepare('SELECT product_id FROM ayoo_brand_menu_products WHERE branch_key=? AND product_name=?');$map->execute([$branch['branch_key'],$menu['product_name']]);$id=(int)$map->fetchColumn();
        $publish=$branch['approval_status']==='approved'&&(int)$menu['is_orderable']===1&&$menu['price_status']==='confirmed'&&(float)$menu['price_php']>0&&$menu['price_checked_at']&&trim((string)$menu['price_source'])!=='';
        if(!$id&&!$publish)continue;
        if(!$id) {
            $pdo->prepare("INSERT INTO products(vendor_id,name,category,price,base_price_minor,is_available,publication_status,service_type,product_type) VALUES(?,?,?,?,?,?,?,'food','simple')")
                ->execute([$vendorId,$menu['product_name'],$menu['category_name'],$menu['price_php'],(int)round((float)$menu['price_php']*100),1,'published']);
            $id=(int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO ayoo_brand_menu_products(branch_key,product_name,product_id) VALUES(?,?,?)')->execute([$branch['branch_key'],$menu['product_name'],$id]);
            if(!empty($menu['image_path']))$pdo->prepare('UPDATE products SET image_url=? WHERE id=? AND vendor_id=?')->execute([$menu['image_path'],$id,$vendorId]);
        } else {
            $p=$pdo->prepare('SELECT vendor_id,product_type FROM products WHERE id=? FOR UPDATE');$p->execute([$id]);$product=$p->fetch(PDO::FETCH_ASSOC);
            if(!$product||(int)$product['vendor_id']!==$vendorId)throw new RuntimeException('The mapped product belongs to another branch.');
            if($branch['approval_status']!=='approved') {
                $pdo->prepare("UPDATE products SET is_available=0,publication_status='draft',catalog_version=catalog_version+1 WHERE id=? AND vendor_id=?")->execute([$id,$vendorId]);
                continue;
            }
            if($product['product_type']!=='simple') {
                if($onlyProduct!==null)throw new RuntimeException('Use the existing vendor catalog editor for variants, add-ons and combos.');
                continue;
            }
            $pdo->prepare('UPDATE products SET category=?,price=?,base_price_minor=?,promo_price=NULL,is_available=?,publication_status=?,catalog_version=catalog_version+1 WHERE id=? AND vendor_id=?')
                ->execute([$menu['category_name'],$menu['price_php']??0,(int)round((float)$menu['price_php']*100),$publish?1:0,$publish?'published':'draft',$id,$vendorId]);
        }
        if(!empty($menu['image_path']))$pdo->prepare('UPDATE products SET image_url=? WHERE id=? AND vendor_id=?')->execute([$menu['image_path'],$id,$vendorId]);
        $exists=$pdo->prepare('SELECT 1 FROM vendor_product_categories WHERE vendor_id=? AND name=?');$exists->execute([$vendorId,$menu['category_name']]);
        if(!$exists->fetchColumn())$pdo->prepare('INSERT INTO vendor_product_categories(vendor_id,name) VALUES(?,?)')->execute([$vendorId,$menu['category_name']]);
    }
}
function ayooBrandAdminAction(PDO $pdo,array $admin): void {
    if(!adminHasPermission('vendors.manage',$admin))throw new RuntimeException('Vendor management permission is required.');
    $actor=(int)$admin['id'];$action=ayooBrandText('action',30);$key=ayooBrandText('branch_key',100);
    $window=$_SESSION['brand_actions']??['at'=>time(),'count'=>0];if(time()-(int)$window['at']>60)$window=['at'=>time(),'count'=>0];
    if($window['count']>=30)throw new RuntimeException('Please wait a minute before making more changes.');$window['count']++;$_SESSION['brand_actions']=$window;
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT r.*,c.brand_slug,c.branch_name,c.address_text,c.latitude,c.longitude,b.display_name FROM ayoo_brand_branch_reviews r JOIN ayoo_food_branch_candidates c ON c.branch_key=r.branch_key JOIN ayoo_food_brands b ON b.slug=c.brand_slug WHERE r.branch_key=? FOR UPDATE');$q->execute([$key]);$r=$q->fetch(PDO::FETCH_ASSOC);
        if(!$r)throw new RuntimeException('Branch not found.');
        $beforeReview=$r;
        if((int)($_POST['revision']??0)!==(int)$r['revision'])throw new RuntimeException('This branch changed in another window. Reload and try again.');
        if($action==='save_closure') {
            if(!ayooBrandClosuresReady($pdo))throw new RuntimeException('Apply SQL 006 first.');
            $before=ayooBrandTemporaryClosure($pdo,$key);
            if(isset($_POST['clear_closure']))$pdo->prepare('DELETE FROM ayoo_brand_temporary_closures WHERE branch_key=?')->execute([$key]);
            else {
                $reason=ayooBrandText('closure_reason',500);$raw=ayooBrandText('closed_until',16);
                $until=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,new DateTimeZone('Asia/Manila'));
                $now=new DateTimeImmutable('now',new DateTimeZone('Asia/Manila'));
                if(!$reason||!$until||$until->format('Y-m-d\TH:i')!==$raw||$until<=$now||$until>$now->modify('+31 days'))throw new RuntimeException('Enter a reason and a future closure end within 31 days, in Philippine time.');
                $pdo->prepare('INSERT INTO ayoo_brand_temporary_closures(branch_key,closed_until_utc,reason,updated_by) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE closed_until_utc=VALUES(closed_until_utc),reason=VALUES(reason),updated_by=VALUES(updated_by)')->execute([$key,$until->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),$reason,$actor]);
            }
            ayooBrandAudit($pdo,$actor,'branch.temporary_closure',$key,['before'=>$before,'after'=>ayooBrandTemporaryClosure($pdo,$key)]);
        } elseif($action==='create_draft') {
            if($r['vendor_id'])throw new RuntimeException('This branch already has a vendor record.');
            $pdo->prepare("INSERT INTO users(role,name,password_hash,status) VALUES('vendor',?,?,'pending')")->execute(['Unassigned branch account',password_hash(bin2hex(random_bytes(48)),PASSWORD_DEFAULT)]);$userId=(int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO vendors(user_id,business_name,business_type,address,latitude,longitude,is_open,fulfillment_mode) VALUES(?,?,'food',?,?,?,0,'partner_vendor')")->execute([$userId,$r['display_name'].' · '.$r['branch_name'],$r['address_text'],$r['latitude'],$r['longitude']]);
            $vendorId=(int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO vendor_profiles(vendor_id) VALUES(?)')->execute([$vendorId]);
            $pdo->prepare('UPDATE ayoo_brand_branch_reviews SET vendor_id=? WHERE branch_key=?')->execute([$vendorId,$key]);
            $pdo->prepare('UPDATE ayoo_food_branch_candidates SET linked_vendor_id=? WHERE branch_key=?')->execute([$vendorId,$key]);
            $pdo->prepare('INSERT INTO ayoo_food_brand_vendor_links(vendor_id,brand_slug,branch_key) VALUES(?,?,?)')->execute([$vendorId,$r['brand_slug'],$key]);
            ayooBrandAudit($pdo,$actor,'branch.draft_created',$key,['vendor_id'=>$vendorId,'account_status'=>'pending']);
        } elseif($action==='save_branch') {
            $vendorId=(int)($_POST['vendor_id']??0);$city=(int)($_POST['service_city_id']??0);$lat=$_POST['latitude']??null;$lng=$_POST['longitude']??null;
            $approved=isset($_POST['approve']);$pin=isset($_POST['pin_verified']);
            $address=ayooBrandText('address_text');$name=ayooBrandText('branch_name',140);$source=ayooBrandText('menu_source');$consent=ayooBrandText('permission_note',1000);
            $radius=filter_var($_POST['max_route_km']??null,FILTER_VALIDATE_FLOAT);$open=ayooBrandText('opening_time',5);$close=ayooBrandText('closing_time',5);
            if(!$name||!$address||$radius===false||$radius<=0||$radius>50)throw new RuntimeException('Complete branch name, address and delivery radius (up to 50 km).');
            if(($lat!==''||$lng!=='')&&!ayooBrandPoint($lat,$lng))throw new RuntimeException('Enter a valid pickup pin.');
            if($pin&&!ayooBrandPoint($lat,$lng))throw new RuntimeException('Verify the exact pickup pin first.');
            if(($r['vendor_id']??0)&&$vendorId!==(int)$r['vendor_id'])throw new RuntimeException('An existing branch vendor cannot be replaced. Keep its order history intact.');
            $v=null;
            if($vendorId) {
                $vQ=$pdo->prepare('SELECT v.id,v.user_id,v.fulfillment_mode,u.status FROM vendors v JOIN users u ON u.id=v.user_id WHERE v.id=? FOR UPDATE');$vQ->execute([$vendorId]);$v=$vQ->fetch(PDO::FETCH_ASSOC);
                if(!$v||$v['fulfillment_mode']!=='partner_vendor')throw new RuntimeException('Choose an authorized vendor using Model 1. Model 2 remains separate.');
                $other=$pdo->prepare('SELECT branch_key FROM ayoo_food_brand_vendor_links WHERE vendor_id=?');$other->execute([$vendorId]);$otherKey=$other->fetchColumn();if($otherKey&&$otherKey!==$key)throw new RuntimeException('This vendor is already mapped to another branch.');
                if(!isset($_POST['confirm_vendor_identity']))throw new RuntimeException('Confirm that the selected vendor belongs to this exact branch.');
                if(!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$open)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$close))throw new RuntimeException('Enter verified opening and closing times. Equal times mean 24 hours.');
            }
            $testRow=['service_city_id'=>$city,'latitude'=>$lat,'longitude'=>$lng];
            if($approved&&(!$v||$v['status']!=='active'||!$pin||!$source||!$consent||!ayooBrandCity($pdo,$testRow,(float)$lat,(float)$lng)))throw new RuntimeException('Approval needs an active authorized vendor account, verified pickup pin, active service city, menu source and recorded authority.');
            if(isset($_POST['operating_control'])&&isset($_POST['store_enabled'])&&!$approved)throw new RuntimeException('Complete branch approval before enabling scheduled orders.');
            $pdo->prepare('UPDATE ayoo_food_branch_candidates SET branch_name=?,address_text=?,latitude=?,longitude=?,location_status=?,review_status=?,linked_vendor_id=?,allow_public_display=? WHERE branch_key=?')->execute([$name,$address,$lat===''?null:$lat,$lng===''?null:$lng,$pin?'pin_verified':'needs_pin_verification',$approved?'approved':'candidate',$vendorId?:null,$approved?1:0,$key]);
            $pdo->prepare('UPDATE ayoo_brand_branch_reviews SET vendor_id=?,service_city_id=?,approval_status=?,max_route_km=?,menu_source=?,permission_note=?,reviewed_by=?,reviewed_at=NOW() WHERE branch_key=?')->execute([$vendorId?:null,$city?:null,$approved?'approved':'draft',$radius,$source,$consent,$actor,$key]);
            if($vendorId) {
                $pdo->prepare('INSERT INTO ayoo_food_brand_vendor_links(vendor_id,brand_slug,branch_key) VALUES(?,?,?) ON DUPLICATE KEY UPDATE branch_key=VALUES(branch_key),brand_slug=VALUES(brand_slug)')->execute([$vendorId,$r['brand_slug'],$key]);
                $pdo->prepare('UPDATE vendors SET business_name=?,address=?,latitude=?,longitude=? WHERE id=?')->execute([$r['display_name'].' · '.$name,$address,$lat===''?null:$lat,$lng===''?null:$lng,$vendorId]);
                $pdo->prepare('INSERT INTO vendor_profiles(vendor_id,opening_time,closing_time) VALUES(?,?,?) ON DUPLICATE KEY UPDATE opening_time=VALUES(opening_time),closing_time=VALUES(closing_time)')->execute([$vendorId,$open,$close]);
                if(isset($_POST['operating_control']))$pdo->prepare('UPDATE vendors SET is_open=? WHERE id=?')->execute([isset($_POST['store_enabled'])?1:0,$vendorId]);
            }
            if(isset($_POST['hours'])&&is_array($_POST['hours']))ayooBrandSaveWeek($pdo,$key,$_POST['hours'],$actor);
            $r['vendor_id']=$vendorId;$r['approval_status']=$approved?'approved':'draft';
            if($beforeReview['approval_status']!==$r['approval_status'])ayooBrandSyncMenu($pdo,$r);
            ayooBrandAudit($pdo,$actor,'branch.review_saved',$key,['before'=>$beforeReview,'approved'=>$approved,'vendor_id'=>$vendorId,'address'=>$address,'latitude'=>$lat,'longitude'=>$lng,'store_enabled'=>isset($_POST['operating_control'])?isset($_POST['store_enabled']):null]);
        } elseif($action==='save_price') {
            if(!adminHasPermission('products.manage',$admin))throw new RuntimeException('Product management permission is required to change prices.');
            $product=ayooBrandText('product_name',180);$category=ayooBrandText('category_name',100);$source=ayooBrandText('price_source');
            $price=filter_var($_POST['price_php']??null,FILTER_VALIDATE_FLOAT);$confirmed=isset($_POST['confirmed']);$orderable=isset($_POST['is_orderable']);
            if(!$product||!$category)throw new RuntimeException('Product and category are required.');
            if($price!==false&&(!is_finite($price)||$price<=0||$price>100000))throw new RuntimeException('Enter a positive price up to PHP 100,000.');
            if(($confirmed||$orderable)&&($price===false||$price<=0||$price>100000||!$source))throw new RuntimeException('Confirm a positive branch price and record its source.');
            if($orderable&&!$confirmed)throw new RuntimeException('Confirm the price before making this item orderable.');
            $old=$pdo->prepare('SELECT * FROM ayoo_food_branch_menu_drafts WHERE branch_key=? AND product_name=?');$old->execute([$key,$product]);$before=$old->fetch(PDO::FETCH_ASSOC);
            $existingProduct=(int)($_POST['existing_product_id']??0);
            if($existingProduct) {
                $p=$pdo->prepare('SELECT vendor_id,name,product_type FROM products WHERE id=? FOR UPDATE');$p->execute([$existingProduct]);$existing=$p->fetch(PDO::FETCH_ASSOC);
                if(!$existing||(int)$existing['vendor_id']!==(int)$r['vendor_id']||$existing['name']!==$product||$existing['product_type']!=='simple')throw new RuntimeException('Select a simple product from this exact branch, using its existing product name. Edit variants in the vendor catalog.');
                $map=$pdo->prepare('SELECT product_id FROM ayoo_brand_menu_products WHERE branch_key=? AND product_name=?');$map->execute([$key,$product]);$mapped=(int)$map->fetchColumn();
                if($mapped&&$mapped!==$existingProduct)throw new RuntimeException('This menu slot is already linked to a different product.');
                if(!$mapped)$pdo->prepare('INSERT INTO ayoo_brand_menu_products(branch_key,product_name,product_id) VALUES(?,?,?)')->execute([$key,$product,$existingProduct]);
            }
            $pdo->prepare('INSERT INTO ayoo_food_branch_menu_drafts(branch_key,product_name,category_name,price_php,price_status,price_source,price_checked_at,is_orderable) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE category_name=VALUES(category_name),price_php=VALUES(price_php),price_status=VALUES(price_status),price_source=VALUES(price_source),price_checked_at=VALUES(price_checked_at),is_orderable=VALUES(is_orderable)')
                ->execute([$key,$product,$category,$price===false?null:round($price,2),$confirmed?'confirmed':'needs_confirmation',$source,$confirmed?date('Y-m-d H:i:s'):null,$orderable?1:0]);
            ayooBrandSyncMenu($pdo,$r,$product);ayooBrandAudit($pdo,$actor,'branch.price_saved',$key,['product'=>$product,'before'=>$before,'price'=>$price,'source'=>$source,'orderable'=>$orderable]);
        } else throw new RuntimeException('Unsupported action.');
        // Brand logo follows explicit branch links, including links created after upload.
        $pdo->prepare('UPDATE vendors v JOIN ayoo_food_brand_vendor_links l ON l.vendor_id=v.id JOIN ayoo_food_brands b ON b.slug=l.brand_slug JOIN ayoo_brand_branch_reviews r ON r.vendor_id=v.id AND r.branch_key=l.branch_key SET v.logo_path=b.logo_path WHERE r.branch_key=? AND b.logo_path IS NOT NULL')->execute([$key]);
        $pdo->prepare('UPDATE ayoo_brand_branch_reviews SET revision=revision+1 WHERE branch_key=?')->execute([$key]);$pdo->commit();
    } catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
