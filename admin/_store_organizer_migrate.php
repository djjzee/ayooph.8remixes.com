<?php
declare(strict_types=1);
require_once __DIR__.'/_store_organizer.php';

require_once dirname(__DIR__).'/api/v1/_store_organizer_definitions.php';

/** Explicit Admin/CLI consolidation; never called by a customer request or SQL schema install. */
function ayooSoConsolidate(PDO $p,string $brand,int $actor):array {
    return ayooSoAtomic($p,function()use($p,$brand,$actor){
        $q=$p->prepare('SELECT * FROM ayoo_so_brands WHERE brand_slug=? FOR UPDATE');$q->execute([$brand]);$profile=$q->fetch(PDO::FETCH_ASSOC);if(!$profile)throw new OutOfBoundsException('Brand not found.');
        $report=['branches_added'=>0,'masters_added'=>0,'assignments_added'=>0,'legacy_mapped'=>0,'reviewed'=>0];$owner=ayooSoOwner($p,$brand);
        $q=$p->prepare('SELECT c.*,r.vendor_id partner_vendor,r.approval_status,r.permission_note,r.max_route_km,s.vendor_id pabili_vendor,s.pickup_verified,s.checkout_enabled FROM ayoo_food_branch_candidates c LEFT JOIN ayoo_brand_branch_reviews r ON r.branch_key=c.branch_key LEFT JOIN ayoo_pabili_catalog_stores s ON s.branch_key=c.branch_key WHERE c.brand_slug=? ORDER BY c.branch_key');$q->execute([$brand]);$branches=$q->fetchAll(PDO::FETCH_ASSOC);$sources=[];$details=[];$sourceBranch=[];
        foreach($branches as $branch){
            $vendor=$branch['pabili_vendor']?:$branch['partner_vendor'];$model=$vendor?ayooSpMode($p,(int)$vendor):'smart_pabili';
            if($branch['pabili_vendor']&&$branch['partner_vendor']&&(int)$branch['pabili_vendor']!==(int)$branch['partner_vendor']){ayooSoReview($p,$brand,'branch-identity-'.$branch['branch_key'],'Conflicting physical vendor links',['pabili'=>$branch['pabili_vendor'],'partner'=>$branch['partner_vendor']]);$vendor=null;$report['reviewed']++;}
            $active=$model==='smart_pabili'?!empty($branch['checkout_enabled']):$branch['approval_status']==='approved';$verified=$branch['location_status']==='pin_verified'||!empty($branch['pickup_verified']);
            $q=$p->prepare('INSERT IGNORE INTO ayoo_so_branches(branch_key,brand_slug,vendor_id,model,status,coverage_km,pin_verified,owner_verified,review_note) VALUES(?,?,?,?,?,?,?,?,?)');$q->execute([$branch['branch_key'],$brand,$vendor?:null,$model,$active&&$verified&&$vendor?'active':'inactive',$model==='smart_pabili'?7.00:($branch['max_route_km']?:null),$verified?1:0,$model==='partner_vendor'&&$vendor?1:0,$branch['permission_note']]);$report['branches_added']+=$q->rowCount();
            if($vendor){$q=$p->prepare('SELECT id FROM products WHERE vendor_id=? ORDER BY id');$q->execute([$vendor]);foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id){$id=(int)$id;$details[$id]=ayooCatalogDetail($p,$id,(int)$vendor,false);$sourceBranch[$id]=$branch['branch_key'];}}
        }
        // Create all master identities first, then populate definitions through the existing catalog engine.
        $masterFor=[];$new=[];$productMap=[];$variantMap=[];$knownDefinitions=[];
        $q=$p->prepare('SELECT id,product_id FROM ayoo_so_products WHERE brand_slug=? ORDER BY id');$q->execute([$brand]);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $known){$definition=ayooCatalogDetail($p,(int)$known['product_id'],$owner,false);$knownDefinitions[ayooSoDefinitionKey($definition,$p)]??=$known;}
        foreach($details as $id=>$detail){$fingerprint=ayooSoDefinitionKey($detail,$p);$stable='legacy-'.$fingerprint;$q=$p->prepare('SELECT id,product_id FROM ayoo_so_products WHERE brand_slug=? AND stable_key=?');$q->execute([$brand,$stable]);$m=$q->fetch(PDO::FETCH_ASSOC);
            $mapped=$p->prepare('SELECT m.id,m.product_id FROM ayoo_so_legacy_products l JOIN ayoo_so_assignments a ON a.id=l.assignment_id JOIN ayoo_so_products m ON m.id=a.master_id WHERE l.legacy_product_id=? AND m.brand_slug=?');$mapped->execute([$id,$brand]);$prior=$mapped->fetch(PDO::FETCH_ASSOC);if($prior)$m=$prior;
            if(!$m&&isset($knownDefinitions[$fingerprint]))$m=$knownDefinitions[$fingerprint];
            if(!$m){$pid=$detail['product'];$mid=ayooSoMasterCreate($p,$brand,['stable_key'=>$stable,'name'=>$pid['name'],'category'=>$pid['category']?:'Needs category review','description'=>$pid['description'],'price'=>$pid['regular_price']>0?(string)$pid['regular_price']:'']);$q=$p->prepare('SELECT id,product_id FROM ayoo_so_products WHERE id=?');$q->execute([$mid]);$m=$q->fetch(PDO::FETCH_ASSOC);$new[$m['id']]=[$id,$detail];$knownDefinitions[$fingerprint]=$m;$report['masters_added']++;}
            $masterFor[$id]=$m;$productMap[$id]=(int)$m['product_id'];
        }
        // Populate SKU identities before linked add-ons/bundles, including links to the same product.
        foreach($new as $mid=>[$legacy,$detail]){
            if($detail['product']['product_type']!=='variant'||$detail['product']['regular_price']<=0)continue;
            $pid=(int)$masterFor[$legacy]['product_id'];$skeleton=$detail;$skeleton['modifier_groups']=[];$skeleton['bundle_groups']=[];
            $p->exec('SAVEPOINT organizer_skus');try{ayooCatalogSaveAggregate($p,$owner,ayooSoCloneInput($skeleton,$pid,$productMap,[]));$p->exec('RELEASE SAVEPOINT organizer_skus');}catch(RuntimeException|InvalidArgumentException $e){if($e instanceof PDOException)throw $e;$p->exec('ROLLBACK TO SAVEPOINT organizer_skus');$p->exec('RELEASE SAVEPOINT organizer_skus');$p->prepare('UPDATE ayoo_so_products SET review_required=1 WHERE id=?')->execute([$mid]);ayooSoReview($p,$brand,'definition-'.$legacy,$e->getMessage(),['legacy_product_id'=>$legacy,'master_id'=>$mid]);}
        }
        foreach($details as $id=>$detail){$canonical=ayooCatalogDetail($p,$productMap[$id],$owner,false);foreach($detail['variants'] as $old)foreach($canonical['variants'] as $v)if($old['status']!=='archived'&&ayooSoVariantKey($old)===ayooSoVariantKey($v))$variantMap[$old['id']]=$v['id'];}
        // Simple/variant definitions before bundles. Unresolvable configurations stay drafts with a review record.
        uasort($new,fn($a,$b)=>(int)($a[1]['product']['product_type']==='bundle')<=>(int)($b[1]['product']['product_type']==='bundle'));
        foreach($new as $mid=>[$legacy,$detail]){try{
            if($detail['product']['regular_price']<=0)throw new RuntimeException('Legacy product has no positive default price.');
            $q=$p->prepare('SELECT product_id FROM ayoo_so_products WHERE id=?');$q->execute([$mid]);$pid=(int)$q->fetchColumn();
            // Savepoint keeps a failed definition from partly rebuilding its draft stub.
            $p->exec('SAVEPOINT organizer_definition');$saved=ayooCatalogSaveAggregate($p,$owner,ayooSoCloneInput($detail,$pid,$productMap,$variantMap));
            $p->prepare('UPDATE products SET image_url=? WHERE id=?')->execute([$detail['product']['image_url'],$pid]);
            foreach($detail['variants'] as $old)foreach($saved['variants'] as $v)if(ayooSoVariantKey($old)===ayooSoVariantKey($v))$variantMap[$old['id']]=$v['id'];
            $q=$p->prepare('SELECT r.* FROM product_modifier_variant_rules r JOIN product_modifier_groups g ON g.id=r.group_id WHERE g.product_id=?');$q->execute([$legacy]);$rules=$q->fetchAll(PDO::FETCH_ASSOC);
            foreach($rules as $rule){$oldGroup=null;$newGroup=null;$oldOption=null;$newOption=null;foreach($detail['modifier_groups'] as $g)if($g['id']===(int)$rule['group_id'])$oldGroup=$g;foreach($saved['modifier_groups'] as $g)if($g['name']===($oldGroup['name']??null))$newGroup=$g;if($rule['option_id']!==null){foreach($oldGroup['options']??[] as $o)if($o['id']===(int)$rule['option_id'])$oldOption=$o;foreach($newGroup['options']??[] as $o)if($o['name']===($oldOption['name']??null))$newOption=$o;}
                if(!$newGroup||!isset($variantMap[$rule['variant_id']])||($rule['option_id']!==null&&!$newOption))throw new RuntimeException('A variant restriction needs a reviewed mapping.');$p->prepare('INSERT INTO product_modifier_variant_rules(group_id,option_id,variant_id,rule) VALUES(?,?,?,?)')->execute([$newGroup['id'],$newOption['id']??null,$variantMap[$rule['variant_id']],$rule['rule']]);}
            $p->exec('RELEASE SAVEPOINT organizer_definition');
        }catch(RuntimeException|InvalidArgumentException $e){if($e instanceof PDOException)throw $e;try{$p->exec('ROLLBACK TO SAVEPOINT organizer_definition');$p->exec('RELEASE SAVEPOINT organizer_definition');}catch(PDOException $ignored){}$p->prepare('UPDATE ayoo_so_products SET review_required=1 WHERE id=?')->execute([$mid]);ayooSoReview($p,$brand,'definition-'.$legacy,$e->getMessage(),['legacy_product_id'=>$legacy,'master_id'=>$mid]);$report['reviewed']++;}}
        // Map every branch's original product and its own independent prices/availability.
        foreach($details as $id=>$detail){$m=$masterFor[$id];$branch=$sourceBranch[$id];$pid=$detail['product'];$q=$p->prepare('SELECT assignment_id FROM ayoo_so_legacy_products WHERE legacy_product_id=?');$q->execute([$id]);if($q->fetchColumn())continue;
            $a=ayooSoMigrationAssignment($p,$brand,$branch,(int)$m['id'],(int)round($pid['price']*100),$pid['publication_status']==='published'&&$pid['is_available']?'available':'out_of_stock',ayooSoBranchConfiguration($detail),$report);
            $p->prepare('INSERT INTO ayoo_so_legacy_products(legacy_product_id,assignment_id) VALUES(?,?)')->execute([$id,$a]);$report['legacy_mapped']++;
            $canonical=ayooCatalogDetail($p,(int)$m['product_id'],$owner,false);foreach($detail['variants'] as $old)foreach($canonical['variants'] as $v)if($old['status']!=='archived'&&$v['status']!=='archived'&&ayooSoVariantKey($old)===ayooSoVariantKey($v))$p->prepare('INSERT IGNORE INTO ayoo_so_variant_links(assignment_id,master_variant_id,legacy_variant_id) VALUES(?,?,?)')->execute([$a,$v['id'],$old['id']]);
        }
        // Imported estimate rows and unpriced starters retain their source records unchanged.
        $q=$p->prepare('SELECT i.* FROM ayoo_pabili_catalog_items i JOIN ayoo_food_branch_candidates c ON c.branch_key=i.branch_key WHERE c.brand_slug=? ORDER BY i.id');$q->execute([$brand]);$items=$q->fetchAll(PDO::FETCH_ASSOC);
        foreach($items as $i){$q=$p->prepare('SELECT assignment_id FROM ayoo_so_legacy_items WHERE catalog_item_id=?');$q->execute([$i['id']]);if($q->fetchColumn())continue;
            if($i['product_id']&&isset($masterFor[(int)$i['product_id']])){$m=$masterFor[(int)$i['product_id']];$q=$p->prepare('SELECT assignment_id FROM ayoo_so_legacy_products WHERE legacy_product_id=?');$q->execute([$i['product_id']]);$aid=(int)$q->fetchColumn();}
            else{$mid=ayooSoImportSimpleMaster($p,$brand,$i['name'],$i['category'],(int)$i['estimate_cents'],$i['image_path'],$report);$aid=ayooSoMigrationAssignment($p,$brand,$i['branch_key'],$mid,(int)$i['estimate_cents'],$i['active']?'available':'out_of_stock',[],$report);}
            $p->prepare('INSERT INTO ayoo_so_legacy_items(catalog_item_id,assignment_id) VALUES(?,?)')->execute([$i['id'],$aid]);
        }
        $q=$p->prepare('SELECT d.* FROM ayoo_food_branch_menu_drafts d JOIN ayoo_food_branch_candidates c ON c.branch_key=d.branch_key WHERE c.brand_slug=? ORDER BY d.branch_key,d.product_name');$q->execute([$brand]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $i){$mid=ayooSoImportSimpleMaster($p,$brand,$i['product_name'],$i['category_name'],(int)round((float)$i['price_php']*100),$i['image_path'],$report);ayooSoMigrationAssignment($p,$brand,$i['branch_key'],$mid,(int)round((float)$i['price_php']*100),$i['is_orderable']?'available':'hidden',[],$report);}
        $q=$p->prepare('SELECT s.*,COALESCE(i.image_path,s.product_image_url) shared_image FROM ayoo_food_brand_menu_starters s LEFT JOIN ayoo_brand_shared_images i ON i.brand_slug=s.brand_slug AND i.product_name=s.product_name WHERE s.brand_slug=?');$q->execute([$brand]);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $i)ayooSoImportSimpleMaster($p,$brand,$i['product_name'],$i['category_name'],(int)round((float)$i['price_php']*100),$i['shared_image'],$report);
        ayooBrandAudit($p,$actor,'organizer.catalog.consolidated',null,['brand'=>$brand,'report'=>$report]);return $report;
    });
}
function ayooSoImportSimpleMaster(PDO $p,string $brand,string $name,string $category,int $minor,?string $image,array &$report):int {
    $stable='menu-'.hash('sha256',ayooSoKey($name));$q=$p->prepare('SELECT id FROM ayoo_so_products WHERE brand_slug=? AND stable_key=?');$q->execute([$brand,$stable]);$mid=(int)$q->fetchColumn();if($mid){ayooSoFillMissingImage($p,$mid,$image);return $mid;}
    $q=$p->prepare("SELECT m.id,p.name,p.product_type FROM ayoo_so_products m JOIN products p ON p.id=m.product_id WHERE m.brand_slug=?");$q->execute([$brand]);$matches=array_values(array_filter($q->fetchAll(PDO::FETCH_ASSOC),fn($r)=>ayooSoKey($r['name'])===ayooSoKey($name)));
    if(count($matches)===1&&in_array($matches[0]['product_type'],['simple','pabili_catalog'],true)){$mid=(int)$matches[0]['id'];ayooSoFillMissingImage($p,$mid,$image);return $mid;}
    $category=ayooSoCategoryName($name,$category);$mid=ayooSoMasterCreate($p,$brand,['stable_key'=>$stable,'name'=>$name,'category'=>$category,'price'=>$minor>0?(string)($minor/100):'']);$report['masters_added']++;
    $q=$p->prepare('SELECT product_id FROM ayoo_so_products WHERE id=?');$q->execute([$mid]);$pid=(int)$q->fetchColumn();
    $review=count($matches)>0||str_contains(mb_strtolower($category),'review');$p->prepare('UPDATE products SET image_url=?,publication_status=?,is_available=? WHERE id=?')->execute([$image,$minor>0&&!$review?'published':'draft',$minor>0&&!$review?1:0,$pid]);
    if($review){$p->prepare('UPDATE ayoo_so_products SET review_required=1 WHERE id=?')->execute([$mid]);ayooSoReview($p,$brand,'menu-master-'.$mid,'Menu definition or category needs review',['name'=>$name,'master_id'=>$mid,'possible_matches'=>array_column($matches,'id')]);$report['reviewed']++;}return $mid;
}
function ayooSoFillMissingImage(PDO $p,int $master,?string $image):void {
    if(!$image)return;$q=$p->prepare('SELECT p.id,p.image_url FROM ayoo_so_products m JOIN products p ON p.id=m.product_id WHERE m.id=? FOR UPDATE');$q->execute([$master]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row||trim((string)$row['image_url'])!=='')return;
    $p->prepare('UPDATE products SET image_url=?,catalog_version=catalog_version+1 WHERE id=?')->execute([$image,$row['id']]);ayooSoMasterChanged($p,(int)$row['id']);
}
function ayooSoMigrationAssignment(PDO $p,string $brand,string $branch,int $master,int $minor,string $availability,array $config,array &$report):int {
    $q=$p->prepare('SELECT id,price_override_minor FROM ayoo_so_assignments WHERE branch_key=? AND master_id=? FOR UPDATE');$q->execute([$branch,$master]);$old=$q->fetch(PDO::FETCH_ASSOC);
    if($old){if($minor>0&&$old['price_override_minor']!==null&&(int)$old['price_override_minor']!==$minor){ayooSoReview($p,$brand,'price-conflict-'.$old['id'].'-'.$minor,'Conflicting source prices retained for review',['branch'=>$branch,'master'=>$master,'kept_minor'=>$old['price_override_minor'],'other_minor'=>$minor]);$report['reviewed']++;}return (int)$old['id'];}
    $p->prepare('INSERT INTO ayoo_so_assignments(branch_key,brand_slug,master_id,availability,price_override_minor,price_known,configuration_overrides_json,revision) VALUES(?,?,?,?,?,?,?,?)')->execute([$branch,$brand,$master,$minor>0?$availability:'hidden',$minor>0?$minor:null,$minor>0?1:0,json_encode($config,JSON_THROW_ON_ERROR),ayooSoRevision($p)]);$report['assignments_added']++;return (int)$p->lastInsertId();
}
