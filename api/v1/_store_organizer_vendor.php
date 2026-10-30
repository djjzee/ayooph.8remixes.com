<?php
declare(strict_types=1);
require_once __DIR__.'/_store_organizer_branch_catalog.php';
/** Existing Vendor catalog UI is retained. Shared definitions are Admin-owned; branch overrides are vendor-scoped. */
function ayooSoVendorBranch(PDO $p,int $vendor):?array {return ayooSoPublicReady($p)?ayooSoBranchVendor($p,$vendor):null;}
function ayooSoVendorProducts(PDO $p,int $vendor):?array {
    $branch=ayooSoVendorBranch($p,$vendor);if(!$branch)return null;$out=[];
    foreach(ayooSoAssignments($p,$branch['branch_key']) as $a){$d=ayooSoOfferDetail($p,AYOO_SO_OFFER_OFFSET+(int)$a['id'],$vendor,false);$prod=$d['product'];$prod['effective_price']=$prod['price'];$prod['promo_price']=null;$prod['is_popular']=false;$prod['is_limited_deal']=false;$prod['brand_managed']=true;$prod['branch_availability']=$a['availability'];$prod['publication_status']=match($a['availability']){'hidden'=>'draft','not_sold'=>'archived','out_of_stock'=>'unavailable',default=>$prod['publication_status']};$prod['organizer_stock_supported']=!empty($d['_organizer']['legacy_product_id']);$prod['created_at']=null;$prod['updated_at']=null;$out[]=$prod;}
    return $out;
}
function ayooSoVendorOfferId(PDO $p,int $vendor,int $id):int {
    if($id>AYOO_SO_OFFER_OFFSET){$a=ayooSoOffer($p,$id);if((int)$a['branch']['vendor_id']!==$vendor)throw new OutOfBoundsException('Product not found.');return $id;}
    $q=$p->prepare('SELECT a.id FROM ayoo_so_legacy_products l JOIN ayoo_so_assignments a ON a.id=l.assignment_id JOIN ayoo_so_branches b ON b.branch_key=a.branch_key WHERE l.legacy_product_id=? AND b.vendor_id=?');$q->execute([$id,$vendor]);$a=$q->fetchColumn();if($a===false)throw new RuntimeException('This branch uses the shared brand catalog. Refresh Products before editing.');return AYOO_SO_OFFER_OFFSET+(int)$a;
}
function ayooSoVendorDetail(PDO $p,int $vendor,int $id):?array {
    if(!ayooSoVendorBranch($p,$vendor))return null;$offer=ayooSoVendorOfferId($p,$vendor,$id);$d=ayooSoOfferDetail($p,$offer,$vendor,false);$d['product']['brand_managed']=true;$d['product']['organizer_stock_supported']=!empty($d['_organizer']['legacy_product_id']);$availability=ayooSoOffer($p,$offer)['availability'];$d['product']['branch_availability']=$availability;$d['product']['publication_status']=match($availability){'hidden'=>'draft','not_sold'=>'archived','out_of_stock'=>'unavailable',default=>$d['product']['publication_status']};$d['variants']=array_values(array_filter($d['variants'],fn($v)=>$v['status']!=='archived'));$d['modifier_groups']=array_values(array_filter($d['modifier_groups'],fn($g)=>$g['status']!=='archived'));foreach($d['modifier_groups'] as &$g)$g['options']=array_values(array_filter($g['options'],fn($o)=>$o['status']!=='archived'));unset($g);return $d;
}
function ayooSoVendorDefinitionCheck(array $current,array $input):void {
    $p=$current['product'];foreach(['name','description','category','service_type','product_type','sale_unit'] as $field)if(array_key_exists($field,$input)&&trim((string)$input[$field])!==trim((string)($p[$field]??'')))throw new InvalidArgumentException('AYOO manages shared names, categories, photos and product options. Edit this branchâ€™s prices and availability only.');
    foreach(['quantity_step','max_order_quantity'] as $field)if(isset($input[$field])&&$input[$field]!==''&&(float)$input[$field]!== (float)($p[$field]??0))throw new InvalidArgumentException('Shared quantity rules are managed by AYOO.');
    if(($input['promo_price']??'')!==''&&$input['promo_price']!==null)throw new InvalidArgumentException('Set the branch price directly. Shared catalog promo rules are managed by AYOO.');
}
function ayooSoVendorOverrideInput(array $detail,array $input):array {
    ayooSoVendorDefinitionCheck($detail,$input);$p=$detail['product'];$out=['revision'=>(int)($input['expected_catalog_version']??$input['catalog_version']??0),'preserve_inherited'=>true];
    $publication=(string)($input['publication_status']??($p['is_available']?'published':'unavailable'));
    if(!in_array($publication,['draft','published','unavailable','archived'],true))throw new InvalidArgumentException('Invalid publication status.');$out['availability']=match($publication){'draft'=>'hidden','archived'=>'not_sold','unavailable'=>'out_of_stock',default=>'available'};
    if(array_key_exists('is_available',$input)&&!filter_var($input['is_available'],FILTER_VALIDATE_BOOLEAN))$out['availability']='out_of_stock';
    if(!$p['has_variants']&&array_key_exists('price',$input))$out['price']=$input['price'];
    if(array_key_exists('stock_quantity',$input))$out['stock_quantity']=$input['stock_quantity'];
    $valueKeys=[];$incomingAttributes=[];foreach($input['attributes']??[] as $a){$values=[];foreach($a['values']??[] as $v){$label=is_array($v)?(string)($v['value']??''):(string)$v;$key=is_array($v)?(string)($v['key']??$label):$label;$valueKeys[$key]=['attribute'=>(string)$a['name'],'value'=>$label];$values[]=$label;}$incomingAttributes[(string)$a['name']]=$values;}
    if(array_key_exists('attributes',$input)){$currentAttributes=[];foreach($detail['attributes'] as $a)$currentAttributes[$a['name']]=array_column($a['values'],'value');if($incomingAttributes!==$currentAttributes)throw new InvalidArgumentException('Shared sizes and variant attributes are managed by AYOO.');}
    $known=[];foreach($detail['variants'] as $v)if($v['status']!=='archived')$known[ayooSoVariantKey($v)]=$v;
    if(isset($input['variants'])){$seen=[];foreach($input['variants'] as $v){$values=[];foreach($v['value_keys']??[] as $key){if(!isset($valueKeys[(string)$key]))throw new InvalidArgumentException('Refresh the shared variant configuration.');$values[]=$valueKeys[(string)$key];}$key=ayooSoVariantKey(['values'=>$values,'title'=>$v['title']??'']);if(!isset($known[$key])||isset($seen[$key]))throw new InvalidArgumentException('Adding or removing shared SKU definitions requires AYOO Admin.');$seen[$key]=true;$old=$known[$key];if(isset($v['title'])&&$v['title']!==$old['title'])throw new InvalidArgumentException('Shared SKU names are managed by AYOO.');$out['variant_prices'][$old['id']]=$v['price']??'';$status=(string)($v['status']??'active');$out['variant_status'][$old['id']]=$status==='active'?'active':'unavailable';if(array_key_exists('stock_quantity',$v))$out['variant_stock'][$old['id']]=$v['stock_quantity'];}if(count($seen)!==count($known))throw new InvalidArgumentException('Keep every shared SKU; mark unavailable SKUs out of stock.');}
    if(isset($input['modifier_groups'])){$knownGroups=[];foreach($detail['modifier_groups'] as $g)if($g['status']!=='archived')$knownGroups[$g['name']]=$g;$seen=[];
        foreach($input['modifier_groups'] as $g){$name=(string)($g['name']??'');if(!isset($knownGroups[$name])||isset($seen[$name]))throw new InvalidArgumentException('Shared option groups are managed by AYOO.');$seen[$name]=true;$old=$knownGroups[$name];foreach(['kind','selection_mode','min_select','max_select','allow_quantity','allow_note','free_selection_count'] as $f)if(isset($g[$f])&&(string)$g[$f]!== (string)$old[$f])throw new InvalidArgumentException('Shared option rules are managed by AYOO.');$options=[];foreach($old['options'] as $o)if($o['status']!=='archived')$options[$o['name']]=$o;$seenOptions=[];foreach($g['options']??[] as $o){$name=(string)($o['name']??'');if(!isset($options[$name])||isset($seenOptions[$name]))throw new InvalidArgumentException('Shared add-on names are managed by AYOO.');$seenOptions[$name]=true;$oldOption=$options[$name];$out['option_prices'][$oldOption['id']]=isset($o['price_delta_minor'])?$o['price_delta_minor']/100:($o['price_delta']??'');if(isset($o['status']))$out['option_status'][$oldOption['id']]=$o['status']==='active'?'active':'unavailable';}if(count($seenOptions)!==count($options))throw new InvalidArgumentException('Keep all shared options and mark unavailable choices out of stock.');}
        if(count($seen)!==count($knownGroups))throw new InvalidArgumentException('Keep the shared option groups.');
    }
    if(isset($input['bundle_groups'])){$groups=[];foreach($detail['bundle_groups'] as $g)$groups[$g['name']]=$g;$seen=[];foreach($input['bundle_groups'] as $g){$name=(string)($g['name']??'');if(!isset($groups[$name])||isset($seen[$name]))throw new InvalidArgumentException('Shared combo definitions are managed by AYOO.');$seen[$name]=true;$old=$groups[$name];foreach(['min_select','max_select'] as $f)if(isset($g[$f])&&(int)$g[$f]!==$old[$f])throw new InvalidArgumentException('Shared combo rules are managed by AYOO.');$known=[];foreach($old['components'] as $c)$known[$c['product_id'].'|'.($c['variant_id']??0).'|'.$c['quantity']]=$c;$used=[];foreach($g['components']??[] as $c){$key=(int)($c['product_id']??0).'|'.(int)($c['variant_id']??0).'|'.(float)($c['quantity']??1);if(!isset($known[$key])||isset($used[$key]))throw new InvalidArgumentException('Shared combo components are managed by AYOO.');$used[$key]=true;$out['bundle_prices'][$known[$key]['id']]=isset($c['price_delta_minor'])?$c['price_delta_minor']/100:($c['price_delta']??'');}if(count($used)!==count($known))throw new InvalidArgumentException('Keep all shared combo components.');}if(count($seen)!==count($groups))throw new InvalidArgumentException('Keep every shared combo group.');}
    return $out;
}
function ayooSoVendorSave(PDO $p,int $vendor,array $input,int $actor):?array {
    $branch=ayooSoVendorBranch($p,$vendor);if(!$branch)return null;if($branch['model']!=='partner_vendor')throw new RuntimeException('AYOO manages Smart Pabili catalog changes.');
    $id=(int)($input['id']??0);if($id<1)throw new InvalidArgumentException('Ask AYOO Admin to add products to this shared brand catalog. You can edit your branch prices and availability.');$offer=ayooSoVendorOfferId($p,$vendor,$id);
    $own=!$p->inTransaction();if($own)$p->beginTransaction();try{$a=ayooSoOffer($p,$offer,true);$detail=ayooSoOfferDetail($p,$offer,$vendor,false);if(!isset($input['expected_catalog_version'])&&!isset($input['catalog_version'])&&(int)($input['catalog_schema_version']??1)<2)$input['expected_catalog_version']=(int)$a['revision'];$change=ayooSoVendorOverrideInput($detail,$input);ayooSoSaveBranchProduct($p,$branch['branch_key'],(int)$a['id'],$change,$actor,$vendor);if($own)$p->commit();return ayooSoVendorDetail($p,$vendor,$offer);}catch(Throwable $e){if($own&&$p->inTransaction())$p->rollBack();throw $e;}
}
function ayooSoVendorAvailability(PDO $p,int $vendor,int $id,string $availability,int $actor):bool {
    $branch=ayooSoVendorBranch($p,$vendor);if(!$branch)return false;if($branch['model']!=='partner_vendor')throw new RuntimeException('AYOO manages Smart Pabili catalog changes.');$offer=ayooSoVendorOfferId($p,$vendor,$id);$own=!$p->inTransaction();if($own)$p->beginTransaction();try{$a=ayooSoOffer($p,$offer,true);ayooSoSaveBranchProduct($p,$branch['branch_key'],(int)$a['id'],['revision'=>(int)$a['revision'],'availability'=>$availability],$actor,$vendor);if($own)$p->commit();return true;}catch(Throwable $e){if($own&&$p->inTransaction())$p->rollBack();throw $e;}
}

