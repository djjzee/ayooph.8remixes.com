<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_pabili_catalog.php';
require_once dirname(__DIR__).'/api/v1/_vendor_visibility.php';
require_once __DIR__ . '/_stage2.php';
require_once __DIR__ . '/_phase1_settings.php';
require_once __DIR__ . '/_trash.php';
require_once dirname(__DIR__) . '/api/v1/_service_area.php';
require_once dirname(__DIR__) . '/api/v1/_order_display.php';
require_once dirname(__DIR__) . '/api/v1/_order_pricing_breakdown.php';
require_once dirname(__DIR__) . '/api/v1/_catalog.php';
require_once dirname(__DIR__) . '/config/app_downloads.php';
require_once __DIR__ . '/_financial_flow.php';
require_once __DIR__ . '/_test_earnings_preview.php';
require_once dirname(__DIR__).'/api/v1/_schema_prerequisites.php';
$admin = requireAdmin();
$pdo = adminDb();
ayooAdminRequireSchema($pdo);
$unclassifiedFinancialRows=ayooUnclassifiedFinancialRows($pdo);
$section = (string)($_GET['section'] ?? 'dashboard');
if ($section === 'applications') {
    foreach (['riders' => 'riders.view', 'vendors' => 'vendors.view', 'customers' => 'customers.view'] as $destination => $permission) {
        if (adminHasPermission($permission, $admin)) { header('Location: index.php?section='.$destination); exit; }
    }
    $section = 'dashboard';
}
$allowedSections = ['dashboard','orders','pabili','pharmacy','social','vendors','riders','customers','products','trash','apps','finance','payouts','promos','reports','homecontent','serviceareas','settings','audit','staff','roles'];
if (!in_array($section,$allowedSections,true)) $section='dashboard';
$rbacReady = adminRbacReady($pdo);
if (!$rbacReady && in_array($section,['staff','roles'],true)) $section='dashboard';
requireAdminPermission(adminSectionPermission($section));
if($section==='settings'&&in_array((string)($admin['admin_level']??''),['master','ceo'],true)&&adminHasPermission('settings.manage',$admin)&&adminHasPermission('finance.manage',$admin)){
    $tab=(string)($_GET['tab']??'');
    if($tab==='password'){header('Location: account.php');exit;}
    $query=['view'=>'pricing'];if($tab!=='')$query['tab']=$tab;
    if(isset($_GET['dispatch_q']))$query['dispatch_q']=(string)$_GET['dispatch_q'];
    header('Location: smart_pabili_v3.php?'.http_build_query($query));exit;
}

if(in_array($section,['orders','pabili','pharmacy','riders','customers','applications'],true)){require_once __DIR__.'/_private_contacts.php';adminContactAccess($pdo,$admin,'index:'.$section);}
$q = trim((string)($_GET['q'] ?? ''));
$statusFilter = strtolower(trim((string)($_GET['status'] ?? 'all')));
if (!in_array($statusFilter,['all','pending','incomplete','approved','rejected','suspended'],true)) $statusFilter='all';
$flash = takeFlash();
$csrf = csrfToken();
$paymentMode = ayooPaymentMode();
$isMasterAdmin = (($admin['admin_level'] ?? '') === 'master');
$isExecutiveAdmin = in_array((string)($admin['admin_level'] ?? ''),['master','ceo'],true);
adminEnsureTrashTable($pdo);

function countQ(PDO $pdo,string $sql,array $params=[]): int { $s=$pdo->prepare($sql);$s->execute($params);return (int)$s->fetchColumn(); }
function floatQ(PDO $pdo,string $sql,array $params=[]): float { $s=$pdo->prepare($sql);$s->execute($params);return (float)$s->fetchColumn(); }
function rowsQ(PDO $pdo,string $sql,array $params=[]): array { $s=$pdo->prepare($sql);$s->execute($params);return $s->fetchAll(); }
function badgeClass(string $status): string { return match($status){'active','approved','paid','confirmed','published','delivered','online'=>'success','pending','changes_requested','incomplete','submitted','quoted','ready_for_rider','accepted','preparing','busy'=>'warning','suspended','rejected','cancelled','failed','deleted'=>'danger',default=>'neutral'}; }
function pct(float $value): string { return number_format($value,1).'%'; }
function shortText(?string $text,int $max=90): string { $text=trim((string)$text);return mb_strlen($text)>$max?mb_substr($text,0,$max-1).'…':$text; }
function dtLocal(?string $value): string { if(!$value)return ''; $ts=strtotime($value); return $ts?date('Y-m-d\TH:i',$ts):''; }
require_once __DIR__ . '/_sidebar.php';

function trashButton(string $type,int $id,string $csrf,string $returnTo): string { return '<form method="post" action="actions.php" class="inline-form" onsubmit="return confirm(\'Move this record and its related data to Deleted Data?\')"><input type="hidden" name="csrf" value="'.e($csrf).'"><input type="hidden" name="action" value="trash_move"><input type="hidden" name="entity_type" value="'.e($type).'"><input type="hidden" name="entity_id" value="'.$id.'"><input type="hidden" name="return_to" value="'.e($returnTo).'"><button class="btn danger">Delete</button></form>'; }
function adminHasProfilePhotoColumn(PDO $pdo): bool { static $has=null; if($has!==null)return $has; try{$s=$pdo->query("SHOW COLUMNS FROM users LIKE 'profile_photo'");$has=(bool)$s->fetch();}catch(Throwable $e){$has=false;} return $has; }
function personCell(?string $photo,string $name,string $sub=''): string { $initial=e(strtoupper(substr(trim($name)!==''?$name:'?',0,1))); $path=trim((string)$photo); $avatar=$path!==''?'<span class="person-avatar"><img class="admin-click-image" data-admin-image src="../'.e(ltrim($path,'/')).'" alt="'.e($name).' profile photo" loading="lazy"></span>':'<span class="person-avatar fallback">'.$initial.'</span>'; return '<span class="person-cell">'.$avatar.'<span><b>'.e($name).'</b>'.($sub!==''?'<small>'.e($sub).'</small>':'').'</span></span>'; }

// Admin Stage 2 requires migration 012. Give a useful screen instead of a raw SQL fatal error.
$stage2Ready = false;
try { $stage2Ready = (bool)$pdo->query("SHOW TABLES LIKE 'system_settings'")->fetchColumn(); } catch(Throwable $e) {}
if(!$stage2Ready){
    ?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AYOO Admin Stage 2</title><link rel="stylesheet" href="assets/admin.css?v=24"></head><body class="login-page"><div class="login-shell"><div class="login-brand"><div class="brand-mark">A</div><div><h1>AYOO Admin</h1><p>Business Control Center</p></div></div><div class="login-card"><span class="eyebrow">DATABASE UPDATE REQUIRED</span><h2>Import migration 012 first</h2><p class="muted">Import <b>database/012_admin_stage2_business_control.sql</b> once, then refresh this page. Your existing orders and accounts are preserved.</p></div></div></body></html><?php exit;
}

$profilePhotoSelect = adminHasProfilePhotoColumn($pdo) ? 'u.profile_photo' : 'NULL AS profile_photo';

$counts = [
    'orders'=>countQ($pdo,"SELECT COUNT(*) FROM orders o WHERE ".adminTrashNotDeleted('order','o')),
    'active_orders'=>countQ($pdo,"SELECT COUNT(*) FROM orders o WHERE ".adminTrashNotDeleted('order','o')." AND status NOT IN ('delivered','cancelled')"),
    'customers'=>countQ($pdo,"SELECT COUNT(*) FROM users u WHERE role='customer' AND ".adminTrashNotDeleted('customer','u')),
    'vendors'=>countQ($pdo,"SELECT COUNT(*) FROM vendors v WHERE ".ayooSoOwnerSql($pdo)." AND ".adminTrashNotDeleted('vendor','v')),
    'riders'=>countQ($pdo,"SELECT COUNT(*) FROM riders r WHERE ".adminTrashNotDeleted('rider','r')),
    'online_riders'=>countQ($pdo,"SELECT COUNT(*) FROM riders WHERE online_status IN ('online','busy')"),
    'pending_partner_applications'=>countQ($pdo,"SELECT COUNT(*) FROM partner_applications WHERE status='pending'"),
    'pending_vendor_applications'=>countQ($pdo,"SELECT COUNT(*) FROM partner_applications WHERE partner_type='vendor' AND status='pending'"),
    'pending_rider_applications'=>countQ($pdo,"SELECT COUNT(*) FROM partner_applications WHERE partner_type='rider' AND status='pending'"),
    'pending_customer_verifications'=>countQ($pdo,"SELECT COUNT(*) FROM customer_identity_documents WHERE verification_status='pending'"),
    'active_pabili'=>countQ($pdo,"SELECT COUNT(*) FROM pabili_requests p WHERE ".adminTrashNotDeleted('pabili','p')." AND p.status NOT IN ('delivered','cancelled')"),
    'active_pharmacy'=>countQ($pdo,"SELECT COUNT(*) FROM pharmacy_requests pr WHERE ".adminTrashNotDeleted('pharmacy','pr')." AND pr.status NOT IN ('delivered','rejected','cancelled')"),
    'social_reports'=>countQ($pdo,"SELECT COUNT(*) FROM social_reports WHERE status='open'"),
    'pending_payouts'=>countQ($pdo,"SELECT (SELECT COUNT(*) FROM vendor_payout_requests WHERE status='pending')+(SELECT COUNT(*) FROM rider_payout_requests WHERE status='pending')"),
    'trash'=>countQ($pdo,"SELECT COUNT(*) FROM deleted_data WHERE is_root=1"),
];
$counts['pending_applications']=$counts['pending_partner_applications']+$counts['pending_customer_verifications'];
$counts['pending_customer_reviews']=$counts['pending_customer_verifications'];
$counts['today_transactions']=countQ($pdo,"SELECT (SELECT COUNT(*) FROM orders o WHERE ".adminTrashNotDeleted('order','o')." AND DATE(o.created_at)=CURDATE())+(SELECT COUNT(*) FROM pabili_requests p WHERE ".adminTrashNotDeleted('pabili','p')." AND DATE(p.created_at)=CURDATE())+(SELECT COUNT(*) FROM pharmacy_requests pr WHERE ".adminTrashNotDeleted('pharmacy','pr')." AND DATE(pr.created_at)=CURDATE())");
$counts['gmv']=floatQ($pdo,"SELECT (SELECT COALESCE(SUM(o.subtotal),0) FROM orders o WHERE ".adminTrashNotDeleted('order','o')." AND o.status='delivered')+(SELECT COALESCE(SUM(COALESCE(p.actual_purchase_amount,p.estimated_budget)),0) FROM pabili_requests p WHERE ".adminTrashNotDeleted('pabili','p')." AND p.status='delivered')+(SELECT COALESCE(SUM(COALESCE(pr.quoted_subtotal,0)),0) FROM pharmacy_requests pr WHERE ".adminTrashNotDeleted('pharmacy','pr')." AND pr.status='delivered')");
$counts['platform_revenue']=floatQ($pdo,"SELECT (SELECT COALESCE(SUM(o.platform_commission),0) FROM orders o WHERE ".adminTrashNotDeleted('order','o')." AND o.status='delivered')+(SELECT COALESCE(SUM(p.platform_commission),0) FROM pabili_requests p WHERE ".adminTrashNotDeleted('pabili','p')." AND p.status='delivered')+(SELECT COALESCE(SUM(pr.platform_commission),0) FROM pharmacy_requests pr WHERE ".adminTrashNotDeleted('pharmacy','pr')." AND pr.status='delivered')");
$counts['today_revenue']=floatQ($pdo,"SELECT (SELECT COALESCE(SUM(o.platform_commission),0) FROM orders o WHERE ".adminTrashNotDeleted('order','o')." AND o.status='delivered' AND DATE(o.updated_at)=CURDATE())+(SELECT COALESCE(SUM(p.platform_commission),0) FROM pabili_requests p WHERE ".adminTrashNotDeleted('pabili','p')." AND p.status='delivered' AND DATE(p.updated_at)=CURDATE())+(SELECT COALESCE(SUM(pr.platform_commission),0) FROM pharmacy_requests pr WHERE ".adminTrashNotDeleted('pharmacy','pr')." AND pr.status='delivered' AND DATE(pr.updated_at)=CURDATE())");

$sectionTitles=[
'dashboard'=>['Dashboard','Overview of AYOO operations and revenue.'],
'orders'=>['Orders','Manage normal food, mart and store orders.'], 'pabili'=>['Pabili','Manage personal shopper requests.'], 'pharmacy'=>['Pharmacy','Manage prescription and pharmacy requests.'],
'social'=>['Social Feed','Moderate vendor posts and reports.'], 'vendors'=>['Vendors','Store accounts, sales and balances.'], 'riders'=>['Riders','Rider accounts, delivery stats and COD.'],
'customers'=>['Customers','Customer accounts and delivered spend.'], 'products'=>['Products','Catalog availability across stores.'], 'trash'=>['Deleted Data','Restore deleted records or erase them permanently.'],
'finance'=>['Finance','AYOO commissions, rider earnings and manual adjustments.'], 'payouts'=>['Payouts','Review vendor and rider earnings withdrawals.'],
'promos'=>['Promos & Vouchers','Create discounts for normal orders, Pabili and Pharmacy.'], 'reports'=>['Reports','Date-range business reports and CSV export.'],
'apps'=>['App Downloads','Upload and download the latest AYOO Android APK builds.'],
'homecontent'=>['Home Content','Control the Customer app Home slider, campaign priority and automatic store recommendations.'],
'serviceareas'=>['Service Cities','Activate the cities where AYOO customers, vendors and riders are allowed to operate.'],
'settings'=>['System Settings','Phase 1 commission previews, delivery rules, COD and payout settings.'], 'audit'=>['Audit Logs','Administrative changes recorded by AYOO.'],
    'staff'=>['Staff Administration','Create and manage CEO and office staff accounts.'], 'roles'=>['Roles & Permissions','Review the access granted to each office role.']
];

