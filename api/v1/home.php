<?php
declare(strict_types=1);
require_once __DIR__.'/_smart_pabili.php';
require_once __DIR__.'/_vendor_visibility.php';
require_once __DIR__.'/_catalog.php';
require_once __DIR__.'/_brand_branches.php';
require_once __DIR__.'/_pabili_catalog.php';
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_pricing.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
$pdo = ayooDb();
$compactHome=($_GET['compact']??'')==='1';
$requestedStoreId=trim((string)($_GET['store_id']??''));
$searchQuery=mb_strtolower(trim((string)($_GET['search']??'')));

function ayooHomeSetting(PDO $pdo, string $key, string $fallback=''): string
{
    try {
        $st=$pdo->prepare('SELECT setting_value FROM system_settings WHERE setting_key=? LIMIT 1');
        $st->execute([$key]);
        $v=$st->fetchColumn();
        return $v===false ? $fallback : (string)$v;
    } catch(Throwable $e) { return $fallback; }
}

function ayooHomeAsset(?string $path): ?string
{
    $v=trim((string)$path);
    if($v==='') return null;
    if(preg_match('#^https?://#i',$v)) return $v;
    return '/'.ltrim($v,'/');
}

function ayooHomeActivityScore(?string $when): float
{
    if(!$when) return 0.0;
    $ts=strtotime($when);
    if(!$ts) return 0.0;
    $days=max(0,(int)floor((time()-$ts)/86400));
    if($days<=1) return 10.0;
    if($days<=7) return 8.0;
    if($days<=30) return 5.0;
    if($days<=90) return 2.0;
    return 0.0;
}

function ayooOptionalCustomerId(PDO $pdo): ?int
{
    $raw=ayooBearerToken();
    if(!$raw)return null;
    try {
        $stmt=$pdo->prepare("SELECT u.id FROM api_tokens t JOIN users u ON u.id=t.user_id WHERE t.token_hash=? AND t.expires_at>NOW() AND u.status='active' AND u.role='customer' LIMIT 1");
        $stmt->execute([hash('sha256',$raw)]);
        $id=(int)$stmt->fetchColumn();
        return $id>0?$id:null;
    } catch(Throwable $e) { return null; }
}

$homeCustomerId=ayooOptionalCustomerId($pdo);
$customerVisits=[];$customerFavorites=[];$customerOrders=[];$customerSearches=[];
if($homeCustomerId){
    try{$s=$pdo->prepare('SELECT vendor_id,visit_count FROM customer_store_visits WHERE user_id=?');$s->execute([$homeCustomerId]);foreach($s->fetchAll() as $r)$customerVisits[(int)$r['vendor_id']]=(int)$r['visit_count'];}catch(Throwable $e){}
    try{$s=$pdo->prepare('SELECT vendor_id FROM customer_store_favorites WHERE user_id=?');$s->execute([$homeCustomerId]);foreach($s->fetchAll(PDO::FETCH_COLUMN) as $id)$customerFavorites[(int)$id]=true;}catch(Throwable $e){}
    try{$s=$pdo->prepare("SELECT vendor_id,COUNT(*) visits FROM orders WHERE customer_id=? AND status<>'cancelled' GROUP BY vendor_id");$s->execute([$homeCustomerId]);foreach($s->fetchAll() as $r)$customerOrders[(int)$r['vendor_id']]=(int)$r['visits'];}catch(Throwable $e){}
    try{$s=$pdo->prepare('SELECT query FROM customer_recent_searches WHERE user_id=? ORDER BY last_used_at DESC LIMIT 12');$s->execute([$homeCustomerId]);$customerSearches=array_values(array_filter(array_map(fn($v)=>mb_strtolower(trim((string)$v)),$s->fetchAll(PDO::FETCH_COLUMN))));}catch(Throwable $e){}
}

