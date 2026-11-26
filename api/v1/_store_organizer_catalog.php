<?php
declare(strict_types=1);
require_once __DIR__.'/_store_organizer.php';
require_once __DIR__.'/_vendor_visibility.php';
/** Enabled only by the final tested rollout marker, separate from installing tables. */
function ayooSoPublicReady(PDO $p):bool {
    if(!ayooSoReady($p))return false;
    // The Admin-managed branch/catalog tables are the rollout boundary. Version 11 was
    // previously a separate marker and caused upgraded sites to fall back to obsolete
    // Foodpanda-reference rows even though Store Organizer was already operational.
    try{$q=$p->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('ayoo_so_brands','ayoo_so_branches','ayoo_so_products','ayoo_so_assignments')");return (int)$q->fetchColumn()===4;}catch(PDOException $e){return false;}
}
function ayooSoOffer(PDO $p,int $offer,bool $lock=false):array {
    if(!ayooSoPublicReady($p)||$offer<=AYOO_SO_OFFER_OFFSET)throw new OutOfBoundsException('Product not found.');
    $id=$offer-AYOO_SO_OFFER_OFFSET;$q=$p->prepare('SELECT a.*,m.product_id,m.review_required,m.price_known master_price_known,c.name category_name,c.active category_active FROM ayoo_so_assignments a JOIN ayoo_so_products m ON m.id=a.master_id JOIN ayoo_so_categories c ON c.id=m.category_id WHERE a.id=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);$a=$q->fetch(PDO::FETCH_ASSOC);if(!$a)throw new OutOfBoundsException('Product not found.');
    $branch=ayooSoBranch($p,$a['branch_key']);if(!$branch)throw new OutOfBoundsException('Branch not found.');$a['branch']=$branch;
    if($lock){$q=$p->prepare('SELECT id FROM products WHERE id=? FOR UPDATE');$q->execute([$a['product_id']]);}
    return $a;
}
function ayooSoOfferDetail(PDO $p,int $offer,?int $vendor,bool $customer,?array $resolved=null,?array $masterDetail=null,?array $branchInventory=null):array {
    $a=$resolved??ayooSoOffer($p,$offer);$b=$a['branch'];
    if($vendor!==null&&(int)$b['vendor_id']!==$vendor)throw new InvalidArgumentException('Products must come from the selected physical branch.');
    $branchVisible=($b['model']==='smart_pabili'||ayooVendorPubliclyVisible($p,(int)($b['vendor_id']??0)))&&($b['model']==='smart_pabili'
        ?(!empty($b['vendor_id'])&&$b['brand_status']==='active'&&!empty($b['type_active']))
        :($b['status']==='active'&&!empty($b['pin_verified'])&&!empty($b['owner_verified'])&&!empty($b['vendor_id'])&&$b['brand_status']==='active'&&!empty($b['type_active'])));
    if($customer&&$b['model']==='smart_pabili'){require_once __DIR__.'/_pabili_catalog.php';if(!ayooPcPartnerDiscoveryAllowed($p,(string)$b['brand_slug'],(string)$b['branch_key']))throw new OutOfBoundsException('Product not found.');}
    if($customer&&(!$branchVisible||!$a['category_active']||$a['review_required']||in_array($a['availability'],['hidden','not_sold'],true)))throw new OutOfBoundsException('Product not found.');
    $d=$masterDetail??ayooCatalogDetail($p,(int)$a['product_id'],null,false);$product=&$d['product'];$canonicalId=(int)$product['id'];$config=ayooSoJson($a['configuration_overrides_json']);
    if($customer&&$product['service_type']==='pharmacy'&&$product['regulatory_status']!=='approved')throw new OutOfBoundsException('Product not found.');
    if($customer){$d['variants']=array_values(array_filter($d['variants'],fn($v)=>$v['status']!=='archived'));$d['modifier_groups']=array_values(array_filter($d['modifier_groups'],fn($g)=>$g['status']!=='archived'));foreach($d['modifier_groups'] as &$group)$group['options']=array_values(array_filter($group['options'],fn($o)=>$o['status']!=='archived'));unset($group);}
    $known=$a['price_override_minor']!==null?(bool)$a['price_known']:(bool)$a['master_price_known'];$minor=$a['price_override_minor']!==null?(int)$a['price_override_minor']:(int)round($product['price']*100);
    $available=$a['availability']==='available'&&$known&&$minor>0&&$product['publication_status']==='published'&&$product['is_available']&&!$a['review_required']&&(bool)$a['category_active'];
    if($product['service_type']==='pharmacy'&&!empty($d['compliance']['prescription_required'])){$available=false;$product['ordering_message']='Use the existing pharmacy prescription request and review flow for this item.';}
    // Inventory stays at the physical branch; catalog owner stock is never shared across branches.
    if($branchInventory!==null)$legacy=$branchInventory['products'][$a['id']]??null;else{$q=$p->prepare('SELECT lp.legacy_product_id,p.stock_quantity,p.is_available,p.publication_status FROM ayoo_so_legacy_products lp JOIN products p ON p.id=lp.legacy_product_id WHERE lp.assignment_id=? AND p.vendor_id=? ORDER BY lp.legacy_product_id LIMIT 1');$q->execute([$a['id'],$b['vendor_id']]);$legacy=$q->fetch(PDO::FETCH_ASSOC)?:null;}
    $product['stock_quantity']=$legacy&&$legacy['stock_quantity']!==null?(float)$legacy['stock_quantity']:null;
    if($legacy&&(!$legacy['is_available']||$legacy['publication_status']!=='published'||($legacy['stock_quantity']!==null&&(float)$legacy['stock_quantity']<=0)))$available=false;
    if($branchInventory!==null)$variants=$branchInventory['variants'][$a['id']]??[];else{$q=$p->prepare('SELECT l.master_variant_id,v.* FROM ayoo_so_variant_links l JOIN product_variants v ON v.id=l.legacy_variant_id WHERE l.assignment_id=?');$q->execute([$a['id']]);$variants=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $v)$variants[(int)$v['master_variant_id']]=$v;}
    foreach($d['variants'] as &$v){$globalAvailable=$v['status']==='active';$override=$config['variants'][ayooSoVariantKey($v)]??null;if($override){if(isset($override['price_minor'])){$v['price_minor']=(int)$override['price_minor'];$v['price']=$v['price_minor']/100;}if(isset($override['status']))$v['status']=$override['status'];if(isset($override['sku']))$v['sku']=$override['sku'];}
        $stock=$variants[$v['id']]??null;$v['branch_stock_supported']=$stock!==null;$v['track_inventory']=$stock?(bool)$stock['track_inventory']:false;$v['stock_quantity']=$stock&&$stock['stock_quantity']!==null?(float)$stock['stock_quantity']:null;$v['available']=$globalAvailable&&$v['status']==='active'&&(!$stock||$stock['status']==='active')&&(!$v['track_inventory']||$v['stock_quantity']>0);
    }unset($v);
    foreach($d['modifier_groups'] as &$g){if($g['status']==='active'&&isset($config['groups'][$g['name']]))$g['status']=$config['groups'][$g['name']];foreach($g['options'] as &$o){$override=$config['options'][ayooSoOptionKey($g['name'],$o['name'])]??null;if($override){if(isset($override['price_delta_minor'])){$o['price_delta_minor']=(int)$override['price_delta_minor'];$o['price_delta']=$o['price_delta_minor']/100;}if($o['status']==='active'&&isset($override['status']))$o['status']=$override['status'];}}unset($o);if($g['min_select']>0&&($g['status']!=='active'||count(array_filter($g['options'],fn($o)=>$o['status']==='active'))<$g['min_select']))$available=false;}unset($g);
    if($customer)$d['modifier_groups']=array_values(array_filter($d['modifier_groups'],fn($g)=>$g['status']==='active'));
    foreach($d['bundle_groups'] as &$g)foreach($g['components'] as &$c){$override=$config['bundles'][hash('sha256',json_encode([$g['name'],$c['product_name'],$c['variant_title']],JSON_UNESCAPED_UNICODE))]??null;if(isset($override['price_delta_minor']))$c['price_delta_minor']=(int)$override['price_delta_minor'];}unset($g,$c);
    if(str_starts_with((string)($product['description']??''),'User-supplied photo reference.'))$product['description']='';
    $product['id']=$offer;$product['vendor_id']=(int)$b['vendor_id'];$product['price']=$minor/100;$product['regular_price']=$minor/100;$product['from_price']=$minor/100;$product['from_price_minor']=$minor;$product['category']=$a['category_name'];$product['catalog_version']=(int)$a['revision'];$product['is_available']=$available;
    if($product['has_variants']){$prices=array_map(fn($v)=>$v['price_minor'],array_filter($d['variants'],fn($v)=>$v['available']));if($prices){$product['from_price_minor']=min($prices);$product['from_price']=min($prices)/100;$product['price']=$product['from_price'];}else $product['is_available']=false;}
    $d['_organizer']=['offer_id'=>$offer,'assignment_id'=>(int)$a['id'],'master_product_id'=>$canonicalId,'branch_key'=>$a['branch_key'],'brand_slug'=>$a['brand_slug'],'vendor_id'=>(int)$b['vendor_id'],'revision'=>(int)$a['revision'],'legacy_product_id'=>$legacy?(int)$legacy['legacy_product_id']:null,'pickup_address'=>$b['address_text'],'pickup_latitude'=>$b['latitude'],'pickup_longitude'=>$b['longitude']];
    if($customer&&(!$known||$minor<1||$product['publication_status']!=='published'))throw new OutOfBoundsException('Product not found.');
    return $d;
}
function ayooSoFinalizeQuote(PDO $p,array $quote,array $detail):array {
    $ctx=$detail['_organizer']??null;if(!$ctx)return $quote;
    if(!$detail['product']['is_available'])throw new RuntimeException($detail['product']['ordering_message']??'This product is unavailable at the selected branch.');
    $b=ayooSoBranch($p,$ctx['branch_key']);if(!$b||!$b['vendor_id']||($b['model']!=='smart_pabili'&&($b['status']!=='active'||!$b['pin_verified']||!$b['owner_verified'])))throw new RuntimeException('This branch is unavailable. Review your selected store.');
    $quote['offer_id']=$ctx['offer_id'];$quote['vendor_id']=$ctx['vendor_id'];$quote['product_id']=$ctx['master_product_id'];$quote['snapshot']['product_id']=$ctx['master_product_id'];$quote['snapshot']['organizer']=$ctx;
    $stock=$quote;$stock['product_id']=$ctx['legacy_product_id']??$quote['product_id'];
    if($quote['variant_id']){
        $q=$p->prepare('SELECT legacy_variant_id FROM ayoo_so_variant_links WHERE assignment_id=? AND master_variant_id=?');$q->execute([$ctx['assignment_id'],$quote['variant_id']]);$legacy=$q->fetchColumn();if($quote['tracked_stock']&&!$legacy)throw new RuntimeException('Branch inventory mapping needs review.');$stock['variant_id']=$legacy?(int)$legacy:null;
    }
    $stock['component_stock_quotes']=[];
    foreach($stock['rows'] as &$row){
        $target=$row['linked_variant_id']??($row['component']['variant_id']??null);$product=$row['component']['product_id']??null;if(!$target&&!$product)continue;
        $component=ayooSoComponentStock($p,$ctx,$target?(int)$target:null,$product?(int)$product:null,(float)$row['quantity']*(float)$quote['quantity']);
        // Only physical tracked inventory is consumed; shared master counters are never charged.
        if(isset($row['linked_variant_id']))$row['linked_variant_id']=null;elseif(isset($row['component']))$row['component']['variant_id']=null;
        if($component!==null)$stock['component_stock_quotes'][]=$component;
    }unset($row);$quote['stock_quote']=$stock;return $quote;
}

/** Resolve each configured component at the same physical branch, including explicit untracked assignments. */
function ayooSoComponentStock(PDO $p,array $context,?int $variant,?int $product,float $quantity):?array {
    if($variant){$q=$p->prepare('SELECT product_id FROM product_variants WHERE id=?');$q->execute([$variant]);$owner=$q->fetchColumn();if(!$owner||($product!==null&&(int)$owner!==$product))throw new RuntimeException('A configured component SKU needs review.');$product=(int)$owner;}
    $q=$p->prepare('SELECT a.id FROM ayoo_so_assignments a JOIN ayoo_so_products m ON m.id=a.master_id WHERE a.branch_key=? AND m.product_id=? AND a.brand_slug=?');$q->execute([$context['branch_key'],$product,$context['brand_slug']]);$assignment=$q->fetchColumn();if(!$assignment)throw new RuntimeException('A selected add-on or combo is not sold at this branch.');
    $d=ayooSoOfferDetail($p,AYOO_SO_OFFER_OFFSET+(int)$assignment,(int)$context['vendor_id'],true);if(!$d['product']['is_available'])throw new RuntimeException('A selected add-on or combo is unavailable at this branch.');
    $legacy=$d['_organizer']['legacy_product_id'];$mapped=null;$tracked=false;
    if($variant){$selected=null;foreach($d['variants'] as $v)if($v['id']===$variant)$selected=$v;if(!$selected||!$selected['available'])throw new RuntimeException('A selected component SKU is unavailable at this branch.');$tracked=$selected['track_inventory'];$stock=$selected['stock_quantity'];
        $q=$p->prepare('SELECT legacy_variant_id FROM ayoo_so_variant_links WHERE assignment_id=? AND master_variant_id=?');$q->execute([$assignment,$variant]);$mapped=$q->fetchColumn()?:null;
    }else{if($d['product']['has_variants'])throw new RuntimeException('Select a specific SKU for this combo component.');$stock=$d['product']['stock_quantity'];$tracked=$stock!==null;}
    if(!$tracked)return null;if(!$legacy||($variant&&!$mapped))throw new RuntimeException('Branch component inventory mapping needs review.');if((float)$stock<$quantity)throw new RuntimeException('A selected add-on or combo does not have enough stock.');
    return ['product_id'=>(int)$legacy,'variant_id'=>$mapped?(int)$mapped:null,'tracked_stock'=>true,'quantity'=>$quantity,'rows'=>[]];
}
