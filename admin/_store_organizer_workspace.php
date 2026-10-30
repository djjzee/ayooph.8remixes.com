<?php
declare(strict_types=1);
/** Simplified Admin workspace. Existing catalog/branch IDs and financial policies stay authoritative. */
function ayooSoWorkspaceBranch(PDO $p,string $brand,string $key):array {
    $q=$p->prepare('SELECT branch_key FROM ayoo_so_branches WHERE branch_key=? AND brand_slug=? FOR UPDATE');$q->execute([$key,$brand]);if(!$q->fetchColumn())throw new OutOfBoundsException('Choose a branch from this brand.');return ayooSoBranch($p,$key);
}
function ayooSoWorkspaceDefinitionReady(PDO $p,string $brand,int $master,int $actor):void {
    $q=$p->prepare('SELECT m.product_id,m.review_required,m.stable_key,p.product_type,p.publication_status,p.is_available,p.service_type,p.regulatory_status FROM ayoo_so_products m JOIN products p ON p.id=m.product_id WHERE m.id=? AND m.brand_slug=?');$q->execute([$master,$brand]);$m=$q->fetch(PDO::FETCH_ASSOC);
    if(!$m||$m['product_type']!=='simple'||$m['publication_status']==='archived'||($m['service_type']==='pharmacy'&&$m['regulatory_status']!=='approved'))return;
    $q=$p->prepare("SELECT * FROM ayoo_so_review_queue WHERE brand_slug=? AND status='open'");$q->execute([$brand]);$blocked=false;$photoConfirmed=false;
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $issue){$details=ayooSoJson($issue['details_json']);if((int)($details['master_id']??0)!==$master)continue;
        if(str_starts_with($issue['reason'],'Confirm photo-derived product identity')){$photoConfirmed=true;$details['resolution']=['admin_id'=>$actor,'note'=>'Name and product details confirmed by saving the Master product. Branch prices remain separately configured.','at_utc'=>gmdate('c')];$p->prepare("UPDATE ayoo_so_review_queue SET status='resolved',details_json=? WHERE id=?")->execute([json_encode($details,JSON_THROW_ON_ERROR),$issue['id']]);}else $blocked=true;
    }
    if(!$blocked&&(!$m['review_required']||($photoConfirmed&&str_starts_with($m['stable_key'],'photo-')))){
        // Confirming a formerly blocked definition must not silently enable sales in other branches.
        if($m['publication_status']!=='published'||!$m['is_available']){$q=$p->prepare("SELECT id,branch_key,revision FROM ayoo_so_assignments WHERE master_id=? AND availability='available' FOR UPDATE");$q->execute([$master]);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $a)ayooSoSaveBranchProduct($p,$a['branch_key'],(int)$a['id'],['revision'=>$a['revision'],'availability'=>'out_of_stock'],$actor);}
        $p->prepare('UPDATE ayoo_so_products SET review_required=0 WHERE id=?')->execute([$master]);$p->prepare("UPDATE products SET publication_status='published',is_available=1 WHERE id=? AND publication_status<>'archived'")->execute([$m['product_id']]);}
}
/** Add every Master product to every branch without enabling customer ordering. */
function ayooSoWorkspaceCompleteCatalog(PDO $p,string $brand,int $actor):array {
    $official=$brand==='jollibee'?ayooSoSyncOfficialJollibeeMenu($p,$brand,$actor):null;
    $import=$brand!=='jollibee'&&ayooSoPhotoReady($p)?ayooSoImportPhotoCatalog($p,$brand,$actor):['new_drafts'=>0,'existing_reused'=>0,'ambiguous'=>0,'needs_identification'=>0];
    return ayooSoAtomic($p,function()use($p,$brand,$actor,$import,$official){
        $q=$p->prepare('SELECT brand_slug FROM ayoo_so_brands WHERE brand_slug=? FOR UPDATE');$q->execute([$brand]);if(!$q->fetchColumn())throw new OutOfBoundsException('Brand not found.');
        $q=$p->prepare('SELECT COUNT(*) FROM ayoo_so_products WHERE brand_slug=?');$q->execute([$brand]);$masters=(int)$q->fetchColumn();
        $q=$p->prepare('SELECT COUNT(*) FROM ayoo_so_branches WHERE brand_slug=?');$q->execute([$brand]);$branches=(int)$q->fetchColumn();
        $revision=ayooSoRevision($p);
        $q=$p->prepare("INSERT INTO ayoo_so_assignments(branch_key,brand_slug,master_id,availability,price_known,revision)
            SELECT b.branch_key,b.brand_slug,m.id,'out_of_stock',0,?
              FROM ayoo_so_branches b JOIN ayoo_so_products m ON m.brand_slug=b.brand_slug
         LEFT JOIN ayoo_so_assignments a ON a.branch_key=b.branch_key AND a.master_id=m.id
             WHERE b.brand_slug=? AND a.id IS NULL");
        $q->execute([$revision,$brand]);$added=$q->rowCount();
        $q=$p->prepare("UPDATE ayoo_so_assignments SET availability='out_of_stock',revision=? WHERE brand_slug=? AND availability IN('hidden','not_sold')");$q->execute([$revision,$brand]);$restored=$q->rowCount();
        if(ayooPcReady($p)){$q=$p->prepare('UPDATE ayoo_pabili_catalog_stores ps JOIN ayoo_so_branches b ON b.branch_key=ps.branch_key SET ps.revision=ps.revision+1 WHERE b.brand_slug=?');$q->execute([$brand]);}
        $result=['masters'=>$masters,'branches'=>$branches,'assignments_added'=>$added,'previously_hidden_restored'=>$restored,'photo_import'=>$import,'official_menu'=>$official,'sale_enabled'=>false];
        ayooBrandAudit($p,$actor,'organizer.branch_catalogs.completed',null,['brand'=>$brand]+$result);return $result;
    });
}
function ayooSoWorkspaceMasterSave(PDO $p,string $brand,array $in,int $actor):int {
    $name=ayooSoText($in,'name',180,true);$description=ayooSoText($in,'description',10000);$mid=(int)($in['master_id']??0);$path=null;$newFile=false;
    if(isset($_FILES['image'])&&($_FILES['image']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){$bytes=ayooBrandAssetBytes($_FILES['image']);$webp=ayooWebpBytes($bytes,720,82,'Product photo');$dir=dirname(__DIR__).'/uploads/brand_shared';if(!is_dir($dir)&&!mkdir($dir,0755,true))throw new RuntimeException('Image storage unavailable.');$path='uploads/brand_shared/'.bin2hex(random_bytes(16)).'.webp';if(file_put_contents(dirname(__DIR__).'/'.$path,$webp,LOCK_EX)!==strlen($webp))throw new RuntimeException('Unable to store photo.');chmod(dirname(__DIR__).'/'.$path,0644);$newFile=true;}
    elseif(!empty($in['library_image_id'])){$photo=ayooSoPhotoRow($p,$brand,(int)$in['library_image_id']);$path=$photo['image_path'];}
    try{return ayooSoAtomic($p,function()use($p,$brand,$in,$actor,$name,$description,$mid,$path,$newFile){
        $q=$p->prepare('SELECT brand_slug FROM ayoo_so_brands WHERE brand_slug=? FOR UPDATE');$q->execute([$brand]);if(!$q->fetchColumn())throw new OutOfBoundsException('Brand not found.');
        if($mid){$q=$p->prepare('SELECT m.*,p.catalog_version FROM ayoo_so_products m JOIN products p ON p.id=m.product_id WHERE m.id=? AND m.brand_slug=? FOR UPDATE');$q->execute([$mid,$brand]);$m=$q->fetch(PDO::FETCH_ASSOC);if(!$m)throw new OutOfBoundsException('Product does not belong to this brand.');if((int)$m['catalog_version']!==(int)($in['catalog_version']??0))throw new RuntimeException('Product changed. Reload before saving.');
            $p->prepare('UPDATE products SET name=?,description=?,catalog_version=catalog_version+1 WHERE id=?')->execute([$name,$description,$m['product_id']]);$pid=(int)$m['product_id'];
        }else{
            $ref=ayooSoText($in,'create_ref',32,true);if(!preg_match('/^[a-f0-9]{32}$/D',$ref))throw new InvalidArgumentException('Reload the Add product form.');$stable='manual-'.hash('sha256',$ref);
            $q=$p->prepare('SELECT id FROM ayoo_so_products WHERE brand_slug=? AND stable_key=?');$q->execute([$brand,$stable]);if($existing=$q->fetchColumn()){if($path&&$newFile)@unlink(dirname(__DIR__).'/'.$path);return (int)$existing;}
            $q=$p->prepare('SELECT p.name FROM ayoo_so_products m JOIN products p ON p.id=m.product_id WHERE m.brand_slug=?');$q->execute([$brand]);foreach($q->fetchAll(PDO::FETCH_COLUMN) as $existing)if(ayooSoKey($existing)===ayooSoKey($name))throw new InvalidArgumentException('This product already exists in Master products.');
            $id=ayooSoMasterCreate($p,$brand,['stable_key'=>$stable,'name'=>$name,'description'=>$description,'category'=>ayooSoText($in,'category_name',100,true),'price'=>'']);$q=$p->prepare('SELECT product_id FROM ayoo_so_products WHERE id=?');$q->execute([$id]);$pid=(int)$q->fetchColumn();$mid=$id;
            $p->prepare("INSERT INTO ayoo_so_assignments(branch_key,brand_slug,master_id,availability,price_known,revision) SELECT branch_key,brand_slug,?,'out_of_stock',0,? FROM ayoo_so_branches WHERE brand_slug=?")->execute([$mid,ayooSoRevision($p),$brand]);
        }
        ayooSoWorkspaceDefinitionReady($p,$brand,$mid,$actor);if($path)$p->prepare('UPDATE products SET image_url=? WHERE id=?')->execute([$path,$pid]);ayooSoMasterChanged($p,$pid);
        ayooBrandAudit($p,$actor,'organizer.master.details_saved',null,['brand'=>$brand,'master_id'=>$mid,'shared_definition_only'=>true,'price_changed'=>false,'branch_sale_enabled'=>false]);return $mid;
    });}catch(Throwable $e){if($path&&$newFile)@unlink(dirname(__DIR__).'/'.$path);throw $e;}
}
function ayooSoWorkspaceMenu(PDO $p,string $brand,string $key,int $master,array $in,int $actor,string $operation):void {
    ayooSoAtomic($p,function()use($p,$brand,$key,$master,$in,$actor,$operation){
        ayooSoWorkspaceBranch($p,$brand,$key);$q=$p->prepare('SELECT m.*,p.publication_status,p.is_available FROM ayoo_so_products m JOIN products p ON p.id=m.product_id WHERE m.id=? AND m.brand_slug=? FOR UPDATE');$q->execute([$master,$brand]);$m=$q->fetch(PDO::FETCH_ASSOC);if(!$m)throw new OutOfBoundsException('Choose a Master product belonging to this brand.');
        $q=$p->prepare('SELECT * FROM ayoo_so_assignments WHERE branch_key=? AND master_id=? FOR UPDATE');$q->execute([$key,$master]);$a=$q->fetch(PDO::FETCH_ASSOC);
        if($operation==='attach'){
            if(!$a){$p->prepare("INSERT INTO ayoo_so_assignments(branch_key,brand_slug,master_id,availability,price_known,revision) VALUES(?,?,?,'out_of_stock',0,?)")->execute([$key,$brand,$master,ayooSoRevision($p)]);$p->prepare('UPDATE ayoo_pabili_catalog_stores SET revision=revision+1 WHERE branch_key=?')->execute([$key]);}
            elseif(in_array($a['availability'],['hidden','not_sold'],true))ayooSoSaveBranchProduct($p,$key,(int)$a['id'],['revision'=>$a['revision'],'availability'=>'out_of_stock'],$actor);
            ayooBrandAudit($p,$actor,'organizer.branch.product_added',$key,['brand'=>$brand,'master_id'=>$master,'sale_enabled'=>false]);return;
        }
        if(!$a)throw new OutOfBoundsException('This product is not in the branch menu.');if((int)$a['revision']!==(int)($in['revision']??0))throw new RuntimeException('Branch product changed. Reload before saving.');
        if($operation==='remove'){ayooSoSaveBranchProduct($p,$key,(int)$a['id'],['revision'=>$a['revision'],'availability'=>'not_sold'],$actor);ayooBrandAudit($p,$actor,'organizer.branch.product_removed',$key,['master_id'=>$master,'master_preserved'=>true]);return;}
        $input=['revision'=>$a['revision']];if(in_array($operation,['toggle','status','save'],true)){
            $target=in_array($operation,['status','save'],true)?ayooSoEnum($in,'availability',['available','out_of_stock','hidden']):(!empty($in['available'])?'available':'out_of_stock');$enabled=$target==='available';if($enabled){if($m['review_required']||$m['publication_status']!=='published'||!$m['is_available'])throw new InvalidArgumentException('Confirm this product name and details in Master products before making it available.');$detail=ayooCatalogDetail($p,(int)$m['product_id'],null,false);
                if(!$detail['product']['has_variants']){$price=$operation==='save'&&isset($in['price'])?ayooCatalogMoneyMinor($in['price'],'branch price'):($a['price_override_minor']??($m['price_known']?(int)round($detail['product']['price']*100):0));if($price<=0)throw new InvalidArgumentException('Set this branch price before enabling availability.');}
                else{foreach($detail['variants'] as $v)if($v['status']==='active'){$config=ayooSoJson($a['configuration_overrides_json']);$price=$operation==='save'&&isset($in['variant_prices'][$v['id']])?ayooCatalogMoneyMinor($in['variant_prices'][$v['id']],'branch price'):($config['variants'][ayooSoVariantKey($v)]['price_minor']??$v['price_minor']);if($price<=0)throw new InvalidArgumentException('Set the active size prices before enabling availability.');}}
            }$input['availability']=$target;
        }
        if(in_array($operation,['price','save'],true)){
            $detail=ayooCatalogDetail($p,(int)$m['product_id'],null,false);if(!$detail['product']['has_variants']){$price=ayooSoText($in,'price',30,true);$input['price']=$price;}
            foreach(['variant_prices','option_prices','bundle_prices'] as $field)if(isset($in[$field]))$input[$field]=$in[$field];
        }
        ayooSoSaveBranchProduct($p,$key,(int)$a['id'],$input,$actor);
    });
}
/** Toggle every eligible product already assigned to one branch. Removed products stay removed. */
function ayooSoWorkspaceMenuToggleAll(PDO $p,string $brand,string $key,bool $available,int $actor):array {
    return ayooSoAtomic($p,function()use($p,$brand,$key,$available,$actor){
        ayooSoWorkspaceBranch($p,$brand,$key);
        $q=$p->prepare("SELECT a.*,m.product_id,m.price_known master_price_known,m.review_required,c.active category_active,p.price,p.product_type,p.publication_status,p.is_available
            FROM ayoo_so_assignments a JOIN ayoo_so_products m ON m.id=a.master_id JOIN products p ON p.id=m.product_id
            LEFT JOIN ayoo_so_categories c ON c.id=m.category_id
            WHERE a.branch_key=? AND a.brand_slug=? AND a.availability IN('available','out_of_stock') FOR UPDATE");$q->execute([$key,$brand]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        $ids=[];$skipped=0;
        foreach($rows as $a){
            if(!$available){if($a['availability']==='available')$ids[]=(int)$a['id'];continue;}
            if($a['availability']==='available')continue;
            if($a['review_required']||!$a['category_active']||$a['publication_status']!=='published'||!$a['is_available']){$skipped++;continue;}
            $detail=ayooCatalogDetail($p,(int)$a['product_id'],null,false);$priced=true;
            if(!$detail['product']['has_variants'])$priced=(int)($a['price_override_minor']??($a['master_price_known']?round((float)$a['price']*100):0))>0;
            else{$config=ayooSoJson($a['configuration_overrides_json']);foreach($detail['variants'] as $v)if($v['status']==='active'&&(int)($config['variants'][ayooSoVariantKey($v)]['price_minor']??$v['price_minor'])<=0){$priced=false;break;}}
            if($priced)$ids[]=(int)$a['id'];else $skipped++;
        }
        if($ids){$revision=ayooSoRevision($p);$target=$available?'available':'out_of_stock';$p->prepare("UPDATE ayoo_so_assignments SET availability=?,revision=? WHERE id IN (".implode(',',array_fill(0,count($ids),'?')).')')->execute([$target,$revision,...$ids]);if(ayooPcReady($p))$p->prepare('UPDATE ayoo_pabili_catalog_stores SET revision=revision+1 WHERE branch_key=?')->execute([$key]);}
        $result=['available'=>$available,'changed'=>count($ids),'skipped'=>$skipped,'branch_key'=>$key];ayooBrandAudit($p,$actor,'organizer.branch.products_bulk_availability',$key,['brand'=>$brand]+$result);return $result;
    });
}
function ayooSoWorkspaceCreateBranch(PDO $p,string $brand,array $in,int $actor):string {
    return ayooSoAtomic($p,function()use($p,$brand,$in,$actor){
        $q=$p->prepare('SELECT brand_slug FROM ayoo_so_brands WHERE brand_slug=? FOR UPDATE');$q->execute([$brand]);if(!$q->fetchColumn())throw new OutOfBoundsException('Brand not found.');$ref=ayooSoText($in,'create_ref',32,true);if(!preg_match('/^[a-f0-9]{32}$/D',$ref))throw new InvalidArgumentException('Reload the Add branch form.');$key=$brand.'-'.substr(hash('sha256',$ref),0,16);if(ayooSoBranch($p,$key))return $key;
        $name=ayooSoText($in,'branch_name',180,true);$address=ayooSoText($in,'address',600,true);$city=ayooSoText($in,'city',120,true);$province=ayooSoText($in,'province',120,true);$profile=ayooSoBrand($p,$brand);
        $q=$p->prepare('SELECT branch_key FROM ayoo_food_branch_candidates WHERE brand_slug=? AND (branch_name=? OR address_text=?) FOR UPDATE');$q->execute([$brand,$name,$address]);if($q->fetchColumn())throw new InvalidArgumentException('This branch name or address already exists in the brand.');
        $p->prepare("INSERT INTO ayoo_food_branch_candidates(branch_key,brand_slug,branch_name,address_text,city,province,research_basis,location_status,review_status,allow_public_display) VALUES(?,?,?,?,?,?,'admin_store_organizer','needs_pin_verification','candidate',0)")->execute([$key,$brand,$name,$address,$city,$province]);
        $p->prepare("INSERT INTO ayoo_so_branches(branch_key,brand_slug,model,status,coverage_km,pickup_eta_minutes,revision) VALUES(?,?,'smart_pabili','inactive',7,20,?)")->execute([$key,$brand,ayooSoRevision($p)]);
        $p->prepare('INSERT INTO ayoo_brand_branch_reviews(branch_key) VALUES(?)')->execute([$key]);
        if(ayooPcReady($p))$p->prepare('INSERT INTO ayoo_pabili_catalog_stores(branch_key,category,listed,pickup_verified,checkout_enabled,updated_by) VALUES(?,?,0,0,0,?)')->execute([$key,$profile['service_kind'],$actor]);
        for($day=1;$day<=7;$day++)$p->prepare("INSERT INTO ayoo_brand_branch_hours(branch_key,weekday,is_closed,is_24_hours,source_kind) VALUES(?,?,1,0,'admin')")->execute([$key,$day]);
        $p->prepare("INSERT INTO ayoo_so_assignments(branch_key,brand_slug,master_id,availability,price_known,revision) SELECT ?,brand_slug,id,'out_of_stock',0,? FROM ayoo_so_products WHERE brand_slug=?")->execute([$key,ayooSoRevision($p),$brand]);
        ayooBrandAudit($p,$actor,'organizer.branch.created',$key,['brand'=>$brand,'source'=>'store_organizer_form','model'=>'smart_pabili','ordering_enabled'=>false,'pickup_verification_required'=>true]);return $key;
    });
}
function ayooSoWorkspaceSaveAddress(PDO $p,string $brand,string $key,array $in,int $actor):void {
    ayooSoAtomic($p,function()use($p,$brand,$key,$in,$actor){$s=ayooSoWorkspaceBranch($p,$brand,$key);if((int)$s['revision']!==(int)($in['revision']??0))throw new RuntimeException('Branch changed. Reload before saving.');$q=$p->prepare('SELECT * FROM ayoo_brand_branch_reviews WHERE branch_key=?');$q->execute([$key]);$review=$q->fetch(PDO::FETCH_ASSOC)?:[];
        $week=[];foreach(ayooBrandWeeklyHours($p,$key) as $day=>$h){$week[$day]=['open'=>substr((string)$h['opens_at'],0,5),'close'=>substr((string)$h['closes_at'],0,5)];if($h['is_closed'])$week[$day]['closed']=1;if($h['is_24_hours'])$week[$day]['all_day']=1;}
        if(isset($in['hours'])){if(!is_array($in['hours']))throw new InvalidArgumentException('Complete the weekly schedule.');$week=$in['hours'];}for($day=1;$day<=7;$day++){if(!isset($week[$day]))$week[$day]=['closed'=>1];if(isset($week[$day]['closed'],$week[$day]['all_day']))throw new InvalidArgumentException('Choose either Closed or 24 hours for a day.');}
        $service=(int)($review['service_city_id']??0);$lat=ayooSoText($in,'latitude',30);$lng=ayooSoText($in,'longitude',30);if(!$service&&ayooBrandPoint($lat,$lng)){$found=ayooFindServiceCityByPoint($p,(float)$lat,(float)$lng,'vendor');$service=(int)($found['id']??0);}
        $open=false;if($s['vendor_id']){$q=$p->prepare('SELECT is_open FROM vendors WHERE id=?');$q->execute([$s['vendor_id']]);$open=(bool)$q->fetchColumn();}
        $hasPin=ayooBrandPoint($lat,$lng);$merged=['branch_key'=>$key,'revision'=>$s['revision'],'branch_name'=>ayooSoText($in,'branch_name',180,true),'address'=>ayooSoText($in,'address',600,true),'city'=>ayooSoText($in,'city',120)?:$s['city'],'province'=>ayooSoText($in,'province',120)?:$s['province'],'latitude'=>$lat,'longitude'=>$lng,'pin_verified'=>$hasPin,
            'model'=>$s['model'],'status'=>$hasPin&&$s['model']==='smart_pabili'?'active':$s['status'],'vendor_id'=>$s['vendor_id']??0,'owner_verified'=>$s['owner_verified'],'coverage_km'=>$s['coverage_km']??7,'pickup_eta_minutes'=>$s['pickup_eta_minutes']??20,'contact_phone'=>$s['contact_phone']??'','contact_email'=>$s['contact_email']??'','review_note'=>$s['review_note']??'','menu_source'=>$review['menu_source']??'','service_city_id'=>$service,'ordering_enabled'=>$hasPin||$open,'hours'=>$week];
        ayooSoSaveBranch($p,$actor,$brand,$merged);
    });
}
function ayooSoWorkspaceQuickHours(PDO $p,string $brand,string $key,array $in,int $actor):void {
    ayooSoAtomic($p,function()use($p,$brand,$key,$in,$actor){
        ayooSoWorkspaceBranch($p,$brand,$key);$allDay=!empty($in['all_day']);$open=ayooSoText($in,'opens_at',5);$close=ayooSoText($in,'closes_at',5);
        if(!$allDay&&(!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',$open)||!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',$close)))throw new InvalidArgumentException('Choose the opening and closing time, or select 24 hours.');
        $week=[];for($day=1;$day<=7;$day++)$week[$day]=$allDay?['all_day'=>1]:['open'=>$open,'close'=>$close];ayooBrandSaveWeek($p,$key,$week,$actor);
        ayooBrandAudit($p,$actor,'organizer.branch.hours_quick_saved',$key,['brand'=>$brand,'all_day'=>$allDay,'opens_at'=>$allDay?null:$open,'closes_at'=>$allDay?null:$close]);
    });
}
function ayooSoWorkspaceAction(PDO $p,array $admin,array $in,string $brand,string $action):void {
    $actor=(int)$admin['id'];if(!in_array($action,['workspace_branch_create','workspace_address_save','workspace_quick_hours'],true)&&!adminHasPermission('products.manage',$admin))throw new RuntimeException('Product management permission required.');
    if($action==='workspace_master_save'){ayooSoWorkspaceMasterSave($p,$brand,$in,$actor);return;}
    if($action==='workspace_catalog_complete'){$_SESSION['organizer_catalog_complete']=ayooSoWorkspaceCompleteCatalog($p,$brand,$actor);return;}
    if($action==='workspace_branch_create'){$_SESSION['organizer_selected_branch']=ayooSoWorkspaceCreateBranch($p,$brand,$in,$actor);return;}
    $key=ayooSoText($in,'branch_key',100,true);if($action==='workspace_address_save'){ayooSoWorkspaceSaveAddress($p,$brand,$key,$in,$actor);return;}
    if($action==='workspace_quick_hours'){ayooSoWorkspaceQuickHours($p,$brand,$key,$in,$actor);return;}
    if($action==='workspace_menu_toggle_all'){$_SESSION['organizer_bulk_availability']=ayooSoWorkspaceMenuToggleAll($p,$brand,$key,($in['bulk_available']??'0')==='1',$actor);return;}
    $operations=['workspace_menu_attach'=>'attach','workspace_menu_remove'=>'remove','workspace_menu_price'=>'price','workspace_menu_toggle'=>'toggle','workspace_menu_status'=>'status','workspace_menu_save'=>'save'];if(!isset($operations[$action]))throw new InvalidArgumentException('Unsupported workspace action.');ayooSoWorkspaceMenu($p,$brand,$key,(int)($in['master_id']??0),$in,$actor,$operations[$action]);
}
function ayooSoWorkspaceFormFields(string $action,array $context):void {
    soFields($action,$context['brand'],$context['branch']?'branches':'products');
    echo '<input type="hidden" name="product_category" value="'.e($context['category']).'">';
    if($context['branch']){echo '<input type="hidden" name="branch_key" value="'.e($context['branch']).'"><input type="hidden" name="branch_view" value="products"><input type="hidden" name="modal" value="products">';if(!empty($context['city']))echo '<input type="hidden" name="city" value="'.e($context['city']).'">';if($context['picker'])echo '<input type="hidden" name="menu_mode" value="add">';}
}