function ayooSoVendorCategories(PDO $p,int $vendor):?array {
    if(!ayooSoVendorBranch($p,$vendor))return null;$categories=[];
    foreach(ayooSoVendorProducts($p,$vendor) as $product){if($product['branch_availability']==='not_sold')continue;$name=(string)$product['category'];if(!isset($categories[$name]))$categories[$name]=['id'=>-count($categories)-1,'name'=>$name,'sort_order'=>count($categories),'product_count'=>0];$categories[$name]['product_count']++;}
    return array_values($categories);
}
function ayooSoVendorProductStats(PDO $p,int $vendor):?array {
    $products=ayooSoVendorProducts($p,$vendor);if($products===null)return null;$result=['total_products'=>0,'available_products'=>0,'sold_out'=>0,'sold_out_products'=>0];
    foreach($products as $product){if($product['branch_availability']==='not_sold')continue;$result['total_products']++;if($product['is_available'])$result['available_products']++;if($product['branch_availability']==='out_of_stock'||($product['stock_quantity']!==null&&(float)$product['stock_quantity']<=0)){$result['sold_out']++;$result['sold_out_products']++;}}
    return $result;
}

/** Keep verified branch identity and weekly hours synchronized through its management record. */
function ayooSoVendorProfileGuard(PDO $p,int $vendor,array $input):void {
    if(!ayooSoVendorBranch($p,$vendor))return;if(!$p->inTransaction())throw new LogicException('Profile changes require a transaction.');
    $q=$p->prepare('SELECT v.business_name,v.business_type,v.address,v.latitude,v.longitude,vp.opening_time,vp.closing_time FROM vendors v LEFT JOIN vendor_profiles vp ON vp.vendor_id=v.id WHERE v.id=? FOR UPDATE');$q->execute([$vendor]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)throw new OutOfBoundsException('Store not found.');
    foreach(['business_name','business_type','address'] as $field)if(trim((string)($input[$field]??''))!==trim((string)$row[$field]))throw new RuntimeException('Ask AYOO Admin to update this verified branch name, address or pickup pin in Store Organizer. Your branch prices, availability and preparation settings remain editable.');
    foreach(['latitude','longitude'] as $field)if(abs((float)($input[$field]??0)-(float)$row[$field])>0.000001)throw new RuntimeException('Update the verified pickup pin through AYOO Admin before moving this branch.');
    foreach(['opening_time','closing_time'] as $field)if(trim((string)($input[$field]??''))!==substr((string)$row[$field],0,5))throw new RuntimeException('Ask AYOO Admin to update this branch’s weekly schedule in Store Organizer. You can still pause or resume orders from this app.');
}

function ayooSoAdminCatalogAllowed(PDO $p,int $admin):bool {
    if($admin<1)return false;$q=$p->prepare("SELECT u.status,ap.admin_level,ap.role_id FROM users u JOIN admin_profiles ap ON ap.user_id=u.id WHERE u.id=? AND u.role='admin'");$q->execute([$admin]);$a=$q->fetch(PDO::FETCH_ASSOC);if(!$a||$a['status']!=='active')return false;if($a['admin_level']==='master')return true;
    $q=$p->prepare("SELECT 1 FROM admin_role_permissions WHERE role_id=? AND permission_key='products.manage'");$q->execute([$a['role_id']]);return (bool)$q->fetchColumn();
}
