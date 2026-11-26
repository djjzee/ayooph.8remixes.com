<?php
declare(strict_types=1);
require_once __DIR__.'/_store_organizer_dispatch.php';
require_once __DIR__.'/_vendor_visibility.php';
require_once __DIR__.'/_catalog.php';
function ayooSoBranchInventory(PDO $p,array $branch):array {
    $out=['products'=>[],'variants'=>[]];
    $q=$p->prepare('SELECT l.assignment_id,l.legacy_product_id,p.stock_quantity,p.is_available,p.publication_status FROM ayoo_so_legacy_products l JOIN ayoo_so_assignments a ON a.id=l.assignment_id JOIN products p ON p.id=l.legacy_product_id WHERE a.branch_key=? AND p.vendor_id=? ORDER BY l.legacy_product_id');$q->execute([$branch['branch_key'],$branch['vendor_id']]);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$out['products'][$r['assignment_id']]??=$r;
    $q=$p->prepare('SELECT l.assignment_id,l.master_variant_id,v.* FROM ayoo_so_variant_links l JOIN ayoo_so_assignments a ON a.id=l.assignment_id JOIN product_variants v ON v.id=l.legacy_variant_id WHERE a.branch_key=?');$q->execute([$branch['branch_key']]);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$out['variants'][$r['assignment_id']][(int)$r['master_variant_id']]=$r;
    return $out;
}
function ayooSoAerialDistanceMeters(float $fromLat,float $fromLng,float $toLat,float $toLng):int {
    $lat=deg2rad($toLat-$fromLat);$lng=deg2rad($toLng-$fromLng);$h=sin($lat/2)**2+cos(deg2rad($fromLat))*cos(deg2rad($toLat))*sin($lng/2)**2;
    return (int)round(6371008.8*2*asin(min(1,sqrt($h))));
}
function ayooSoStorefronts(PDO $p,string $model,?float $lat,?float $lng,string $fulfillment='delivery'):array {
    if(!ayooSoPublicReady($p))return [];$out=[];$groups=[];$masterDetails=[];$point=ayooBrandPoint($lat,$lng);$pickup=$model==='partner_vendor'&&$fulfillment==='pickup';
    if($model==='smart_pabili'&&!$point)return [];
    foreach(ayooSoBranches($p) as $b){
        if($b['model']!==$model||$b['brand_status']!=='active'||!$b['type_active'])continue;
        if($model==='smart_pabili'&&!ayooPcPartnerDiscoveryAllowed($p,(string)$b['brand_slug'],(string)$b['branch_key']))continue;
        // Reject far-away branches before vendor/account, inventory, media and
        // product queries. Discovery still performs its exact aerial check.
        if($point&&!$pickup&&(!ayooBrandPoint($b['latitude'],$b['longitude'])||ayooSoAerialDistanceMeters((float)$b['latitude'],(float)$b['longitude'],(float)$lat,(float)$lng)>ayooPcLimits($p)['delivery_km']*1000))continue;
        $vendorId=$b['vendor_id']?(int)$b['vendor_id']:null;
        if($vendorId!==null){$modeColumn=ayooSpReady($p)?'v.fulfillment_mode':"'partner_vendor' fulfillment_mode";$q=$p->prepare('SELECT v.is_open,'. $modeColumn .',u.status account_status,COALESCE(vp.minimum_order,0) minimum_order,COALESCE(vp.preparation_minutes,20) preparation_minutes FROM vendors v JOIN users u ON u.id=v.user_id LEFT JOIN vendor_profiles vp ON vp.vendor_id=v.id WHERE v.id=?');$q->execute([$vendorId]);$v=$q->fetch(PDO::FETCH_ASSOC);if(!$v||$v['account_status']!=='active'||($v['fulfillment_mode']??'partner_vendor')!==$model)continue;if($model!=='smart_pabili'&&(!ayooVendorPubliclyVisible($p,$vendorId)||ayooPcHidden($p,$vendorId)))continue;}
        else{$v=['is_open'=>0,'fulfillment_mode'=>$model,'account_status'=>'inactive','minimum_order'=>0,'preparation_minutes'=>20];}
        // Partner branches retain their existing approval/service-area policy.
        if($model==='partner_vendor'){if($vendorId===null)continue;$review=ayooBrandReviewForVendor($p,$vendorId);if(!$review||!ayooBrandApproved($review))continue;}
        $catalogTest=$vendorId!==null&&ayooSpCatalogTestCheckout($p,$vendorId);
        $route=null;$rider=null;$defaults=ayooSoJson($b['defaults_json']);$branchCatalogReady=$catalogTest||($b['status']==='active'&&!empty($b['pin_verified'])&&($model==='smart_pabili'||!empty($b['owner_verified'])));$reason=$branchCatalogReady?'':($b['status']!=='active'?'Branch setup is currently inactive':(empty($b['pin_verified'])?'Pickup entrance requires Admin verification':'Branch identity requires Admin verification'));
        if($pickup&&!ayooFindServiceCityByPoint($p,(float)$b['latitude'],(float)$b['longitude'],'vendor'))continue;
        if($point&&!$pickup){$route=ayooPcDiscoveryRoute($p,$b,(float)$lat,(float)$lng);if(!$route)continue;}
        $hours=ayooBrandOperatingStatus($p,$b['branch_key']);$products=[];$inventory=ayooSoBranchInventory($p,$b);
        foreach(ayooSoAssignments($p,$b['branch_key']) as $a){if(in_array($a['availability'],['hidden','not_sold'],true)||$a['review_required']||!$a['category_active'])continue;
            $offer=AYOO_SO_OFFER_OFFSET+(int)$a['id'];$a['branch']=$b;$masterDetails[$a['product_id']]??=ayooCatalogDetail($p,(int)$a['product_id'],null,false);try{$d=ayooSoOfferDetail($p,$offer,$vendorId??0,$branchCatalogReady,$a,$masterDetails[$a['product_id']],$inventory);}catch(OutOfBoundsException $e){continue;}$prod=$d['product'];$prod['id']=(string)$offer;$prod['store_id']=$vendorId!==null?(string)$vendorId:'catalog:'.$b['branch_key'];$image=(string)($prod['image_url']??'');$prod['image_url']=$image===''?null:(preg_match('~^https://~i',$image)?$image:'/'.ltrim($image,'/'));$prod['is_popular']=false;$prod['emoji']='🛍️';$prod['price_kind']='admin';$products[]=$prod;
        }
        $active=array_values(array_filter($products,fn($r)=>$r['is_available']));
        if(!$point&&!$pickup)$reason='Choose your delivery address';elseif($reason===''){if($hours['operating_is_open']!==true)$reason=$hours['operating_label'];elseif($vendorId===null)$reason='Pabili purchasing setup incomplete';elseif(!$v['is_open'])$reason='Ordering is temporarily paused';elseif(!$active)$reason=(strtolower((string)$b['service_kind'])==='food'?'Menu':'Items').' not available for this branch';}
        // Catalog/cart eligibility is about listed goods and the branch, not
        // the provider's outbound QR entitlement or Purchase Fund balance.
        $cartEligible=$model==='smart_pabili'?!empty($active):($reason==='');
        if($reason===''&&$model==='smart_pabili'&&$vendorId!==null)try{ayooPcPurchasePreflight($p,$vendorId,(int)round(min(array_column($active,'price'))*100));}catch(RuntimeException $e){$reason=$e->getMessage();}
        $checkoutReady=$reason==='';
        $cartReason=$cartEligible?'':$reason;
        // Rider routing is intentionally deferred until selected-branch quote/
        // checkout. Home must not calculate every rider route for every branch.
        $media=[];if(ayooPcMediaReady($p)){$q=$p->prepare('SELECT COALESCE(b.banner_path,m.banner_path) banner_path,COALESCE(b.poster_path,m.poster_path) poster_path FROM ayoo_pabili_brand_media m LEFT JOIN ayoo_pabili_branch_media b ON b.branch_key=? WHERE m.brand_slug=?');$q->execute([$b['branch_key'],$b['brand_slug']]);$media=$q->fetch(PDO::FETCH_ASSOC)?:[];if(!$media){$q=$p->prepare('SELECT banner_path,poster_path FROM ayoo_pabili_branch_media WHERE branch_key=?');$q->execute([$b['branch_key']]);$media=$q->fetch(PDO::FETCH_ASSOC)?:[];}}
        $travel=$rider&&$route['duration_seconds']!==null?max((int)$rider['pickup_eta_seconds'],$model==='partner_vendor'?(int)$v['preparation_minutes']*60:0)+(int)$route['duration_seconds']:null;
        $storeId=$vendorId!==null?(string)$vendorId:'catalog:'.$b['branch_key'];$store=$hours+['id'=>$storeId,'name'=>$b['display_name'],'brand_slug'=>$b['brand_slug'],'brand_name'=>$b['display_name'],'branch_name'=>$b['branch_name'],'branch_recommended'=>false,'branch_eligible'=>$cartEligible,'branch_message'=>$cartReason,'checkout_ready'=>$checkoutReady,'checkout_message'=>$reason,'branch_error_title'=>$reason===AYOO_SO_RIDER_MESSAGE?'Riders Unavailable':null,'branch_route_km'=>$route?$route['distance_meters']/1000:null,'type'=>$b['service_kind'],'address'=>$b['address_text'],'latitude'=>(float)$b['latitude'],'longitude'=>(float)$b['longitude'],'is_open'=>$model==='smart_pabili'?($hours['operating_is_open']===true):($reason===''),'opening_time'=>null,'closing_time'=>null,'minimum_order'=>$model==='partner_vendor'?(float)$v['minimum_order']:0,'preparation_minutes'=>$model==='partner_vendor'?(int)$v['preparation_minutes']:null,'rating'=>0,'review_count'=>0,'delivery_minutes'=>$travel!==null?(string)(int)ceil($travel/60).' min travel':($pickup?'Pickup at store':'Travel estimate at checkout'),'subtitle'=>$b['branch_name'],'logo_url'=>ayooPcMediaUrl($b['effective_logo']),'image_url'=>ayooPcMediaUrl($b['effective_logo']),'banner_url'=>ayooPcMediaUrl($media['banner_path']??null),'poster_url'=>ayooPcMediaUrl($media['poster_path']??null),'categories'=>array_values(array_unique(array_column($products,'category'))),'products'=>$products,'fulfillment_mode'=>$model,'catalog_source'=>$model==='smart_pabili'?'pabili':'organizer','catalog_branch_key'=>$b['branch_key'],'organizer_store_type'=>$b['type_key'],'rider_pickup_eta_seconds'=>$rider['pickup_eta_seconds']??null,'branch_travel_seconds'=>$travel,'assisted_purchase_disclosure'=>$model==='smart_pabili'?AYOO_PC_DISCLOSURE:null];
        $store['cart_eligible']=$cartEligible;$store['catalog_test']=$catalogTest;$store['sandbox_model2']=$catalogTest;
        if($catalogTest)$store['assisted_purchase_disclosure']='TEST checkout. Customer e-wallet payments use PayMongo TEST mode. Store QR payments are simulated; no real merchant receives money.';
        $groups[$b['brand_slug']][]=count($out);$out[]=$store;
    }
    foreach($groups as $indices){usort($indices,fn($a,$b)=>((int)$out[$b]['branch_eligible']<=>(int)$out[$a]['branch_eligible'])?:(($out[$a]['branch_route_km']??INF)<=>($out[$b]['branch_route_km']??INF))?:(($out[$a]['branch_travel_seconds']??PHP_INT_MAX)<=>($out[$b]['branch_travel_seconds']??PHP_INT_MAX)));$out[$indices[0]]['branch_recommended']=true;}
    return $out;
}
function ayooSoReplaceStorefronts(PDO $p,array $old,string $model,?float $lat,?float $lng,string $fulfillment='delivery'):array {
    if(!ayooSoPublicReady($p))return $old;
    $oldByVendor=array_column($old,null,'id');
    $managed=[];foreach(ayooSoBranches($p) as $r){$managed[$r['branch_key']]=true;if($r['vendor_id'])$managed['vendor:'.$r['vendor_id']]=true;}
    $old=array_values(array_filter($old,fn($s)=>!isset($managed[$s['catalog_branch_key']??''])&&!isset($managed['vendor:'.$s['id']])&&!ayooSoIsCatalogVendor($p,(int)$s['id'])));
    $fresh=ayooSoStorefronts($p,$model,$lat,$lng,$fulfillment);foreach($fresh as &$store){$previous=$oldByVendor[$store['id']]??[];foreach(['rating','review_count','ranking','created_at','updated_at','last_activity_at','is_featured','featured_priority','emoji'] as $field)if(array_key_exists($field,$previous))$store[$field]=$previous[$field];}unset($store);return array_merge($old,$fresh);
}