// Aggregate real operational signals once, then attach them to each store.
$vendorMetrics=[];
try {
    $sql="SELECT v.id vendor_id,
                 COALESCE(om.total_orders,0) total_orders,
                 COALESCE(om.completed_orders,0) completed_orders,
                 COALESCE(om.recent_orders,0) recent_orders,
                 COALESCE(om.sales_total,0) sales_total,
                 om.last_order_at,
                 COALESCE(rm.review_count,0) review_count,
                 rm.avg_rating
          FROM vendors v
          LEFT JOIN (
              SELECT vendor_id,
                     COUNT(*) total_orders,
                     SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END) completed_orders,
                     SUM(CASE WHEN created_at>=DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) recent_orders,
                     SUM(CASE WHEN status='delivered' THEN subtotal ELSE 0 END) sales_total,
                     MAX(updated_at) last_order_at
              FROM orders
              WHERE status<>'cancelled'
              GROUP BY vendor_id
          ) om ON om.vendor_id=v.id
          LEFT JOIN (
              SELECT vendor_id,COUNT(*) review_count,AVG(rating) avg_rating
              FROM order_reviews GROUP BY vendor_id
          ) rm ON rm.vendor_id=v.id";
    foreach($pdo->query($sql)->fetchAll() as $m) $vendorMetrics[(int)$m['vendor_id']]=$m;
} catch(Throwable $e) {
    // Older databases still work; ranking falls back to profile rating/activity.
}

$productMetrics=[];
try {
    $sql="SELECT oi.product_id,
                 SUM(oi.quantity) sold_count,
                 SUM(oi.line_total) sales_total,
                 MAX(o.updated_at) last_sold_at
          FROM order_items oi
          JOIN orders o ON o.id=oi.order_id AND o.status='delivered'
          WHERE oi.product_id IS NOT NULL
          GROUP BY oi.product_id";
    foreach($pdo->query($sql)->fetchAll() as $m) $productMetrics[(int)$m['product_id']]=$m;
} catch(Throwable $e) {}

$hasProfilePhoto = function_exists('ayooHasUserProfilePhotoColumn') && ayooHasUserProfilePhotoColumn($pdo);
$photoSelect = $hasProfilePhoto ? ',u.profile_photo store_image_url' : ',NULL store_image_url';
$featuredSelect = ',0 is_featured,0 featured_priority';
try {
    $pdo->query('SELECT is_featured,featured_priority FROM vendor_profiles LIMIT 1');
    $featuredSelect = ',COALESCE(p.is_featured,0) is_featured,COALESCE(p.featured_priority,0) featured_priority';
} catch(Throwable $e) {}

// Filter partner vendors before loading their products. Previously every
// vendor catalog in the database was built first and the 20 km filter ran
// afterwards, producing a large/slow response even when the final result was
// empty. The final Haversine check below remains the authoritative boundary.
$brandLat=filter_var($_GET['delivery_latitude']??null,FILTER_VALIDATE_FLOAT);
$brandLng=filter_var($_GET['delivery_longitude']??null,FILTER_VALIDATE_FLOAT);
$homeDeliveryKm=ayooPcReady($pdo)?(float)ayooPcLimits($pdo)['delivery_km']:20.0;
$homeNearbySql='';
if(ayooBrandPoint($brandLat,$brandLng)){
 $latDelta=$homeDeliveryKm/111.32;
 $lngDelta=min(180.0,$homeDeliveryKm/(111.32*max(0.05,cos(deg2rad((float)$brandLat)))));
 $homeNearbySql=sprintf(' AND v.latitude BETWEEN %.8F AND %.8F AND v.longitude BETWEEN %.8F AND %.8F',(float)$brandLat-$latDelta,(float)$brandLat+$latDelta,(float)$brandLng-$lngDelta,(float)$brandLng+$lngDelta);
}
if($requestedStoreId!=='' && ctype_digit($requestedStoreId)){
 $homeNearbySql.=' AND v.id='.(int)$requestedStoreId;
}

$storeSql="SELECT v.logo_path,v.banner_path,v.poster_path,v.id,v.business_name,v.business_type,v.address,v.latitude,v.longitude,v.is_open,v.created_at,v.updated_at,
 COALESCE(p.subtitle,'') subtitle, COALESCE(p.delivery_minutes,'20-30 mins') delivery_minutes,
 p.opening_time,p.closing_time,COALESCE(p.minimum_order,0) minimum_order,COALESCE(p.preparation_minutes,20) preparation_minutes,
 COALESCE(p.rating,4.8) profile_rating,COALESCE(p.emoji,'🛍️') emoji" . $photoSelect . $featuredSelect . "
 FROM vendors v JOIN users u ON u.id=v.user_id AND u.status='active' LEFT JOIN vendor_profiles p ON p.vendor_id=v.id
 WHERE " . ayooTrashPredicate($pdo,'vendor','v') . " AND " . ayooVendorPublicSql($pdo,'v') . $homeNearbySql . "
 ORDER BY v.is_open DESC,v.id ASC";
