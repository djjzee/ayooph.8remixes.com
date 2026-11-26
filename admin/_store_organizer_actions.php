<?php
declare(strict_types=1);
require_once __DIR__.'/_store_organizer.php';
require_once __DIR__.'/_store_organizer_smart_branch.php';
require_once __DIR__.'/_store_organizer_migrate.php';
require_once __DIR__.'/_store_organizer_images.php';
require_once __DIR__.'/_store_organizer_official_menu.php';
require_once __DIR__.'/_store_organizer_workspace.php';
require_once dirname(__DIR__).'/api/v1/_store_organizer_branch_catalog.php';

function ayooSoAdminAction(PDO $p,array $admin,array $in):?string {
    if(!adminHasPermission('vendors.manage',$admin))throw new RuntimeException('Store management permission required.');
    if(!ayooSoReady($p))throw new RuntimeException('Apply the ordered Store Organizer migrations first.');
    $action=ayooSoText($in,'action',40,true);$actor=(int)$admin['id'];$brand=ayooSoText($in,'brand',80);
    if(in_array($action,['master_create','category_save','bulk_preview','consolidate','review_resolve','branch_product_save','master_order','product_image_upload','product_image_pick','photo_catalog_import','photo_draft_create','branch_price_save'],true)&&!adminHasPermission('products.manage',$admin))throw new RuntimeException('Product management permission required.');
    $rate=$_SESSION['organizer_actions']??['at'=>time(),'count'=>0];if(time()-$rate['at']>60)$rate=['at'=>time(),'count'=>0];if($rate['count']>=40)throw new RuntimeException('Please wait a minute before making more changes.');$rate['count']++;$_SESSION['organizer_actions']=$rate;
    if($action==='store_visibility'){
        require_once dirname(__DIR__).'/api/v1/_pabili_catalog.php';
        if(!ayooPcVisibilityReady($p))throw new RuntimeException('Apply 20261126_organizer_visibility.sql first.');
        $scope=$in['visibility_scope']??'';$key=$in['visibility_key']??'';$visible=$in['visibility_value']??'';
        if(!in_array($scope,['brand','city','branch'],true)||!is_string($key)||!in_array($visible,['0','1'],true))throw new RuntimeException('Invalid visibility selection.');
        ayooSoAtomic($p,function()use($p,$brand,$scope,$key,$visible,$actor){
            $q=$p->prepare('SELECT brand_slug FROM ayoo_so_brands WHERE brand_slug=? FOR UPDATE');$q->execute([$brand]);if(!$q->fetchColumn())throw new RuntimeException('Brand not found.');
            if($scope==='brand'){if($key!=='*')throw new RuntimeException('Invalid brand scope.');}
            else{
                $valid=false;foreach(ayooSoBranches($p,$brand) as $r){if($r['model']!=='smart_pabili')continue;if(($scope==='branch'&&$r['branch_key']===$key)||($scope==='city'&&ayooPcVisibilityCity((string)$r['city'])===$key)){$valid=true;break;}}
                if(!$valid)throw new RuntimeException('Select a Smart Pabili city or branch in this brand.');
            }
            if($visible==='1')$p->prepare('DELETE FROM ayoo_so_visibility WHERE brand_slug=? AND scope_kind=? AND scope_key=?')->execute([$brand,$scope,$key]);
            else $p->prepare('INSERT INTO ayoo_so_visibility(brand_slug,scope_kind,scope_key,updated_by) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE updated_by=VALUES(updated_by),updated_at=CURRENT_TIMESTAMP')->execute([$brand,$scope,$key,$actor]);
            ayooBrandAudit($p,$actor,'organizer.visibility_changed',$scope==='branch'?$key:null,['brand'=>$brand,'scope'=>$scope,'scope_key'=>$key,'visible'=>$visible==='1']);
        });return null;
    }
    if(str_starts_with($action,'workspace_')){ayooSoWorkspaceAction($p,$admin,$in,$brand,$action);return null;}
    if($action==='bulk_preview')return ayooSoStage($p,$actor,'bulk_products',$brand,ayooSoBulkPreview($p,$brand,$in));
    if($action==='batch_apply'){$batch=ayooSoBatch($p,ayooSoText($in,'batch',48,true),$actor);if($batch['kind']!=='bulk_products')throw new RuntimeException('CSV imports have been retired.');if(!adminHasPermission('products.manage',$admin))throw new RuntimeException('Product management permission required.');ayooSoApplyBatch($p,$batch['id'],$actor);return $batch['id'];}
    if($action==='asset_upload'){ayooSoUpload($p,$actor,$brand,$in);return null;}
    if($action==='product_image_upload'){$_SESSION['organizer_photo_result']=ayooSoProductPhotoUpload($p,$brand,$in,$actor);return null;}
    if($action==='product_image_pick'){
        $path=ayooSoAtomic($p,function()use($p,$brand,$in,$actor){$row=ayooSoPhotoRow($p,$brand,(int)($in['image_id']??0));ayooSoSetProductPhoto($p,$brand,(int)($in['master_id']??0),(int)($in['catalog_version']??0),$row['image_path'],$actor);return $row['image_path'];});$_SESSION['organizer_photo_result']=['image_url'=>'/'.$path,'catalog_version'=>(int)($in['catalog_version']??0)+1];return null;
    }
    if($action==='photo_catalog_import'){$_SESSION['organizer_photo_import']=ayooSoImportPhotoCatalog($p,$brand,$actor);return null;}
    if($action==='photo_draft_create'){
        ayooSoAtomic($p,function()use($p,$brand,$in,$actor){$row=ayooSoPhotoRow($p,$brand,(int)($in['image_id']??0));$r=ayooSoPhotoDraft($p,$brand,$row,$actor,ayooSoText($in,'name',180,true),ayooSoText($in,'category',100,true));ayooBrandAudit($p,$actor,'organizer.photo.draft_created',null,['brand'=>$brand,'image_id'=>$row['id'],'result'=>$r]);});return null;
    }
    if($action==='branch_price_save'){
        ayooSoAtomic($p,function()use($p,$brand,$in,$actor){$key=ayooSoText($in,'pricing_branch',100,true);$q=$p->prepare('SELECT a.*,m.product_id FROM ayoo_so_assignments a JOIN ayoo_so_products m ON m.id=a.master_id WHERE a.id=? AND a.branch_key=? AND a.brand_slug=? FOR UPDATE');$q->execute([(int)($in['assignment_id']??0),$key,$brand]);$a=$q->fetch(PDO::FETCH_ASSOC);if(!$a)throw new OutOfBoundsException('Select this product in its actual branch.');$detail=ayooCatalogDetail($p,(int)$a['product_id'],null,false);if($detail['product']['has_variants'])throw new InvalidArgumentException('Edit this product SKU prices in the branch catalog.');if(trim((string)($in['price']??''))==='')throw new InvalidArgumentException('Enter this branch price.');ayooSoSaveBranchProduct($p,$key,(int)$a['id'],['revision'=>$in['revision']??0,'price'=>$in['price'],'availability'=>$a['availability']],$actor);});return null;
    }
    if($action==='consolidate'){$_SESSION['organizer_consolidation']=ayooSoConsolidate($p,$brand,$actor);return null;}
    if($action==='model_switch'){
        $branch=ayooSoBranch($p,ayooSoText($in,'branch_key',100,true));if(!$branch||$branch['brand_slug']!==$brand||!$branch['vendor_id'])throw new InvalidArgumentException('Prepare and verify the actual branch account first.');
        ayooSpSwitch($p,(int)$branch['vendor_id'],$actor,ayooSoEnum($in,'model',['partner_vendor','smart_pabili']),ayooSoText($in,'reason',500,true),ayooSoText($in,'previous_mode',40,true));return null;
    }
    if($action==='prepare_branch'){
        require_once __DIR__.'/_pabili_catalog.php';
        ayooSoAtomic($p,function()use($p,$in,$brand,$actor){$branch=ayooSoBranch($p,ayooSoText($in,'branch_key',100,true));if(!$branch||$branch['brand_slug']!==$brand||$branch['model']!=='smart_pabili')throw new InvalidArgumentException('Choose an Admin-managed Smart Pabili branch.');if($branch['vendor_id'])return;
            if(!ayooBrandPoint($branch['latitude'],$branch['longitude']))throw new InvalidArgumentException('Save the actual pickup pin first.');$kind=$branch['service_kind'];if(!in_array($kind,['food','mart','pharmacy','other'],true))throw new InvalidArgumentException('Choose a supported store service type first.');
            $p->prepare('INSERT IGNORE INTO ayoo_pabili_catalog_stores(branch_key,category) VALUES(?,?)')->execute([$branch['branch_key'],$kind]);$q=$p->prepare('SELECT vendor_id FROM ayoo_pabili_catalog_stores WHERE branch_key=? FOR UPDATE');$q->execute([$branch['branch_key']]);$existing=$q->fetchColumn();$row=null;foreach(ayooPcRows($p) as $r)if($r['branch_key']===$branch['branch_key'])$row=$r;if(!$row)throw new RuntimeException('Branch purchasing record not found.');$vendor=ayooPcSyncBridge($p,$row,$actor);if(!$existing)$p->prepare('UPDATE vendors SET is_open=0 WHERE id=?')->execute([$vendor]);
        });return null;
    }
    ayooSoAtomic($p,function()use($p,$admin,$in,$action,$actor,$brand){
        if($action==='type_save'){
            $id=(int)($in['type_id']??0);$key=ayooSoIdentifier(ayooSoText($in,'type_key',80,true));$name=ayooSoText($in,'name',100,true);$kind=ayooSoEnum($in,'service_kind',['food','mart','pharmacy','other']);$sort=filter_var($in['sort_order']??0,FILTER_VALIDATE_INT);if($sort===false||abs($sort)>100000)throw new InvalidArgumentException('Invalid sort order.');
            if($id){$q=$p->prepare('SELECT revision,type_key,service_kind FROM ayoo_so_store_types WHERE id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch(PDO::FETCH_ASSOC);if(!$old||(int)$old['revision']!==(int)($in['revision']??0))throw new RuntimeException('Store type changed. Reload first.');if($old['type_key']!==$key)throw new InvalidArgumentException('Stable identifiers cannot be renamed.');if($old['service_kind']!==$kind)throw new InvalidArgumentException('Existing service kind cannot be changed; create a different type.');$p->prepare('UPDATE ayoo_so_store_types SET name=?,active=?,sort_order=?,revision=revision+1 WHERE id=?')->execute([$name,!empty($in['active'])?1:0,$sort,$id]);}
            else $p->prepare('INSERT INTO ayoo_so_store_types(type_key,name,service_kind,active,sort_order) VALUES(?,?,?,?,?)')->execute([$key,$name,$kind,!empty($in['active'])?1:0,$sort]);
        }elseif($action==='brand_create'){
            ayooSoIdentifier($brand);$name=ayooSoText($in,'name',160,true);$type=(int)($in['type_id']??0);$q=$p->prepare('SELECT id FROM ayoo_so_store_types WHERE id=?');$q->execute([$type]);if(!$q->fetchColumn())throw new InvalidArgumentException('Choose a store type.');
            $q=$p->prepare('SELECT slug FROM ayoo_food_brands WHERE slug=? OR display_name=? FOR UPDATE');$q->execute([$brand,$name]);if($q->fetchColumn())throw new InvalidArgumentException('This brand already exists. Open its existing record.');
            $p->prepare("INSERT INTO ayoo_food_brands(slug,display_name,primary_cuisine) VALUES(?,?,'')")->execute([$brand,$name]);$p->prepare("INSERT INTO ayoo_so_brands(brand_slug,type_id,status) VALUES(?,?,'active')")->execute([$brand,$type]);
        }else{
            $q=$p->prepare('SELECT * FROM ayoo_so_brands WHERE brand_slug=? FOR UPDATE');$q->execute([$brand]);$b=$q->fetch(PDO::FETCH_ASSOC);if(!$b)throw new OutOfBoundsException('Brand not found.');
            if($action==='asset_inherit'){
                $key=ayooSoText($in,'branch_key',100,true);$kind=ayooSoEnum($in,'kind',['logo','banner','wide_banner']);$q=$p->prepare('SELECT * FROM ayoo_so_branches WHERE branch_key=? AND brand_slug=? FOR UPDATE');$q->execute([$key,$brand]);$branch=$q->fetch(PDO::FETCH_ASSOC);if(!$branch||(int)$branch['revision']!==(int)($in['revision']??0))throw new RuntimeException('Branch changed. Reload before restoring its brand image.');
                $field=$kind==='wide_banner'?'poster_path':$kind.'_path';$old=$branch['logo_path'];$inherited=null;
                if($kind==='logo'){$p->prepare('UPDATE ayoo_so_branches SET logo_path=NULL WHERE branch_key=?')->execute([$key]);$q=$p->prepare('SELECT logo_path FROM ayoo_food_brands WHERE slug=?');$q->execute([$brand]);$inherited=$q->fetchColumn()?:null;}
                else{if(!ayooPcMediaReady($p))throw new RuntimeException('Apply branding SQL 008 first.');$q=$p->prepare("SELECT $field FROM ayoo_pabili_branch_media WHERE branch_key=?");$q->execute([$key]);$old=$q->fetchColumn()?:null;$p->prepare("UPDATE ayoo_pabili_branch_media SET $field=NULL,updated_by=? WHERE branch_key=?")->execute([$actor,$key]);$q=$p->prepare("SELECT $field FROM ayoo_pabili_brand_media WHERE brand_slug=?");$q->execute([$brand]);$inherited=$q->fetchColumn()?:null;}
                if($branch['vendor_id'])$p->prepare("UPDATE vendors SET $field=? WHERE id=?")->execute([$inherited,$branch['vendor_id']]);$p->prepare('UPDATE ayoo_so_branches SET revision=? WHERE branch_key=?')->execute([ayooSoRevision($p),$key]);ayooBrandAudit($p,$actor,'organizer.branding.inherited',$key,['kind'=>$kind,'previous_override'=>$old,'brand_path'=>$inherited]);
            }elseif($action==='master_order'){
                $id=(int)($in['master_id']??0);$q=$p->prepare('SELECT m.product_id,m.sort_order,p.catalog_version FROM ayoo_so_products m JOIN products p ON p.id=m.product_id WHERE m.id=? AND m.brand_slug=? FOR UPDATE');$q->execute([$id,$brand]);$m=$q->fetch(PDO::FETCH_ASSOC);if(!$m||(int)$m['catalog_version']!==(int)($in['catalog_version']??0))throw new RuntimeException('Product changed. Reload before saving its display order.');$order=(int)ayooSoRange($in,'sort_order',0,100000,0);$p->prepare('UPDATE ayoo_so_products SET sort_order=? WHERE id=?')->execute([$order,$id]);ayooSoMasterChanged($p,(int)$m['product_id']);
            }elseif($action==='brand_save'){
                if((int)($in['revision']??0)!==(int)$b['revision'])throw new RuntimeException('Brand changed. Reload before saving.');
                $type=(int)($in['type_id']??0);$q=$p->prepare('SELECT service_kind FROM ayoo_so_store_types WHERE id=?');$q->execute([$type]);$kind=$q->fetchColumn();$previous=ayooSoBrand($p,$brand);if($kind===false||($b['catalog_vendor_id']&&$kind!==$previous['service_kind']))throw new InvalidArgumentException('Existing catalogs must retain their service kind.');
                $defaults=['coverage_km'=>ayooSoRange($in,'coverage_km',0.1,50,7),'pickup_eta_minutes'=>ayooSoRange($in,'pickup_eta_minutes',1,120,20),'dispatch_timeout_minutes'=>ayooSoRange($in,'dispatch_timeout_minutes',3,60,15)];
                $p->prepare('UPDATE ayoo_food_brands SET display_name=? WHERE slug=?')->execute([ayooSoText($in,'name',160,true),$brand]);$p->prepare('UPDATE ayoo_so_brands SET description=?,type_id=?,status=?,defaults_json=?,revision=revision+1 WHERE brand_slug=?')->execute([ayooSoText($in,'description',10000),$type,ayooSoEnum($in,'status',['draft','active','archived']),json_encode($defaults,JSON_THROW_ON_ERROR),$brand]);
            }elseif($action==='category_save'){
                $name=ayooSoText($in,'name',100,true);$id=(int)($in['category_id']??0);$sort=(int)($in['sort_order']??0);
                if($id){$q=$p->prepare('SELECT name FROM ayoo_so_categories WHERE id=? AND brand_slug=? FOR UPDATE');$q->execute([$id,$brand]);$old=$q->fetchColumn();if($old===false||$old!==(string)($in['expected_name']??''))throw new RuntimeException('Category changed. Reload first.');$p->prepare('UPDATE ayoo_so_categories SET name=?,active=?,sort_order=? WHERE id=? AND brand_slug=?')->execute([$name,!empty($in['active'])?1:0,$sort,$id,$brand]);$p->prepare('UPDATE products p JOIN ayoo_so_products m ON m.product_id=p.id SET p.category=?,p.catalog_version=p.catalog_version+1 WHERE m.category_id=?')->execute([$name,$id]);$p->prepare('UPDATE ayoo_so_assignments a JOIN ayoo_so_products m ON m.id=a.master_id SET a.revision=? WHERE m.category_id=?')->execute([ayooSoRevision($p),$id]);}
                else{$id=ayooSoCategory($p,$brand,$name);$p->prepare('UPDATE ayoo_so_categories SET active=?,sort_order=? WHERE id=?')->execute([!empty($in['active'])?1:0,$sort,$id]);}
                if($b['catalog_vendor_id'])$p->prepare('INSERT IGNORE INTO vendor_product_categories(vendor_id,name) VALUES(?,?)')->execute([$b['catalog_vendor_id'],$name]);
            }elseif($action==='review_resolve'){
                $id=(int)($in['review_id']??0);$note=ayooSoText($in,'review_note',1000,true);if(mb_strlen($note)<5)throw new InvalidArgumentException('Record how this issue was verified.');$q=$p->prepare('SELECT * FROM ayoo_so_review_queue WHERE id=? AND brand_slug=? FOR UPDATE');$q->execute([$id,$brand]);$issue=$q->fetch(PDO::FETCH_ASSOC);if(!$issue)throw new OutOfBoundsException('Review not found.');$details=ayooSoJson($issue['details_json']);$details['resolution']=['admin_id'=>$actor,'note'=>$note,'at_utc'=>gmdate('c')];$p->prepare("UPDATE ayoo_so_review_queue SET status='resolved',details_json=? WHERE id=?")->execute([json_encode($details,JSON_THROW_ON_ERROR),$id]);
                if(!empty($in['release_master'])&&!empty($details['master_id'])){$master=(int)$details['master_id'];$q=$p->prepare("SELECT details_json FROM ayoo_so_review_queue WHERE brand_slug=? AND status='open'");$q->execute([$brand]);foreach($q->fetchAll(PDO::FETCH_COLUMN) as $other)if((int)(ayooSoJson($other)['master_id']??0)===$master)throw new InvalidArgumentException('Resolve the other open issues for this master first.');$p->prepare('UPDATE ayoo_so_products SET review_required=0 WHERE id=? AND brand_slug=?')->execute([$master,$brand]);$p->prepare('UPDATE ayoo_so_assignments SET revision=? WHERE master_id=?')->execute([ayooSoRevision($p),$master]);}
            }elseif($action==='branch_product_save'){
                $key=ayooSoText($in,'branch_key',100,true);$branch=ayooSoBranch($p,$key);if(!$branch||$branch['brand_slug']!==$brand)throw new OutOfBoundsException('Branch does not belong to this brand.');ayooSoSaveBranchProduct($p,$key,(int)($in['assignment_id']??0),$in,$actor);
            }elseif($action==='master_create')ayooSoMasterCreate($p,$brand,$in);
            elseif($action==='branch_save')ayooSoSaveBranch($p,$actor,$brand,$in);
            else throw new InvalidArgumentException('Unsupported Organizer action.');
        }
        ayooBrandAudit($p,$actor,'organizer.'.$action,null,['brand'=>$brand,'identifier'=>$in['stable_key']??$in['type_key']??$in['branch_key']??null]);
    });return null;
}
function ayooSoRange(array $in,string $key,float $min,float $max,float $default):float {
    $v=($in[$key]??'')===''?$default:filter_var($in[$key],FILTER_VALIDATE_FLOAT);if($v===false||!is_finite($v)||$v<$min||$v>$max)throw new InvalidArgumentException('Check '.$key.'.');return (float)$v;
}
function ayooSoSaveBranch(PDO $p,int $actor,string $brand,array $in):void {
    $key=ayooSoText($in,'branch_key',100,true);$q=$p->prepare('SELECT * FROM ayoo_so_branches WHERE branch_key=? AND brand_slug=? FOR UPDATE');$q->execute([$key,$brand]);$s=$q->fetch(PDO::FETCH_ASSOC);if(!$s||(int)$s['revision']!==(int)($in['revision']??0))throw new RuntimeException('Branch changed. Reload first.');
    $q=$p->prepare('SELECT * FROM ayoo_food_branch_candidates WHERE branch_key=? FOR UPDATE');$q->execute([$key]);$old=$q->fetch(PDO::FETCH_ASSOC);
    $name=ayooSoText($in,'branch_name',180,true);$address=ayooSoText($in,'address',600,true);$city=ayooSoText($in,'city',120,true);$province=ayooSoText($in,'province',120,true);$lat=ayooSoText($in,'latitude',30);$lng=ayooSoText($in,'longitude',30);
    if(($lat==='')!==($lng==='')||($lat!==''&&!ayooBrandPoint($lat,$lng)))throw new InvalidArgumentException('Choose a valid exact pickup pin.');$verified=!empty($in['pin_verified']);if($verified&&$lat==='')throw new InvalidArgumentException('Verify the pickup pin first.');
    $status=ayooSoEnum($in,'status',['active','inactive','temporarily_closed']);$model=ayooSoEnum($in,'model',['partner_vendor','smart_pabili']);$vendor=(int)($in['vendor_id']??$s['vendor_id']??0);
    if($s['vendor_id']&&(int)$s['vendor_id']!==$vendor)throw new InvalidArgumentException('Keep the existing branch vendor identity and order history.');
    // Model changes go through existing reviewed fulfillment controls, never a cosmetic toggle.
    if($model!==$s['model']){
        $legacy=$p->prepare('SELECT vendor_id FROM ayoo_pabili_catalog_stores WHERE branch_key=?');$legacy->execute([$key]);$legacyPc=(int)$legacy->fetchColumn();$legacy=$p->prepare('SELECT vendor_id FROM ayoo_brand_branch_reviews WHERE branch_key=?');$legacy->execute([$key]);$legacyPartner=(int)$legacy->fetchColumn();
        if($s['vendor_id']||$old['linked_vendor_id']||$legacyPc||$legacyPartner)throw new InvalidArgumentException('Use the reviewed operating model switch for an existing fulfillment account.');
        ayooBrandAudit($p,$actor,'organizer.branch.initial_model',$key,['previous'=>$s['model'],'model'=>$model,'existing_fulfillment_changed'=>false]);
    }
    if($vendor){if($model==='partner_vendor'&&empty($in['owner_verified']))throw new InvalidArgumentException('Confirm this exact branch/vendor identity.');$q=$p->prepare('SELECT v.*,u.status account_status FROM vendors v JOIN users u ON u.id=v.user_id WHERE v.id=? FOR UPDATE');$q->execute([$vendor]);$v=$q->fetch(PDO::FETCH_ASSOC);if(!$v||($v['fulfillment_mode']??'partner_vendor')!==$model)throw new InvalidArgumentException('Vendor model does not match this branch.');$q=$p->prepare('SELECT 1 FROM ayoo_so_brands WHERE catalog_vendor_id=?');$q->execute([$vendor]);if($q->fetchColumn())throw new InvalidArgumentException('An internal catalog cannot be a pickup branch.');$q=$p->prepare('SELECT branch_key FROM ayoo_food_brand_vendor_links WHERE vendor_id=? AND branch_key<>?');$q->execute([$vendor,$key]);if($q->fetchColumn())throw new InvalidArgumentException('Vendor already belongs to another branch.');}
    $source=ayooSoText($in,'menu_source',600);$consent=ayooSoText($in,'review_note',1000);$serviceCity=(int)($in['service_city_id']??0);$radius=ayooSoRange($in,'coverage_km',0.1,50,7);if($model==='smart_pabili'&&$status==='active'){$verified=true;$source=$source?:'Admin Store Organizer';$consent=$consent?:'Automatically prepared as an Admin-managed Smart Pabili branch.';$resolvedCity=ayooFindServiceCityByPoint($p,(float)$lat,(float)$lng,'vendor');$serviceCity=(int)($resolvedCity['id']??0);}
    if($status==='active'){
        if($model==='smart_pabili'){if($lat===''||$lng==='')throw new InvalidArgumentException('Enter the pickup GPS coordinates so AYOO can activate this branch automatically.');}
        elseif(!$vendor||!$verified||$v['account_status']!=='active'||!$source||!$consent||!ayooBrandCity($p,['service_city_id'=>$serviceCity,'latitude'=>$lat,'longitude'=>$lng],(float)$lat,(float)$lng))throw new InvalidArgumentException('Activation requires an authorized active account, verified pin, service city, menu source and review.');
    }
    $phone=ayooSoText($in,'contact_phone',40);$email=ayooSoText($in,'contact_email',190);if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Invalid contact email.');
    $moved=$address!==$old['address_text']||($old['latitude']===null?null:(float)$old['latitude'])!==($lat===''?null:(float)$lat)||($old['longitude']===null?null:(float)$old['longitude'])!==($lng===''?null:(float)$lng);
    if($vendor&&$moved){$q=$p->prepare("SELECT id FROM orders WHERE vendor_id=? AND status NOT IN('delivered','cancelled','rejected') LIMIT 1 FOR UPDATE");$q->execute([$vendor]);if($q->fetchColumn())throw new InvalidArgumentException('A branch with active orders cannot be relocated.');}
    $partner=$model==='partner_vendor';$approved=$partner&&$status==='active';
    $p->prepare('UPDATE ayoo_food_branch_candidates SET branch_name=?,address_text=?,city=?,province=?,latitude=?,longitude=?,location_status=?,linked_vendor_id=?,review_status=?,allow_public_display=? WHERE branch_key=?')->execute([$name,$address,$city,$province,$lat===''?null:$lat,$lng===''?null:$lng,$verified?'pin_verified':'needs_pin_verification',$partner?($vendor?:null):null,$approved?'approved':'candidate',$approved?1:0,$key]);
    $p->prepare('UPDATE ayoo_so_branches SET vendor_id=?,model=?,status=?,contact_phone=?,contact_email=?,coverage_km=?,pickup_eta_minutes=?,pin_verified=?,owner_verified=?,review_note=?,revision=? WHERE branch_key=?')->execute([$vendor?:null,$model,$status,$phone?:null,$email?:null,$radius,(int)ayooSoRange($in,'pickup_eta_minutes',1,120,20),$verified?1:0,$model==='smart_pabili'||!empty($in['owner_verified'])?1:0,$consent,ayooSoRevision($p),$key]);
    $p->prepare('UPDATE ayoo_brand_branch_reviews SET vendor_id=?,approval_status=?,service_city_id=?,max_route_km=?,menu_source=?,permission_note=?,revision=revision+1,reviewed_by=?,reviewed_at=UTC_TIMESTAMP() WHERE branch_key=?')->execute([$partner?($vendor?:null):null,$approved?'approved':'draft',$serviceCity?:null,$radius,$source,$consent,$actor,$key]);
    if($partner&&$vendor)$p->prepare('INSERT INTO ayoo_food_brand_vendor_links(vendor_id,brand_slug,branch_key) VALUES(?,?,?) ON DUPLICATE KEY UPDATE brand_slug=VALUES(brand_slug),branch_key=VALUES(branch_key)')->execute([$vendor,$brand,$key]);
    if(isset($in['hours'])&&is_array($in['hours']))ayooBrandSaveWeek($p,$key,$in['hours'],$actor);
    // Sync only the explicitly confirmed physical branch; do not change its payment/model/account switches.
    if($vendor)$p->prepare('UPDATE vendors SET business_name=?,address=?,latitude=?,longitude=?,is_open=? WHERE id=?')->execute([ayooSoBrand($p,$brand)['display_name'].' · '.$name,$address,$lat===''?null:$lat,$lng===''?null:$lng,$status==='active'&&!empty($in['ordering_enabled'])?1:0,$vendor]);
    if(ayooPcReady($p)){
        if(!$partner)$p->prepare('UPDATE ayoo_pabili_catalog_stores SET listed=?,pickup_verified=?,checkout_enabled=?,revision=revision+1 WHERE branch_key=?')->execute([$status==='active'?1:0,$verified?1:0,$status==='active'&&!empty($in['ordering_enabled'])?1:0,$key]);else $p->prepare('UPDATE ayoo_pabili_catalog_stores SET revision=revision+1 WHERE branch_key=?')->execute([$key]);
    }
    if($model==='smart_pabili'&&$status==='active'){$activation=ayooSoActivateSmartBranch($p,$key,$actor);if($activation==='needs_setup')throw new RuntimeException('Install the Smart Pabili catalog/V3 database setup before automatic activation.');}
}
function ayooSoUpload(PDO $p,int $actor,string $brand,array $in):void {
    $b=ayooSoBrand($p,$brand);if(!$b)throw new OutOfBoundsException('Brand not found.');$kind=ayooSoEnum($in,'kind',['logo','banner','wide_banner']);$scope=ayooSoEnum($in,'scope',['brand','branch']);$key=ayooSoText($in,'branch_key',100);
    if($scope==='branch'&&(!($s=ayooSoBranch($p,$key))||$s['brand_slug']!==$brand))throw new InvalidArgumentException('Choose a branch belonging to this brand.');
    if($kind!=='logo'&&!ayooPcMediaReady($p))throw new RuntimeException('Apply branding SQL 008 first.');
    $bytes=ayooBrandAssetBytes($_FILES['image']??[]);$webp=$kind==='logo'?ayooWebpBytes($bytes,720,82,'Brand logo'):ayooFrameWebpBytes($bytes,$kind==='banner'?1080:960,$kind==='banner'?360:540,80,'Brand banner');
    $dir=dirname(__DIR__).'/uploads/brand_shared';if(!is_dir($dir)&&!mkdir($dir,0755,true))throw new RuntimeException('Image storage unavailable.');$path='uploads/brand_shared/'.bin2hex(random_bytes(16)).'.webp';$absolute=dirname(__DIR__).'/'.$path;
    if(file_put_contents($absolute,$webp,LOCK_EX)!==strlen($webp))throw new RuntimeException('Unable to store image.');chmod($absolute,0644);
    try{ayooSoAtomic($p,function()use($p,$actor,$brand,$kind,$scope,$key,$path){
        $q=$p->prepare('SELECT brand_slug FROM ayoo_so_brands WHERE brand_slug=? FOR UPDATE');$q->execute([$brand]);if(!$q->fetchColumn())throw new RuntimeException('Brand not found.');
        if($kind==='logo'){
            if($scope==='brand')$p->prepare('UPDATE ayoo_food_brands SET logo_path=? WHERE slug=?')->execute([$path,$brand]);else $p->prepare('UPDATE ayoo_so_branches SET logo_path=?,revision=? WHERE branch_key=? AND brand_slug=?')->execute([$path,ayooSoRevision($p),$key,$brand]);
            $p->prepare('UPDATE vendors v JOIN ayoo_so_branches s ON s.vendor_id=v.id JOIN ayoo_food_brands b ON b.slug=s.brand_slug SET v.logo_path=COALESCE(s.logo_path,b.logo_path) WHERE s.brand_slug=?'.($scope==='branch'?' AND s.branch_key=?':''))->execute($scope==='branch'?[$brand,$key]:[$brand]);
        }else{$table=$scope==='brand'?'ayoo_pabili_brand_media':'ayoo_pabili_branch_media';$col=$scope==='brand'?'brand_slug':'branch_key';$field=$kind==='banner'?'banner_path':'poster_path';$p->prepare("INSERT INTO $table($col,$field,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE $field=VALUES($field),updated_by=VALUES(updated_by)")->execute([$scope==='brand'?$brand:$key,$path,$actor]);}
        ayooBrandAudit($p,$actor,'organizer.branding.uploaded',$scope==='branch'?$key:null,['brand'=>$brand,'kind'=>$kind,'scope'=>$scope,'path'=>$path]);
    });}catch(Throwable $e){unlink($absolute);throw $e;}
}