$rows=[];$secondary=[];$orderDetail=null;$orderPricing=null;$orderItems=[];$orderHistory=[];$orderMessages=[];$adminRoles=[];$rolePermissionMap=[];$allAdminPermissions=[];
if($section==='orders'){
    $sql="SELECT o.*,c.name customer_name,c.email customer_email,c.phone customer_phone,v.business_name,ru.name rider_name FROM orders o JOIN users c ON c.id=o.customer_id JOIN vendors v ON v.id=o.vendor_id LEFT JOIN riders r ON r.id=o.rider_id LEFT JOIN users ru ON ru.id=r.user_id WHERE ".adminTrashNotDeleted('order','o');$p=[];
    if($q!==''){$sql.=' AND (o.order_no LIKE ? OR c.name LIKE ? OR v.business_name LIKE ? OR o.status LIKE ?)';$like='%'.$q.'%';$p=[$like,$like,$like,$like];}$rows=rowsQ($pdo,$sql.' ORDER BY o.id DESC LIMIT 100',$p);
    $detailId=(int)($_GET['order']??0);if($detailId>0){$d=rowsQ($pdo,"SELECT o.*,CONCAT(o.delivery_address,' · Customer GPS: ',FORMAT(o.delivery_latitude,6),', ',FORMAT(o.delivery_longitude,6)) delivery_address,c.name customer_name,c.email customer_email,c.phone customer_phone,v.business_name,v.address vendor_address,ru.name rider_name,ru.phone rider_phone FROM orders o JOIN users c ON c.id=o.customer_id JOIN vendors v ON v.id=o.vendor_id LEFT JOIN riders r ON r.id=o.rider_id LEFT JOIN users ru ON ru.id=r.user_id WHERE o.id=? AND ".adminTrashNotDeleted('order','o')." LIMIT 1",[$detailId]);$orderDetail=$d[0]??null;if($orderDetail){$orderItems=rowsQ($pdo,'SELECT * FROM order_items WHERE order_id=? ORDER BY id',[$detailId]);$orderHistory=rowsQ($pdo,'SELECT h.*,u.name actor_name FROM order_status_history h LEFT JOIN users u ON u.id=h.actor_user_id WHERE h.order_id=? ORDER BY h.id DESC',[$detailId]);try{$orderMessages=rowsQ($pdo,"SELECT m.id,m.message,m.image_url,m.created_at,COALESCE(u.name,'AYOO System') sender_name,COALESCE(u.role,'system') sender_role FROM order_messages m LEFT JOIN users u ON u.id=m.sender_user_id WHERE m.order_id=? ORDER BY m.id ASC LIMIT 400",[$detailId]);}catch(Throwable $e){$orderMessages=[];}}}
}elseif($section==='pabili'){
    $sql="SELECT p.*,c.name customer_name,c.phone customer_phone,ru.name rider_name FROM pabili_requests p JOIN users c ON c.id=p.customer_id LEFT JOIN riders r ON r.id=p.rider_id LEFT JOIN users ru ON ru.id=r.user_id WHERE ".adminTrashNotDeleted('pabili','p');$p=[];if($q!==''){$sql.=' AND (p.request_no LIKE ? OR c.name LIKE ? OR p.buy_from LIKE ? OR p.status LIKE ?)';$like='%'.$q.'%';$p=[$like,$like,$like,$like];}$rows=rowsQ($pdo,$sql.' ORDER BY p.id DESC LIMIT 100',$p);
}elseif($section==='pharmacy'){
    $sql="SELECT pr.*,c.name customer_name,c.phone customer_phone,v.business_name pharmacy_name,ru.name rider_name FROM pharmacy_requests pr JOIN users c ON c.id=pr.customer_id JOIN vendors v ON v.id=pr.vendor_id LEFT JOIN riders r ON r.id=pr.rider_id LEFT JOIN users ru ON ru.id=r.user_id WHERE ".adminTrashNotDeleted('pharmacy','pr');$p=[];if($q!==''){$sql.=' AND (pr.request_no LIKE ? OR c.name LIKE ? OR v.business_name LIKE ? OR pr.status LIKE ? OR pr.requested_items LIKE ?)';$like='%'.$q.'%';$p=[$like,$like,$like,$like,$like];}$rows=rowsQ($pdo,$sql.' ORDER BY pr.id DESC LIMIT 100',$p);
}elseif($section==='social'){
    $sql="SELECT sp.*,v.business_name,p.name product_name,(SELECT COUNT(*) FROM social_likes l WHERE l.post_id=sp.id) likes_count,(SELECT COUNT(*) FROM social_comments c WHERE c.post_id=sp.id AND c.status='visible') comments_count,(SELECT COUNT(*) FROM social_reports rr WHERE rr.post_id=sp.id AND rr.status='open') reports_count FROM social_posts sp JOIN vendors v ON v.id=sp.vendor_id LEFT JOIN products p ON p.id=sp.product_id WHERE ".adminTrashNotDeleted('social_post','sp');$p=[];if($q!==''){$sql.=' AND (v.business_name LIKE ? OR sp.caption LIKE ? OR sp.status LIKE ?)';$like='%'.$q.'%';$p=[$like,$like,$like];}$rows=rowsQ($pdo,$sql.' ORDER BY sp.id DESC LIMIT 100',$p);
    $secondary=rowsQ($pdo,"SELECT sr.*,u.name reporter_name,sc.comment,sp.caption,v.business_name FROM social_reports sr JOIN users u ON u.id=sr.reporter_user_id LEFT JOIN social_comments sc ON sc.id=sr.comment_id LEFT JOIN social_posts sp ON sp.id=COALESCE(sr.post_id,sc.post_id) LEFT JOIN vendors v ON v.id=sp.vendor_id WHERE sr.status='open' ORDER BY sr.id DESC LIMIT 100");
}elseif($section==='vendors'){
    $sql="SELECT v.*,u.name,u.email,u.phone,{$profilePhotoSelect},u.status,pa.id application_id,COALESCE(pa.status,IF(u.status='active','approved','pending')) application_status,pa.submitted_at,pa.review_note application_note,(SELECT COUNT(*) FROM products p WHERE p.vendor_id=v.id) products_count,(SELECT COUNT(*) FROM orders o WHERE o.vendor_id=v.id)+(SELECT COUNT(*) FROM pharmacy_requests pr WHERE pr.vendor_id=v.id) transactions_count,(SELECT COALESCE(SUM(o.subtotal),0) FROM orders o WHERE o.vendor_id=v.id AND o.status='delivered')+(SELECT COALESCE(SUM(pr.quoted_subtotal),0) FROM pharmacy_requests pr WHERE pr.vendor_id=v.id AND pr.status='delivered') gross_sales,(SELECT COALESCE(SUM(o.platform_commission),0) FROM orders o WHERE o.vendor_id=v.id AND o.status='delivered')+(SELECT COALESCE(SUM(pr.platform_commission),0) FROM pharmacy_requests pr WHERE pr.vendor_id=v.id AND pr.status='delivered') commission FROM vendors v JOIN users u ON u.id=v.user_id LEFT JOIN partner_applications pa ON pa.user_id=u.id AND pa.partner_type='vendor' WHERE ".adminTrashNotDeleted('vendor','v');$p=[];
    $sql.=' AND '.ayooPcPartnerSql($pdo);
    if($statusFilter==='pending')$sql.=" AND COALESCE(pa.status,IF(u.status='active','approved','pending'))='pending'";
    elseif($statusFilter==='incomplete')$sql.=" AND pa.status='changes_requested'";
    elseif($statusFilter==='approved')$sql.=" AND COALESCE(pa.status,IF(u.status='active','approved','pending'))='approved' AND u.status='active'";
    elseif($statusFilter==='rejected')$sql.=" AND pa.status='rejected'";
    elseif($statusFilter==='suspended')$sql.=" AND u.status='suspended'";
    if($q!==''){$sql.=' AND (v.business_name LIKE ? OR u.email LIKE ? OR u.name LIKE ? OR u.phone LIKE ?)';$like='%'.$q.'%';array_push($p,$like,$like,$like,$like);}
    $rows=rowsQ($pdo,$sql." ORDER BY CASE COALESCE(pa.status,IF(u.status='active','approved','pending')) WHEN 'pending' THEN 0 WHEN 'changes_requested' THEN 1 WHEN 'approved' THEN 2 WHEN 'rejected' THEN 3 ELSE 4 END,CASE WHEN u.status='suspended' THEN 1 ELSE 0 END,v.id DESC LIMIT 100",$p);foreach($rows as &$r){$r['balance']=adminVendorBalance($pdo,(int)$r['id']);}unset($r);
}elseif($section==='riders'){

    $rCity=is_string($_GET['city']??null)?$_GET['city']:'all';
    $rOperator=is_string($_GET['operator']??null)?$_GET['operator']:'all';
    $rOnline=is_string($_GET['online']??null)?$_GET['online']:'all';
    $rSort=is_string($_GET['sort']??null)?$_GET['sort']:'default';
    $rSize=(int)($_GET['per_page']??25);if(!in_array($rSize,[25,50,100],true))$rSize=25;
    $rPage=max(1,(int)($_GET['page']??1));
    $rCities=[];$rCityMap=[];$rCityGroups=[];$rOperators=[];$rLocationAvailable=false;$rOperatorAvailable=false;
    $rWarnings=[];
    if(!in_array($rOnline,['all','online','offline','busy','inactive'],true))$rOnline='all';
    $rSortOptions=['default'=>'Review priority','newest'=>'Newest registered','oldest'=>'Oldest registered','name'=>'Name A–Z','city'=>'City A–Z','earnings'=>'Highest recorded earnings','deliveries'=>'Most deliveries'];
    try{if($pdo->query("SHOW COLUMNS FROM riders LIKE 'rating'")->fetchColumn())$rSortOptions['rating']='Highest rating';}catch(Throwable $ex){}
    if(!isset($rSortOptions[$rSort]))$rSort='default';
    // Match the registered address pin to configured municipal boundaries, not live GPS.
    try{
        if(ayooServiceCitiesTableReady($pdo)){
            $boundaries=rowsQ($pdo,"SELECT id,city_name,province_name,bbox_south,bbox_north,bbox_west,bbox_east,boundary_geojson FROM service_cities ORDER BY city_name,province_name,id");
            foreach($boundaries as &$city){$key=(string)$city['id'];$rCities[$key]=trim($city['city_name'].(!empty($city['province_name'])?', '.$city['province_name']:''));$city['geo']=json_decode((string)$city['boundary_geojson'],true);}
            unset($city);
            $registered=rowsQ($pdo,"SELECT r.id,rvd.latitude,rvd.longitude FROM riders r JOIN users u ON u.id=r.user_id LEFT JOIN rider_verification_documents rvd ON rvd.id=(SELECT MAX(d.id) FROM rider_verification_documents d WHERE d.user_id=u.id) WHERE ".adminTrashNotDeleted('rider','r'));
            foreach($registered as $rr){
                $rid=(int)$rr['id'];$key='unassigned';
                if(is_numeric($rr['latitude'])&&is_numeric($rr['longitude'])){
                    $lat=(float)$rr['latitude'];$lng=(float)$rr['longitude'];$matches=[];
                    if(abs($lat)<=90&&abs($lng)<=180&&($lat!==0.0||$lng!==0.0)){
                        foreach($boundaries as $city){
                            if(!$city['geo'])continue;
                            if(($city['bbox_south']!==null&&$lat<(float)$city['bbox_south'])||($city['bbox_north']!==null&&$lat>(float)$city['bbox_north'])||($city['bbox_west']!==null&&$lng<(float)$city['bbox_west'])||($city['bbox_east']!==null&&$lng>(float)$city['bbox_east']))continue;
                            if(ayooPointInGeoJson($lat,$lng,$city['geo']))$matches[]=(string)$city['id'];
                        }
                    }
                    if(count($matches)===1)$key=$matches[0];
                }
                $rCityMap[$rid]=$key;$rCityGroups[$key][]=$rid;
            }
            $rLocationAvailable=true;
        }
    }catch(Throwable $ex){$rCities=[];$rCityMap=[];$rCityGroups=[];$rWarnings[]='Registered city data is temporarily unavailable.';error_log('[AYOO rider directory] city lookup unavailable');}
    if(!$rLocationAvailable&&!$rWarnings)$rWarnings[]='Configure Service Cities to enable registered city filtering.';
    if(!$rLocationAvailable||($rCity!=='all'&&$rCity!=='unassigned'&&!isset($rCities[$rCity])))$rCity='all';
    try{
        if(is_file(dirname(__DIR__).'/api/v1/_operators.php')){
            require_once dirname(__DIR__).'/api/v1/_operators.php';
            if(ayooOperatorReady($pdo)){
                foreach(rowsQ($pdo,"SELECT id,display_name,city FROM ayoo_operators ORDER BY display_name,id") as $op)$rOperators[(string)$op['id']]=$op;
                $rOperatorAvailable=true;
            }
        }
    }catch(Throwable $ex){$rWarnings[]='Operator affiliation data is temporarily unavailable.';}
    if(!$rOperatorAvailable||($rOperator!=='all'&&$rOperator!=='independent'&&!isset($rOperators[$rOperator])))$rOperator='all';
    function riderDirectoryUrl(array $change=[]):string{
        global $q,$statusFilter,$rCity,$rOperator,$rOnline,$rSort,$rSize,$rPage;
        return '?'.http_build_query(array_merge(['section'=>'riders','q'=>$q,'status'=>$statusFilter,'city'=>$rCity,'operator'=>$rOperator,'online'=>$rOnline,'sort'=>$rSort,'per_page'=>$rSize,'page'=>$rPage],$change));
    }
    $sql="SELECT r.*,u.name,u.email,u.phone,{$profilePhotoSelect},u.status,pa.id application_id,COALESCE(pa.status,IF(u.status='active','approved','pending')) application_status,pa.submitted_at,pa.review_note application_note,COALESCE(NULLIF(r.vehicle_type,''),pa.vehicle_type) vehicle_type,COALESCE(NULLIF(r.vehicle_plate,''),pa.vehicle_plate) vehicle_plate FROM riders r JOIN users u ON u.id=r.user_id LEFT JOIN partner_applications pa ON pa.id=(SELECT MAX(pax.id) FROM partner_applications pax WHERE pax.user_id=u.id AND pax.partner_type='rider') WHERE ".adminTrashNotDeleted('rider','r');$p=[];
    if($statusFilter==='pending')$sql.=" AND COALESCE(pa.status,IF(u.status='active','approved','pending'))='pending'";
    elseif($statusFilter==='incomplete')$sql.=" AND pa.status='changes_requested'";
    elseif($statusFilter==='approved')$sql.=" AND COALESCE(pa.status,IF(u.status='active','approved','pending'))='approved' AND u.status='active'";
    elseif($statusFilter==='rejected')$sql.=" AND pa.status='rejected'";
    elseif($statusFilter==='suspended')$sql.=" AND u.status='suspended'";
    if($q!==''){$sql.=' AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR r.vehicle_plate LIKE ?)';$like='%'.$q.'%';array_push($p,$like,$like,$like,$like);}

    $rExtra=[];
    if($rCity!=='all'){
        $ids=$rCityGroups[$rCity]??[];
        $rExtra[]=$ids?'r.id IN('.implode(',',array_map('intval',$ids)).')':'1=0';
    }
    if($rOperatorAvailable&&$rOperator!=='all'){
        $rExtra[]=$rOperator==='independent'?'NOT EXISTS (SELECT 1 FROM ayoo_operator_riders ar WHERE ar.rider_id=r.id)':'EXISTS (SELECT 1 FROM ayoo_operator_riders ar WHERE ar.rider_id=r.id AND ar.operator_id='.(int)$rOperator.')';
    }
    if($rOnline==='inactive')$rExtra[]="u.status<>'active'";
    elseif($rOnline!=='all'){$rExtra[]="u.status='active' AND r.online_status=".$pdo->quote($rOnline);}
    if($rExtra)$sql.=' AND '.implode(' AND ',$rExtra);
    $deliveryExpr="((SELECT COUNT(*) FROM orders j WHERE j.rider_id=r.id AND j.status='delivered')+(SELECT COUNT(*) FROM pabili_requests j WHERE j.rider_id=r.id AND j.status='delivered')+(SELECT COUNT(*) FROM pharmacy_requests j WHERE j.rider_id=r.id AND j.status='delivered'))";
    $earningParts=[];
    foreach(['orders'=>'order','pabili_requests'=>'pabili','pharmacy_requests'=>'pharmacy'] as $table=>$kind){
        $earningParts[]="(SELECT COALESCE(SUM(j.rider_earning),0) FROM $table j WHERE j.rider_id=r.id AND j.status='delivered' AND ".ayooFinancialModePredicate('j')." AND ".adminTrashNotDeleted($kind,'j').")";
    }
    $earningExpr='('.implode('+',$earningParts).')';
    $rOrder="CASE COALESCE(pa.status,IF(u.status='active','approved','pending')) WHEN 'pending' THEN 0 WHEN 'changes_requested' THEN 1 WHEN 'approved' THEN 2 WHEN 'rejected' THEN 3 ELSE 4 END,CASE WHEN u.status='suspended' THEN 1 ELSE 0 END,r.id DESC";
    switch($rSort){
        case 'newest':$rOrder='r.id DESC';break;
        case 'oldest':$rOrder='r.id ASC';break;
        case 'name':$rOrder='u.name ASC,r.id DESC';break;
        case 'deliveries':$rOrder=$deliveryExpr.' DESC,r.id DESC';break;
        case 'earnings':$rOrder=$earningExpr.' DESC,r.id DESC';break;
        case 'rating':$rOrder='r.rating DESC,r.id DESC';break;
        case 'city':
            $parts=[];$rank=0;
            foreach($rCities as $key=>$label){$ids=$rCityGroups[$key]??[];if($ids)$parts[]='WHEN r.id IN('.implode(',',array_map('intval',$ids)).') THEN '.(++$rank);}
            $rOrder=($parts?'CASE '.implode(' ',$parts).' ELSE '.($rank+1).' END,':'').'u.name ASC,r.id DESC';break;
    }
    $fromPos=strpos($sql,' FROM riders r JOIN users u');
    $rTotal=countQ($pdo,'SELECT COUNT(*)'.substr($sql,$fromPos),$p);
    $rPages=max(1,(int)ceil($rTotal/$rSize));$rPage=min($rPage,$rPages);$rOffset=($rPage-1)*$rSize;
    $rSelect=$rOperatorAvailable?", (SELECT o.display_name FROM ayoo_operator_riders ar JOIN ayoo_operators o ON o.id=ar.operator_id WHERE ar.rider_id=r.id LIMIT 1) fleet_operator, (SELECT o.city FROM ayoo_operator_riders ar JOIN ayoo_operators o ON o.id=ar.operator_id WHERE ar.rider_id=r.id LIMIT 1) fleet_city":", NULL fleet_operator, NULL fleet_city";
    $sql=substr($sql,0,$fromPos).$rSelect.', '.$earningExpr.' recorded_earnings'.substr($sql,$fromPos);
    $rows=rowsQ($pdo,$sql." ORDER BY ".$rOrder." LIMIT ".$rSize." OFFSET ".$rOffset,$p);
    foreach($rows as &$r){$rid=(int)$r['id'];$r['deliveries']=countQ($pdo,"SELECT (SELECT COUNT(*) FROM orders WHERE rider_id=? AND status='delivered')+(SELECT COUNT(*) FROM pabili_requests WHERE rider_id=? AND status='delivered')+(SELECT COUNT(*) FROM pharmacy_requests WHERE rider_id=? AND status='delivered')",[$rid,$rid,$rid]);$r['accepted']=countQ($pdo,"SELECT (SELECT COUNT(*) FROM rider_job_events WHERE rider_id=? AND event_type='accepted')+(SELECT COUNT(*) FROM rider_pabili_job_events WHERE rider_id=? AND event_type='accepted')+(SELECT COUNT(*) FROM rider_pharmacy_job_events WHERE rider_id=? AND event_type='accepted')",[$rid,$rid,$rid]);$r['declined']=countQ($pdo,"SELECT (SELECT COUNT(*) FROM rider_job_events WHERE rider_id=? AND event_type='declined')+(SELECT COUNT(*) FROM rider_pabili_job_events WHERE rider_id=? AND event_type='declined')+(SELECT COUNT(*) FROM rider_pharmacy_job_events WHERE rider_id=? AND event_type='declined')",[$rid,$rid,$rid]);$den=max(1,(int)$r['accepted']+(int)$r['declined']);$r['acceptance']=((int)$r['accepted']/$den)*100;$r['balance']=adminRiderBalance($pdo,$rid);$r['cod']=floatQ($pdo,"SELECT (SELECT COALESCE(SUM(total),0) FROM orders WHERE rider_id=? AND status='delivered' AND payment_method='cod')+(SELECT COALESCE(SUM(total),0) FROM pabili_requests WHERE rider_id=? AND status='delivered' AND payment_method='cod')+(SELECT COALESCE(SUM(total),0) FROM pharmacy_requests WHERE rider_id=? AND status='delivered' AND payment_method='cod')-(SELECT COALESCE(SUM(amount),0) FROM rider_cod_remittances WHERE rider_id=? AND status='confirmed')",[$rid,$rid,$rid,$rid]);}unset($r);$secondary=rowsQ($pdo,"SELECT rr.*,u.name rider_name,u.email rider_email FROM rider_cod_remittances rr JOIN riders r ON r.id=rr.rider_id JOIN users u ON u.id=r.user_id WHERE rr.status='pending' ORDER BY rr.id DESC LIMIT 100");
}elseif($section==='customers'){
    $sql="SELECT u.*,cid.verification_status identity_status,cid.id_front_path,cid.id_back_path,cid.selfie_with_id_path,cid.review_note, (SELECT COUNT(*) FROM orders o WHERE o.customer_id=u.id)+(SELECT COUNT(*) FROM pabili_requests p WHERE p.customer_id=u.id)+(SELECT COUNT(*) FROM pharmacy_requests pr WHERE pr.customer_id=u.id) transactions_count,(SELECT COALESCE(SUM(total),0) FROM orders o WHERE o.customer_id=u.id AND o.status='delivered')+(SELECT COALESCE(SUM(total),0) FROM pabili_requests p WHERE p.customer_id=u.id AND p.status='delivered')+(SELECT COALESCE(SUM(total),0) FROM pharmacy_requests pr WHERE pr.customer_id=u.id AND pr.status='delivered') spend FROM users u LEFT JOIN customer_identity_documents cid ON cid.user_id=u.id WHERE u.role='customer' AND ".adminTrashNotDeleted('customer','u');$p=[];
    if($statusFilter==='pending')$sql.=" AND cid.verification_status='pending'";
    elseif($statusFilter==='incomplete')$sql.=" AND (cid.user_id IS NULL OR cid.verification_status='changes_requested')";
    elseif($statusFilter==='approved')$sql.=" AND cid.verification_status='approved' AND u.status='active'";
    elseif($statusFilter==='rejected')$sql.=" AND cid.verification_status='rejected'";
    elseif($statusFilter==='suspended')$sql.=" AND u.status='suspended'";
    if($q!==''){$sql.=' AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';$like='%'.$q.'%';array_push($p,$like,$like,$like);}
    $rows=rowsQ($pdo,$sql." ORDER BY CASE WHEN cid.verification_status='pending' THEN 0 WHEN cid.user_id IS NULL OR cid.verification_status='changes_requested' THEN 1 WHEN cid.verification_status='approved' THEN 2 WHEN cid.verification_status='rejected' THEN 3 ELSE 4 END,CASE WHEN u.status='suspended' THEN 1 ELSE 0 END,u.id DESC LIMIT 100",$p);
}elseif($section==='products'){
    $complianceSelect=ayooCatalogReady($pdo)?",pc.review_status compliance_status,pc.review_note compliance_note":",NULL compliance_status,NULL compliance_note";$complianceJoin=ayooCatalogReady($pdo)?' LEFT JOIN product_compliance pc ON pc.product_id=p.id ':'';$sql="SELECT p.*,v.business_name{$complianceSelect} FROM products p JOIN vendors v ON v.id=p.vendor_id{$complianceJoin} WHERE ".adminTrashNotDeleted('product','p');$p=[];if($q!==''){$sql.=' AND (p.name LIKE ? OR v.business_name LIKE ? OR p.category LIKE ?)';$like='%'.$q.'%';$p=[$like,$like,$like];}$rows=rowsQ($pdo,$sql.' ORDER BY p.id DESC LIMIT 100',$p);
}elseif($section==='trash'){
    $sql="SELECT d.*,u.name deleted_by_name,(SELECT COUNT(*) FROM deleted_data c WHERE c.root_entity_type=d.root_entity_type AND c.root_entity_id=d.root_entity_id) affected_count FROM deleted_data d LEFT JOIN users u ON u.id=d.deleted_by WHERE d.is_root=1";$p=[];
    if($q!==''){$sql.=' AND (d.label LIKE ? OR d.entity_type LIKE ?)';$like='%'.$q.'%';$p=[$like,$like];}$rows=rowsQ($pdo,$sql.' ORDER BY d.deleted_at DESC LIMIT 250',$p);
}elseif($section==='payouts'){
    $rows=rowsQ($pdo,"SELECT 'vendor' party_type,vp.id,vp.vendor_id party_id,v.business_name party_name,u.email,vp.amount,vp.payout_method,vp.payout_account,vp.note,vp.status,vp.admin_note,vp.requested_at,vp.reviewed_at,vp.paid_at FROM vendor_payout_requests vp JOIN vendors v ON v.id=vp.vendor_id JOIN users u ON u.id=v.user_id UNION ALL SELECT 'rider',rp.id,rp.rider_id,u.name,u.email,rp.amount,rp.payout_method,rp.payout_account,rp.note,rp.status,rp.admin_note,rp.requested_at,rp.reviewed_at,rp.paid_at FROM rider_payout_requests rp JOIN riders r ON r.id=rp.rider_id JOIN users u ON u.id=r.user_id ORDER BY requested_at DESC LIMIT 200");
}elseif($section==='promos'){
    $rows=rowsQ($pdo,"SELECT p.*,v.business_name,(SELECT COUNT(*) FROM promotion_redemptions pr WHERE pr.promotion_id=p.id) redemption_count,(SELECT COALESCE(SUM(discount_amount),0) FROM promotion_redemptions pr WHERE pr.promotion_id=p.id) total_discount FROM promotions p LEFT JOIN vendors v ON v.id=p.vendor_id ORDER BY p.id DESC LIMIT 200");
}elseif($section==='finance'){
    $rows=rowsQ($pdo,"SELECT fa.*,u.name admin_name FROM financial_adjustments fa LEFT JOIN users u ON u.id=fa.created_by ORDER BY fa.id DESC LIMIT 100");
}elseif($section==='staff' && $rbacReady){
    $rows=rowsQ($pdo,"SELECT u.id,u.name,u.email,u.status,u.created_at,ap.admin_level,ap.role_id,ap.title,ap.department,ar.name role_name,ar.role_key,creator.name created_by_name,(SELECT MAX(l.created_at) FROM admin_login_logs l WHERE l.admin_user_id=u.id AND l.was_successful=1) last_login_at FROM users u JOIN admin_profiles ap ON ap.user_id=u.id LEFT JOIN admin_roles ar ON ar.id=ap.role_id LEFT JOIN users creator ON creator.id=ap.created_by WHERE u.role='admin' ORDER BY CASE ap.admin_level WHEN 'master' THEN 0 WHEN 'ceo' THEN 1 ELSE 2 END,u.name");
    $adminRoles=rowsQ($pdo,"SELECT id,role_key,name,description FROM admin_roles ORDER BY CASE role_key WHEN 'ceo' THEN 0 WHEN 'administrator' THEN 1 ELSE 2 END,name");
}elseif($section==='roles' && $rbacReady){
    $rows=rowsQ($pdo,"SELECT ar.id,ar.role_key,ar.name,ar.description,ar.is_system,COUNT(arp.permission_key) permission_count FROM admin_roles ar LEFT JOIN admin_role_permissions arp ON arp.role_id=ar.id GROUP BY ar.id ORDER BY CASE ar.role_key WHEN 'ceo' THEN 0 WHEN 'administrator' THEN 1 ELSE 2 END,ar.name");
    $allAdminPermissions=rowsQ($pdo,"SELECT permission_key,label,group_name,description FROM admin_permissions ORDER BY group_name,label");
    foreach(rowsQ($pdo,"SELECT role_id,permission_key FROM admin_role_permissions ORDER BY role_id,permission_key") as $rp){$rolePermissionMap[(int)$rp['role_id']][]=(string)$rp['permission_key'];}
}elseif($section==='audit'){
    $rows=rowsQ($pdo,"SELECT al.*,u.name admin_name,u.email admin_email FROM admin_audit_logs al LEFT JOIN users u ON u.id=al.admin_user_id ORDER BY al.id DESC LIMIT 250");
}