$storeSql=str_replace('ORDER BY v.is_open','AND '.ayooPcPartnerSql($pdo).' ORDER BY v.is_open',$storeSql);
$storesStmt = $pdo->query($storeSql);
$stores=[];
foreach($storesStmt->fetchAll() as $row){
 $pid=(int)$row['id'];
 $metrics=$vendorMetrics[$pid]??[];
 $reviewCount=(int)($metrics['review_count']??0);
 $profileRating=(float)($row['profile_rating']??4.8);
 $rating=$reviewCount>0 && $metrics['avg_rating']!==null ? round((float)$metrics['avg_rating'],2) : $profileRating;
 $totalOrders=(int)($metrics['total_orders']??0);
 $completedOrders=(int)($metrics['completed_orders']??0);
 $recentOrders=(int)($metrics['recent_orders']??0);
 $salesTotal=(float)($metrics['sales_total']??0);
 $lastActivity=(string)($metrics['last_order_at']??'');
 if($lastActivity==='' || strtotime((string)$row['updated_at'])>strtotime($lastActivity)) $lastActivity=(string)$row['updated_at'];

 // Transparent ranking: rating 40 + completed 20 + total orders 10 + recent activity/orders 20 + sales 5 + featured bonus.
 $ratingScore=max(0,min(40,($rating/5.0)*40.0));
 $completedScore=min(20.0,($completedOrders/50.0)*20.0);
 $orderScore=min(10.0,($totalOrders/100.0)*10.0);
 $recentScore=min(10.0,($recentOrders/30.0)*10.0);
 $activityScore=ayooHomeActivityScore($lastActivity);
 $salesScore=$salesTotal>0 ? min(5.0,(log10(1+$salesTotal)/5.0)*5.0) : 0.0;
 $featured=(bool)$row['is_featured'];
 $priority=(int)$row['featured_priority'];
 $featuredScore=$featured ? 15.0+min(10,max(0,$priority))*1.5 : 0.0;
 $topScore=round($ratingScore+$completedScore+$orderScore+$recentScore+$activityScore+$salesScore+$featuredScore,2);

 $catalogProductSelect=ayooCatalogReady($pdo)?",service_type,product_type,publication_status,catalog_version,sale_unit,quantity_step,max_order_quantity,base_price_minor,regulatory_status,pabili_price_mode,
 (SELECT MIN(pv.price_minor) FROM product_variants pv WHERE pv.product_id=product_row.id AND pv.status='active') from_price_minor,
 (SELECT COUNT(*) FROM product_variants pv WHERE pv.product_id=product_row.id AND pv.status<>'archived') variant_count,
 (SELECT COUNT(*) FROM product_modifier_groups pg WHERE pg.product_id=product_row.id AND pg.status='active') modifier_count,
 (SELECT COUNT(*) FROM product_modifier_groups pg WHERE pg.product_id=product_row.id AND pg.status='active' AND pg.is_required=1) required_modifier_count":"";
 $catalogVisibility=ayooCatalogReady($pdo)?" AND publication_status='published' AND (service_type<>'pharmacy' OR regulatory_status='approved')":"";
 $productLimit=$compactHome&&$searchQuery===''?' LIMIT 12':'';
 $pstmt=$pdo->prepare("SELECT id,name,description,category,price,promo_price,stock_quantity,image_url,is_available,is_popular,created_at,updated_at {$catalogProductSelect},
 CASE WHEN promo_price IS NOT NULL AND promo_price>0 AND promo_price<price THEN promo_price ELSE price END effective_price
 FROM products product_row WHERE vendor_id=? {$catalogVisibility} AND ".ayooTrashPredicate($pdo,'product','product_row')." ORDER BY is_available DESC,is_popular DESC,(promo_price IS NOT NULL AND promo_price>0 AND promo_price<price) DESC,category ASC,id ASC{$productLimit}");
 $pstmt->execute([$pid]); $products=[]; $categories=['All'];
 foreach($pstmt->fetchAll() as $product){
   $productId=(int)$product['id'];
   $pm=$productMetrics[$productId]??[];
   $category=trim((string)($product['category']??'')); if($category!==''&&!in_array($category,$categories,true))$categories[]=$category;
   $sold=(int)($pm['sold_count']??0); $productSales=(float)($pm['sales_total']??0);
   $products[]=array_merge(['id'=>(string)$productId,'store_id'=>(string)$pid,'name'=>(string)$product['name'],'description'=>(string)($product['description']??''),'category'=>$category!==''?$category:'All','price'=>(float)$product['effective_price'],'regular_price'=>(float)$product['price'],'promo_price'=>$product['promo_price']!==null?(float)$product['promo_price']:null,'stock_quantity'=>$product['stock_quantity']!==null?(int)$product['stock_quantity']:null,'is_popular'=>(bool)$product['is_popular'],'is_available'=>(bool)$product['is_available']&&($product['stock_quantity']===null||(int)$product['stock_quantity']>0),'image_url'=>ayooHomeAsset($product['image_url']??null),'emoji'=>match((string)$row['business_type']){'pharmacy'=>'💊','mart'=>'🛒',default=>'🍽️'},'sold_count'=>$sold,'sales_total'=>round($productSales,2),'last_sold_at'=>$pm['last_sold_at']??null,'created_at'=>(string)$product['created_at'],'updated_at'=>(string)$product['updated_at']],ayooCatalogProductSummary($product));
 }
 $personalScore=0.0;
 if(isset($customerFavorites[$pid]))$personalScore+=45.0;
 $personalScore+=min(25.0,(float)($customerVisits[$pid]??0)*2.5);
 $personalScore+=min(30.0,(float)($customerOrders[$pid]??0)*5.0);
 if($customerSearches){$haystack=mb_strtolower((string)$row['business_name'].' '.(string)$row['business_type'].' '.implode(' ',$categories).' '.implode(' ',array_column($products,'name')));foreach($customerSearches as $term){if(mb_strlen($term)>=2&&str_contains($haystack,$term))$personalScore+=8.0;}}
 $personalScore=min(60.0,$personalScore);
 $topScore=round($topScore+$personalScore,2);
 $stores[]=['fulfillment_mode'=>ayooSpMode($pdo,$pid),'sandbox_model2'=>ayooSpMode($pdo,$pid)==='smart_pabili'&&ayooSpSandboxCodCheckout($pdo,$pid),'assisted_purchase_disclosure'=>ayooSpMode($pdo,$pid)==='smart_pabili'?AYOO_SP_DISCLOSURE:null,'id'=>(string)$pid,'name'=>(string)$row['business_name'],'type'=>(string)$row['business_type'],'address'=>$row['address']!==null?(string)$row['address']:'','latitude'=>$row['latitude']!==null?(float)$row['latitude']:null,'longitude'=>$row['longitude']!==null?(float)$row['longitude']:null,'is_open'=>(bool)$row['is_open'],'subtitle'=>(string)$row['subtitle'],'delivery_minutes'=>(string)$row['delivery_minutes'],'opening_time'=>$row['opening_time']!==null?substr((string)$row['opening_time'],0,5):null,'closing_time'=>$row['closing_time']!==null?substr((string)$row['closing_time'],0,5):null,'minimum_order'=>(float)$row['minimum_order'],'preparation_minutes'=>(int)$row['preparation_minutes'],'rating'=>$rating,'review_count'=>$reviewCount,'emoji'=>(string)$row['emoji'],'image_url'=>ayooHomeAsset($row['logo_path']??$row['store_image_url']??null),'logo_url'=>ayooHomeAsset($row['logo_path']??$row['store_image_url']??null),'poster_url'=>ayooHomeAsset($row['poster_path']??null),'banner_url'=>ayooHomeAsset($row['banner_path']??null),'categories'=>$categories,'products'=>$products,'created_at'=>(string)$row['created_at'],'updated_at'=>(string)$row['updated_at'],'last_activity_at'=>$lastActivity,'is_featured'=>$featured,'featured_priority'=>$priority,'ranking'=>['score'=>$topScore,'personal_score'=>round($personalScore,2),'total_orders'=>$totalOrders,'completed_orders'=>$completedOrders,'recent_orders_30d'=>$recentOrders,'sales_total'=>round($salesTotal,2),'activity_score'=>$activityScore]];
}
if(ayooPcReady($pdo)&&ayooBrandPoint($brandLat,$brandLng)){
 $foodLimit=$homeDeliveryKm;
 $stores=array_values(array_filter($stores,function($store)use($brandLat,$brandLng,$foodLimit){
  if(!ayooBrandPoint($store['latitude'],$store['longitude']))return false;
  $airDistance=ayooDistanceKm((float)$store['latitude'],(float)$store['longitude'],(float)$brandLat,(float)$brandLng);
  if($airDistance>$foodLimit)return false;
  return $airDistance<=$foodLimit;
 }));
}
$stores=ayooBrandDecorate($pdo,$stores,$brandLat===false?null:(float)$brandLat,$brandLng===false?null:(float)$brandLng,(($_GET['fulfillment_method']??'delivery')==='pickup'?'pickup':'delivery'));

// Home is a unified marketplace view, not a unified fulfillment system. Append
// only marketplace-classified Smart Pabili branches from the existing catalog
// service. Food remains Food, while Mart/Grocery remains Mart for the dedicated
// app and website sections;
// every row keeps its real vendor/branch ID and smart_pabili fulfillment mode.
// The Android client retains all eligible branches for branch selection and
// displays only the catalog service's recommended representative per brand.
try {
 if($requestedStoreId!=='' && ctype_digit($requestedStoreId)) throw new RuntimeException('Single partner store request does not need the assisted catalog.');
 $pabiliHome=ayooPcCatalog(
  $pdo,
  $brandLat===false?null:(float)$brandLat,
  $brandLng===false?null:(float)$brandLng
 );
 foreach(($pabiliHome['stores']??[]) as $pabiliStore){
  if(!in_array(strtolower(trim((string)($pabiliStore['type']??''))),['food','restaurant','mart','grocery','pharmacy','other'],true))continue;
  $distance=$pabiliStore['branch_route_km']??null;
  $pabiliStore['ranking']=['score'=>round(
   (!empty($pabiliStore['branch_eligible'])?100.0:0.0)
   + (($pabiliStore['operating_is_open']??false)===true?20.0:0.0)
   - (is_numeric($distance)?min(20.0,(float)$distance):20.0),
   2
  )];
  $stores[]=$pabiliStore;
 }
} catch(Throwable $e) {
 // Preserve Partner Vendor Home content if the additive Pabili catalog is
 // temporarily unavailable. Checkout always revalidates Model 2 separately.
 if(!($requestedStoreId!=='' && ctype_digit($requestedStoreId)))error_log('[AYOO Home Pabili catalog] '.$e->getMessage());
}
if(ayooBrandPoint($brandLat,$brandLng))foreach($stores as &$nearbyStore){
 $nearbyStore['customer_distance_km']=ayooBrandPoint($nearbyStore['latitude']??null,$nearbyStore['longitude']??null)
  ?ayooDistanceKm((float)$nearbyStore['latitude'],(float)$nearbyStore['longitude'],(float)$brandLat,(float)$brandLng):null;
}unset($nearbyStore);
usort($stores,fn($a,$b)=>ayooBrandPoint($brandLat,$brandLng)
 ?(($a['customer_distance_km']??INF)<=>($b['customer_distance_km']??INF))?:((float)($b['ranking']['score']??0)<=>(float)($a['ranking']['score']??0))
 :((float)($b['ranking']['score']??0)<=>(float)($a['ranking']['score']??0)));

$shopCategories=[
 ['key'=>'food','label'=>'Food','fallback'=>'🍽️'],
 ['key'=>'mart','label'=>'Mart','fallback'=>'🛒'],
 ['key'=>'pharmacy','label'=>'Pharmacy','fallback'=>'💊'],
 ['key'=>'pabili','label'=>'Pabili','fallback'=>'📦'],
];

$foodCuisines=[];
try {
    $cuisineSql="SELECT DISTINCT TRIM(vpc.name) cuisine
                 FROM vendor_product_categories vpc
                 JOIN vendors v ON v.id=vpc.vendor_id
                 JOIN users u ON u.id=v.user_id AND u.status='active'
                 WHERE " . ayooVendorPublicSql($pdo,'v') . " AND LOWER(v.business_type) IN ('food','restaurant')
                   AND TRIM(vpc.name)<>''
                 ORDER BY cuisine ASC";
    foreach($pdo->query($cuisineSql)->fetchAll() as $c){
        $name=trim((string)($c['cuisine']??''));
        if($name!==''&&!in_array($name,$foodCuisines,true)) $foodCuisines[]=$name;
    }
} catch(Throwable $e) {}
foreach($stores as $store){
    if(!in_array(strtolower((string)($store['type']??'')),['food','restaurant'],true)) continue;
    foreach(($store['products']??[]) as $product){
        $name=trim((string)($product['category']??''));
        if($name!==''&&strcasecmp($name,'All')!==0&&!in_array($name,$foodCuisines,true)) $foodCuisines[]=$name;
    }
}
natcasesort($foodCuisines);
$foodCuisines=array_values($foodCuisines);

$limitedDeals=[];
try {
    $dealSql="SELECT p.id product_id,p.vendor_id,p.name product_name,p.price regular_price,p.promo_price,p.image_url,
                    v.business_name vendor_name
             FROM products p
             JOIN vendors v ON v.id=p.vendor_id AND v.is_open=1
             JOIN users u ON u.id=v.user_id AND u.status='active'
              WHERE " . ayooVendorPublicSql($pdo,'v') . " AND p.is_available=1
                AND ".ayooTrashPredicate($pdo,'product','p')."
                AND ".ayooTrashPredicate($pdo,'vendor','v')."
               AND p.is_limited_deal=1
               AND v.business_type='food'
               AND (p.stock_quantity IS NULL OR p.stock_quantity>0)
               AND p.promo_price IS NOT NULL AND p.promo_price>0 AND p.promo_price<p.price
             ORDER BY ((p.price-p.promo_price)/NULLIF(p.price,0)) DESC,p.id DESC LIMIT 12";
    foreach($pdo->query($dealSql)->fetchAll() as $d){
        $limitedDeals[]=[
            'product_id'=>(string)$d['product_id'], 'vendor_id'=>(string)$d['vendor_id'],
            'product_name'=>(string)$d['product_name'], 'vendor_name'=>(string)$d['vendor_name'],
            'regular_price'=>(float)$d['regular_price'], 'promo_price'=>(float)$d['promo_price'],
            'image_url'=>ayooHomeAsset($d['image_url']??null)
        ];
    }
} catch(Throwable $e) {}

$publicVendorIds=array_fill_keys(array_map(fn($s)=>(string)$s['id'],array_filter($stores,fn($s)=>empty($s['brand_slug'])||!empty($s['branch_recommended'])&&!empty($s['branch_eligible']))),true);
$limitedDeals=array_values(array_filter($limitedDeals,fn($d)=>isset($publicVendorIds[(string)$d['vendor_id']])));

$pricing=[
    'delivery'=>[
        'base_fee'=>ayooSettingFloat($pdo,'delivery_base_fee',18.0),
        'per_km'=>ayooSettingFloat($pdo,'delivery_per_km',0.0),
        'min_fee'=>ayooSettingFloat($pdo,'delivery_min_fee',18.0),
    ],
    'pharmacy'=>[
        'base_fee'=>ayooSettingFloat($pdo,'pharmacy_base_fee',30.0),
        'per_km'=>ayooSettingFloat($pdo,'pharmacy_per_km',0.0),
        'min_fee'=>ayooSettingFloat($pdo,'pharmacy_min_fee',30.0),
    ],
    'service_radius_km'=>ayooSettingFloat($pdo,'service_radius_km',50.0),
];

$sliderMode=ayooHomeSetting($pdo,'home_slider_mode','hybrid');
if(!in_array($sliderMode,['manual','automatic','hybrid'],true))$sliderMode='hybrid';
$sliderInterval=max(3,min(15,(int)ayooHomeSetting($pdo,'home_slider_interval_seconds','6')))*1000;
$manualSlides=json_decode(ayooHomeSetting($pdo,'home_slider_manual_json','[]'),true);
if(!is_array($manualSlides))$manualSlides=[];
$now=time();$manual=[];
$kindWeight=['paid_ad'=>4000,'event'=>3000,'promo'=>2000,'custom'=>1000];
foreach($manualSlides as $slide){
    if(!is_array($slide)||empty($slide['active'])||empty($slide['image_url']))continue;
    if(!empty($slide['vendor_id'])&&!ayooVendorPubliclyVisible($pdo,(int)$slide['vendor_id']))continue;
    $start=!empty($slide['starts_at'])?strtotime((string)$slide['starts_at']):false;$end=!empty($slide['ends_at'])?strtotime((string)$slide['ends_at']):false;
    if(($start&&$start>$now)||($end&&$end<$now))continue;
    $manual[]=['id'=>'manual-'.(string)($slide['id']??count($manual)),'title'=>(string)($slide['title']??''),'image_url'=>ayooHomeAsset((string)$slide['image_url']),'vendor_id'=>!empty($slide['vendor_id'])?(string)$slide['vendor_id']:null,'kind'=>(string)($slide['kind']??'custom'),'priority'=>(int)($slide['priority']??0)+($kindWeight[(string)($slide['kind']??'custom')]??0)];
}
usort($manual,fn($a,$b)=>(int)$b['priority']<=>(int)$a['priority']);
$automatic=[];
foreach($stores as $store){
    $smartPabiliRepresentative=($store['fulfillment_mode']??'')==='smart_pabili'&&!empty($store['branch_recommended']);
    if((empty($store['is_open'])&&!$smartPabiliRepresentative)||empty($store['banner_url'])||isset($store['branch_recommended'])&&!$store['branch_recommended'])continue;
    $hasPromo=(bool)array_filter($store['products']??[],fn($p)=>isset($p['promo_price'],$p['regular_price'])&&(float)$p['promo_price']<(float)$p['regular_price']);
    $automatic[]=['id'=>'store-'.$store['id'],'title'=>$store['name'],'image_url'=>$store['banner_url'],'vendor_id'=>$store['id'],'kind'=>$hasPromo?'promo_store':($smartPabiliRepresentative?'assisted_purchase_store':'recommended_store'),'priority'=>(int)round((float)($store['ranking']['score']??0)+($hasPromo?20:0))];
    if(count($automatic)>=10)break;
}
$homeSlides=$sliderMode==='manual'?$manual:($sliderMode==='automatic'?$automatic:array_merge($manual,$automatic));
$seen=[];$homeSlides=array_values(array_filter($homeSlides,function($slide)use(&$seen){$key=!empty($slide['vendor_id'])?'v'.$slide['vendor_id']:'i'.$slide['id'];if(isset($seen[$key]))return false;$seen[$key]=true;return true;}));
if(!$homeSlides){$legacy=ayooHomeAsset(ayooHomeSetting($pdo,'home_banner_image'));if($legacy)$homeSlides[]=['id'=>'legacy','title'=>'AYOO','image_url'=>$legacy,'vendor_id'=>null,'kind'=>'custom','priority'=>0];}

// Android Home needs a small, fast discovery payload. Full catalogs are loaded
// only after a customer opens a store. Keep one recommended branch per brand
// and at most twelve preview products per card.
if($searchQuery!==''){
 $stores=array_values(array_filter(array_map(function($store)use($searchQuery){
  $store['products']=array_values(array_filter($store['products']??[],function($product)use($searchQuery){
   $text=mb_strtolower(trim((string)($product['name']??'').' '.(string)($product['description']??'').' '.(string)($product['category']??'')));
   foreach(preg_split('/\s+/u',$searchQuery,-1,PREG_SPLIT_NO_EMPTY) as $term)if(!str_contains($text,$term))return false;
   return !empty($product['is_available'])&&(($product['stock_quantity']??null)===null||(int)$product['stock_quantity']>0);
  }));
  return $store;
 },$stores),fn($store)=>!empty($store['products'])));
}
if($compactHome){
 $compactStores=[];$seenBrands=[];
 foreach($stores as $store){
  $brandKey=trim((string)($store['brand_slug']??''));
  if($brandKey!=='' && empty($store['branch_recommended']))continue;
  if($brandKey!=='' && isset($seenBrands[$brandKey]))continue;
  if($brandKey!=='')$seenBrands[$brandKey]=true;
  $products=$store['products']??[];
  usort($products,fn($a,$b)=>(int)!empty($b['is_available'])<=>(int)!empty($a['is_available'])
   ?:((int)!empty($b['is_popular'])<=>(int)!empty($a['is_popular'])));
  $store['products']=$searchQuery!==''?$products:array_slice($products,0,12);
  $compactStores[]=$store;
 }
 $stores=$compactStores;
}

ayooJson(['success'=>true,'data'=>[
    'stores'=>$stores,
    'shop_categories'=>$shopCategories,
    'food_cuisines'=>$foodCuisines,
    'banner_image_url'=>ayooHomeAsset(ayooHomeSetting($pdo,'home_banner_image')),
    'home_slides'=>array_slice($homeSlides,0,12),
    'home_slider_interval_ms'=>$sliderInterval,
    'limited_deals'=>$limitedDeals,
    'pricing'=>$pricing,
    'ranking_formula'=>[
        'rating'=>40,'completed_orders'=>20,'orders'=>10,'recent_orders'=>10,'activity'=>10,'sales'=>5,'featured_bonus'=>15
    ],
    'server_time'=>date(DATE_ATOM)
]]);