$serviceCitiesReady = ayooServiceCitiesTableReady($pdo);
$serviceCities = [];
if ($section === 'serviceareas' && $serviceCitiesReady) {
    $serviceCities = rowsQ($pdo, 'SELECT * FROM service_cities ORDER BY is_active DESC, city_name ASC');
}

$settings = in_array($section,['settings','homecontent'],true) ? adminSettings($pdo) : [];
if($section==='orders'){
    foreach($rows as &$orderRow)$orderRow['order_no']='Order #'.ayooOrderDisplayNumber($pdo,(int)$orderRow['id']);
    unset($orderRow);
    if($orderDetail){
        $orderDetail['order_no']='Order #'.ayooOrderDisplayNumber($pdo,(int)$orderDetail['id']);
        $handling=null;$actualStore=null;
        if(($orderDetail['fulfillment_mode']??'')==='smart_pabili') {
            try {
                $qFee=$pdo->prepare('SELECT handling_cents,actual_cents FROM ayoo_sp_orders WHERE order_id=?');
                $qFee->execute([(int)$orderDetail['id']]);
                $saved=$qFee->fetch(PDO::FETCH_ASSOC);
                if($saved){
                    $handling=$saved['handling_cents']===null?null:(int)$saved['handling_cents'];
                    $actualStore=$saved['actual_cents']===null?null:(int)$saved['actual_cents'];
                }
            }catch(Throwable $error){error_log('[AYOO order breakdown] '.$error->getMessage());}
        }
        $orderPricing=ayooOrderPricingBreakdown($orderDetail,$handling,$actualStore);
    }
}

$phase1Definition=[];$phase1Values=[];
if($section==='settings' && ayooPhase1Ready($pdo)){$phase1Definition=ayooPhase1Definition();$phase1Values=ayooPhase1Settings($pdo);}
$vendorsForForms = in_array($section,['promos','finance'],true) ? rowsQ($pdo,"SELECT id,business_name FROM vendors v WHERE ".ayooSoOwnerSql($pdo)." AND ".adminTrashNotDeleted('vendor','v')." ORDER BY business_name") : [];
$ridersForForms = $section==='finance' ? rowsQ($pdo,"SELECT r.id,u.name FROM riders r JOIN users u ON u.id=r.user_id WHERE ".adminTrashNotDeleted('rider','r')." ORDER BY u.name") : [];
$customersForForms = $section==='finance' ? rowsQ($pdo,"SELECT id,name FROM users u WHERE role='customer' AND ".adminTrashNotDeleted('customer','u')." ORDER BY name LIMIT 1000") : [];

$reportFrom = (string)($_GET['from'] ?? date('Y-m-01'));$reportTo=(string)($_GET['to'] ?? date('Y-m-d'));
if(strtotime($reportFrom)===false)$reportFrom=date('Y-m-01');if(strtotime($reportTo)===false)$reportTo=date('Y-m-d');
$reportSummary=[];$topVendors=[];$topRiders=[];$topProducts=[];$financialFlow=[];
$reportTestPreview=null;$reportTestPeriod=null;$reportPendingPreview=null;$reportPendingPeriod=null;
if($section==='reports'){
    $from=$reportFrom.' 00:00:00';$to=date('Y-m-d H:i:s',strtotime($reportTo.' +1 day')-1);
    $reportOrderVisible=adminTrashNotDeleted('order','o');$reportPabiliVisible=adminTrashNotDeleted('pabili','p');$reportPharmacyVisible=adminTrashNotDeleted('pharmacy','pr');
    $reportSummary['orders']=countQ($pdo,"SELECT COUNT(*) FROM orders o WHERE ".adminTrashNotDeleted('order','o')." AND created_at BETWEEN ? AND ?",[$from,$to]);
    $reportSummary['pabili']=countQ($pdo,"SELECT COUNT(*) FROM pabili_requests p WHERE ".adminTrashNotDeleted('pabili','p')." AND created_at BETWEEN ? AND ?",[$from,$to]);
    $reportSummary['pharmacy']=countQ($pdo,"SELECT COUNT(*) FROM pharmacy_requests pr WHERE ".adminTrashNotDeleted('pharmacy','pr')." AND created_at BETWEEN ? AND ?",[$from,$to]);
    $reportSummary['gmv']=floatQ($pdo,"SELECT (SELECT COALESCE(SUM(subtotal),0) FROM orders o WHERE $reportOrderVisible AND status='delivered' AND updated_at BETWEEN ? AND ?)+(SELECT COALESCE(SUM(COALESCE(actual_purchase_amount,estimated_budget)),0) FROM pabili_requests p WHERE $reportPabiliVisible AND status='delivered' AND updated_at BETWEEN ? AND ?)+(SELECT COALESCE(SUM(COALESCE(quoted_subtotal,0)),0) FROM pharmacy_requests pr WHERE $reportPharmacyVisible AND status='delivered' AND updated_at BETWEEN ? AND ?)",[$from,$to,$from,$to,$from,$to]);
    $reportSummary['commission']=floatQ($pdo,"SELECT (SELECT COALESCE(SUM(platform_commission),0) FROM orders o WHERE $reportOrderVisible AND status='delivered' AND updated_at BETWEEN ? AND ?)+(SELECT COALESCE(SUM(platform_commission),0) FROM pabili_requests p WHERE $reportPabiliVisible AND status='delivered' AND updated_at BETWEEN ? AND ?)+(SELECT COALESCE(SUM(platform_commission),0) FROM pharmacy_requests pr WHERE $reportPharmacyVisible AND status='delivered' AND updated_at BETWEEN ? AND ?)",[$from,$to,$from,$to,$from,$to]);
    $reportSummary['delivery']=floatQ($pdo,"SELECT (SELECT COALESCE(SUM(delivery_fee),0) FROM orders o WHERE $reportOrderVisible AND status='delivered' AND updated_at BETWEEN ? AND ?)+(SELECT COALESCE(SUM(delivery_fee),0) FROM pabili_requests p WHERE $reportPabiliVisible AND status='delivered' AND updated_at BETWEEN ? AND ?)+(SELECT COALESCE(SUM(delivery_fee),0) FROM pharmacy_requests pr WHERE $reportPharmacyVisible AND status='delivered' AND updated_at BETWEEN ? AND ?)",[$from,$to,$from,$to,$from,$to]);
    $reportSummary['discounts']=floatQ($pdo,"SELECT (SELECT COALESCE(SUM(discount_amount),0) FROM orders o WHERE $reportOrderVisible AND status='delivered' AND updated_at BETWEEN ? AND ?)+(SELECT COALESCE(SUM(discount_amount),0) FROM pabili_requests p WHERE $reportPabiliVisible AND status='delivered' AND updated_at BETWEEN ? AND ?)+(SELECT COALESCE(SUM(discount_amount),0) FROM pharmacy_requests pr WHERE $reportPharmacyVisible AND status='delivered' AND updated_at BETWEEN ? AND ?)",[$from,$to,$from,$to,$from,$to]);
    $topVendors=rowsQ($pdo,"SELECT v.id,v.business_name,COALESCE(SUM(x.gross),0) gross,COALESCE(SUM(x.commission),0) commission,COUNT(x.tx_id) transactions FROM vendors v LEFT JOIN (SELECT CONCAT('o-',o.id) tx_id,o.vendor_id,o.subtotal gross,o.platform_commission commission FROM orders o WHERE $reportOrderVisible AND o.status='delivered' AND o.updated_at BETWEEN ? AND ? UNION ALL SELECT CONCAT('p-',pr.id),pr.vendor_id,COALESCE(pr.quoted_subtotal,0),pr.platform_commission FROM pharmacy_requests pr WHERE $reportPharmacyVisible AND pr.status='delivered' AND pr.updated_at BETWEEN ? AND ?) x ON x.vendor_id=v.id WHERE ".adminTrashNotDeleted('vendor','v')." GROUP BY v.id ORDER BY gross DESC LIMIT 10",[$from,$to,$from,$to]);
    $topRiders=rowsQ($pdo,"SELECT r.id,u.name,COUNT(x.tx_id) deliveries,COALESCE(SUM(x.earning),0) earnings FROM riders r JOIN users u ON u.id=r.user_id LEFT JOIN (SELECT CONCAT('o-',o.id) tx_id,o.rider_id,o.rider_earning earning FROM orders o WHERE $reportOrderVisible AND o.status='delivered' AND o.updated_at BETWEEN ? AND ? UNION ALL SELECT CONCAT('b-',p.id),p.rider_id,p.rider_earning FROM pabili_requests p WHERE $reportPabiliVisible AND p.status='delivered' AND p.updated_at BETWEEN ? AND ? UNION ALL SELECT CONCAT('p-',pr.id),pr.rider_id,pr.rider_earning FROM pharmacy_requests pr WHERE $reportPharmacyVisible AND pr.status='delivered' AND pr.updated_at BETWEEN ? AND ?) x ON x.rider_id=r.id WHERE ".adminTrashNotDeleted('rider','r')." GROUP BY r.id ORDER BY deliveries DESC,earnings DESC LIMIT 10",[$from,$to,$from,$to,$from,$to]);
    $topProducts=rowsQ($pdo,"SELECT oi.product_id,oi.item_name,SUM(oi.quantity) qty,SUM(oi.line_total) sales FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE $reportOrderVisible AND o.status='delivered' AND o.updated_at BETWEEN ? AND ? GROUP BY oi.product_id,oi.item_name ORDER BY qty DESC LIMIT 10",[$from,$to]);
    $financialFlow=adminFinancialFlow($pdo,$from,$to);
    if(ayooFinancialLivemode()===0){
        $reportTestPreview=adminTestEarningsPreview($pdo);
        $reportPendingPreview=adminSmartPabiliPendingPreview($pdo);
        $manila=new DateTimeZone('Asia/Manila');
        $rangeStart=DateTimeImmutable::createFromFormat('!Y-m-d',(string)$reportFrom,$manila);
        $rangeEnd=DateTimeImmutable::createFromFormat('!Y-m-d',(string)$reportTo,$manila);
        if($rangeStart && $rangeEnd && $rangeEnd >= $rangeStart){
            if(!$reportTestPreview['error'])
                $reportTestPeriod=adminTestEarningsPreviewPeriod($reportTestPreview,$rangeStart,$rangeEnd->modify('+1 day'));
            if(!$reportPendingPreview['error'])
                $reportPendingPeriod=adminSmartPabiliPendingPreviewPeriod($reportPendingPreview,$rangeStart,$rangeEnd->modify('+1 day'));
        }
    }
}

$recentTransactions=[];$chart=[];$dashboardRevenue=[];$dashboardPeriods=[];
$dashboardPendingSmartPabili=['pending_count'=>0,'paid_count'=>0,'final_customer_total_cents'=>0];
$dashboardTestPreview=['rows'=>[],'count'=>0,'error'=>false,'skipped'=>0,'limited'=>false,
'handling_cents'=>0,'rider_commission_cents'=>0,'gross_cents'=>0,'estimated_net_cents'=>0];
$dashboardSimulated=false;$dashboardTestPeriods=[];
$dashboardPendingPreview=null;
if($section==='dashboard'){
    if(ayooFinancialLivemode()===0){
        $dashboardTestPreview=adminTestEarningsPreview($pdo);
        $dashboardPendingPreview=adminSmartPabiliPendingPreview($pdo);
    }
    // A delivered order is not automatically a recognized AYOO income posting.
    // Show unsettled Smart Pabili volume separately, with explicit financial mode.
    if(ayooSpOperationalReady($pdo)){
        $pendingQuery=$pdo->prepare("SELECT COUNT(*) pending_count,
             COALESCE(SUM(CASE WHEN o.payment_status='paid' THEN 1 ELSE 0 END),0) paid_count,
             COALESCE(SUM(s.final_total_cents),0) final_customer_total_cents
             FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id
             WHERE o.financial_livemode=?
               AND o.status='delivered'
               AND s.execution_mode IN ('operational','secure_v3')
               AND s.settled_at_utc IS NULL");
        $pendingQuery->execute([ayooFinancialLivemode()]);
        $dashboardPendingSmartPabili=$pendingQuery->fetch(PDO::FETCH_ASSOC)?:$dashboardPendingSmartPabili;
    }
    $financeTz=new DateTimeZone('Asia/Manila');$financeNow=new DateTimeImmutable('now',$financeTz);$financeToday=$financeNow->setTime(0,0);
    $financeBounds=[
        'today'=>[$financeToday,$financeToday->modify('+1 day')],
        'yesterday'=>[$financeToday->modify('-1 day'),$financeToday],
        'week'=>[$financeToday->modify('monday this week'),$financeToday->modify('+1 day')],
        'month'=>[$financeToday->modify('first day of this month'),$financeToday->modify('+1 day')],
    ];
    $dashboardRevenue=adminDashboardFinancePeriod($pdo,'1970-01-01 00:00:00','2999-12-31 23:59:59');
    // Make the TEST income view useful without presenting unposted simulations
    // as real wallet funds or secretly changing the recognized-income ledger.
    $dashboardSimulated=ayooFinancialLivemode()===0 && !$dashboardTestPreview['error']
        && (int)$dashboardTestPreview['count']>0;
    foreach($financeBounds as $periodKey=>[$periodFrom,$periodTo]){
        $dashboardPeriods[$periodKey]=adminDashboardFinancePeriod($pdo,$periodFrom->format('Y-m-d H:i:s'),$periodTo->modify('-1 second')->format('Y-m-d H:i:s'));
        if($dashboardSimulated)$dashboardTestPeriods[$periodKey]=adminTestEarningsPreviewPeriod($dashboardTestPreview,$periodFrom,$periodTo);
    }
    $recentTransactions=rowsQ($pdo,"SELECT 'Order' service,id,order_no ref,status,total,created_at FROM orders o WHERE ".adminTrashNotDeleted('order','o')." UNION ALL SELECT 'Pabili',id,request_no,status,total,created_at FROM pabili_requests p WHERE ".adminTrashNotDeleted('pabili','p')." UNION ALL SELECT 'Pharmacy',id,request_no,status,total,created_at FROM pharmacy_requests pr WHERE ".adminTrashNotDeleted('pharmacy','pr')." ORDER BY created_at DESC LIMIT 12");
    foreach($recentTransactions as &$transaction)if($transaction['service']==='Order')$transaction['ref']='Order #'.ayooOrderDisplayNumber($pdo,(int)$transaction['id']);unset($transaction);
    for($i=6;$i>=0;$i--){$day=date('Y-m-d',strtotime("-$i day"));$chart[]=['day'=>$day,'count'=>countQ($pdo,"SELECT (SELECT COUNT(*) FROM orders o WHERE ".adminTrashNotDeleted('order','o')." AND DATE(created_at)=?)+(SELECT COUNT(*) FROM pabili_requests p WHERE ".adminTrashNotDeleted('pabili','p')." AND DATE(created_at)=?)+(SELECT COUNT(*) FROM pharmacy_requests pr WHERE ".adminTrashNotDeleted('pharmacy','pr')." AND DATE(created_at)=?)",[$day,$day,$day])];}
}
$maxChart=max(1,...array_column($chart?:[['count'=>1]],'count'));

$departmentTabs=[];
if(in_array($section,['vendors','riders'],true)){
    $entityTable=$section==='vendors'?'vendors':'riders';$entityAlias=$section==='vendors'?'v':'r';$role=rtrim($section,'s');$notDeleted=adminTrashNotDeleted($role,$entityAlias);
    $base=" FROM {$entityTable} {$entityAlias} JOIN users u ON u.id={$entityAlias}.user_id LEFT JOIN partner_applications pa ON pa.user_id=u.id AND pa.partner_type='{$role}' WHERE {$notDeleted}";
    $application="COALESCE(pa.status,IF(u.status='active','approved','pending'))";
    $departmentTabs=[
        'all'=>['All',countQ($pdo,"SELECT COUNT(*) {$base}")],
        'pending'=>['For Review',countQ($pdo,"SELECT COUNT(*) {$base} AND {$application}='pending'")],
        'incomplete'=>['Needs Changes',countQ($pdo,"SELECT COUNT(*) {$base} AND pa.status='changes_requested'")],
        'approved'=>['Active',countQ($pdo,"SELECT COUNT(*) {$base} AND {$application}='approved' AND u.status='active'")],
        'rejected'=>['Rejected',countQ($pdo,"SELECT COUNT(*) {$base} AND pa.status='rejected'")],
        'suspended'=>['Suspended',countQ($pdo,"SELECT COUNT(*) {$base} AND u.status='suspended'")],
    ];
}elseif($section==='customers'){
    $base=" FROM users u LEFT JOIN customer_identity_documents cid ON cid.user_id=u.id WHERE u.role='customer' AND ".adminTrashNotDeleted('customer','u');
    $departmentTabs=[
        'all'=>['All',countQ($pdo,"SELECT COUNT(*) {$base}")],
        'pending'=>['For Review',countQ($pdo,"SELECT COUNT(*) {$base} AND cid.verification_status='pending'")],
        'incomplete'=>['Missing / Changes',countQ($pdo,"SELECT COUNT(*) {$base} AND (cid.user_id IS NULL OR cid.verification_status='changes_requested')")],
        'approved'=>['Verified',countQ($pdo,"SELECT COUNT(*) {$base} AND cid.verification_status='approved' AND u.status='active'")],
        'rejected'=>['Rejected',countQ($pdo,"SELECT COUNT(*) {$base} AND cid.verification_status='rejected'")],
        'suspended'=>['Suspended',countQ($pdo,"SELECT COUNT(*) {$base} AND u.status='suspended'")],
    ];
}

$sectionMeta=$sectionTitles[$section] ?? ['AYOO Admin','Manage AYOO settings and operations.'];
$title=$sectionMeta[0];$subtitle=$sectionMeta[1];
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($title)?> · AYOO Admin</title><link rel="stylesheet" href="assets/admin.css?v=28"><?php if($section==='settings'):?><link rel="stylesheet" href="assets/settings-help.css?v=1"><?php endif;?><link rel="stylesheet" href="assets/apps.css?v=3"><link rel="stylesheet" href="../assets/app-downloads.css?v=1"></head><body><div class="app-shell">
<?=adminSidebar($admin,$section,$counts,$rbacReady)?>
<div class="sidebar-scrim" data-menu-close></div>
<main class="main ayoo-main"><header class="topbar ayoo-topbar"><button class="menu-btn" data-menu>☰</button><div class="topbar-title"><span class="top-kicker"><?= $section==='dashboard'?'AYOO OVERVIEW':'BUSINESS CONTROL' ?></span><h1><?= $section==='dashboard'?'Welcome back, '.e($admin['name']):e($title) ?></h1><p><?=e($subtitle)?></p></div><div class="topbar-right"><?php if($isExecutiveAdmin):?><a class="btn ghost" href="integrations.php">APIs &amp; Keys</a><a class="environment-pill <?=$paymentMode==='test'?'test':'live'?>" href="<?=$isMasterAdmin?'transaction_control.php':'integrations.php'?>" title="Open Sandbox / Live control"><i></i><span>PAYMENTS <?=e(strtoupper($paymentMode))?></span><b>Manage</b></a><?php endif;?><div class="top-actions"><i class="live-dot"></i><span><?=adminSetting($pdo,'maintenance_mode','0')==='1'?'Ordering paused':'Production database active'?></span></div><div class="top-admin"><div class="avatar"><?=e(strtoupper(substr((string)$admin['name'],0,1)))?></div><div><b><?=e($admin['name'])?></b><small><?=e((string)($admin['role_name']?:adminLevelLabel((string)$admin['admin_level'])))?></small></div></div></div></header>
<?php if($flash):?><div class="alert <?=e($flash['type'])?>"><?=e($flash['message'])?></div><?php endif;?>

<?php if($unclassifiedFinancialRows):?><div class="alert warning" role="status"><b>Legacy financial records need review.</b> <?=array_sum($unclassifiedFinancialRows)?> records have no verified payment-mode history and are excluded from TEST/LIVE totals until reviewed. Their stored amounts and original ledger entries are unchanged.</div><?php endif;?>
<?php if($section==='dashboard'):?>
<?php if($dashboardPendingPreview && (int)($dashboardPendingPreview['count']??0)>0):?>
<section class="panel" aria-label="Unposted Smart Pabili orders" style="margin:0 0 16px;padding:16px">
 <div class="panel-head"><div><h2>TEST Smart Pabili · Pending Clearance</h2><p><strong>Not yet posted income.</strong> Rider COD confirmation does not automatically complete Customer Received or financial settlement.</p></div></div>
 <div class="cards">
  <div class="stat-card"><div><small>DELIVERED / PAID, NOT SETTLED</small><strong><?=(int)$dashboardPendingPreview['count']?></strong></div></div>
  <div class="stat-card"><div><small>POTENTIAL AYOO NET · NOT POSTED</small><strong><?=money($dashboardPendingPreview['potential_net_cents']/100)?></strong></div></div>
  <div class="stat-card"><div><small>NEEDS PRICE RECONCILIATION</small><strong><?=(int)$dashboardPendingPreview['review_count']?></strong></div></div>
 </div>
 <p class="finance-disclaimer">Only <?=(int)$dashboardPendingPreview['valid_count']?> internally consistent pending TEST order(s) contribute to potential net. Price mismatches are excluded. No ledger posting or wallet balance is created.</p>
</section>
<?php endif;?>
<?php if(!empty($dashboardPendingPreview['error'])):?>
<div class="alert warning">Pending TEST forecast unavailable. Posted financial records were not modified.</div>
<?php endif;?>
<?php if((int)$dashboardPendingSmartPabili['pending_count']>0):?><div class="alert warning" role="status"><b>Delivered Smart Pabili orders are awaiting financial settlement (<?=ayooFinancialLivemode()?'LIVE':'TEST'?> mode).</b> <?=(int)$dashboardPendingSmartPabili['pending_count']?> pending order(s), <?=(int)$dashboardPendingSmartPabili['paid_count']?> marked paid; <?=money((int)$dashboardPendingSmartPabili['final_customer_total_cents']/100)?> combined recorded customer totals. <b>Customer order totals are NOT AYOO profit</b> and are not included in the settled-income header. Review outstanding confirmation, payment and reconciliation evidence before posting earnings.</div><?php endif;?>
<?php if((int)($dashboardRevenue['unverified_smart_pabili_settlements']??0)>0):?><div class="alert warning" role="status"><b>Financial report needs reconciliation.</b> <?=(int)$dashboardRevenue['unverified_smart_pabili_settlements']?> settled Smart Pabili record(s) have missing or invalid settlement breakdown. Their financial contributions are excluded from displayed income estimates until independently reviewed. No orders, payments, or ledger entries were modified.</div><?php endif;?>
<section class="finance-hero">
 <?php if($dashboardSimulated):?>
 <div class="finance-hero-main">
  <span class="finance-eyebrow"><?=$dashboardTestPreview['limited']?'MOST RECENT 500':'ALL-TIME'?> · SIMULATED TEST NET PLATFORM EARNINGS · NOT POSTED</span>
  <strong class="finance-total <?=$dashboardTestPreview['estimated_net_cents']<0?'negative':''?>"><?=money($dashboardTestPreview['estimated_net_cents']/100)?></strong>
  <p><b>TEST simulation only.</b> Gross fees <?=money($dashboardTestPreview['gross_cents']/100)?> minus recorded incentives, developer share and secure fees <?=money(($dashboardTestPreview['gross_cents']-$dashboardTestPreview['estimated_net_cents'])/100)?>. Not real income or withdrawable funds.</p>
  <div class="finance-source-row"><span><i class="vendor"></i>Vendors <b><?=money(0)?></b></span><span><i class="rider"></i>Riders <b><?=money($dashboardTestPreview['rider_commission_cents']/100)?></b></span><span><i class="customer"></i>Customers <b><?=money($dashboardTestPreview['handling_cents']/100)?></b></span></div>
  <p>Actual posted platform income (separate ledger): <b><?=money($dashboardRevenue['net_income'])?></b>. Simulated orders cannot be withdrawn or paid out.</p>
 </div>
 <?php else:?>
 <div class="finance-hero-main"><span class="finance-eyebrow">ALL-TIME · <?=ayooFinancialLivemode()===0?'POSTED TEST':'ESTIMATED LIVE'?> NET PLATFORM INCOME</span><strong class="finance-total <?=$dashboardRevenue['net_income']<0?'negative':''?>"><?=money($dashboardRevenue['net_income'])?></strong><p>Gross AYOO income <?=money($dashboardRevenue['gross_income'])?> minus recorded deductions <?=money($dashboardRevenue['deductions'])?>, plus recoveries <?=money($dashboardRevenue['recoveries'])?>.</p><div class="finance-source-row"><span><i class="vendor"></i>Vendors <b><?=money($dashboardRevenue['vendor_commission'])?></b></span><span><i class="rider"></i>Riders <b><?=money($dashboardRevenue['rider_commission'])?></b></span><span><i class="customer"></i>Customers <b><?=money($dashboardRevenue['customer_fee'])?></b></span></div></div>
 <?php endif;?>
 <div class="finance-hero-side"><span>TOTAL ORDERS</span><strong><?=$counts['orders']?></strong><small><?=$counts['active_orders']?> currently active</small><a href="?section=reports">Open detailed reports →</a></div>
</section>
<?php if(ayooFinancialLivemode()===0 && ($dashboardTestPreview['count']>0 || $dashboardTestPreview['skipped']>0 || $dashboardTestPreview['error'])):?>
<section class="panel" aria-label="Unposted TEST simulation fees" style="margin-top:12px;padding:18px">
 <div class="panel-head"><div><h2><?=$dashboardSimulated?'TEST · Order-by-order earnings breakdown':'TEST · Simulated AYOO Earnings (not posted)'?></h2><p>Demonstration amounts calculated from delivered TEST orders. These are NOT wallet funds, verified revenue, or withdrawable money.</p></div></div>
 <?php if($dashboardTestPreview['error']):?>
 <p class="alert warning">Unable to calculate TEST estimates. Check server error logs; no payment or ledger data was modified.</p>
 <?php else:?>
 <?php if(!$dashboardSimulated):?><div class="finance-period-grid">
  <article class="finance-period-card"><span>Potential gross fees</span><strong><?=money($dashboardTestPreview['gross_cents']/100)?></strong><small>Handling fee + AYOO share of delivery</small></article>
  <article class="finance-period-card"><span>Handling fees</span><strong><?=money($dashboardTestPreview['handling_cents']/100)?></strong><small>Recorded TEST handling amounts</small></article>
  <article class="finance-period-card"><span>Delivery commissions</span><strong><?=money($dashboardTestPreview['rider_commission_cents']/100)?></strong><small>After rider earnings and recorded tips</small></article>
  <article class="finance-period-card"><span>Estimated net (unposted)</span><strong><?=money($dashboardTestPreview['estimated_net_cents']/100)?></strong><small>After recorded incentives, developer share and secure fee; other costs may apply</small></article>
 </div><?php endif;?>
 <p style="margin:12px 0">From <b><?=(int)$dashboardTestPreview['count']?></b> internally consistent TEST order(s). <b>These are visible in the TEST simulation header only, NOT added to posted income, actual payments or any rider wallet.</b></p>
 <?php if($dashboardTestPreview['rows']):?><div class="table-wrap"><table>
 <thead><tr><th>TEST order</th><th>Handling</th><th>Delivery commission</th><th>Potential gross</th><th>Estimated net</th></tr></thead><tbody>
 <?php foreach($dashboardTestPreview['rows'] as $sim):?>
 <tr><td>Order #<?=(int)$sim['order_id']?></td><td><?=money($sim['handling_cents']/100)?></td><td><?=money($sim['rider_commission_cents']/100)?></td><td><?=money($sim['gross_cents']/100)?></td><td><?=money($sim['estimated_net_cents']/100)?></td></tr>
 <?php endforeach;?></tbody></table></div><?php endif;?>
 <?php if($dashboardTestPreview['skipped']>0):?><p class="alert warning"><?=(int)$dashboardTestPreview['skipped']?> TEST order(s) omitted because required financial amounts were missing or inconsistent.</p><?php endif;?>
 <?php if($dashboardTestPreview['limited']):?><p class="alert warning">Preview limited to the 500 most recent eligible TEST orders. Totals are not all-time.</p><?php endif;?>
 <?php endif;?>
</section>
<?php endif;?>
<div class="finance-period-grid"><?php foreach(['today'=>'Today','yesterday'=>'Yesterday','week'=>'This Week','month'=>'This Month'] as $periodKey=>$periodLabel):
    $period=$dashboardPeriods[$periodKey];
    $simPeriod=$dashboardSimulated?($dashboardTestPeriods[$periodKey]??[]):[];
    $periodNet=$dashboardSimulated?($simPeriod['estimated_net_cents']/100):$period['net_income'];
    $periodGross=$dashboardSimulated?($simPeriod['gross_cents']/100):$period['gross_income'];
    $periodDeductions=$dashboardSimulated?(($simPeriod['gross_cents']-$simPeriod['estimated_net_cents'])/100):$period['deductions'];
    ?><article class="finance-period-card"><span><?=$periodLabel?><?=$dashboardSimulated?' · TEST SIMULATED':''?></span><strong class="<?=$periodNet<0?'negative':''?>"><?=money($periodNet)?></strong><small><b><?=money($periodGross)?></b> gross <em>−<?=money($periodDeductions)?></em> deductions<?=$dashboardSimulated?' · '.(int)$simPeriod['count'].' delivered TEST order(s)':''?></small></article><?php endforeach;?></div>
<?php if($dashboardSimulated):?><p class="muted" style="margin:8px 0 12px;font-size:12px">TEST period totals use the recorded delivery date (Asia/Manila), not a later reconciliation timestamp. Not posted to the earnings ledger.</p><?php endif;?>
<div class="finance-breakdown-grid"><section class="panel finance-breakdown"><div class="panel-head"><div><h2>Income and deductions<?=$dashboardSimulated?' · TEST SIMULATION':''?></h2><p><?=$dashboardSimulated?'Simulated, unposted handling fees and rider delivery commissions. Not actual wallet income.':'Actual recorded components behind the all-time net figure.'?></p></div></div><div class="finance-lines">
<?php if($dashboardSimulated):?>
<div class="positive"><span>Vendor commissions (no partner vendors)</span><b>+<?=money(0)?></b></div>
<div class="positive"><span>Rider delivery commissions</span><b>+<?=money($dashboardTestPreview['rider_commission_cents']/100)?></b></div>
<div class="positive"><span>Customer handling / platform fees</span><b>+<?=money($dashboardTestPreview['handling_cents']/100)?></b></div>
<div class="negative"><span>Recorded pickup incentives</span><b>−<?=money($dashboardTestPreview['incentive_cents']/100)?></b></div>
<div class="negative"><span>Recorded developer revenue share</span><b>−<?=money($dashboardTestPreview['developer_share_cents']/100)?></b></div>
<div class="negative"><span>Recorded secure payment fees</span><b>−<?=money($dashboardTestPreview['secure_fee_cents']/100)?></b></div>
<div class="total"><span>Simulated net TEST earnings · NOT POSTED</span><b><?=money($dashboardTestPreview['estimated_net_cents']/100)?></b></div>
<?php else:?><div class="positive"><span>Vendor commissions</span><b>+<?=money($dashboardRevenue['vendor_commission'])?></b></div><div class="positive"><span>Rider commissions</span><b>+<?=money($dashboardRevenue['rider_commission'])?></b></div><div class="positive"><span>Customer platform fees</span><b>+<?=money($dashboardRevenue['customer_fee'])?></b></div><div class="negative"><span>Refunds recorded</span><b>−<?=money($dashboardRevenue['refunds'])?></b></div><div class="negative"><span>Promos and discounts</span><b>−<?=money($dashboardRevenue['discounts'])?></b></div><div class="negative"><span>Pickup incentives</span><b>−<?=money($dashboardRevenue['pickup_incentives'])?></b></div><div class="negative"><span>Manual credits</span><b>−<?=money($dashboardRevenue['manual_credits'])?></b></div><div class="positive"><span>Debits and fee recoveries</span><b>+<?=money($dashboardRevenue['recoveries'])?></b></div><div class="total"><span>Estimated net AYOO income</span><b><?=money($dashboardRevenue['net_income'])?></b></div>
<?php endif;?></div><p class="finance-disclaimer"><?=$dashboardSimulated?'TEST preview only. Delivery dates determine periods. No wallet/ledger postings; refunds, promos, taxes and additional costs outside recorded test fields are not included.':'Management estimate from paid delivered bookings and recorded adjustments. Taxes, payment-gateway charges, and unrecorded external costs are not included.'?></p></section><section class="panel"><div class="panel-head"><div><h2>Orders Overview</h2><p>7-day activity across Orders + Pabili + Pharmacy</p></div></div><div class="bar-chart"><?php foreach($chart as $c):?><div class="bar-col"><span class="bar-value"><?=$c['count']?></span><div class="bar" style="height:<?=max(8,($c['count']/$maxChart)*150)?>px"></div><small><?=date('D',strtotime($c['day']))?></small></div><?php endforeach;?></div></section></div>
<div class="service-strip"><a href="?section=orders"><span>Food & Store Orders</span><b><?=$counts['active_orders']?></b><small>active</small></a><a href="?section=pabili"><span>Pabili</span><b><?=$counts['active_pabili']?></b><small>active</small></a><a href="?section=pharmacy"><span>Pharmacy</span><b><?=$counts['active_pharmacy']?></b><small>active</small></a><a href="?section=social"><span>Social Reports</span><b><?=$counts['social_reports']?></b><small>open</small></a></div>
<section class="panel table-panel"><div class="panel-head pad-head"><div><h2>Recent Transactions</h2><p>Latest activity across the AYOO platform.</p></div></div><div class="table-wrap"><table><thead><tr><th>Service</th><th>Reference</th><th>Status</th><th>Total</th><th>Created</th></tr></thead><tbody><?php foreach($recentTransactions as $r):?><tr><td><b><?=e($r['service'])?></b></td><td><?=e($r['ref'])?></td><td><span class="badge <?=badgeClass($r['status'])?>"><?=e(statusLabel($r['status']))?></span></td><td><b><?=money($r['total'])?></b></td><td><?=e(date('M d, h:i A',strtotime($r['created_at'])))?></td></tr><?php endforeach;?></tbody></table></div></section>

<?php elseif(in_array($section,['orders','pabili','pharmacy','social','vendors','riders','customers','products'],true)):?>
<?php if($section==='vendors'&&adminHasPermission('vendors.manage',$admin)):?><section class="panel"><div class="panel-head"><div><h2>Brand stores</h2><p>Shared photos, city branches, schedules and separate branch prices.</p></div><a class="btn primary" href="pabili_stores.php">Pabili Stores → Jollibee → CDO</a></div></section><?php endif;?>
<?php if($departmentTabs):?><nav class="department-tabs" aria-label="<?=e($title)?> statuses"><?php foreach($departmentTabs as $tabKey=>[$tabLabel,$tabCount]):?><a class="<?=$statusFilter===$tabKey?'active':''?>" href="<?=$section==='riders'?e(riderDirectoryUrl(['status'=>$tabKey,'page'=>1])):'?section='.e($section).'&amp;status='.e($tabKey).($q!==''?'&amp;q='.urlencode($q):'')?>"><span><?=e($tabLabel)?></span><b><?=(int)$tabCount?></b></a><?php endforeach;?></nav><?php endif;?>
<?php if($section==='riders'):?>
<style>.rider-directory-tools{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;align-items:end;padding:14px;margin:0 0 12px}.rider-directory-tools label{display:grid;gap:5px;font-size:11px;font-weight:650;color:#667085;min-width:0}.rider-directory-tools input,.rider-directory-tools select{width:100%;min-width:0;border:1px solid #dce1e7;border-radius:6px;background:#fff;color:#17191c;padding:8px;font-size:12px;min-height:36px}.rider-directory-tools .rider-search{grid-column:span 2}.rider-directory-tools .row-actions{display:flex;gap:6px;align-items:center}.rider-directory-meta,.rider-directory-pager{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;font-size:12px;padding:8px 0}.rider-directory-meta p{margin:0;color:#667085;font-size:11px}.rider-directory-pager{padding:12px 14px;border-top:1px solid #eee}.rider-directory-pager .row-actions{display:flex;gap:8px;align-items:center}.rider-location{min-width:130px;max-width:220px;overflow-wrap:anywhere}.rider-location small{display:block;margin-top:3px}@media(max-width:620px){.rider-directory-tools{grid-template-columns:repeat(2,minmax(0,1fr))}.rider-directory-tools .rider-search{grid-column:1/-1}}</style>
<form class="panel rider-directory-tools" method="get"><input type="hidden" name="section" value="riders"><input type="hidden" name="status" value="<?=e($statusFilter)?>">
<label class="rider-search">Search riders<input type="search" name="q" value="<?=e($q)?>" placeholder="Name, email, phone or plate"></label>
<label>Registered city / municipality<select name="city" <?=$rLocationAvailable?'':'disabled'?>><option value="all">All locations</option><?php foreach($rCities as $key=>$label):?><option value="<?=e((string)$key)?>" <?=$rCity===(string)$key?'selected':''?>><?=e($label)?> (<?=count($rCityGroups[$key]??[])?>)</option><?php endforeach;?><option value="unassigned" <?=$rCity==='unassigned'?'selected':''?>>Unassigned (<?=count($rCityGroups['unassigned']??[])?>)</option></select></label>
<label>Operator<select name="operator" <?=$rOperatorAvailable?'':'disabled'?>><option value="all">All operators</option><option value="independent" <?=$rOperator==='independent'?'selected':''?>>Independent riders</option><?php foreach($rOperators as $key=>$op):?><option value="<?=e((string)$key)?>" <?=$rOperator===(string)$key?'selected':''?>><?=e($op['display_name'].' · '.$op['city'])?></option><?php endforeach;?></select></label>
<label>Rider status<select name="online"><?php foreach(['all'=>'All statuses','online'=>'Online','offline'=>'Offline','busy'=>'On delivery','inactive'=>'Inactive account'] as $key=>$label):?><option value="<?=$key?>" <?=$rOnline===$key?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></label>
<label>Sort by<select name="sort"><?php foreach($rSortOptions as $key=>$label):?><option value="<?=$key?>" <?=$rSort===$key?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></label>
<label>Per page<select name="per_page"><?php foreach([25,50,100] as $size):?><option value="<?=$size?>" <?=$rSize===$size?'selected':''?>><?=$size?> riders</option><?php endforeach;?></select></label>
<div class="row-actions"><button class="btn primary" type="submit">Apply Filters</button><a class="btn ghost" href="?section=riders">Reset</a></div></form>
<div class="rider-directory-meta"><p>City is based on the registered address pin, not live GPS. Unassigned = no unique configured boundary match. Earnings = recorded delivered-job earnings, not wallet balance.</p><span class="count-pill"><?=$rTotal?> matching riders</span></div>
<?php foreach($rWarnings as $warning):?><p class="alert warning"><?=e($warning)?></p><?php endforeach;?>
<?php else:?><div class="section-tools"><form class="search" method="get"><input type="hidden" name="section" value="<?=e($section)?>"><input type="hidden" name="status" value="<?=e($statusFilter)?>"><input name="q" value="<?=e($q)?>" placeholder="Search by name, email, phone or reference..."><button>Search</button><?php if($q!==''):?><a href="?section=<?=e($section)?>&status=<?=e($statusFilter)?>">Clear search</a><?php endif;?></form><span class="count-pill"><?=count($rows)?> shown</span></div><?php endif;?>
<section class="panel table-panel"><div class="table-wrap"><table>
<?php if($section==='applications'):?><thead><tr><th>Partner</th><th>Contact</th><th>Business / Vehicle</th><th>Submitted</th><th>Action</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><?=personCell($r['profile_photo']??null,(string)$r['name'],ucfirst((string)$r['partner_type']))?></td><td><?=e($r['email']?:'—')?><small><?=e($r['phone']?:'')?></small></td><td><?php if($r['partner_type']==='vendor'):?><b><?=e($r['business_name']?:'Vendor')?></b><small><?=e(statusLabel((string)$r['business_type']))?> · <?=e(shortText($r['address'],60))?></small><?php else:?><b><?=e($r['vehicle_type']?:'Vehicle not set')?></b><small><?=e($r['vehicle_plate']?:'No plate')?> · COD remains disabled after approval</small><a class="row-link" href="rider_verification.php?user_id=<?=$r['user_id']?>" target="_blank">Review documents ↗</a><?php endif;?></td><td><?=e(date('M d, Y h:i A',strtotime($r['submitted_at'])))?></td><td><form method="post" action="actions.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="partner_application"><input type="hidden" name="application_id" value="<?=$r['application_id']?>"><input type="hidden" name="decision" value="approve"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="btn primary"><?=$r['partner_type']==='rider'?'Approve · COD disabled':'Approve'?></button></form> <form method="post" action="actions.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="partner_application"><input type="hidden" name="application_id" value="<?=$r['application_id']?>"><input type="hidden" name="decision" value="reject"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="btn ghost">Reject</button></form></td></tr><?php endforeach;?></tbody>
<?php elseif($section==='orders'):?><thead><tr><th>Order</th><th>Customer</th><th>Vendor</th><th>Pricing</th><th>Promo</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><b><?=e($r['order_no'])?></b><small><?=e(date('M d, h:i A',strtotime($r['created_at'])))?></small></td><td><?=e($r['customer_name'])?></td><td><?=e($r['business_name'])?></td><td><b><?=money($r['total'])?></b><small>Fee <?=money($r['delivery_fee'])?> · AYOO <?=money($r['platform_commission'])?></small></td><td><?=e($r['promo_code']?:'—')?><small><?=(float)$r['discount_amount']>0?'-'.money($r['discount_amount']):''?></small></td><td><span class="badge <?=badgeClass($r['status'])?>"><?=e(statusLabel($r['status']))?></span></td><td><a class="row-link" href="?section=orders&order=<?=$r['id']?><?= $q!==''?'&q='.urlencode($q):''?>">Details</a> <?=trashButton('order',(int)$r['id'],$csrf,$_SERVER['REQUEST_URI'])?></td></tr><?php endforeach;?></tbody>
<?php elseif($section==='pabili'):?><thead><tr><th>Request</th><th>Customer</th><th>Buy From</th><th>Images</th><th>Amounts</th><th>Rider</th><th>Status</th><th>Override / Delete</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><b><?=e($r['request_no'])?></b><small><?=e(date('M d, h:i A',strtotime($r['created_at'])))?></small></td><td><?=e($r['customer_name'])?></td><td><?=e(shortText($r['buy_from'],50))?><small><?=e(shortText($r['item_list'],65))?></small></td><td><div class="admin-thumb-stack"><?php if(!empty($r['reference_image_url'])):?><span class="admin-thumb-item"><img class="admin-content-thumb admin-click-image" data-admin-image src="<?=e($r['reference_image_url'])?>" alt="Pabili reference" loading="lazy"><small>Reference</small></span><?php endif;?><?php if(!empty($r['receipt_image_url'])):?><span class="admin-thumb-item"><img class="admin-content-thumb admin-click-image" data-admin-image src="<?=e($r['receipt_image_url'])?>" alt="Pabili receipt" loading="lazy"><small>Receipt</small></span><?php endif;?><?php if(empty($r['reference_image_url'])&&empty($r['receipt_image_url'])):?><span class="muted">—</span><?php endif;?></div></td><td><b><?=money($r['total'])?></b><small>Purchase <?=money($r['actual_purchase_amount']??$r['estimated_budget'])?> · Fee <?=money($r['delivery_fee'])?> · AYOO <?=money($r['platform_commission'])?></small></td><td><?=e($r['rider_name']?:'Unassigned')?></td><td><span class="badge <?=badgeClass($r['status'])?>"><?=e(statusLabel($r['status']))?></span></td><td><form class="compact-form" method="post" action="actions.php"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="pabili_status"><input type="hidden" name="pabili_id" value="<?=$r['id']?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><select name="status"><?php foreach(['pending','rider_assigned','arrived_at_shop','purchased','on_the_way','delivered','cancelled'] as $s):?><option value="<?=$s?>" <?=$s===$r['status']?'selected':''?>><?=e(statusLabel($s))?></option><?php endforeach;?></select><button class="btn ghost">Save</button></form> <?=trashButton('pabili',(int)$r['id'],$csrf,$_SERVER['REQUEST_URI'])?></td></tr><?php endforeach;?></tbody>
<?php elseif($section==='pharmacy'):?><thead><tr><th>Request</th><th>Customer</th><th>Pharmacy</th><th>Prescription</th><th>Amounts</th><th>Rider</th><th>Status</th><th>Override / Delete</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><b><?=e($r['request_no'])?></b><small><?=e(date('M d, h:i A',strtotime($r['created_at'])))?></small></td><td><?=e($r['customer_name'])?><small><?=e(shortText($r['requested_items'],60))?></small></td><td><?=e($r['pharmacy_name'])?></td><td><?php if(!empty($r['prescription_image_url'])):?><img class="admin-content-thumb admin-click-image" data-admin-image src="pharmacy_image.php?id=<?=(int)$r['id']?>" alt="Prescription <?=e($r['request_no'])?>" loading="lazy"><?php else:?><span class="muted">—</span><?php endif;?></td><td><b><?=money($r['total'])?></b><small>Medicines <?=money($r['quoted_subtotal']??0)?> · Fee <?=money($r['delivery_fee'])?> · AYOO <?=money($r['platform_commission'])?></small></td><td><?=e($r['rider_name']?:'Unassigned')?></td><td><span class="badge <?=badgeClass($r['status'])?>"><?=e(statusLabel($r['status']))?></span></td><td><form class="compact-form" method="post" action="actions.php"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="pharmacy_status"><input type="hidden" name="pharmacy_id" value="<?=$r['id']?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><select name="status"><?php foreach(['submitted','clarification_requested','quoted','ready_for_rider','rider_assigned','arrived_at_pharmacy','picked_up','on_the_way','delivered','rejected','cancelled'] as $s):?><option value="<?=$s?>" <?=$s===$r['status']?'selected':''?>><?=e(statusLabel($s))?></option><?php endforeach;?></select><button class="btn ghost">Save</button></form> <?=trashButton('pharmacy',(int)$r['id'],$csrf,$_SERVER['REQUEST_URI'])?></td></tr><?php endforeach;?></tbody>
<?php elseif($section==='social'):?><thead><tr><th>Vendor</th><th>Post</th><th>Engagement</th><th>Reports</th><th>Status</th><th>Action</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><b><?=e($r['business_name'])?></b><small><?=e($r['product_name']?:'No product link')?></small></td><td><div class="admin-post-cell"><?php if(($r['media_type']??'')==='image'&&!empty($r['media_path'])):?><img class="admin-content-thumb admin-click-image" data-admin-image src="<?=e($r['media_path'])?>" alt="Social post image" loading="lazy"><?php endif;?><span><?=e(shortText($r['caption'],90))?><small><?=e(ucfirst($r['media_type']))?> · <?=e(date('M d, h:i A',strtotime($r['created_at'])))?></small></span></div></td><td><?=$r['views']?> views<small><?=$r['likes_count']?> likes · <?=$r['comments_count']?> comments · <?=$r['shares']?> shares</small></td><td><span class="badge <?=$r['reports_count']>0?'danger':'neutral'?>"><?=$r['reports_count']?></span></td><td><span class="badge <?=badgeClass($r['status'])?>"><?=e(statusLabel($r['status']))?></span></td><td><form class="compact-form" method="post" action="actions.php"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="social_post_status"><input type="hidden" name="post_id" value="<?=$r['id']?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><select name="status"><?php foreach(['published','hidden','deleted'] as $s):?><option value="<?=$s?>" <?=$s===$r['status']?'selected':''?>><?=e(statusLabel($s))?></option><?php endforeach;?></select><button class="btn ghost">Save</button></form> <?=trashButton('social_post',(int)$r['id'],$csrf,$_SERVER['REQUEST_URI'])?></td></tr><?php endforeach;?></tbody>
<?php elseif($section==='vendors'):?><thead><tr><th>Store</th><th>Owner & Contact</th><th>Application</th><th>Business</th><th>Account</th><th>Show / Hide</th><th>Actions</th></tr></thead><tbody><?php foreach($rows as $r):$appStatus=(string)$r['application_status'];$appLabel=$appStatus==='pending'?'For Review':($appStatus==='changes_requested'?'Needs Changes':statusLabel($appStatus));?><tr><td><?=personCell($r['profile_photo']??null,(string)$r['business_name'],statusLabel((string)$r['business_type']))?></td><td><b><?=e((string)$r['name'])?></b><small><?=e($r['email']?:'No email')?> · <?=e($r['phone']?:'No phone')?></small></td><td><span class="badge <?=badgeClass($appStatus)?>"><?=e($appLabel)?></span><small><?=e($r['submitted_at']?date('M d, Y',strtotime((string)$r['submitted_at'])):'Legacy account')?></small><?php if(!empty($r['application_note'])):?><small class="review-note"><?=e(shortText((string)$r['application_note'],70))?></small><?php endif;?></td><td><b><?=$r['products_count']?> products</b><small><?=$r['transactions_count']?> transactions · <?=money($r['gross_sales'])?> sales</small></td><td><span class="badge <?=badgeClass((string)$r['status'])?>"><?=e(statusLabel((string)$r['status']))?></span><small><?=$r['is_open']?'Store open':'Store closed'?> · <?=money($r['balance']['available'])?> available</small></td><td>
<?php $public=(int)($r['is_publicly_visible']??1)===1; ?>
<?php if(adminHasPermission('vendors.manage',$admin)&&ayooVendorVisibilityReady($pdo)): ?>
<form class="inline-form" method="post" action="actions.php">
 <input type="hidden" name="csrf" value="<?=e($csrf)?>">
 <input type="hidden" name="action" value="vendor_public_visibility">
 <input type="hidden" name="vendor_id" value="<?=(int)$r['id']?>">
 <input type="hidden" name="expected_visibility" value="<?=$public?'1':'0'?>">
 <input type="hidden" name="is_publicly_visible" value="<?=$public?'0':'1'?>">
 <input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>">
 <button type="submit" class="ayoo-visibility-switch <?=$public?'is-on':'is-off'?>" role="switch" aria-checked="<?=$public?'true':'false'?>" aria-label="<?=$public?'Hide':'Show'?> <?=e((string)$r['business_name'])?> on AYOO storefronts" title="<?=$public?'Hide from customers and operations store pins':'Show on customer storefronts if operationally eligible'?>">
  <span class="ayoo-visibility-track" aria-hidden="true"><i></i></span><span><?=$public?'Show':'Hide'?></span>
 </button>
</form>
<?php else: ?><span class="badge <?=$public?'success':'neutral'?>"><?=$public?'Shown':'Hidden'?></span><?php if(!ayooVendorVisibilityReady($pdo)):?><small>Import visibility SQL first</small><?php endif;?><?php endif; ?>
<small><?=$public?'Visible in public directory':'Hidden from website and app'?></small>
</td><td><div class="row-actions"><a class="btn primary" href="vendor_details.php?user_id=<?=(int)$r['user_id']?>">Review Details</a><?php if(adminHasPermission('vendors.manage',$admin)):?><form method="post" action="vendor_store_access.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="vendor_id" value="<?=(int)$r['id']?>"><button class="btn ghost">Manage Store</button></form><?php endif;?></div></td></tr><?php endforeach;?></tbody>
<?php elseif($section==='riders'):?><thead><tr><th>Rider</th><th>City / Municipality</th><th>Operator</th><th>Application</th><th>Vehicle</th><th>Operations</th><th>Account & Finance</th><th>Actions</th></tr></thead><tbody><?php foreach($rows as $r):$appStatus=(string)$r['application_status'];$appLabel=$appStatus==='pending'?'For Review':($appStatus==='changes_requested'?'Needs Changes':statusLabel($appStatus));?><tr><td><?=personCell($r['profile_photo']??null,(string)$r['name'],(string)($r['email']?:'No email'))?><small><?=e($r['phone']?:'No phone')?></small></td><td class="rider-location"><b><?=e(!$rLocationAvailable?'Unavailable':($rCities[$rCityMap[(int)$r['id']]??'unassigned']??'Unassigned'))?></b><small>Registered pin</small></td><td class="rider-location"><b><?=e(!$rOperatorAvailable?'Unavailable':($r['fleet_operator']??'Independent'))?></b><?php if(!empty($r['fleet_city'])):?><small><?=e($r['fleet_city'])?></small><?php endif;?></td><td><span class="badge <?=badgeClass($appStatus)?>"><?=e($appLabel)?></span><small><?=e($r['submitted_at']?date('M d, Y',strtotime((string)$r['submitted_at'])):'Legacy account')?></small><?php if(!empty($r['application_note'])):?><small class="review-note"><?=e(shortText((string)$r['application_note'],70))?></small><?php endif;?></td><td><b><?=e($r['vehicle_type']?:'Missing vehicle')?></b><small><?=e($r['vehicle_plate']?:'Missing plate')?></small></td><td><b><?=$r['deliveries']?> deliveries</b><small><?=money($r['recorded_earnings'])?> recorded earnings</small><?php if(isset($r['rating'])):?><small>Rating <?=e((string)$r['rating'])?></small><?php endif;?><small><?=pct($r['acceptance'])?> acceptance · <?=$r['accepted']?> accepted</small></td><td><span class="badge <?=badgeClass((string)$r['online_status'])?>"><?=e(statusLabel((string)$r['online_status']))?></span><small><?=e(statusLabel((string)$r['status']))?> · <?=money($r['balance']['available'])?> available · COD <?=money(max(0,(float)$r['cod']))?></small></td><td><div class="row-actions"><a class="btn primary" href="rider_verification.php?user_id=<?=(int)$r['user_id']?>">Review Details</a><?php if(in_array((string)($admin['admin_level']??''),['master','ceo'],true)):?><a class="btn ghost" href="rider_edit.php?rider_id=<?=(int)$r['id']?>">Edit Profile</a><?php endif;?></div></td></tr><?php endforeach;?></tbody>
<?php elseif($section==='customers'):?><thead><tr><th>Customer</th><th>Contact</th><th>Identity</th><th>Activity</th><th>Account</th><th>Actions</th></tr></thead><tbody><?php foreach($rows as $r):$identity=(string)($r['identity_status']?:'incomplete');$identityLabel=$identity==='pending'?'For Review':($identity==='incomplete'?'Missing':($identity==='changes_requested'?'Needs Changes':statusLabel($identity)));?><tr><td><?=personCell($r['profile_photo']??null,(string)$r['name'],'Customer #'.(int)$r['id'])?></td><td><b><?=e($r['email']?:'No email')?></b><small><?=e($r['phone']?:'No phone')?></small></td><td><span class="badge <?=badgeClass($identity)?>"><?=e($identityLabel)?></span><?php if(!empty($r['review_note'])):?><small class="review-note"><?=e(shortText((string)$r['review_note'],70))?></small><?php endif;?></td><td><b><?=$r['transactions_count']?> transactions</b><small><?=money($r['spend'])?> delivered spend</small></td><td><span class="badge <?=badgeClass((string)$r['status'])?>"><?=e(statusLabel((string)$r['status']))?></span><small>Joined <?=e(date('M d, Y',strtotime((string)$r['created_at'])))?></small></td><td><a class="btn primary" href="customer_details.php?user_id=<?=(int)$r['id']?>">Review Details</a></td></tr><?php endforeach;?></tbody>
<?php elseif($section==='products'):?>
<thead><tr><th>Product</th><th>Vendor</th><th>Category</th><th>Price</th><th>Stock</th><th>Compliance</th><th>Availability / Delete</th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr>
<td><div class="admin-product-cell"><?php if(!empty($r['image_url'])):?><img class="admin-product-thumb admin-click-image" data-admin-image src="<?=e($r['image_url'])?>" alt="<?=e($r['name'])?>" loading="lazy"><?php else:?><span class="admin-product-thumb empty">No image</span><?php endif;?><span><b><?=e($r['name'])?></b><small>#<?=$r['id']?><?=isset($r['catalog_version'])?' · catalog v'.(int)$r['catalog_version']:''?></small></span></div></td>
<td><?=e($r['business_name'])?></td><td><?=e($r['category']?:'—')?><small><?=e(ucwords(str_replace('_',' ',(string)($r['product_type']??'simple'))))?></small></td><td><?=money($r['price'])?><?php if(isset($r['promo_price'])&&$r['promo_price']!==null):?><small>Promo <?=money($r['promo_price'])?></small><?php endif;?></td><td><?=$r['stock_quantity']!==null?e((string)$r['stock_quantity']):'Per SKU'?></td>
<td><?php if(($r['service_type']??'')==='pharmacy'):?><span class="badge <?=badgeClass((string)($r['compliance_status']??'pending'))?>"><?=e(statusLabel((string)($r['compliance_status']??'pending')))?></span><?php if(($r['compliance_status']??'pending')==='pending'):?><form method="post" action="actions.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="product_compliance_review"><input type="hidden" name="product_id" value="<?=$r['id']?>"><input type="hidden" name="decision" value="approved"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="btn ghost">Approve</button></form><form method="post" action="actions.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="product_compliance_review"><input type="hidden" name="product_id" value="<?=$r['id']?>"><input type="hidden" name="decision" value="rejected"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="btn danger">Reject</button></form><?php endif;?><?php else:?>—<?php endif;?></td>
<td><form method="post" action="actions.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="product_available"><input type="hidden" name="product_id" value="<?=$r['id']?>"><input type="hidden" name="is_available" value="<?=$r['is_available']?0:1?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="badge clickable <?=$r['is_available']?'success':'neutral'?>"><?=$r['is_available']?'Available':'Unavailable'?></button></form> <?=trashButton('product',(int)$r['id'],$csrf,$_SERVER['REQUEST_URI'])?></td>
</tr><?php endforeach;?></tbody><?php endif;?>
</table><?php if(!$rows):?><div class="empty">No records found.</div><?php endif;?></div><?php if($section==='riders'):?><div class="rider-directory-pager"><span><?=$rTotal?($rOffset+1):0?>–<?=min($rOffset+$rSize,$rTotal)?> of <?=$rTotal?> riders</span><div class="row-actions"><?php if($rPage>1):?><a class="btn ghost" href="<?=e(riderDirectoryUrl(['page'=>$rPage-1]))?>">Previous</a><?php endif;?><span>Page <?=$rPage?> of <?=$rPages?></span><?php if($rPage<$rPages):?><a class="btn ghost" href="<?=e(riderDirectoryUrl(['page'=>$rPage+1]))?>">Next</a><?php endif;?></div></div><?php endif;?></section>
<?php if($section==='applications'&&adminHasPermission('customers.view',$admin)):?><section class="panel table-panel top-gap"><div class="panel-head pad-head"><div><h2>Customer COD Verification</h2><p>Registered customers waiting for review of ID front, ID back and selfie holding the same ID.</p></div><span class="count-pill"><?=count($secondary)?> pending</span></div><div class="table-wrap"><table><thead><tr><th>Customer</th><th>ID Front</th><th>ID Back</th><th>Selfie + ID</th><th>Submitted</th><th>Decision</th></tr></thead><tbody><?php foreach($secondary as $r): $complete=!empty($r['id_front_path'])&&!empty($r['id_back_path'])&&!empty($r['selfie_with_id_path']);?><tr><td><?=personCell($r['profile_photo']??null,(string)$r['name'],'Customer #'.(int)$r['user_id'])?><small><?=e($r['email']?:$r['phone'])?></small></td><?php foreach(['front'=>['ID front','id_front_path'],'back'=>['ID back','id_back_path'],'selfie'=>['Selfie with ID','selfie_with_id_path']] as $type=>[$label,$field]):?><td><?php if(!empty($r[$field])):?><a href="customer_identity_image.php?user_id=<?=(int)$r['user_id']?>&type=<?=$type?>" target="_blank"><img class="admin-content-thumb admin-click-image" data-admin-image src="customer_identity_image.php?user_id=<?=(int)$r['user_id']?>&type=<?=$type?>" alt="<?=e($label)?>" loading="lazy"><small>Open full image ↗</small></a><?php else:?><span class="badge warning">Not submitted</span><?php endif;?></td><?php endforeach;?><td><?=e(date('M d, Y h:i A',strtotime((string)$r['updated_at'])))?></td><td><?php if(!$complete):?><span class="badge warning">Incomplete — waiting for customer selfie</span><?php endif;?><?php if(adminHasPermission('customers.manage',$admin)):?><form method="post" action="actions.php" class="compact-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="customer_identity_review"><input type="hidden" name="user_id" value="<?=(int)$r['user_id']?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><input name="review_note" maxlength="500" placeholder="Reason required if rejected"><?php if($complete):?><button name="decision" value="approved" class="btn primary">Verify for COD</button><?php endif;?><button name="decision" value="rejected" class="btn danger">Reject</button></form><?php else:?><span class="badge warning">Review only</span><?php endif;?></td></tr><?php endforeach;?></tbody></table><?php if(!$secondary):?><div class="empty">No customer COD verification waiting for review.</div><?php endif;?></div></section><?php endif;?>
<?php if($section==='social'):?><section class="panel top-gap"><div class="panel-head"><div><h2>Open Reports</h2><p>Hide reported target or dismiss the report.</p></div></div><div class="table-wrap"><table><thead><tr><th>Target</th><th>Vendor</th><th>Reporter</th><th>Reason</th><th>Content</th><th>Action</th></tr></thead><tbody><?php foreach($secondary as $r):?><tr><td><?=e(ucfirst($r['target_type']))?> #<?=(int)($r['target_type']==='post'?$r['post_id']:$r['comment_id'])?></td><td><?=e($r['business_name']?:'—')?></td><td><?=e($r['reporter_name'])?></td><td><?=e($r['reason'])?></td><td><?=e(shortText($r['target_type']==='comment'?$r['comment']:$r['caption'],90))?></td><td><form method="post" action="actions.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="social_report"><input type="hidden" name="report_id" value="<?=$r['id']?>"><input type="hidden" name="decision" value="hide"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="btn ghost">Hide target</button></form> <form method="post" action="actions.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="social_report"><input type="hidden" name="report_id" value="<?=$r['id']?>"><input type="hidden" name="decision" value="dismiss"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="btn ghost">Dismiss</button></form></td></tr><?php endforeach;?></tbody></table><?php if(!$secondary):?><div class="empty">No open social reports.</div><?php endif;?></div></section><?php endif;?>
<?php if($section==='riders'):?><section class="panel top-gap"><div class="panel-head"><div><h2>Pending COD Remittances</h2><p>Confirm only after AYOO receives the rider's cash.</p></div></div><div class="table-wrap"><table><thead><tr><th>Rider</th><th>Amount</th><th>Note</th><th>Submitted</th><th>Action</th></tr></thead><tbody><?php foreach($secondary as $r):?><tr><td><b><?=e($r['rider_name'])?></b><small><?=e($r['rider_email'])?></small></td><td><b><?=money($r['amount'])?></b></td><td><?=e($r['rider_note']?:'—')?></td><td><?=e(date('M d, Y h:i A',strtotime($r['submitted_at'])))?></td><td><form method="post" action="actions.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="rider_remittance"><input type="hidden" name="remittance_id" value="<?=$r['id']?>"><input type="hidden" name="decision" value="confirm"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="btn primary">Confirm</button></form> <form method="post" action="actions.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="rider_remittance"><input type="hidden" name="remittance_id" value="<?=$r['id']?>"><input type="hidden" name="decision" value="reject"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="btn ghost">Reject</button></form></td></tr><?php endforeach;?></tbody></table><?php if(!$secondary):?><div class="empty">No pending COD remittances.</div><?php endif;?></div></section><?php endif;?>

<?php elseif($section==='trash'):?>
<div class="section-tools"><form class="search" method="get"><input type="hidden" name="section" value="trash"><input name="q" value="<?=e($q)?>" placeholder="Search deleted data..."><button>Search</button><?php if($q!==''):?><a href="?section=trash">Clear</a><?php endif;?></form><span class="count-pill"><?=count($rows)?> shown</span><?php if($rows):?><form method="post" action="actions.php" class="inline-form" onsubmit="return confirm('Empty ALL Deleted Data permanently, including records outside this search? This cannot be undone.')"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="trash_empty"><input type="hidden" name="confirmation" value="EMPTY_TRASH"><input type="hidden" name="return_to" value="?section=trash"><button class="btn danger">Empty Trash</button></form><?php endif;?></div>
<section class="panel table-panel"><div class="panel-head pad-head"><div><h2>Deleted Data</h2><p>Restore returns the whole related group. Permanent delete cannot be undone.</p></div></div><div class="table-wrap"><table><thead><tr><th>Type</th><th>Record</th><th>Affected data</th><th>Deleted by</th><th>Deleted</th><th>Actions</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><span class="badge danger"><?=e(statusLabel((string)$r['entity_type']))?></span></td><td><b><?=e($r['label'])?></b><small>#<?=(int)$r['entity_id']?></small></td><td><b><?=(int)$r['affected_count']?></b><small>linked record(s)</small></td><td><?=e($r['deleted_by_name']?:'System')?></td><td><?=e(date('M d, Y h:i A',strtotime($r['deleted_at'])))?></td><td><form method="post" action="actions.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="trash_restore"><input type="hidden" name="entity_type" value="<?=e($r['entity_type'])?>"><input type="hidden" name="entity_id" value="<?=(int)$r['entity_id']?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="btn primary">Restore</button></form> <form method="post" action="actions.php" class="inline-form" onsubmit="return confirm('Permanently delete this record and all linked data? This cannot be undone.')"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="trash_permanent"><input type="hidden" name="entity_type" value="<?=e($r['entity_type'])?>"><input type="hidden" name="entity_id" value="<?=(int)$r['entity_id']?>"><input type="hidden" name="confirmation" value="DELETE"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="btn danger">Delete permanently</button></form></td></tr><?php endforeach;?></tbody></table><?php if(!$rows):?><div class="empty">Deleted Data is empty.</div><?php endif;?></div></section>

<?php elseif($section==='finance'):
$grossNormal=floatQ($pdo,"SELECT COALESCE(SUM(subtotal),0) FROM orders o WHERE ".adminTrashNotDeleted('order','o')." AND status='delivered'");$grossPabili=floatQ($pdo,"SELECT COALESCE(SUM(COALESCE(actual_purchase_amount,estimated_budget)),0) FROM pabili_requests p WHERE ".adminTrashNotDeleted('pabili','p')." AND status='delivered'");$grossPh=floatQ($pdo,"SELECT COALESCE(SUM(COALESCE(quoted_subtotal,0)),0) FROM pharmacy_requests pr WHERE ".adminTrashNotDeleted('pharmacy','pr')." AND status='delivered'");$delivery=floatQ($pdo,"SELECT (SELECT COALESCE(SUM(delivery_fee),0) FROM orders o WHERE ".adminTrashNotDeleted('order','o')." AND status='delivered')+(SELECT COALESCE(SUM(delivery_fee),0) FROM pabili_requests p WHERE ".adminTrashNotDeleted('pabili','p')." AND status='delivered')+(SELECT COALESCE(SUM(delivery_fee),0) FROM pharmacy_requests pr WHERE ".adminTrashNotDeleted('pharmacy','pr')." AND status='delivered')");$riderEarn=floatQ($pdo,"SELECT (SELECT COALESCE(SUM(rider_earning),0) FROM orders o WHERE ".adminTrashNotDeleted('order','o')." AND status='delivered')+(SELECT COALESCE(SUM(rider_earning),0) FROM pabili_requests p WHERE ".adminTrashNotDeleted('pabili','p')." AND status='delivered')+(SELECT COALESCE(SUM(rider_earning),0) FROM pharmacy_requests pr WHERE ".adminTrashNotDeleted('pharmacy','pr')." AND status='delivered')");?>
<div class="cards"><div class="stat-card"><div><small>MERCHANDISE GMV</small><strong><?=money($grossNormal+$grossPabili+$grossPh)?></strong></div></div><div class="stat-card"><div><small>AYOO COMMISSIONS</small><strong><?=money($counts['platform_revenue'])?></strong></div></div><div class="stat-card"><div><small>DELIVERY FEES COLLECTED</small><strong><?=money($delivery)?></strong></div></div><div class="stat-card"><div><small>RIDER EARNINGS CREDITED</small><strong><?=money($riderEarn)?></strong></div></div></div>
<div class="grid-2 finance-grid"><section class="panel"><div class="panel-head"><div><h2>Manual adjustment / refund record</h2><p>Use for approved credits, debits, fee corrections or refund bookkeeping.</p></div></div><form class="form-grid" method="post" action="actions.php"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="financial_adjustment"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><label>Party<select name="party_type" id="partyType"><option value="customer">Customer</option><option value="vendor">Vendor</option><option value="rider">Rider</option><option value="platform">AYOO Platform</option></select></label><label>Account ID<input class="input" name="party_id" type="number" min="1" placeholder="Customer/Vendor/Rider ID"></label><label>Type<select name="adjustment_type"><option value="refund">Refund record</option><option value="credit">Credit</option><option value="debit">Debit</option><option value="fee_adjustment">Fee adjustment</option></select></label><label>Amount<input class="input" name="amount" type="number" min="0.01" step="0.01" required></label><label>Service<select name="service_type"><option value="manual">Manual</option><option value="order">Order</option><option value="pabili">Pabili</option><option value="pharmacy">Pharmacy</option></select></label><label>Transaction ID<input class="input" name="transaction_id" type="number" min="1" placeholder="Optional"></label><label class="span-2">Reason / note<textarea name="note" rows="3" required></textarea></label><button class="btn primary">Record adjustment</button></form><p class="hint">Approved customer refunds, including GCash and bank payments, are credited to AYOO Pay for future orders. Do not also refund the same payment through the provider.</p></section><section class="panel"><div class="panel-head"><div><h2>Service split</h2><p>Delivered merchandise value.</p></div></div><div class="network-list"><div><span>Normal orders</span><b><?=money($grossNormal)?></b></div><div><span>Pabili purchases</span><b><?=money($grossPabili)?></b></div><div><span>Pharmacy medicines</span><b><?=money($grossPh)?></b></div><div><span>Customer discounts</span><b><?=money(floatQ($pdo,"SELECT (SELECT COALESCE(SUM(discount_amount),0) FROM orders)+(SELECT COALESCE(SUM(discount_amount),0) FROM pabili_requests)+(SELECT COALESCE(SUM(discount_amount),0) FROM pharmacy_requests)"))?></b></div></div></section></div>
<section class="panel table-panel"><div class="panel-head pad-head"><div><h2>Recent financial adjustments</h2></div></div><div class="table-wrap"><table><thead><tr><th>Party</th><th>Service</th><th>Type</th><th>Amount</th><th>Note</th><th>Admin</th><th>Date</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><?=e(statusLabel($r['party_type']))?> #<?=e((string)($r['party_id']?:'—'))?></td><td><?=e(statusLabel($r['service_type']))?><?= $r['transaction_id']?' #'.(int)$r['transaction_id']:''?></td><td><span class="badge <?=in_array($r['adjustment_type'],['credit','refund'],true)?'success':'warning'?>"><?=e(statusLabel($r['adjustment_type']))?></span></td><td><b><?=money($r['amount'])?></b></td><td><?=e(shortText($r['note'],90))?></td><td><?=e($r['admin_name']?:'System')?></td><td><?=e(date('M d, h:i A',strtotime($r['created_at'])))?></td></tr><?php endforeach;?></tbody></table><?php if(!$rows):?><div class="empty">No adjustments yet.</div><?php endif;?></div></section>

<?php elseif($section==='payouts'):?>
<?php if(ayooPaymentIsTest()):?><p class="notice">payment provider is in TEST mode. Test payout batches and status confirmation are managed at <a href="settlements.php">Finance & Settlements</a>; no real transfer is sent.</p><?php endif;?>
<div class="cards"><div class="stat-card"><div><small>PENDING REQUESTS</small><strong><?=$counts['pending_payouts']?></strong></div></div><div class="stat-card"><div><small>VENDOR PAID</small><strong><?=money(floatQ($pdo,"SELECT COALESCE(SUM(amount),0) FROM vendor_payout_requests WHERE status='paid'"))?></strong></div></div><div class="stat-card"><div><small>RIDER PAID</small><strong><?=money(floatQ($pdo,"SELECT COALESCE(SUM(amount),0) FROM rider_payout_requests WHERE status='paid'"))?></strong></div></div><div class="stat-card"><div><small>APPROVED / WAITING PAYOUT</small><strong><?=money(floatQ($pdo,"SELECT (SELECT COALESCE(SUM(amount),0) FROM vendor_payout_requests WHERE status='approved')+(SELECT COALESCE(SUM(amount),0) FROM rider_payout_requests WHERE status='approved')"))?></strong></div></div></div>
<section class="panel table-panel"><div class="table-wrap"><table><thead><tr><th>Partner</th><th>Amount</th><th>Payout Details</th><th>Requested</th><th>Status</th><th>Admin Action</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><b><?=e($r['party_name'])?></b><small><?=e(ucfirst($r['party_type']))?> · <?=e($r['email'])?></small></td><td><b><?=money($r['amount'])?></b></td><td><?=e($r['payout_method'])?><small><?=e($r['payout_account'])?><?= $r['note']?' · '.e(shortText($r['note'],50)):''?></small></td><td><?=e(date('M d, Y h:i A',strtotime($r['requested_at'])))?></td><td><span class="badge <?=badgeClass($r['status'])?>"><?=e(statusLabel($r['status']))?></span><?php if($r['admin_note']):?><small><?=e(shortText($r['admin_note'],60))?></small><?php endif;?></td><td><?php if($r['status']==='pending'):?><form method="post" action="actions.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="payout_review"><input type="hidden" name="party_type" value="<?=e($r['party_type'])?>"><input type="hidden" name="payout_id" value="<?=$r['id']?>"><input type="hidden" name="decision" value="approve"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="btn primary">Approve</button></form> <form method="post" action="actions.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="payout_review"><input type="hidden" name="party_type" value="<?=e($r['party_type'])?>"><input type="hidden" name="payout_id" value="<?=$r['id']?>"><input type="hidden" name="decision" value="reject"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="btn ghost">Reject</button></form><?php elseif($r['status']==='approved'):?><form method="post" action="actions.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="payout_review"><input type="hidden" name="party_type" value="<?=e($r['party_type'])?>"><input type="hidden" name="payout_id" value="<?=$r['id']?>"><input type="hidden" name="decision" value="paid"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="btn primary">Mark Paid</button></form> <form method="post" action="actions.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="payout_review"><input type="hidden" name="party_type" value="<?=e($r['party_type'])?>"><input type="hidden" name="payout_id" value="<?=$r['id']?>"><input type="hidden" name="decision" value="reject"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="btn ghost">Reject</button></form><?php else:?>—<?php endif;?></td></tr><?php endforeach;?></tbody></table><?php if(!$rows):?><div class="empty">No payout requests yet.</div><?php endif;?></div></section>

<?php elseif($section==='promos'):?>
<div class="grid-2 promo-layout"><section class="panel"><div class="panel-head"><div><h2>Create promo / voucher</h2><p>Discount is validated again by the server during checkout.</p></div></div><form class="form-grid" method="post" action="actions.php"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="promo_save"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><label>Code<input class="input" name="code" maxlength="50" placeholder="AYOO50" required></label><label>Name<input class="input" name="name" maxlength="120" placeholder="Launch Promo" required></label><label>Discount type<select name="discount_type"><option value="percent">Percent</option><option value="fixed">Fixed amount</option><option value="free_delivery">Free delivery</option></select></label><label>Discount value<input class="input" type="number" step="0.01" min="0" name="discount_value" value="10" required></label><label>Minimum order<input class="input" type="number" step="0.01" min="0" name="min_order" value="0" required></label><label>Maximum discount<input class="input" type="number" step="0.01" min="0" name="max_discount" placeholder="Optional"></label><label>Applies to<select name="applies_to"><option value="all">All services</option><option value="order">Normal orders</option><option value="pabili">Pabili</option><option value="pharmacy">Pharmacy</option></select></label><label>Vendor only<select name="vendor_id"><option value="0">All vendors</option><?php foreach($vendorsForForms as $v):?><option value="<?=$v['id']?>"><?=e($v['business_name'])?></option><?php endforeach;?></select></label><label>Total usage limit<input class="input" type="number" min="1" name="usage_limit" placeholder="Unlimited"></label><label>Per user<input class="input" type="number" min="1" name="per_user_limit" value="1"></label><label>Starts<input class="input" type="datetime-local" name="starts_at"></label><label>Ends<input class="input" type="datetime-local" name="ends_at"></label><label class="check-row span-2"><input type="checkbox" name="is_active" value="1" checked> Enable service when boundary is ready</label><button class="btn primary">Create promo</button></form></section><section class="panel"><div class="panel-head"><div><h2>Promo summary</h2><p>Live voucher usage.</p></div></div><div class="network-list"><div><span>Active promos</span><b><?=countQ($pdo,"SELECT COUNT(*) FROM promotions WHERE is_active=1 AND (starts_at IS NULL OR starts_at<=NOW()) AND (ends_at IS NULL OR ends_at>=NOW())")?></b></div><div><span>Total redemptions</span><b><?=countQ($pdo,'SELECT COUNT(*) FROM promotion_redemptions')?></b></div><div><span>Discounts granted</span><b><?=money(floatQ($pdo,'SELECT COALESCE(SUM(discount_amount),0) FROM promotion_redemptions'))?></b></div></div></section></div>
<section class="panel table-panel"><div class="table-wrap"><table><thead><tr><th>Code</th><th>Discount</th><th>Rules</th><th>Schedule</th><th>Usage</th><th>Status</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><b><?=e($r['code'])?></b><small><?=e($r['name'])?></small></td><td><?php if($r['discount_type']==='percent'):?><?=e(rtrim(rtrim(number_format((float)$r['discount_value'],2,'.',''),'0'),'.'))?>%<?php elseif($r['discount_type']==='fixed'):?><?=money($r['discount_value'])?><?php else:?>Free delivery<?php endif;?><small><?= $r['max_discount']!==null?'Max '.money($r['max_discount']):''?></small></td><td><?=e(statusLabel($r['applies_to']))?><small>Min <?=money($r['min_order'])?><?= $r['business_name']?' · '.e($r['business_name']):''?></small></td><td><?=e($r['starts_at']?date('M d, Y',strtotime($r['starts_at'])):'Now')?> → <?=e($r['ends_at']?date('M d, Y',strtotime($r['ends_at'])):'No end')?></td><td><b><?=$r['redemption_count']?><?= $r['usage_limit']?' / '.(int)$r['usage_limit']:''?></b><small><?=money($r['total_discount'])?> discounts</small></td><td><form method="post" action="actions.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="promo_toggle"><input type="hidden" name="promo_id" value="<?=$r['id']?>"><input type="hidden" name="is_active" value="<?=$r['is_active']?0:1?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="badge clickable <?=$r['is_active']?'success':'neutral'?>"><?=$r['is_active']?'Active':'Disabled'?></button></form></td></tr><?php endforeach;?></tbody></table><?php if(!$rows):?><div class="empty">No promos yet.</div><?php endif;?></div></section>

<?php elseif($section==='reports'):?>
<div class="section-tools"><form class="search report-filter" method="get"><input type="hidden" name="section" value="reports"><input type="date" name="from" value="<?=e($reportFrom)?>"><span>to</span><input type="date" name="to" value="<?=e($reportTo)?>"><button>Apply</button></form><?php if(adminHasPermission('reports.export',$admin)):?><a class="btn primary" href="export.php?from=<?=urlencode($reportFrom)?>&to=<?=urlencode($reportTo)?>">Export CSV (posted records)</a><?php endif;?></div>
<?php if(ayooFinancialLivemode()===0 && $reportPendingPeriod && $reportPendingPeriod['count']>0):?>
<section class="panel" aria-label="Unposted Smart Pabili pipeline" style="margin-bottom:16px">
 <div class="panel-head"><div><h2>Pending Clearance · TEST Orders</h2><p>Delivered orders not yet financially settled. Potential fees are <strong>not posted AYOO income</strong>.</p></div></div>
 <div class="cards">
  <div class="stat-card"><div><small>PAID, NOT SETTLED</small><strong><?=(int)$reportPendingPeriod['count']?></strong></div></div>
  <div class="stat-card"><div><small>POTENTIAL SERVICE FEES</small><strong><?=money($reportPendingPeriod['handling_cents']/100)?></strong></div></div>
  <div class="stat-card"><div><small>POTENTIAL NET · NOT POSTED</small><strong><?=money($reportPendingPeriod['potential_net_cents']/100)?></strong></div></div>
  <div class="stat-card"><div><small>PRICE REVIEW</small><strong><?=(int)$reportPendingPeriod['review_count']?></strong></div></div>
 </div>
 <p class="finance-disclaimer">Only <?=(int)$reportPendingPeriod['valid_count']?> internally consistent candidates counted. Customer confirmation and settlement still required.</p>
 <div class="table-wrap"><table><thead><tr><th>Order</th><th>Delivered</th><th>State</th><th>Potential net</th></tr></thead><tbody>
 <?php foreach($reportPendingPeriod['rows'] as $p):?>
 <tr><td>#<?=(int)$p['order_id']?></td><td><?=e((string)$p['delivered_at'])?></td><td><?=!empty($p['review'])?'PRICE REVIEW':e((string)$p['financial_state'])?></td><td><?=!empty($p['review'])?'Not counted':money($p['potential_net_cents']/100)?></td></tr>
 <?php endforeach;?></tbody></table></div>
</section>
<?php endif;?>
<?php if(ayooFinancialLivemode()===0):?>
<section class="panel" aria-label="Simulated TEST orders report" style="margin-bottom:16px">
 <div class="panel-head"><div><h2>TEST · Smart Pabili Financial Breakdown (not posted)</h2><p>Read-only simulation for <?=e($reportFrom)?> to <?=e($reportTo)?>, grouped by delivery date (Asia/Manila). No actual funds, ledger settlement, or withdrawable earnings are created.</p></div></div>
 <?php if(($reportTestPreview['error']??false) || $reportTestPeriod===null):?>
 <div class="notice">Unable to produce the TEST simulation for this date range. The actual posted financial reports below are unaffected.</div>
 <?php else:?>
 <div class="cards">
  <div class="stat-card"><div><small>TEST CUSTOMER ORDER TOTALS</small><strong><?=money($reportTestPeriod['customer_total_cents']/100)?></strong><p>Order value, NOT confirmed cash income</p></div></div>
  <div class="stat-card"><div><small>TEST STORE PURCHASE COST</small><strong><?=money($reportTestPeriod['retail_cents']/100)?></strong><p>Retail reimbursement, NOT AYOO profit</p></div></div>
  <div class="stat-card"><div><small>TEST CUSTOMER HANDLING FEES</small><strong><?=money($reportTestPeriod['handling_cents']/100)?></strong><p>Potential AYOO platform fees</p></div></div>
  <div class="stat-card"><div><small>TEST DELIVERY COMMISSION</small><strong><?=money($reportTestPeriod['rider_commission_cents']/100)?></strong><p>AYOO's share of the delivery charge</p></div></div>
 </div>
 <div class="network-list">
  <div><span>Gross delivery charges</span><b><?=money($reportTestPeriod['delivery_fee_cents']/100)?></b></div>
  <div><span>Rider earnings (including recorded tips/incentives)</span><b><?=money($reportTestPeriod['rider_earning_cents']/100)?></b></div>
  <div><span>Gross AYOO fees: handling + delivery commission</span><b><?=money($reportTestPeriod['gross_cents']/100)?></b></div>
  <div><span>Less recorded pickup incentives</span><b>−<?=money($reportTestPeriod['incentive_cents']/100)?></b></div>
  <div><span>Less recorded developer share</span><b>−<?=money($reportTestPeriod['developer_share_cents']/100)?></b></div>
  <div><span>Less recorded payment/secure fees</span><b>−<?=money($reportTestPeriod['secure_fee_cents']/100)?></b></div>
  <div><strong>Potential TEST net · not posted</strong><strong><?=money($reportTestPeriod['estimated_net_cents']/100)?></strong></div>
 </div>
 <p class="finance-disclaimer"><b><?=(int)$reportTestPeriod['count']?> TEST delivery record(s)</b> in this range. Vendor commission is zero for these admin-managed Smart Pabili transactions. Other unrecorded costs, promotions and taxes may change the actual net figure. No funds or payouts have been posted.</p>
 <?php if($reportTestPeriod['rows']):?>
 <div class="table-wrap"><table><thead><tr><th>TEST order</th><th>Delivered</th><th>Customer total</th><th>Store cost</th><th>Handling</th><th>AYOO delivery share</th><th>Estimated AYOO net</th></tr></thead><tbody>
 <?php foreach($reportTestPeriod['rows'] as $sim):?>
 <tr><td>Order #<?=(int)$sim['order_id']?></td><td><?=e((string)$sim['delivered_at'])?></td><td><?=money($sim['customer_total_cents']/100)?></td><td><?=money($sim['retail_cents']/100)?></td><td><?=money($sim['handling_cents']/100)?></td><td><?=money($sim['rider_commission_cents']/100)?></td><td><b><?=money($sim['estimated_net_cents']/100)?></b></td></tr>
 <?php endforeach;?></tbody></table></div>
 <?php else:?><div class="empty mini">No unposted TEST deliveries in the selected date range. Try expanding the dates.</div><?php endif;?>
 <?php if($reportTestPreview['skipped']>0):?><div class="notice"><?=(int)$reportTestPreview['skipped']?> recent TEST order(s) excluded due to incomplete or inconsistent financial source fields.</div><?php endif;?>
 <?php if($reportTestPreview['limited']):?><div class="notice">Partial report: up to 500 latest eligible TEST orders were examined. Earlier orders might not be included.</div><?php endif;?>
 <?php endif;?>
</section>
<?php endif;?>
<?php $flow=$financialFlow['summary'];?>
<section class="panel"><div class="panel-head"><div><h2>AYOO Money Flow · <?=ayooFinancialLivemode()===0?'Posted TEST':'Recorded LIVE'?> transactions</h2><p>These are actual recorded financial settlements, not the simulated TEST order values above. Zero means the matching financial posting is missing or no posted transactions fall within this date range.</p></div></div>
<div class="cards"><div class="stat-card"><div><small>CUSTOMERS PAID</small><strong><?=money($flow['customer_paid'])?></strong><p><?=money($flow['customer_ewallet'])?> e-wallet · <?=money($flow['customer_cod'])?> COD</p></div></div><div class="stat-card"><div><small>AYOO CUSTOMER FEES</small><strong><?=money($flow['customer_fee'])?></strong><p>Platform/service fees</p></div></div><div class="stat-card"><div><small>AYOO TOTAL REVENUE</small><strong><?=money($flow['ayoo_revenue'])?></strong><p>Customer fees + vendor and rider commissions</p></div></div><div class="stat-card"><div><small>DISCOUNTS</small><strong><?=money($reportSummary['discounts'])?></strong><p>Promos funded in this period</p></div></div></div></section>
<div class="grid-2"><section class="panel"><div class="panel-head"><div><h2>Vendor flow</h2><p>What stores earned and what AYOO retained.</p></div></div><div class="network-list"><div><span>Vendor gross merchandise sales</span><b><?=money($flow['vendor_gross'])?></b></div><div><span>AYOO commission from vendors</span><b><?=money($flow['vendor_commission'])?></b></div><div><span>Net earned by vendors</span><b><?=money($flow['vendor_net'])?></b></div></div></section><section class="panel"><div class="panel-head"><div><h2>Rider flow</h2><p>The customer delivery charge is not the rider's net earning.</p></div></div><div class="network-list"><div><span>Gross delivery fees</span><b><?=money($flow['rider_gross'])?></b></div><div><span>AYOO commission from riders</span><b><?=money($flow['rider_commission'])?></b></div><div><span>Net earned by riders</span><b><?=money($flow['rider_net'])?></b></div></div></section></div>

<section class="panel table-panel"><div class="panel-head pad-head"><div><h2>Vendor payouts due now</h2><p>Daily cutoff: <?=e(adminPayoutHourLabel((int)$financialFlow['cutoff_hour']))?> Manila · Automatic payout: <b><?=$financialFlow['automatic_enabled']?'ON':'OFF'?></b> · Minimum: <?=money($financialFlow['minimum_payout'])?></p></div><div><?php if($financialFlow['settlement_ready']&&adminHasPermission('payouts.manage',$admin)):?><form method="post" action="vendor_payout_action.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="payout_action" value="refresh_queue"><input type="hidden" name="from" value="<?=e($reportFrom)?>"><input type="hidden" name="to" value="<?=e($reportTo)?>"><button class="btn primary">Refresh payout queue</button></form><?php endif;?> <a class="btn ghost" href="vendor_payout_accounts.php">Payout accounts</a> <a class="btn ghost" href="settlements.php">Settlement ledger</a></div></div>
<?php if(!$financialFlow['settlement_ready']):?><div class="notice">Production settlement tables are not installed in this database. Import the Phase 6 production migration before enabling payouts.</div><?php else:?><div class="table-wrap"><table><thead><tr><th>Vendor</th><th>Net due</th><th>Destination</th><th>Entries</th><th>Action</th></tr></thead><tbody><?php foreach($financialFlow['due_vendors'] as $r):?><tr><td><b><?=e($r['business_name'])?></b><small>Vendor #<?=(int)$r['vendor_id']?></small></td><td><b><?=money($r['amount'])?></b></td><td><?php if($r['account_verified']):?><?=e(ucfirst($r['provider']))?> · <?=e($r['institution_name'])?><small><?=e($r['account_name'])?> · ••••<?=e($r['account_last4'])?></small><?php else:?><span class="badge danger">No verified payout account</span><?php endif;?></td><td><?=(int)$r['settlement_count']?> orders</td><td><?php if((float)$r['amount']<(float)$financialFlow['minimum_payout']):?><span class="badge warning">Below minimum</span><?php elseif($r['account_verified']&&adminHasPermission('payouts.manage',$admin)):?><form method="post" action="vendor_payout_action.php" class="inline-form" onsubmit="return confirm('<?=ayooPaymentIsTest()?'Create a TEST payout batch? No real money will be sent.':'Send this vendor payout through payment provider now?'?>')"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="payout_action" value="send_vendor"><input type="hidden" name="vendor_id" value="<?=(int)$r['vendor_id']?>"><input type="hidden" name="from" value="<?=e($reportFrom)?>"><input type="hidden" name="to" value="<?=e($reportTo)?>"><button class="btn primary"><?=ayooPaymentIsTest()?'Create TEST batch':'Send to vendor'?></button></form><?php else:?>—<?php endif;?></td></tr><?php endforeach;?></tbody></table><?php if(!$financialFlow['due_vendors']):?><div class="empty">No vendor payout is due right now.</div><?php endif;?></div><?php endif;?></section>

<div class="grid-2"><section class="panel table-panel"><div class="panel-head pad-head"><div><h2>Vendor earnings detail</h2></div></div><div class="table-wrap"><table><thead><tr><th>Store</th><th>Gross</th><th>AYOO share</th><th>Store net</th></tr></thead><tbody><?php foreach($financialFlow['vendors'] as $r):?><tr><td><b><?=e($r['business_name'])?></b><small><?=(int)$r['transactions']?> delivered</small></td><td><?=money($r['gross'])?></td><td><?=money($r['commission'])?></td><td><b><?=money($r['net'])?></b></td></tr><?php endforeach;?></tbody></table><?php if(!$financialFlow['vendors']):?><div class="empty mini">No vendor earnings in this period.</div><?php endif;?></div></section><section class="panel table-panel"><div class="panel-head pad-head"><div><h2>Rider earnings detail</h2></div></div><div class="table-wrap"><table><thead><tr><th>Rider</th><th>Gross fee</th><th>AYOO share</th><th>Rider net</th></tr></thead><tbody><?php foreach($financialFlow['riders'] as $r):?><tr><td><b><?=e($r['name'])?></b><small><?=(int)$r['deliveries']?> deliveries</small></td><td><?=money($r['gross'])?></td><td><?=money($r['commission'])?></td><td><b><?=money($r['net'])?></b></td></tr><?php endforeach;?></tbody></table><?php if(!$financialFlow['riders']):?><div class="empty mini">No rider earnings in this period.</div><?php endif;?></div></section></div>

<?php if($financialFlow['settlement_ready']):?><section class="panel table-panel"><div class="panel-head pad-head"><div><h2>Recent payment provider vendor payouts</h2><p>Processing transfers may be checked safely; the same batch is never sent twice.</p></div></div><div class="table-wrap"><table><thead><tr><th>Reference</th><th>Vendor</th><th>Amount</th><th>Status</th><th>Requested</th><th>Action</th></tr></thead><tbody><?php foreach($financialFlow['recent_payouts'] as $r):?><tr><td><b><?=e($r['reference'])?></b></td><td><?=e($r['business_name'])?></td><td><?=money($r['amount'])?></td><td><span class="badge <?=badgeClass($r['status'])?>"><?=e(statusLabel($r['status']))?></span><?php if($r['provider_error']):?><small><?=e(shortText($r['provider_error'],90))?></small><?php endif;?></td><td><?=e(date('M d, Y h:i A',strtotime($r['requested_at_utc'])))?></td><td><?php if(in_array($r['status'],['processing','dispatching'],true)&&adminHasPermission('payouts.manage',$admin)):?><form method="post" action="vendor_payout_action.php" class="inline-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="payout_action" value="reconcile"><input type="hidden" name="batch_id" value="<?=(int)$r['id']?>"><input type="hidden" name="from" value="<?=e($reportFrom)?>"><input type="hidden" name="to" value="<?=e($reportTo)?>"><button class="btn ghost">Check payment provider</button></form><?php else:?>—<?php endif;?></td></tr><?php endforeach;?></tbody></table><?php if(!$financialFlow['recent_payouts']):?><div class="empty">No vendor payouts yet.</div><?php endif;?></div></section><?php endif;?>
<section class="panel"><div class="panel-head"><div><h2>Top products</h2></div></div><div class="rank-list"><?php foreach($topProducts as $i=>$r):?><div><span><?=($i+1)?>. <?=e($r['item_name'])?><small><?=$r['qty']?> sold</small></span><b><?=money($r['sales'])?></b></div><?php endforeach;?><?php if(!$topProducts):?><div class="empty mini">No product sales.</div><?php endif;?></div></section>

<?php elseif($section==='apps'):?>
<?php
$apkApps = [
    'customer' => ['name'=>'AYOO Customer App','role'=>'Customers','folder'=>'customer','file'=>'ayoo-customer.apk','icon_image'=>'assets/app-customer-icon.webp','copy'=>'Order food, mart, pharmacy and Pabili services.'],
    'vendor' => ['name'=>'AYOO Vendor App','role'=>'Store Partners','folder'=>'vendor','file'=>'ayoo-vendor.apk','icon_image'=>'assets/app-vendor-icon.webp','copy'=>'Manage orders, products, prescriptions, posts and payouts.'],
    'rider' => ['name'=>'AYOO Rider App','role'=>'Delivery Partners','folder'=>'rider','file'=>'ayoo-rider.apk','icon_image'=>'assets/app-rider-icon.webp','copy'=>'Accept jobs, update delivery status, GPS and earnings.'],
];
function apkHumanSize(int $bytes): string { if($bytes<=0)return '0 B'; $units=['B','KB','MB','GB'];$i=min((int)floor(log($bytes,1024)),count($units)-1);return number_format($bytes/(1024**$i),$i===0?0:1).' '.$units[$i]; }
?>
<section class="panel apps-hero">
  <div class="apps-hero-copy"><span class="apps-kicker">AYOO MOBILE DISTRIBUTION</span><h2>Android App Download Center</h2><p>Upload a new APK here and it automatically becomes the current downloadable build. The previous APK for that app is replaced, so your download link always stays the same.</p></div>
  <div class="apps-hero-badge"><span class="apps-admin-mark">A</span><div><b>3 Android apps</b><small>Customer · Vendor · Rider</small></div></div>
</section>
<div class="apps-grid">
<?php foreach($apkApps as $appKey=>$app):
    $appLinks=ayooAppDownloadLinks($pdo,$appKey);
    $apkRel='apks/'.$app['folder'].'/'.$app['file'];
    $apkAbs=__DIR__.'/'.$apkRel;
    $hasApk=is_file($apkAbs);
    $apkSize=$hasApk?(int)filesize($apkAbs):0;
    $apkTime=$hasApk?(int)filemtime($apkAbs):0;
?>
<section class="panel app-release-card">
  <div class="app-card-head"><div class="app-role-icon app-<?=e($appKey)?>"><img src="<?=e($app['icon_image'])?>" alt="<?=e($app['name'])?>"></div><div><span><?=e($app['role'])?></span><h2><?=e($app['name'])?></h2></div><span class="apk-state <?=$hasApk?'ready':'empty'?>"><?=$hasApk?'Ready':'No APK'?></span></div>
  <p class="app-copy"><?=e($app['copy'])?></p>
  <div class="apk-meta">
    <div><small>Current file</small><b><?=$hasApk?e($app['file']):'Not uploaded yet'?></b></div>
    <div><small>File size</small><b><?=$hasApk?e(apkHumanSize($apkSize)):'—'?></b></div>
    <div><small>Last updated</small><b><?=$hasApk?e(date('M d, Y · h:i A',$apkTime)):'—'?></b></div>
  </div>
  <?php if($hasApk):?><a class="apk-download" href="<?=e($apkRel)?>?v=<?=$apkTime?>" download><span>↓</span><div><b>Download latest APK</b><small>Tap on Android phone to download</small></div></a><?php else:?><div class="apk-download disabled"><span>↓</span><div><b>APK not available</b><small>Upload the first build below</small></div></div><?php endif;?>
  <section class="app-link-preview" aria-label="<?=e($app['name'])?> public download links">
    <?php foreach(['safari'=>['Open in Safari','../assets/app-download/open-safari.webp'],'google'=>['Get it on Google Play','../assets/app-download/get-google-play.webp']] as $platform=>$platformMeta): $link=$appLinks[$platform];?>
      <div class="app-link-channel">
        <?php if($link!==''):?><a href="<?=e($link)?>" target="_blank" rel="noopener"><img src="<?=e($platformMeta[1])?>" alt="<?=e($platformMeta[0])?>"></a><img class="app-link-qr" src="<?=e(ayooAppQrUrl($link))?>" alt="QR code for <?=e($platformMeta[0])?>"><small>Scan <?=e(ucfirst($platform))?></small>
        <?php else:?><span class="app-link-empty"><img src="<?=e($platformMeta[1])?>" alt="<?=e($platformMeta[0])?>"><small>Add URL below</small></span><?php endif;?>
      </div>
    <?php endforeach;?>
  </section>
  <form class="app-link-form" method="post" action="app_links_save.php">
    <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="app_key" value="<?=e($appKey)?>">
    <label><span>Google Play / Android URL</span><input class="input" name="google_url" type="url" value="<?=e($appLinks['google'])?>" placeholder="https://play.google.com/store/apps/..."></label>
    <label><span>Safari / iPhone URL</span><input class="input" name="safari_url" type="url" value="<?=e($appLinks['safari'])?>" placeholder="https://apps.apple.com/... or your web app URL"></label>
    <button class="btn ghost" type="submit">Save public links & QR codes</button>
  </form>
  <form class="apk-upload-form" method="post" action="apk_upload.php" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="app_key" value="<?=e($appKey)?>">
    <label class="apk-file-picker"><input type="file" name="apk" accept=".apk,application/vnd.android.package-archive" required><span class="apk-file-button">Choose APK</span><span class="apk-file-name" data-file-name>No file selected</span></label>
    <button class="btn primary apk-upload-button" type="submit"><?=$hasApk?'Replace current APK':'Upload APK'?></button>
    <div class="apk-upload-progress" data-upload-progress hidden><div><span data-upload-status>Preparing upload…</span><b data-upload-percent>0%</b></div><progress max="100" value="0"></progress></div>
  </form>
  <p class="apk-note">Only Android <b>.apk</b> files are accepted. Uploading a new file replaces only this app's current APK.</p>
</section>
<?php endforeach;?>
</div>
<section class="panel apps-help"><div><b>Real-phone testing tip</b><p>For phones connected to the live server, use your Release/Live APK. Your existing emulator Debug build may still point to <code>10.0.2.2</code>, which is only reachable from the Android emulator.</p></div><div><b>Server upload limit</b><p>PHP upload_max_filesize: <code><?=e((string)ini_get('upload_max_filesize'))?></code> · post_max_size: <code><?=e((string)ini_get('post_max_size'))?></code>. If an APK is larger than those limits, increase them in your hosting PHP settings.</p></div></section>

<?php elseif($section==='homecontent'):?>
<?php require __DIR__.'/_home_content_panel.php'; if(false): ?>
<?php
$homeAssets=[
 ['field'=>'home_banner_image','label'=>'AYOO Home Banner','help'=>'Wide banner shown below Home / For you. Recommended 1600×700 or similar.','value'=>$settings['home_banner_image']['setting_value']??'','banner'=>true,'default'=>'assets/homecontent/default_banner.webp'],
 ['field'=>'home_category_food_icon','label'=>'Food','help'=>'Square icon for Shop categories.','value'=>$settings['home_category_food_icon']['setting_value']??'','banner'=>false,'default'=>'assets/homecontent/default_food.webp'],
 ['field'=>'home_category_mart_icon','label'=>'Mart','help'=>'Square icon for Shop categories.','value'=>$settings['home_category_mart_icon']['setting_value']??'','banner'=>false,'default'=>'assets/homecontent/default_mart.webp'],
 ['field'=>'home_category_pharmacy_icon','label'=>'Pharmacy','help'=>'Square icon for Shop categories.','value'=>$settings['home_category_pharmacy_icon']['setting_value']??'','banner'=>false,'default'=>'assets/homecontent/default_pharmacy.webp'],
 ['field'=>'home_category_pabili_icon','label'=>'Pabili','help'=>'Square icon for Shop categories.','value'=>$settings['home_category_pabili_icon']['setting_value']??'','banner'=>false,'default'=>'assets/homecontent/default_pabili.webp'],
];
foreach($homeAssets as &$asset){
    $stored=trim((string)$asset['value']);
    $asset['custom']=$stored!=='';
    $asset['preview']=$stored!=='' ? '../'.ltrim($stored,'/').'?v='.time() : $asset['default'].'?v=1';
}
unset($asset);
$homeBanner=$homeAssets[0];
$homeCategories=array_slice($homeAssets,1);
?>
<section class="panel">
  <div class="panel-head"><div><h2>Customer Home live preview</h2><p>This shows the exact areas you can replace. Click an Edit button to jump to that image upload.</p></div></div>
  <div style="max-width:920px;margin:0 auto;border:1px solid #ece7ef;border-radius:24px;background:#fff;overflow:hidden;box-shadow:0 12px 36px rgba(38,20,50,.08)">
    <div style="padding:24px 28px 14px">
      <h2 style="font-size:25px;margin:0 0 18px">Shop categories</h2>
      <div style="display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px">
        <?php foreach($homeCategories as $asset):?>
        <div style="text-align:center;min-width:0">
          <div style="position:relative;aspect-ratio:1/1;border:1px solid #e6e2e8;border-radius:18px;background:#fff;overflow:hidden;box-shadow:0 2px 6px rgba(0,0,0,.08)">
            <img data-home-image="<?=e($asset['field'])?>" src="<?=e($asset['preview'])?>" alt="<?=e($asset['label'])?> category icon" style="width:100%;height:100%;object-fit:contain;display:block">
            <a href="#edit-<?=e($asset['field'])?>" style="position:absolute;right:7px;bottom:7px;background:rgba(25,18,29,.82);color:#fff;text-decoration:none;font-size:11px;font-weight:700;padding:6px 8px;border-radius:999px">Edit</a>
          </div>
          <b style="display:block;margin-top:8px;font-size:16px"><?=e($asset['label'])?></b>
        </div>
        <?php endforeach;?>
      </div>
      <div style="display:flex;justify-content:center;gap:40px;margin:26px 0 16px;font-size:18px;font-weight:800"><span style="color:#ec169b;border-bottom:3px solid #ec169b;padding:0 4px 7px">Home</span><span style="padding:0 4px 7px">For you</span></div>
      <div style="position:relative;border-radius:20px;overflow:hidden;background:#eee;aspect-ratio:2.65/1">
        <img data-home-image="<?=e($homeBanner['field'])?>" src="<?=e($homeBanner['preview'])?>" alt="AYOO Home banner" style="width:100%;height:100%;object-fit:cover;display:block">
        <a href="#edit-<?=e($homeBanner['field'])?>" style="position:absolute;right:12px;bottom:12px;background:rgba(25,18,29,.82);color:#fff;text-decoration:none;font-size:12px;font-weight:800;padding:8px 11px;border-radius:999px">Edit banner</a>
      </div>
      <p class="muted" style="margin:12px 0 4px">The preview uses your uploaded image when available; otherwise it shows the current app-default artwork from the Customer Home design.</p>
    </div>
  </div>
</section>

<section class="panel top-gap">
  <div class="panel-head"><div><h2>Upload / replace Home images</h2><p>Choose an image and you will see a local preview immediately. Press Upload / Replace only when it looks right.</p></div></div>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
  <?php foreach($homeAssets as $asset):?>
  <form id="edit-<?=e($asset['field'])?>" method="post" action="actions.php" enctype="multipart/form-data" style="scroll-margin-top:24px;border:1px solid #eee;border-radius:16px;padding:14px;background:#fff">
    <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="home_asset_upload"><input type="hidden" name="asset_key" value="<?=e($asset['field'])?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>">
    <div style="position:relative;height:<?=$asset['banner']?'180':'180'?>px;border-radius:12px;overflow:hidden;background:#f7f3f8;display:flex;align-items:center;justify-content:center;margin-bottom:12px;border:1px solid #eee">
      <img data-home-image="<?=e($asset['field'])?>" src="<?=e($asset['preview'])?>" alt="<?=e($asset['label'])?>" style="width:100%;height:100%;object-fit:<?=$asset['banner']?'cover':'contain'?>;display:block">
      <span style="position:absolute;left:9px;top:9px;background:rgba(255,255,255,.92);color:#3c3140;font-size:11px;font-weight:800;padding:5px 8px;border-radius:999px;box-shadow:0 1px 4px rgba(0,0,0,.12)" data-home-status="<?=e($asset['field'])?>"><?=$asset['custom']?'CUSTOM UPLOADED':'APP DEFAULT'?></span>
    </div>
    <h3 style="margin:0 0 4px"><?=e($asset['label'])?></h3><p class="muted" style="min-height:38px"><?=e($asset['help'])?></p>
    <label style="display:block;font-weight:700;font-size:12px;margin-bottom:6px">Choose replacement image</label>
    <input class="input" data-home-file="<?=e($asset['field'])?>" type="file" name="asset" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required style="margin-bottom:7px">
    <div data-home-selected="<?=e($asset['field'])?>" class="muted" style="font-size:11px;min-height:18px;margin-bottom:8px">No new file selected.</div>
    <button class="btn primary" type="submit" style="width:100%">Upload / Replace</button>
  </form>
  <?php endforeach;?>
  </div>
</section>
<section class="panel top-gap"><div class="panel-head"><div><h2>Limited Deals source</h2><p>No manual thumbnail upload is needed here. Limited Deals is generated automatically from vendor products that have an active promo price lower than the regular price. The product thumbnail uploaded by the vendor is the deal thumbnail.</p></div></div></section>
<script>
document.querySelectorAll('[data-home-file]').forEach(function(input){
  input.addEventListener('change',function(){
    if(!this.files || !this.files[0]) return;
    var key=this.getAttribute('data-home-file');
    var file=this.files[0];
    var url=URL.createObjectURL(file);
    document.querySelectorAll('[data-home-image="'+key+'"]').forEach(function(img){img.src=url;});
    var selected=document.querySelector('[data-home-selected="'+key+'"]');
    if(selected) selected.textContent='Selected: '+file.name;
    var status=document.querySelector('[data-home-status="'+key+'"]');
    if(status) status.textContent='NEW PREVIEW';
  });
});
</script>
<?php endif; ?>

<?php elseif($section==='serviceareas'):?>
<?php if(!$serviceCitiesReady):?>
<section class="panel"><div class="panel-head"><div><h2>Service Cities database update required</h2><p>Import the migration once before using this page.</p></div></div><div class="alert warning" style="margin:0">Import <b>database/021_service_cities.sql</b>, then refresh this page. Existing users, addresses, orders and map pins are not deleted.</div></section>
<?php else:?>
<?php
$serviceActive=0;$serviceReady=0;
foreach($serviceCities as $sc){ if((int)$sc['is_active']===1)$serviceActive++; if(trim((string)$sc['boundary_geojson'])!=='')$serviceReady++; }
?>
<div class="cards dashboard-primary-cards" id="serviceAreasStats">
  <div class="stat-card"><div class="stat-icon pink">◎</div><div><small>ACTIVE CITIES</small><strong><?=$serviceActive?></strong><p><?=count($serviceCities)?> configured</p></div></div>
  <div class="stat-card"><div class="stat-icon purple">⌖</div><div><small>BOUNDARIES READY</small><strong><?=$serviceReady?></strong><p><?=max(0,count($serviceCities)-$serviceReady)?> need boundary lookup</p></div></div>
  <div class="stat-card"><div class="stat-icon blue">↻</div><div><small>APP UPDATES</small><strong>Dynamic</strong><p>Future city activation comes from server</p></div></div>
</div>

<?php require __DIR__ . '/_service_map.php'; ?>



<section class="panel table-panel top-gap" id="configuredServiceAreas">
  <div class="panel-head pad-head"><div><h2>Configured service cities</h2><p>Disable a city to stop rider availability and vendor registration there. Customers and riders can still register nationwide.</p></div></div>
  <div class="table-wrap"><table><thead><tr><th>City</th><th>Boundary</th><th>Status / Access</th><th>Center</th><th>Actions</th></tr></thead><tbody>
  <?php foreach($serviceCities as $city):?>
    <?php $boundaryReady=trim((string)$city['boundary_geojson'])!=='';?>
    <tr>
      <td><details><summary><b><?=e($city['city_name'])?></b> · Edit</summary><form method="post" action="actions.php" class="stack"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="service_city_edit"><input type="hidden" name="city_id" value="<?=(int)$city['id']?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><label>City<input class="input" name="city_name" value="<?=e($city['city_name'])?>" required></label><label>Province<input class="input" name="province_name" value="<?=e((string)$city['province_name'])?>"></label><label>Region<input class="input" name="region_name" value="<?=e((string)$city['region_name'])?>"></label><button class="btn" type="submit">Update city and boundary</button></form></details><small><?=e(implode(', ',array_values(array_filter([(string)$city['province_name'],(string)$city['region_name'],'Philippines']))))?></small><?php if(trim((string)$city['display_name'])!==''):?><small title="<?=e((string)$city['display_name'])?>"><?=e(shortText((string)$city['display_name'],85))?></small><?php endif;?></td>
      <td><span class="badge <?=$boundaryReady?'success':'warning'?>"><?=$boundaryReady?'Ready':'Pending'?></span><?php if($city['boundary_updated_at']):?><small>Updated <?=e(date('M d, Y',strtotime((string)$city['boundary_updated_at'])))?></small><?php endif;?></td>
      <td>
        <form method="post" action="actions.php" style="display:grid;gap:7px;min-width:150px">
          <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="service_city_update"><input type="hidden" name="city_id" value="<?=(int)$city['id']?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>">
          <label style="display:flex;gap:7px;align-items:center"><input type="checkbox" name="is_active" value="1" <?=((int)$city['is_active']===1)?'checked':''?>> <b><?=((int)$city['is_active']===1)?'Active':'Inactive'?></b></label>
          <label style="display:flex;gap:7px;align-items:center"><input type="checkbox" name="allow_customers" value="1" <?=((int)$city['allow_customers']===1)?'checked':''?>> COD eligibility</label>
          <label style="display:flex;gap:7px;align-items:center"><input type="checkbox" name="allow_vendors" value="1" <?=((int)$city['allow_vendors']===1)?'checked':''?>> Vendor registration</label>
          <label style="display:flex;gap:7px;align-items:center"><input type="checkbox" name="allow_riders" value="1" <?=((int)$city['allow_riders']===1)?'checked':''?>> Rider jobs</label>
          <button class="btn" type="submit">Save access</button>
        </form>
      </td>
      <td><?php if($city['center_latitude']!==null&&$city['center_longitude']!==null):?><code><?=e(number_format((float)$city['center_latitude'],5))?>, <?=e(number_format((float)$city['center_longitude'],5))?></code><?php else:?><span class="muted">Not set</span><?php endif;?></td>
      <td>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
          <a class="btn" href="service_city_map.php?id=<?=(int)$city['id']?>">View map</a>
          <form method="post" action="actions.php">
            <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="service_city_refresh_boundary"><input type="hidden" name="city_id" value="<?=(int)$city['id']?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>">
            <button class="btn <?=$boundaryReady?'':'primary'?>" type="submit"><?=$boundaryReady?'Refresh boundary':'Fetch boundary'?></button>
          </form>
          <form method="post" action="actions.php" onsubmit="return confirm('Delete <?=e(addslashes((string)$city['city_name']))?> from configured service cities? This removes only the service-city configuration.');">
            <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="service_city_delete"><input type="hidden" name="city_id" value="<?=(int)$city['id']?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>">
            <button class="btn" type="submit" style="color:#c62828;border-color:#ffcdd2;background:#fff5f5">Delete</button>
          </form>
        </div>
      </td>
    </tr>
  <?php endforeach;?>
  <?php if(!$serviceCities):?><tr><td colspan="5"><div class="empty">No service city yet. Add your first city above.</div></td></tr><?php endif;?>
  </tbody></table></div>
</section>

<section class="panel top-gap"><div class="panel-head"><div><h2>How this works</h2><p>One backend setting controls future AYOO expansion.</p></div></div><div class="grid-2"><div><b>Exact city boundary</b><p class="muted">AYOO stores the administrative Polygon/MultiPolygon for each city and checks latitude/longitude against it. City-name text alone is not trusted.</p></div><div><b>No APK release per city</b><p class="muted">After the Customer, Vendor and Rider apps receive their one-time Service Cities integration, adding or activating another city here becomes a server-side change.</p></div></div></section>
<?php endif;?>

<?php elseif($section==='settings'):?>
<?php require __DIR__.'/_settings_panel.php';?>

<?php elseif($section==='staff'):?>
<div class="staff-summary-grid">
<section class="panel staff-identity-card"><span class="eyebrow">CURRENT ACCESS</span><h2><?=e((string)($admin['role_name']?:adminLevelLabel((string)$admin['admin_level'])))?></h2><p><?=e((string)($admin['title']?:'Administrator'))?> · <?=e((string)($admin['department']?:'Administration'))?></p><div class="staff-access-level"><span><?=e(strtoupper((string)$admin['admin_level']))?></span><?=count(adminPermissionKeys((int)$admin['id']))===1&&adminPermissionKeys((int)$admin['id'])[0]==='*'?'All permissions':'Role-based permissions'?></div></section>
<section class="panel staff-security-card"><span class="eyebrow">SECURITY MODEL</span><h2>Master → CEO → Office Staff</h2><p>CEO and staff accounts cannot change the Master Admin. Staff actions are checked on the server, not only hidden from the menu.</p></section>
</div>
<?php if(adminHasPermission('staff.create',$admin)):?>
<section class="panel staff-create-panel"><div class="panel-head"><div><h2>Add administration account</h2><p><?=($admin['admin_level']??'')==='master'?'Create a CEO or office staff account.':'Create an office staff account using only roles within your own access.'?></p></div></div>
<form method="post" action="actions.php" class="staff-create-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="staff_create"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>">
<div class="form-grid">
<label>Full name<input class="input" name="name" maxlength="120" required placeholder="Juan Dela Cruz"></label>
<label>Email address<input class="input" name="email" type="email" maxlength="190" required placeholder="name@ayoo.ph"></label>
<label>Position / title<input class="input" name="title" maxlength="120" placeholder="Operations Manager"></label>
<label>Department<input class="input" name="department" maxlength="120" placeholder="Operations"></label>
<?php if(($admin['admin_level']??'')==='master'):?><label>Administration level<select name="admin_level"><option value="staff">Office Staff</option><option value="ceo">CEO Administrator</option></select></label><?php else:?><input type="hidden" name="admin_level" value="staff"><?php endif;?>
<label>Role<select name="role_id" required><option value="">Select role</option><?php foreach($adminRoles as $role): if(!adminCanAssignRole($pdo,$admin,(int)$role['id']))continue;?><option value="<?=(int)$role['id']?>"><?=e($role['name'])?></option><?php endforeach;?></select></label>
<label class="span-2">Temporary password<input class="input" name="password" type="password" minlength="8" required placeholder="Minimum 8 characters"><small>Give this password securely to the new officer. They can change it after login.</small></label>
</div><div class="staff-form-actions"><button class="btn primary" type="submit">Create administration account</button></div></form></section>
<?php endif;?>
<section class="panel table-panel top-gap"><div class="panel-head pad-head"><div><h2>Administration team</h2><p>Master Admin is protected. CEO can create and manage permitted office staff.</p></div><span class="count-pill"><?=count($rows)?> accounts</span></div><div class="table-wrap"><table class="staff-table"><thead><tr><th>Administrator</th><th>Level / Role</th><th>Department</th><th>Status</th><th>Last Login</th><th>Created By</th><th>Management</th></tr></thead><tbody>
<?php foreach($rows as $r): $targetLevel=(string)$r['admin_level']; $canManage=adminHasPermission('staff.manage',$admin) && $targetLevel!=='master' && (($admin['admin_level']??'')==='master' || $targetLevel==='staff'); ?>
<tr><td><b><?=e($r['name'])?></b><small><?=e($r['email'])?> · #<?=(int)$r['id']?></small><small><?=e($r['title']?:'—')?></small></td><td><span class="badge <?=$targetLevel==='master'?'master-badge':($targetLevel==='ceo'?'warning':'neutral')?>"><?=e(adminLevelLabel($targetLevel))?></span><small><?=e($r['role_name']?:($targetLevel==='master'?'All permissions':'No role'))?></small></td><td><?=e($r['department']?:'—')?></td><td><span class="badge <?=badgeClass((string)$r['status'])?>"><?=e(statusLabel((string)$r['status']))?></span></td><td><?=e($r['last_login_at']?date('M d, Y h:i A',strtotime((string)$r['last_login_at'])):'Never')?></td><td><?=e($r['created_by_name']?:($targetLevel==='master'?'System bootstrap':'—'))?></td><td>
<?php if($targetLevel==='master'):?><span class="protected-account">Protected owner account</span>
<?php elseif($canManage):?><form method="post" action="actions.php" class="staff-manage-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="staff_update"><input type="hidden" name="staff_user_id" value="<?=(int)$r['id']?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>">
<?php if($targetLevel==='staff'):?><select name="role_id"><?php foreach($adminRoles as $role): if($role['role_key']==='ceo'||!adminCanAssignRole($pdo,$admin,(int)$role['id']))continue;?><option value="<?=(int)$role['id']?>" <?=(int)$role['id']===(int)$r['role_id']?'selected':''?>><?=e($role['name'])?></option><?php endforeach;?></select><?php else:?><input type="hidden" name="role_id" value="<?=(int)$r['role_id']?>"><span class="management-note">CEO role</span><?php endif;?>
<select name="status"><option value="active" <?=$r['status']==='active'?'selected':''?>>Active</option><option value="suspended" <?=$r['status']==='suspended'?'selected':''?>>Suspended</option></select><button class="btn ghost">Save</button></form>
<form method="post" action="actions.php" class="staff-password-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="staff_reset_password"><input type="hidden" name="staff_user_id" value="<?=(int)$r['id']?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><input name="new_password" type="password" minlength="8" placeholder="New temporary password" required><button class="btn ghost">Reset</button></form>
<?php else:?><span class="management-note">View only</span><?php endif;?></td></tr><?php endforeach;?>
</tbody></table></div></section>

<?php elseif($section==='roles'):?>
<section class="panel roles-intro"><span class="eyebrow">ROLE-BASED ACCESS CONTROL</span><h2>Office roles and permissions</h2><p>Master Admin always has full access. Every CEO or office staff account is checked against these permissions on each protected page and action.</p></section>
<div class="role-grid"><?php foreach($rows as $role): $keys=$rolePermissionMap[(int)$role['id']]??[];?><section class="panel role-card"><div class="role-card-head"><div><h2><?=e($role['name'])?></h2><p><?=e($role['description']?:'AYOO administration role.')?></p></div><span class="count-pill"><?=(int)$role['permission_count']?> permissions</span></div><div class="permission-chips"><?php foreach($allAdminPermissions as $perm): if(!in_array((string)$perm['permission_key'],$keys,true))continue;?><span title="<?=e($perm['description'])?>"><b><?=e($perm['label'])?></b><small><?=e($perm['group_name'])?></small></span><?php endforeach;?></div></section><?php endforeach;?></div>
<section class="panel top-gap"><div class="panel-head"><div><h2>Master Admin protection</h2><p>The Master Admin is not controlled by a role record and cannot be suspended or modified by CEO/Staff accounts.</p></div></div><div class="master-rule-grid"><div><b>Master Admin</b><span>Full platform + administration access</span></div><div><b>CEO Administrator</b><span>Business operations + office staff administration</span></div><div><b>Office Staff</b><span>Only the permissions assigned to their role</span></div></div></section>

<?php elseif($section==='audit'):?>
<section class="panel table-panel"><div class="table-wrap"><table><thead><tr><th>Admin</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th><th>Date</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><b><?=e($r['admin_name']?:'System')?></b><small><?=e($r['admin_email']?:'')?></small></td><td><span class="badge neutral"><?=e($r['action'])?></span></td><td><?=e($r['entity_type']?:'—')?><?= $r['entity_id']?' #'.(int)$r['entity_id']:''?></td><td><code class="json-code"><?=e(shortText($r['details_json'],120))?></code></td><td><?=e($r['ip_address']?:'—')?></td><td><?=e(date('M d, Y h:i A',strtotime($r['created_at'])))?></td></tr><?php endforeach;?></tbody></table><?php if(!$rows):?><div class="empty">No audit events yet.</div><?php endif;?></div></section>
<?php endif;?>
</main></div>
<?php if($orderDetail):?><div class="drawer-backdrop" data-close-drawer></div><aside class="drawer open"><div class="drawer-head"><div><small>ORDER DETAILS</small><h2><?=e($orderDetail['order_no'])?></h2></div><a class="drawer-close" href="?section=orders<?= $q!==''?'&q='.urlencode($q):''?>">×</a></div><div class="drawer-body"><div class="detail-status"><span class="badge <?=badgeClass($orderDetail['status'])?>"><?=e(statusLabel($orderDetail['status']))?></span><b><?=money($orderDetail['total'])?></b></div><div class="info-grid"><div><small>Customer</small><b><?=e($orderDetail['customer_name'])?></b><span><?=e($orderDetail['customer_phone']?:$orderDetail['customer_email'])?></span></div><div><small>Vendor</small><b><?=e($orderDetail['business_name'])?></b><span><?=e($orderDetail['vendor_address'])?></span></div><div><small>Rider</small><b><?=e($orderDetail['rider_name']?:'Not assigned')?></b><span><?=e($orderDetail['rider_phone']?:'')?></span></div><div><small>Payment</small><b><?=e(strtoupper($orderDetail['payment_method']))?></b><span><?=e(statusLabel($orderDetail['payment_status']))?></span></div></div><div class="detail-block"><h3>Delivery & pricing</h3><p><?=e($orderDetail['delivery_address'])?></p><div class="total-lines"><span><?=$orderPricing && $orderPricing['actual_store_recorded']?'Items (catalog estimate)':'Subtotal'?> <b><?=money($orderDetail['subtotal'])?></b></span><?php if($orderPricing && $orderPricing['store_adjustment_cents']!==0):?><span>Store price adjustment (actual cashier total) <b><?=money($orderPricing['store_adjustment_cents']/100)?></b></span><?php endif;?><span>Delivery fee <b><?=money($orderDetail['delivery_fee'])?></b></span><span>Promo <?=e($orderDetail['promo_code']?:'—')?> <b>-<?=money($orderDetail['discount_amount'])?></b></span><?php if($orderPricing && $orderPricing['service_fee_cents']>0):?><span>Service fee <b><?=money($orderPricing['service_fee_cents']/100)?></b></span><?php endif;?>
<?php if($orderPricing && $orderPricing['tip_cents']>0):?><span>Rider tip <b><?=money($orderPricing['tip_cents']/100)?></b></span><?php endif;?>
<?php if($orderPricing && $orderPricing['difference_cents']!==0):?><span style="color:#ad2439">Unexplained adjustment — needs review <b><?=money($orderPricing['difference_cents']/100)?></b></span><?php endif;?>
<span class="grand">Customer total <b><?=money($orderDetail['total'])?></b></span>
<?php if($orderPricing && ($orderPricing['high_service_fee'] || !$orderPricing['reconciled'] || $orderPricing['store_adjustment_cents']!==0)):?><p class="muted" style="color:#ad2439">Pricing review: <?=($orderPricing['store_adjustment_cents']!==0?'Cashier cost differs from the original catalog estimate. ':'')?><?=($orderPricing['high_service_fee']?'Service fee exceeds actual merchandise cost. ':'')?>Check cashier proof and customer authorization; no paid records were changed.</p><?php endif;?></div></div><div class="detail-block"><h3>Items</h3><?php foreach($orderItems as $it):?><div class="item-row"><div><b><?=e($it['item_name'])?></b><?php if(!empty($it['configuration_summary'])):?><small><?=e($it['configuration_summary'])?></small><?php endif;?><small><?=e((string)($it['quantity_decimal']??$it['quantity']))?> × <?=money($it['unit_price'])?></small></div><b><?=money($it['line_total'])?></b></div><?php endforeach;?></div><div class="detail-block"><div class="order-inbox-head"><h3>Order inbox</h3><small>System · Customer · Rider</small></div><div class="order-inbox"><?php if(!$orderMessages):?><p class="muted">No conversation messages yet.</p><?php else:?><?php foreach($orderMessages as $m):?><div class="order-msg <?=e($m['sender_role'])?>"><div><b><?=e($m['sender_name'])?></b><small><?=e(ucfirst($m['sender_role']))?> · <?=e(date('M d, h:i A',strtotime($m['created_at'])))?></small></div><?php if(!empty($m['image_url'])):?><img class="order-msg-image admin-click-image" src="<?=e($m['image_url'])?>" alt="Order message image"><?php endif;?><?php if(trim((string)$m['message'])!==''):?><p><?=nl2br(e($m['message']))?></p><?php endif;?></div><?php endforeach;?><?php endif;?></div></div><div class="detail-block"><h3>Admin status override</h3><form method="post" action="actions.php" class="status-form"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="order_status"><input type="hidden" name="order_id" value="<?=$orderDetail['id']?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><select name="status"><?php foreach(['pending','accepted','preparing','ready_for_pickup','rider_assigned','picked_up','on_the_way','delivered','cancelled'] as $s):?><option value="<?=$s?>" <?=$s===$orderDetail['status']?'selected':''?>><?=e(statusLabel($s))?></option><?php endforeach;?></select><button class="btn primary">Update</button></form></div><div class="detail-block"><h3>Status history</h3><div class="timeline"><?php foreach($orderHistory as $h):?><div><i></i><span><b><?=e(statusLabel($h['status']))?></b><small><?=e($h['actor_name']?:'System')?> · <?=e(date('M d, h:i A',strtotime($h['created_at'])))?></small><?php if($h['note']):?><p><?=e($h['note'])?></p><?php endif;?></span></div><?php endforeach;?></div></div></div></aside><?php endif;?>
<script>window.AYOO_ADMIN_PERMISSIONS=<?=json_encode(adminPermissionKeys((int)$admin['id']),JSON_UNESCAPED_SLASHES)?>;window.AYOO_ADMIN_SECTION=<?=json_encode($section)?>;</script><script src="assets/admin.js?v=24"></script><?php if($section==='settings'):?><script src="assets/settings-help.js?v=1" defer></script><?php endif;?></body></html>
