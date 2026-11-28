<?php
declare(strict_types=1);
require_once __DIR__ . '/_stage2.php';
require_once dirname(__DIR__).'/api/v1/_vendor_visibility.php';
require_once __DIR__ . '/_phase1_settings.php';
require_once dirname(__DIR__) . '/api/v1/_order_conversation.php';
require_once dirname(__DIR__) . '/api/v1/_phase4_handover.php';
require_once dirname(__DIR__) . '/api/v1/_phase5_cod.php';
require_once dirname(__DIR__) . '/api/v1/_phase6_settlement.php';
require_once dirname(__DIR__) . '/api/v1/_smart_dispatch.php';
require_once dirname(__DIR__) . '/api/v1/_image.php';
require_once dirname(__DIR__) . '/api/v1/_service_area.php';
require_once dirname(__DIR__) . '/api/v1/_catalog.php';
require_once __DIR__ . '/_city_catalog.php';
require_once __DIR__ . '/_trash.php';
$admin = requireAdmin();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}
verifyCsrf();
$pdo = adminDb();
$action = (string)($_POST['action'] ?? '');
$adminId = (int)$admin['id'];
$actionPermissions = [
    'service_city_edit'=>'serviceareas.manage','service_city_add'=>'serviceareas.manage','service_city_update'=>'serviceareas.manage','service_city_delete'=>'serviceareas.manage','service_city_refresh_boundary'=>'serviceareas.manage',
    'home_asset_upload'=>'homecontent.manage','home_slider_upload'=>'homecontent.manage','home_slider_settings'=>'homecontent.manage','home_slider_update'=>'homecontent.manage','home_slider_delete'=>'homecontent.manage','phase1_settings_save'=>'settings.view','phase3_vendor_override_save'=>'settings.view','settings_save'=>'settings.manage','smart_dispatch_save'=>'settings.manage','promo_save'=>'promos.manage','promo_toggle'=>'promos.manage',
    'p5_remittance_review'=>'finance.manage','p5_cod_account'=>'finance.manage','p5_cod_incident'=>'finance.manage','p5_cod_incident_resolve'=>'finance.manage','payout_review'=>'payouts.manage','financial_adjustment'=>'finance.manage','rider_remittance'=>'finance.manage',
    'social_report'=>'social.manage','social_post_status'=>'social.manage','vendor_open'=>'vendors.manage','vendor_public_visibility'=>'vendors.manage','product_available'=>'products.manage','product_compliance_review'=>'products.manage','customer_identity_review'=>'customers.manage',
    'order_status'=>'orders.manage','pabili_status'=>'pabili.manage','pharmacy_status'=>'pharmacy.manage',
    'staff_create'=>'staff.create','staff_update'=>'staff.manage','staff_reset_password'=>'staff.manage'
];

function postText(string $key, int $max = 500): string
{
    $value = trim((string)($_POST[$key] ?? ''));
    if (mb_strlen($value) > $max) $value = mb_substr($value, 0, $max);
    return $value;
}

function postMoney(string $key, float $min = 0.0, ?float $max = null): float
{
    $raw = trim((string)($_POST[$key] ?? ''));
    if ($raw === '' || !is_numeric($raw)) throw new RuntimeException('Invalid amount.');
    $v = round((float)$raw, 2);
    if ($v < $min || ($max !== null && $v > $max)) throw new RuntimeException('Amount is outside the allowed range.');
    return $v;
}

function normalizeDateTime(?string $value): ?string
{
    $v = trim((string)$value);
    if ($v === '') return null;
    $ts = strtotime($v);
    if ($ts === false) throw new RuntimeException('Invalid date/time.');
    return date('Y-m-d H:i:s', $ts);
}

function homeSliderItems(PDO $pdo): array
{
    $decoded=json_decode(adminSetting($pdo,'home_slider_manual_json','[]'),true);
    return is_array($decoded)?array_values(array_filter($decoded,'is_array')):[];
}

function saveHomeSliderSetting(PDO $pdo,string $key,string $value,int $adminId,string $description): void
{
    $stmt=$pdo->prepare("INSERT INTO system_settings(setting_key,setting_value,setting_group,description,updated_by) VALUES(?,?,'home_content',?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),setting_group='home_content',description=VALUES(description),updated_by=VALUES(updated_by)");
    $stmt->execute([$key,$value,$description,$adminId]);
}

try {
    if(ayooP6Enabled() && in_array($action,['payout_review','financial_adjustment'],true))throw new RuntimeException('Legacy payout/financial balance changes are disabled in Phase 6 localhost TEST. Use Finance & Settlements.');
    if (isset($actionPermissions[$action]) && !adminHasPermission($actionPermissions[$action],$admin)) {
        throw new RuntimeException('Your office account does not have permission to perform this action.');
    }
    if($action==='rider_identity_update'){
        if(!in_array((string)($admin['admin_level']??''),['master','ceo'],true))throw new RuntimeException('Only the Super Admin or CEO can change verified rider details.');
        $riderId=(int)($_POST['rider_id']??0);$name=postText('name',120);$email=strtolower(postText('email',190));$phone=postText('phone',40);$vehicleType=postText('vehicle_type',80);$plate=strtoupper(preg_replace('/[^A-Z0-9]/','',postText('vehicle_plate',80))??'');$address=postText('address',2000);
        $latitude=filter_var($_POST['address_latitude']??null,FILTER_VALIDATE_FLOAT);$longitude=filter_var($_POST['address_longitude']??null,FILTER_VALIDATE_FLOAT);
        if($riderId<=0||mb_strlen($name)<2||$email===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||$phone===''||$vehicleType===''||(strtolower($vehicleType)!=='bicycle'&&$plate==='')||mb_strlen($address)<6||$latitude===false||$longitude===false||(float)$latitude < -90||(float)$latitude > 90||(float)$longitude < -180||(float)$longitude > 180)throw new RuntimeException('Complete all rider fields and choose a valid home address map pin.');
        $q=$pdo->prepare('SELECT user_id,vehicle_type FROM riders WHERE id=? LIMIT 1');$q->execute([$riderId]);$existing=$q->fetch(PDO::FETCH_ASSOC);$userId=(int)($existing['user_id']??0);if($userId<=0)throw new RuntimeException('Rider not found.');if((strtolower($existing['vehicle_type'])==='bicycle')!==(strtolower($vehicleType)==='bicycle'))throw new RuntimeException('Changing between bicycle and motorcycle requires new document verification.');if(strtolower($vehicleType)==='bicycle')$plate='';
        $dup=$pdo->prepare('SELECT id FROM users WHERE id<>? AND (email=? OR phone=?) LIMIT 1');$dup->execute([$userId,$email,$phone]);if($dup->fetch())throw new RuntimeException('Email or cellphone is already used by another account.');
        $pdo->beginTransaction();$pdo->prepare("UPDATE users SET name=?,email=?,phone=? WHERE id=? AND role='rider'")->execute([$name,$email,$phone,$userId]);$pdo->prepare('UPDATE riders SET vehicle_type=?,vehicle_plate=? WHERE id=?')->execute([$vehicleType,$plate,$riderId]);$addressUpdate=$pdo->prepare('UPDATE rider_verification_documents SET address=?,latitude=?,longitude=? WHERE user_id=?');$addressUpdate->execute([$address,(float)$latitude,(float)$longitude,$userId]);if($addressUpdate->rowCount()===0){$addressExists=$pdo->prepare('SELECT id FROM rider_verification_documents WHERE user_id=?');$addressExists->execute([$userId]);if(!$addressExists->fetch()){$application=$pdo->prepare("SELECT id FROM partner_applications WHERE user_id=? AND partner_type='rider' ORDER BY id DESC LIMIT 1");$application->execute([$userId]);$applicationId=(int)($application->fetchColumn()?:0);$pdo->prepare('INSERT INTO rider_verification_documents (user_id,application_id,or_image,cr_image,motor_back_image,motor_front_image,motor_side_image,license_front_image,license_back_image,license_selfie_image,profile_image,address,latitude,longitude) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$userId,$applicationId,'','','','','','','','',null,$address,(float)$latitude,(float)$longitude]);}}adminAudit($pdo,$adminId,'rider.verified_details_updated','rider',$riderId,['user_id'=>$userId,'address'=>$address,'address_latitude'=>(float)$latitude,'address_longitude'=>(float)$longitude]);$pdo->commit();flash('success','All rider details and home address updated.');redirectBack('rider_edit.php?rider_id='.$riderId);
    }
    if ($action === 'service_city_add') {
        if (!ayooServiceCitiesTableReady($pdo)) throw new RuntimeException('Import database/021_service_cities.sql first.');
        $city = postText('city_name', 120);
        $province = postText('province_name', 120);
        $region = postText('region_name', 120);
        if (!empty($_POST['catalog_code'])) {
            $selected = null;
            foreach (adminPhilippineCityCatalog() as $entry) if ($entry['code'] === (string)$_POST['catalog_code']) { $selected = $entry; break; }
            if (!$selected) throw new RuntimeException('Choose a city from the Philippine city list.');
            $city=$selected['name'];$province=$selected['province'];$region=$selected['region'];
            $configured=$pdo->query('SELECT * FROM service_cities')->fetchAll(PDO::FETCH_ASSOC);
            $existing=adminCatalogCityMatch($selected,$configured);
            $related=array_filter($configured,static fn($row)=>adminCatalogCityMatch($selected,[$row])!==null);
            if ($existing) { $city=$existing['city_name'];$province=(string)$existing['province_name'];$region=(string)$existing['region_name']; }
        }
        if ($city === '') throw new RuntimeException('City name is required.');
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $allowCustomers = isset($_POST['allow_customers']) ? 1 : 0;
        $allowVendors = isset($_POST['allow_vendors']) ? 1 : 0;
        $allowRiders = isset($_POST['allow_riders']) ? 1 : 0;
        $lookup = null; $lookupError = null;
        try {
            if (!empty($existing['boundary_geojson'])) $lookup=$existing;
            elseif ($isActive) $lookup = ayooLookupPhilippineCityBoundary($city, $province, $region);
        }
        catch (Throwable $lookupException) { $lookupError = $lookupException->getMessage(); }
        if ($isActive && !$lookup) $isActive=0;
        $key = ayooServiceCityKey($city, $province, 'PH');
        $sql = "INSERT INTO service_cities(
                    city_key,city_name,province_name,region_name,country_code,display_name,osm_type,osm_id,
                    center_latitude,center_longitude,bbox_south,bbox_north,bbox_west,bbox_east,boundary_geojson,boundary_updated_at,
                    is_active,allow_customers,allow_vendors,allow_riders
                ) VALUES(?,?,?,?, 'PH',?,?,?,?,?,?,?,?,?,?,?, ?,?,?,?)
                ON DUPLICATE KEY UPDATE
                    city_name=VALUES(city_name),province_name=VALUES(province_name),region_name=VALUES(region_name),
                    display_name=COALESCE(VALUES(display_name),display_name),osm_type=COALESCE(VALUES(osm_type),osm_type),osm_id=COALESCE(VALUES(osm_id),osm_id),
                    center_latitude=COALESCE(VALUES(center_latitude),center_latitude),center_longitude=COALESCE(VALUES(center_longitude),center_longitude),
                    bbox_south=COALESCE(VALUES(bbox_south),bbox_south),bbox_north=COALESCE(VALUES(bbox_north),bbox_north),bbox_west=COALESCE(VALUES(bbox_west),bbox_west),bbox_east=COALESCE(VALUES(bbox_east),bbox_east),
                    boundary_geojson=COALESCE(VALUES(boundary_geojson),boundary_geojson),boundary_updated_at=COALESCE(VALUES(boundary_updated_at),boundary_updated_at),
                    is_active=VALUES(is_active),allow_customers=VALUES(allow_customers),allow_vendors=VALUES(allow_vendors),allow_riders=VALUES(allow_riders)";
        $st = $pdo->prepare($sql);
        $st->execute([
            $key,$city,$province !== '' ? $province : null,$region !== '' ? $region : null,
            $lookup['display_name'] ?? null,$lookup['osm_type'] ?? null,$lookup['osm_id'] ?? null,
            $lookup['center_latitude'] ?? null,$lookup['center_longitude'] ?? null,$lookup['bbox_south'] ?? null,$lookup['bbox_north'] ?? null,$lookup['bbox_west'] ?? null,$lookup['bbox_east'] ?? null,
            $lookup['boundary_geojson'] ?? null,$lookup ? date('Y-m-d H:i:s') : null,
            $isActive,$allowCustomers,$allowVendors,$allowRiders
        ]);
        $id = (int)$pdo->lastInsertId();
        if (!$isActive && !empty($related)) foreach($related as $oldCity) $pdo->prepare('UPDATE service_cities SET is_active=0 WHERE id=?')->execute([(int)$oldCity['id']]);
        if ($id <= 0) { $find=$pdo->prepare('SELECT id FROM service_cities WHERE city_key=? LIMIT 1');$find->execute([$key]);$id=(int)$find->fetchColumn(); }
        adminAudit($pdo,$adminId,'service_city.saved','service_cities',$id,['city'=>$city,'province'=>$province,'active'=>$isActive,'boundary_ready'=>$lookup!==null]);
        if ($lookupError !== null) flash('warning','City saved, but its boundary is still pending: '.$lookupError.' Use Fetch boundary to retry.');
        else flash('success',$city.($isActive ? ' enabled with its saved boundary.' : ' saved as inactive.'));

    } elseif ($action === 'service_city_edit') {
        $id=(int)($_POST['city_id']??0);$city=postText('city_name',120);$province=postText('province_name',120);$region=postText('region_name',120);
        if ($id<=0 || $city==='') throw new RuntimeException('Choose a city to edit.');
        $exists=$pdo->prepare('SELECT id FROM service_cities WHERE id=?');$exists->execute([$id]);if(!$exists->fetchColumn())throw new RuntimeException('Service city not found.');
        $lookup=ayooLookupPhilippineCityBoundary($city,$province,$region);
        $pdo->prepare('UPDATE service_cities SET city_key=?,city_name=?,province_name=?,region_name=?,display_name=?,osm_type=?,osm_id=?,center_latitude=?,center_longitude=?,bbox_south=?,bbox_north=?,bbox_west=?,bbox_east=?,boundary_geojson=?,boundary_updated_at=NOW() WHERE id=?')->execute([ayooServiceCityKey($city,$province,'PH'),$city,$province,$region,$lookup['display_name'],$lookup['osm_type'],$lookup['osm_id'],$lookup['center_latitude'],$lookup['center_longitude'],$lookup['bbox_south'],$lookup['bbox_north'],$lookup['bbox_west'],$lookup['bbox_east'],$lookup['boundary_geojson'],$id]);
        adminAudit($pdo,$adminId,'service_city.edited','service_cities',$id,['city'=>$city]);flash('success','City and boundary updated.');
    } elseif ($action === 'service_city_update') {
        if (!ayooServiceCitiesTableReady($pdo)) throw new RuntimeException('Import database/021_service_cities.sql first.');
        $id = (int)($_POST['city_id'] ?? 0);
        if ($id <= 0) throw new RuntimeException('Invalid service city.');
        $check=$pdo->prepare('SELECT boundary_geojson FROM service_cities WHERE id=?');$check->execute([$id]);
        if (isset($_POST['is_active']) && !trim((string)$check->fetchColumn())) throw new RuntimeException('Fetch the city boundary before enabling service.');
        $values = [isset($_POST['is_active'])?1:0,isset($_POST['allow_customers'])?1:0,isset($_POST['allow_vendors'])?1:0,isset($_POST['allow_riders'])?1:0,$id];
        $st=$pdo->prepare('UPDATE service_cities SET is_active=?,allow_customers=?,allow_vendors=?,allow_riders=? WHERE id=?');
        $st->execute($values);
        if ($st->rowCount()===0) { $exists=$pdo->prepare('SELECT id FROM service_cities WHERE id=?');$exists->execute([$id]);if(!$exists->fetchColumn())throw new RuntimeException('Service city not found.'); }
        adminAudit($pdo,$adminId,'service_city.access_updated','service_cities',$id,['active'=>$values[0],'customers'=>$values[1],'vendors'=>$values[2],'riders'=>$values[3]]);
        flash('success','Service city access updated.');

    } elseif ($action === 'service_city_delete') {
        if (!ayooServiceCitiesTableReady($pdo)) throw new RuntimeException('Import database/021_service_cities.sql first.');
        $id = (int)($_POST['city_id'] ?? 0);
        if ($id <= 0) throw new RuntimeException('Invalid service city.');

        $st = $pdo->prepare('SELECT city_name, province_name FROM service_cities WHERE id=? LIMIT 1');
        $st->execute([$id]);
        $cityRow = $st->fetch(PDO::FETCH_ASSOC);
        if (!$cityRow) throw new RuntimeException('Service city not found.');

        $del = $pdo->prepare('DELETE FROM service_cities WHERE id=? LIMIT 1');
        $del->execute([$id]);
        if ($del->rowCount() !== 1) throw new RuntimeException('Service city could not be deleted.');

        adminAudit($pdo,$adminId,'service_city.deleted','service_cities',$id,[
            'city'=>$cityRow['city_name'],
            'province'=>$cityRow['province_name'] ?? null
        ]);
        flash('success',(string)$cityRow['city_name'].' deleted from configured service cities.');

    } elseif ($action === 'service_city_refresh_boundary') {
        if (!ayooServiceCitiesTableReady($pdo)) throw new RuntimeException('Import database/021_service_cities.sql first.');
        $id=(int)($_POST['city_id']??0);
        $st=$pdo->prepare('SELECT * FROM service_cities WHERE id=? LIMIT 1');$st->execute([$id]);$cityRow=$st->fetch(PDO::FETCH_ASSOC);
        if(!$cityRow)throw new RuntimeException('Service city not found.');
        $lookup=ayooLookupPhilippineCityBoundary((string)$cityRow['city_name'],(string)($cityRow['province_name']??''),(string)($cityRow['region_name']??''));
        $up=$pdo->prepare('UPDATE service_cities SET display_name=?,osm_type=?,osm_id=?,center_latitude=?,center_longitude=?,bbox_south=?,bbox_north=?,bbox_west=?,bbox_east=?,boundary_geojson=?,boundary_updated_at=NOW() WHERE id=?');
        $up->execute([$lookup['display_name'],$lookup['osm_type'],$lookup['osm_id'],$lookup['center_latitude'],$lookup['center_longitude'],$lookup['bbox_south'],$lookup['bbox_north'],$lookup['bbox_west'],$lookup['bbox_east'],$lookup['boundary_geojson'],$id]);
        adminAudit($pdo,$adminId,'service_city.boundary_refreshed','service_cities',$id,['city'=>$cityRow['city_name'],'osm_type'=>$lookup['osm_type'],'osm_id'=>$lookup['osm_id']]);
        flash('success',(string)$cityRow['city_name'].' boundary fetched and saved.');

    } elseif ($action === 'home_slider_settings') {
        $mode=(string)($_POST['slider_mode']??'hybrid');
        if(!in_array($mode,['manual','automatic','hybrid'],true)) throw new RuntimeException('Invalid slider mode.');
        $seconds=max(3,min(15,(int)($_POST['interval_seconds']??6)));
        saveHomeSliderSetting($pdo,'home_slider_mode',$mode,$adminId,'Customer app Home slider selection mode.');
        saveHomeSliderSetting($pdo,'home_slider_interval_seconds',(string)$seconds,$adminId,'Customer app Home slider interval in seconds.');
        adminAudit($pdo,$adminId,'home_slider.settings','system_settings',null,['mode'=>$mode,'interval_seconds'=>$seconds]);
        flash('success','Home slider settings saved.');

    } elseif ($action === 'home_slider_upload') {
        if(!isset($_FILES['asset'])||!is_array($_FILES['asset'])) throw new RuntimeException('Choose a 3:1 banner first.');
        $binary=ayooUploadedImageBytes($_FILES['asset'],12*1024*1024,'Home slider banner');
        $info=ayooImageInfo($binary,'Home slider banner');
        $width=(int)($info['width']??0);$height=(int)($info['height']??0);
        if($width<900||$height<300||abs(($width/max(1,$height))-3.0)>.08) throw new RuntimeException('Banner must use a 3:1 ratio. Recommended upload size is 1080×360 or larger.');
        $dir=dirname(__DIR__).'/uploads/home-slider';
        $framed=ayooFrameWebpBytes($binary,1080,360,80,'Home slider banner');
        $name=ayooSaveWebpImage($framed,$dir,'home_slide',1080,80,'Home slider banner');
        $items=homeSliderItems($pdo);
        $vendorId=max(0,(int)($_POST['vendor_id']??0));
        $kind=(string)($_POST['slide_kind']??'custom');
        if(!in_array($kind,['custom','paid_ad','event','promo'],true))$kind='custom';
        $items[]=['id'=>bin2hex(random_bytes(8)),'title'=>postText('title',120),'image_url'=>'/uploads/home-slider/'.$name,'vendor_id'=>$vendorId?:null,'kind'=>$kind,'priority'=>max(0,min(999,(int)($_POST['priority']??100))),'active'=>true,'starts_at'=>normalizeDateTime($_POST['starts_at']??null),'ends_at'=>normalizeDateTime($_POST['ends_at']??null)];
        saveHomeSliderSetting($pdo,'home_slider_manual_json',json_encode($items,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),$adminId,'Manual Customer Home slider items.');
        adminAudit($pdo,$adminId,'home_slider.uploaded','system_settings',null,['vendor_id'=>$vendorId?:null,'kind'=>$kind,'path'=>'/uploads/home-slider/'.$name]);
        flash('success','New mobile-optimized 1080×360 Home slide added.');

    } elseif ($action === 'home_slider_update') {
        $items=homeSliderItems($pdo);
        $ids=is_array($_POST['slide_id']??null)?$_POST['slide_id']:[];$titles=is_array($_POST['title']??null)?$_POST['title']:[];$priorities=is_array($_POST['priority']??null)?$_POST['priority']:[];$activeIds=is_array($_POST['active']??null)?array_map('strval',$_POST['active']):[];
        $titleMap=[];$priorityMap=[];
        foreach($ids as $i=>$id){$id=(string)$id;$titleMap[$id]=mb_substr(trim((string)($titles[$i]??'')),0,120);$priorityMap[$id]=max(0,min(999,(int)($priorities[$i]??0)));}
        foreach($items as &$item){$id=(string)($item['id']??'');if(isset($titleMap[$id])){$item['title']=$titleMap[$id];$item['priority']=$priorityMap[$id];$item['active']=in_array($id,$activeIds,true);}}unset($item);
        saveHomeSliderSetting($pdo,'home_slider_manual_json',json_encode($items,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),$adminId,'Manual Customer Home slider items.');
        adminAudit($pdo,$adminId,'home_slider.updated','system_settings',null,['count'=>count($items)]);
        flash('success','Manual slide order and status saved.');

    } elseif ($action === 'home_slider_delete') {
        $id=(string)($_POST['slide_id']??'');$items=homeSliderItems($pdo);$before=count($items);
        $items=array_values(array_filter($items,fn($item)=>(string)($item['id']??'')!==$id));
        if(count($items)===$before) throw new RuntimeException('Slide not found.');
        saveHomeSliderSetting($pdo,'home_slider_manual_json',json_encode($items,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),$adminId,'Manual Customer Home slider items.');
        adminAudit($pdo,$adminId,'home_slider.removed','system_settings',null,['slide_id'=>$id]);
        flash('success','Slide removed from rotation. The uploaded image was preserved for recovery.');

    } elseif ($action === 'home_asset_upload') {
        $key=(string)($_POST['asset_key']??'');
        $allowed=[
            'home_banner_image'=>['banner',1080,80],
        ];
        if(!isset($allowed[$key])) throw new RuntimeException('Invalid Home asset.');
        if(!isset($_FILES['asset'])||!is_array($_FILES['asset'])) throw new RuntimeException('Choose an image first.');
        $file=$_FILES['asset'];
        $binary=ayooUploadedImageBytes($file,10*1024*1024,'Home image');
        [$kind,$side,$quality]=$allowed[$key];
        $root=dirname(__DIR__); $dir=$root.'/uploads/home';
        $name=$kind==='icon' ? ayooSaveSquareWebpImage($binary,$dir,$key,$side,$quality,'Home category icon') : ayooSaveWebpImage($binary,$dir,$key,$side,$quality,'AYOO Home banner');
        $newPath='/uploads/home/'.$name;
        $old=adminSetting($pdo,$key,'');
        $stmt=$pdo->prepare("INSERT INTO system_settings(setting_key,setting_value,setting_group,description,updated_by) VALUES(?,?,'home_content',?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),setting_group='home_content',updated_by=VALUES(updated_by)");
        $stmt->execute([$key,$newPath,$kind==='icon'?'Customer Home category icon.':'Customer Home banner.',$adminId]);
        if($old!==''&&$old!==$newPath&&str_starts_with($old,'/uploads/home/')){ $oldFile=$root.'/'.$old; if(is_file($oldFile)) @unlink($oldFile); }
        adminAudit($pdo,$adminId,'home_asset.updated','system_settings',null,['key'=>$key,'path'=>$newPath]);
        flash('success','Home image updated. Customer app will fetch the new image on Home refresh.');

    } elseif ($action === 'phase1_settings_save') {
        // Dedicated Phase 1 rules are NOT wired to production checkout settings.
        $tab = (string)($_POST['settings_tab'] ?? '');
        $count = ayooPhase1Save($pdo, $admin, $tab, $_POST, (string)($_POST['effective_at'] ?? ''));
        flash('success', $count > 0 ? $count . ' financial setting(s) saved. New TEST quotes use effective values; existing orders are unchanged.' : 'No changes detected; existing Phase 1 values were preserved.');

    } elseif ($action === 'phase3_vendor_override_save') {
        ayooP3SaveVendorOverride($pdo,$admin,(int)($_POST['vendor_id']??0), (string)($_POST['vendor_commission_pct']??''), (string)($_POST['enabled']??'1')==='1', (string)($_POST['effective_at']??''));
        flash('success','TEST vendor commission override saved and audited. Confirmed orders are unchanged.');

    } elseif ($action === 'smart_dispatch_save') {
        if(!ayooSmartDispatchReady($pdo))throw new RuntimeException('Apply the Smart Dispatch migration first.');
        $bounds=['smart_dispatch_bicycle_pickup_km'=>[1,20],'smart_dispatch_bicycle_delivery_km'=>[1,20],'smart_dispatch_bicycle_total_km'=>[1,20],'smart_dispatch_max_pickup_eta_minutes'=>[1,120],'smart_dispatch_max_pickup_radius_km'=>[0.5,100],'smart_dispatch_manual_offer_timeout_seconds'=>[5,120],'smart_dispatch_back_to_back_trigger_minutes'=>[1,15],'smart_dispatch_weight_eta'=>[0,100],'smart_dispatch_weight_rating'=>[0,100],'smart_dispatch_weight_auto_accept'=>[0,100],'smart_dispatch_weight_performance'=>[0,100],'smart_dispatch_weight_fairness'=>[0,100]];
        $values=['smart_dispatch_enabled'=>($_POST['smart_dispatch_enabled']??'0')==='1'?'1':'0','smart_dispatch_back_to_back_enabled'=>($_POST['smart_dispatch_back_to_back_enabled']??'0')==='1'?'1':'0','smart_dispatch_cross_service_enabled'=>($_POST['smart_dispatch_cross_service_enabled']??'0')==='1'?'1':'0','smart_dispatch_max_queued_bookings'=>'1'];
        foreach($bounds as $key=>[$min,$max]){$raw=trim((string)($_POST[$key]??''));if($raw===''||!is_numeric($raw))throw new RuntimeException('Enter a valid value for '.str_replace('_',' ',$key).'.');$v=(float)$raw;if($v<$min||$v>$max)throw new RuntimeException('Smart Dispatch value is outside its safe range.');$values[$key]=rtrim(rtrim(number_format($v,2,'.',''),'0'),'.');}
        $weightTotal=(float)$values['smart_dispatch_weight_eta']+(float)$values['smart_dispatch_weight_rating']+(float)$values['smart_dispatch_weight_auto_accept']+(float)$values['smart_dispatch_weight_performance']+(float)$values['smart_dispatch_weight_fairness'];if(abs($weightTotal-100.0)>0.001)throw new RuntimeException('Smart Dispatch priority weights must total exactly 100%.');
        $pdo->beginTransaction();foreach($values as $key=>$value)$pdo->prepare("INSERT INTO system_settings(setting_key,setting_value,setting_group,description,updated_by) VALUES(?,?,'smart_dispatch','Smart Dispatch V1 setting.',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)")->execute([$key,$value,$adminId]);adminAudit($pdo,$adminId,'smart_dispatch.settings_updated','system_settings',null,$values);$pdo->commit();flash('success','Smart Dispatch settings saved. New dispatch decisions use these values.');

    } elseif ($action === 'settings_save') {
        $allowed = [
            'delivery_base_fee' => [0, 10000], 'delivery_per_km' => [0, 1000], 'delivery_min_fee' => [0, 10000],
            'pabili_base_fee' => [0, 10000], 'pabili_per_km' => [0, 1000], 'pabili_min_fee' => [0, 10000],
            'pharmacy_base_fee' => [0, 10000], 'pharmacy_per_km' => [0, 1000], 'pharmacy_min_fee' => [0, 10000],
            'service_radius_km' => [0, 10000],
            'order_commission_pct' => [0, 100], 'pabili_commission_pct' => [0, 100], 'pharmacy_commission_pct' => [0, 100],
            'rider_delivery_share_pct' => [0, 100], 'vendor_min_payout' => [0, 10000000],
            // Unique global road rules remain editable from Advanced Road Rates.
            // Master base fares/per-km pricing have their own guarded save action.
            'rider_pricing_max_delivery_km'=>[1,50],
            'rider_pricing_pickup_radius_km'=>[0.5,3],
            'rider_pricing_long_distance_km'=>[1,50],
            'rider_pricing_return_allowance_per_km'=>[0,1000],
            'rider_pricing_time_0000_0600'=>[0,1000],
            'rider_pricing_time_0600_0900'=>[0,1000],
            'rider_pricing_time_0900_1200'=>[0,1000],
            'rider_pricing_time_1200_1500'=>[0,1000],
            'rider_pricing_time_1500_1800'=>[0,1000],
            'rider_pricing_time_1800_2100'=>[0,1000],
            'rider_pricing_time_2100_2400'=>[0,1000],
        ];
        $pdo->beginTransaction();
        $changed = [];
        foreach ($allowed as $key => [$min,$max]) {
            if (!array_key_exists($key, $_POST)) continue;
            $raw = trim((string)$_POST[$key]);
            if ($raw === '' || !is_numeric($raw)) throw new RuntimeException('Invalid value for ' . $key . '.');
            $v = round((float)$raw, 2);
            if ($v < $min || $v > $max) throw new RuntimeException('Value outside allowed range for ' . $key . '.');
            $old = adminSetting($pdo, $key, '');
            if(str_starts_with($key,'rider_pricing_')){
                $stmt=$pdo->prepare("INSERT INTO system_settings(setting_key,setting_value,setting_group,description,updated_by) VALUES(?,?,'smart_dispatch','Global road fare setting.',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)");
                $stmt->execute([$key,number_format($v,2,'.',''),$adminId]);
            }else{
                $stmt = $pdo->prepare('UPDATE system_settings SET setting_value=?, updated_by=? WHERE setting_key=?');
                $stmt->execute([number_format($v,2,'.',''),$adminId,$key]);
            }
            if ($old !== number_format($v,2,'.','')) $changed[$key] = ['from'=>$old,'to'=>number_format($v,2,'.','')];
        }
        if (array_key_exists('support_email', $_POST)) {
            $email = postText('support_email', 190);
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Support email is invalid.');
            $old = adminSetting($pdo,'support_email','');
            $pdo->prepare('UPDATE system_settings SET setting_value=?,updated_by=? WHERE setting_key=?')->execute([$email,$adminId,'support_email']);
            if ($old !== $email) $changed['support_email']=['from'=>$old,'to'=>$email];
        }
        if (isset($_POST['maintenance_mode_present'])) {
            $maintenance = isset($_POST['maintenance_mode']) && (string)$_POST['maintenance_mode'] === '1' ? '1' : '0';
            $old = adminSetting($pdo,'maintenance_mode','0');
            $pdo->prepare('UPDATE system_settings SET setting_value=?,updated_by=? WHERE setting_key=?')->execute([$maintenance,$adminId,'maintenance_mode']);
            if ($old !== $maintenance) $changed['maintenance_mode']=['from'=>$old,'to'=>$maintenance];
        }
        if(isset($_POST['rider_face_recognition_present'])){
            $faceRecognition=isset($_POST['rider_face_recognition_enabled'])&&(string)$_POST['rider_face_recognition_enabled']==='1'?'1':'0';
            $old=adminSetting($pdo,'rider_face_recognition_enabled','1');
            $pdo->prepare("INSERT INTO system_settings(setting_key,setting_value,setting_group,description,updated_by) VALUES('rider_face_recognition_enabled',?,'security','Require rider face recognition before going Online.',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),setting_group=VALUES(setting_group),description=VALUES(description),updated_by=VALUES(updated_by)")->execute([$faceRecognition,$adminId]);
            if($old!==$faceRecognition)$changed['rider_face_recognition_enabled']=['from'=>$old,'to'=>$faceRecognition];
        }
        adminAudit($pdo,$adminId,'settings.updated','system_settings',null,$changed);
        $pdo->commit();
        flash('success', 'Business settings saved. New transactions will use the updated pricing and commission rules.');

    } elseif ($action === 'promo_save') {
        $id = (int)($_POST['promo_id'] ?? 0);
        $code = strtoupper(preg_replace('/[^A-Z0-9_-]/i','',postText('code',50)) ?? '');
        $name = postText('name',120);
        $type = (string)($_POST['discount_type'] ?? '');
        $applies = (string)($_POST['applies_to'] ?? 'all');
        if ($code === '' || $name === '') throw new RuntimeException('Promo code and name are required.');
        if (!in_array($type,['percent','fixed','free_delivery'],true)) throw new RuntimeException('Invalid discount type.');
        if (!in_array($applies,['all','order','pabili','pharmacy'],true)) throw new RuntimeException('Invalid promo service.');
        $discountValue = postMoney('discount_value',0,10000000);
        if ($type === 'percent' && $discountValue > 100) throw new RuntimeException('Percent discount cannot exceed 100%.');
        $minOrder = postMoney('min_order',0,10000000);
        $maxDiscountRaw = trim((string)($_POST['max_discount'] ?? ''));
        $maxDiscount = $maxDiscountRaw === '' ? null : postMoney('max_discount',0,10000000);
        $usageRaw = trim((string)($_POST['usage_limit'] ?? ''));
        $usageLimit = $usageRaw === '' ? null : max(1,(int)$usageRaw);
        $perUser = max(1,min(1000,(int)($_POST['per_user_limit'] ?? 1)));
        $vendorId = (int)($_POST['vendor_id'] ?? 0); if($vendorId<=0)$vendorId=null;
        $startsAt = normalizeDateTime($_POST['starts_at'] ?? null);
        $endsAt = normalizeDateTime($_POST['ends_at'] ?? null);
        if ($startsAt && $endsAt && strtotime($endsAt) <= strtotime($startsAt)) throw new RuntimeException('Promo end must be after its start.');
        $active = isset($_POST['is_active']) ? 1 : 0;
        if ($id > 0) {
            $stmt=$pdo->prepare('UPDATE promotions SET code=?,name=?,discount_type=?,discount_value=?,min_order=?,max_discount=?,applies_to=?,vendor_id=?,usage_limit=?,per_user_limit=?,starts_at=?,ends_at=?,is_active=? WHERE id=?');
            $stmt->execute([$code,$name,$type,$discountValue,$minOrder,$maxDiscount,$applies,$vendorId,$usageLimit,$perUser,$startsAt,$endsAt,$active,$id]);
            if($stmt->rowCount()===0){$check=$pdo->prepare('SELECT id FROM promotions WHERE id=?');$check->execute([$id]);if(!$check->fetchColumn())throw new RuntimeException('Promo not found.');}
            adminAudit($pdo,$adminId,'promo.updated','promotion',$id,['code'=>$code]);
            flash('success','Promo updated.');
        } else {
            $stmt=$pdo->prepare('INSERT INTO promotions (code,name,discount_type,discount_value,min_order,max_discount,applies_to,vendor_id,usage_limit,per_user_limit,starts_at,ends_at,is_active,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$code,$name,$type,$discountValue,$minOrder,$maxDiscount,$applies,$vendorId,$usageLimit,$perUser,$startsAt,$endsAt,$active,$adminId]);
            $newId=(int)$pdo->lastInsertId();adminAudit($pdo,$adminId,'promo.created','promotion',$newId,['code'=>$code]);
            flash('success','Promo created.');
        }

    } elseif ($action === 'promo_toggle') {
        $id=(int)($_POST['promo_id']??0);$active=(int)($_POST['is_active']??0)===1?1:0;
        if($id<=0)throw new RuntimeException('Invalid promo.');
        $pdo->prepare('UPDATE promotions SET is_active=? WHERE id=?')->execute([$active,$id]);
        adminAudit($pdo,$adminId,'promo.status','promotion',$id,['is_active'=>$active]);
        flash('success',$active?'Promo activated.':'Promo disabled.');

    } elseif ($action === 'payout_review') {
        $party=(string)($_POST['party_type']??'');$id=(int)($_POST['payout_id']??0);$decision=(string)($_POST['decision']??'');$note=postText('admin_note',500);
        if(!in_array($party,['vendor','rider'],true)||$id<=0||!in_array($decision,['approve','paid','reject'],true))throw new RuntimeException('Invalid payout action.');
        $table=$party==='vendor'?'vendor_payout_requests':'rider_payout_requests';
        $pdo->beginTransaction();
        $st=$pdo->prepare("SELECT * FROM {$table} WHERE id=? FOR UPDATE");$st->execute([$id]);$row=$st->fetch();if(!$row)throw new RuntimeException('Payout request not found.');
        $current=(string)$row['status'];
        if($decision==='approve' && $current!=='pending')throw new RuntimeException('Only pending payouts can be approved.');
        if($decision==='paid' && $current!=='approved')throw new RuntimeException('Approve the payout before marking it paid.');
        if($decision==='reject' && !in_array($current,['pending','approved'],true))throw new RuntimeException('This payout can no longer be rejected.');
        if($decision==='reject'){
            require_once dirname(__DIR__).'/api/v1/_wallet.php';
            if(ayooWalletReady($pdo)){
                $partyTable=$party==='vendor'?'vendors':'riders';$partyColumn=$party==='vendor'?'vendor_id':'rider_id';
                $walletUser=$pdo->prepare("SELECT user_id FROM $partyTable WHERE id=?");$walletUser->execute([(int)$row[$partyColumn]]);$walletUserId=(int)$walletUser->fetchColumn();
                ayooWalletInit($pdo,$walletUserId);$cents=(int)round((float)$row['amount']*100);
                ayooWalletPost($pdo,'legacy-payout-refund:'.$party.':'.$id,['user:'.$walletUserId=>$cents,'system:legacy'=>-$cents],'Legacy payout rejected · reserved balance released');
            }
        }
        $status=$decision==='approve'?'approved':($decision==='paid'?'paid':'rejected');
        $sql="UPDATE {$table} SET status=?,admin_note=?,reviewed_by=?,reviewed_at=COALESCE(reviewed_at,NOW()),paid_at=".($status==='paid'?'NOW()':'paid_at')." WHERE id=?";
        $pdo->prepare($sql)->execute([$status,$note!==''?$note:null,$adminId,$id]);
        adminAudit($pdo,$adminId,'payout.'.$status,$party.'_payout',$id,['amount'=>(float)$row['amount']]);
        $pdo->commit();
        flash('success',ucfirst($party).' payout marked '.statusLabel($status).'.');

    } elseif ($action === 'financial_adjustment') {
        $party=(string)($_POST['party_type']??'');$partyId=(int)($_POST['party_id']??0);$service=(string)($_POST['service_type']??'manual');$transactionId=(int)($_POST['transaction_id']??0);
        $type=(string)($_POST['adjustment_type']??'');$amount=postMoney('amount',0.01,10000000);$note=postText('note',500);
        if(!in_array($party,['customer','vendor','rider','platform'],true))throw new RuntimeException('Invalid adjustment party.');
        if(!in_array($service,['order','pabili','pharmacy','manual'],true))throw new RuntimeException('Invalid service type.');
        if(!in_array($type,['refund','credit','debit','fee_adjustment'],true))throw new RuntimeException('Invalid adjustment type.');
        if($party!=='platform' && $partyId<=0)throw new RuntimeException('Select a valid account.');
        if($note==='')throw new RuntimeException('Adjustment note is required.');
        $pdo->beginTransaction();
        require_once dirname(__DIR__).'/api/v1/_wallet.php';
        $walletUserId=0;
        if($party!=='platform'&&ayooWalletReady($pdo)){
            if($party==='customer')$walletUserId=$partyId;
            else{$partyTable=$party==='vendor'?'vendors':'riders';$st=$pdo->prepare("SELECT user_id FROM $partyTable WHERE id=?");$st->execute([$partyId]);$walletUserId=(int)$st->fetchColumn();}
            if($walletUserId<1)throw new RuntimeException('Wallet adjustment account not found.');
            ayooWalletInit($pdo,$walletUserId);
        }
        if($party==='customer'&&$type==='refund'){if($walletUserId<1)throw new RuntimeException('AYOO Pay must be available for customer refunds.');if($transactionId<1||!in_array($service,['order','pabili','pharmacy'],true))throw new RuntimeException('Choose the paid order for this refund.');}
        $stmt=$pdo->prepare('INSERT INTO financial_adjustments (party_type,party_id,service_type,transaction_id,adjustment_type,amount,note,created_by,livemode) VALUES (?,?,?,?,?,?,?,?,?)');
        if($party==='customer'&&$type==='refund'&&$transactionId>0&&in_array($service,['order','pabili','pharmacy'],true)){
            $refundTable=$service==='order'?'orders':($service==='pabili'?'pabili_requests':'pharmacy_requests');
            $check=$pdo->prepare("SELECT total,payment_method,payment_status,customer_id,financial_livemode FROM $refundTable WHERE id=? FOR UPDATE");$check->execute([$transactionId]);$refundOrder=$check->fetch();
            if(!$refundOrder||(int)$refundOrder['customer_id']!==$partyId)throw new RuntimeException('Refund account does not match this transaction.');
            if((int)$refundOrder['financial_livemode']!==(ayooPaymentMode()==='live'?1:0))throw new RuntimeException('Refund transaction belongs to a different payment provider mode.');
            if($refundOrder['payment_status']!=='paid')throw new RuntimeException('Only a paid transaction can be refunded.');
            $check=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM financial_adjustments WHERE party_type='customer' AND party_id=? AND service_type=? AND transaction_id=? AND adjustment_type='refund' AND livemode=?");$check->execute([$partyId,$service,$transactionId,ayooPaymentMode()==='live'?1:0]);
            $refundedCents=(int)round((float)$check->fetchColumn()*100);
            $newRefundCents=ayooWalletRefundTotal((string)$refundOrder['payment_status'],(int)round((float)$refundOrder['total']*100),$refundedCents,(int)round($amount*100));
        }
        $stmt->execute([$party,$party==='platform'?null:$partyId,$service,$transactionId>0?$transactionId:null,$type,$amount,$note,$adminId,ayooPaymentMode()==='live'?1:0]);
        $aid=(int)$pdo->lastInsertId();
        if($walletUserId>0){
            $cents=(int)round($amount*100)*(in_array($type,['debit','fee_adjustment'],true)?-1:1);
            ayooWalletPost($pdo,'financial-adjustment:'.$aid,['user:'.$walletUserId=>$cents,'system:adjustments'=>-$cents],'Admin financial adjustment · '.$note);
        }
        if($party==='customer' && $type==='refund' && $transactionId>0 && in_array($service,['order','pabili','pharmacy'],true)){
            $table=$service==='order'?'orders':($service==='pabili'?'pabili_requests':'pharmacy_requests');
            $st=$pdo->prepare("SELECT customer_id,total FROM {$table} WHERE id=? FOR UPDATE");$st->execute([$transactionId]);$tx=$st->fetch();
            if(!$tx || (int)$tx['customer_id']!==$partyId)throw new RuntimeException('Refund transaction does not match the customer.');
            if($newRefundCents>=(int)round((float)$tx['total']*100))$pdo->prepare("UPDATE {$table} SET payment_status='refunded' WHERE id=?")->execute([$transactionId]);
        }
        adminAudit($pdo,$adminId,'finance.adjustment','financial_adjustment',$aid,['party_type'=>$party,'party_id'=>$partyId,'type'=>$type,'amount'=>$amount,'service'=>$service,'transaction_id'=>$transactionId?:null]);
        $pdo->commit();flash('success',$walletUserId>0?'Financial adjustment recorded in AYOO Pay. Customer refunds are wallet credits; do not duplicate them with an external refund.':'Financial adjustment recorded. External payment refunds require the payment provider when applicable.');

    } elseif ($action === 'customer_identity_review') {
        $userId=(int)($_POST['user_id']??0);$decision=(string)($_POST['decision']??'');$note=postText('review_note',500);
        if($userId<=0||!in_array($decision,['approved','changes_requested','rejected'],true))throw new RuntimeException('Invalid identity review.');
        $st=$pdo->prepare("SELECT id_front_path,id_back_path,selfie_with_id_path FROM customer_identity_documents WHERE user_id=? LIMIT 1");$st->execute([$userId]);$docs=$st->fetch();if(!$docs)throw new RuntimeException('Customer verification submission not found.');
        if($decision==='approved'&&(!$docs['id_front_path']||!$docs['id_back_path']||!$docs['selfie_with_id_path']))throw new RuntimeException('All three verification photos are required before approval.');
        if(in_array($decision,['changes_requested','rejected'],true)&&$note==='')throw new RuntimeException('Enter a clear reason so the customer knows what to replace.');
        $pdo->prepare('UPDATE customer_identity_documents SET verification_status=?,reviewed_by=?,reviewed_at=NOW(),review_note=? WHERE user_id=?')->execute([$decision,$adminId,$note!==''?$note:null,$userId]);
        adminAudit($pdo,$adminId,'customer.identity_'.$decision,'customer_identity',$userId,['note'=>$note]);$identityMessage=match($decision){'approved'=>'Customer verified. COD is now enabled for eligible delivery addresses.','changes_requested'=>'Changes requested. The customer can replace and resubmit the required photos.',default=>'Verification rejected.'};flash('success',$identityMessage);

    } elseif ($action === 'user_status') {
        $userId=(int)($_POST['user_id']??0);$status=(string)($_POST['status']??'');
        if($userId<=0||!in_array($status,['pending','active','suspended'],true))throw new RuntimeException('Invalid user update.');
        $check=$pdo->prepare('SELECT role FROM users WHERE id=? LIMIT 1');$check->execute([$userId]);$targetRole=(string)($check->fetchColumn()?:'');
        $needed=match($targetRole){'customer'=>'customers.manage','vendor'=>'vendors.manage','rider'=>'riders.manage',default=>''};
        if($needed===''||!adminHasPermission($needed,$admin))throw new RuntimeException('Your office account does not have permission to change this account.');
        if($status==='active'&&in_array($targetRole,['vendor','rider'],true)){$review=$pdo->prepare('SELECT status FROM partner_applications WHERE user_id=? AND partner_type=? LIMIT 1');$review->execute([$userId,$targetRole]);$reviewStatus=$review->fetchColumn();if($reviewStatus!==false&&(string)$reviewStatus!=='approved')throw new RuntimeException('Approve this application from its department review before activating the account.');}
        $stmt=$pdo->prepare("UPDATE users SET status=? WHERE id=? AND role<>'admin'");$stmt->execute([$status,$userId]);
        if($stmt->rowCount()===0)throw new RuntimeException('User not found or protected admin account.');
        if($status==='suspended'){$pdo->prepare("UPDATE riders SET online_status='offline' WHERE user_id=?")->execute([$userId]);$pdo->prepare('UPDATE vendors SET is_open=0 WHERE user_id=?')->execute([$userId]);}
        adminAudit($pdo,$adminId,'user.status','user',$userId,['status'=>$status]);flash('success','User status updated to '.statusLabel($status).'.');

    } elseif ($action === 'partner_application') {
        $applicationId=(int)($_POST['application_id']??0);$decision=(string)($_POST['decision']??'');$reviewNote=postText('review_note',500);
        if($applicationId<=0||!in_array($decision,['approve','request_changes','reject'],true))throw new RuntimeException('Invalid application decision.');
        if(in_array($decision,['request_changes','reject'],true)&&$reviewNote==='')throw new RuntimeException('Enter a clear review reason before requesting changes or rejecting.');
        $pdo->beginTransaction();$stmt=$pdo->prepare("SELECT pa.id,pa.user_id,pa.partner_type,pa.status,u.name FROM partner_applications pa JOIN users u ON u.id=pa.user_id WHERE pa.id=? FOR UPDATE");$stmt->execute([$applicationId]);$application=$stmt->fetch();if(!$application)throw new RuntimeException('Partner application not found.');
        $departmentPermission=$application['partner_type']==='vendor'?'vendors.manage':'riders.manage';
        if(!adminHasPermission($departmentPermission,$admin))throw new RuntimeException('Your office account cannot review this department.');
        if($decision==='approve'&&$application['partner_type']==='rider'){
            $verify=$pdo->prepare('SELECT r.vehicle_type,d.profile_image,d.license_front_image,d.license_back_image,d.license_selfie_image,d.motor_front_image,d.motor_back_image,d.motor_side_image FROM riders r LEFT JOIN rider_verification_documents d ON d.user_id=r.user_id WHERE r.user_id=? LIMIT 1');$verify->execute([(int)$application['user_id']]);$docs=$verify->fetch(PDO::FETCH_ASSOC);
            if($docs&&strtolower((string)$docs['vehicle_type'])==='bicycle')foreach(['profile_image','license_front_image','license_back_image','license_selfie_image','motor_front_image','motor_back_image','motor_side_image'] as $key)if(empty($docs[$key]))throw new RuntimeException('Complete bicycle ID and vehicle photo review before approval.');
        }
        $appStatus=match($decision){'approve'=>'approved','request_changes'=>'changes_requested',default=>'rejected'};$userStatus=$decision==='approve'?'active':'pending';
        $pdo->prepare('UPDATE partner_applications SET status=?,review_note=?,reviewed_at=NOW(),reviewed_by=? WHERE id=?')->execute([$appStatus,$reviewNote!==''?$reviewNote:null,$adminId,$applicationId]);
        $pdo->prepare("UPDATE users SET status=? WHERE id=? AND role IN ('vendor','rider')")->execute([$userStatus,(int)$application['user_id']]);
        if($decision==='approve'&&$application['partner_type']==='vendor')$pdo->prepare('UPDATE vendors SET is_open=0 WHERE user_id=?')->execute([(int)$application['user_id']]);
        if($application['partner_type']==='rider'){
            $pdo->prepare("UPDATE riders SET online_status='offline' WHERE user_id=?")->execute([(int)$application['user_id']]);
            if($decision==='approve'){
                $riderIdStmt=$pdo->prepare('SELECT id FROM riders WHERE user_id=? LIMIT 1');$riderIdStmt->execute([(int)$application['user_id']]);$approvedRiderId=(int)($riderIdStmt->fetchColumn()?:0);
                if($approvedRiderId>0 && $pdo->query("SHOW TABLES LIKE 'ayoo_phase5_rider_cod_accounts'")->fetchColumn()){
                    ayooP5ApproveCodAccount($pdo,$approvedRiderId);
                }
            }
        }
        adminAudit($pdo,$adminId,'partner.'.$appStatus,'partner_application',$applicationId,['partner_type'=>$application['partner_type'],'review_note'=>$reviewNote]);$pdo->commit();$partnerMessage=match($decision){'approve'=>'approved.','request_changes'=>'sent back for changes.','reject'=>'rejected.'};flash('success',ucfirst((string)$application['partner_type']).' application '.$partnerMessage);

    } elseif ($action === 'p5_remittance_review') {
        if(!ayooP5Enabled())throw new RuntimeException('Phase 5 remittance review is TEST-only.');
        $id=(int)($_POST['remittance_id']??0);$decision=(string)($_POST['decision']??'');$note=postText('admin_note',500);
        if($id<1 || !in_array($decision,['confirm','reject'],true))throw new RuntimeException('Invalid remittance review request.');
        if($decision==='confirm' && $note==='')throw new RuntimeException('Describe verified receipt of funds before confirmation.');
        $pdo->beginTransaction();try{ayooP5Review($pdo,$id,$adminId,$decision==='confirm',$note);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        // Follow-up is separate from the immutable, already verified deposit:
        // a settlement error must never reverse money actually received by AYOO.
        if($decision==='confirm'){
            require_once dirname(__DIR__).'/api/v1/_smart_pabili_rider_cash.php';
            ayooSpCashAfterVerifiedCodRemittance($pdo,$id);
            require_once dirname(__DIR__).'/api/v1/_smart_pabili_cod_readiness.php';
            ayooSpV3AfterFundedCodRemittance($pdo,$id);
        }
        flash('success',$decision==='confirm'?'Receipt verified and remittance allocated oldest due first.':'Remittance rejected; debt unchanged.');
    } elseif ($action === 'p5_cod_account') {
        if(!ayooP5Enabled())throw new RuntimeException('TEST-only COD administration.');
        $rid=(int)($_POST['rider_id']??0);if($rid<1)throw new RuntimeException('Invalid rider.');
        $limit=trim((string)($_POST['limit_override']??''));if($limit!==''){$validated=ayooP5Money($limit);$limit=ayooP5Php($validated);}
        $restrict=isset($_POST['manual_restricted'])?1:0;$reason=postText('restriction_reason',255);
        if($restrict && $reason==='')throw new RuntimeException('Restriction requires a reason.');
        $pdo->beginTransaction();try{
            ayooP5LockAccount($pdo,$rid);
            $pdo->prepare('UPDATE ayoo_phase5_rider_cod_accounts SET limit_override=?,manual_restricted=?,restriction_reason=?,restricted_by=?,restricted_at_utc=UTC_TIMESTAMP(6) WHERE rider_id=?')
                ->execute([$limit===''?null:$limit,$restrict,$restrict?$reason:null,$adminId,$rid]);
            ayooP5Audit($pdo,$rid,'cod.account.updated',null,null,'admin',$adminId,['limit_override'=>$limit,'restricted'=>$restrict,'reason'=>$reason]);
            $pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        flash('success','Rider COD limit and restriction saved.');
    } elseif ($action === 'p5_cod_incident') {
        if(!ayooP5Enabled())throw new RuntimeException('TEST-only incident management.');
        $rid=(int)($_POST['rider_id']??0);$orderId=(int)($_POST['order_id']??0);$kind=(string)($_POST['incident_type']??'other');$reason=postText('reason',1000);
        if($rid<1||$reason===''||!in_array($kind,['missing_goods','failed_cod','fake_delivery','missing_cash','dispute','other'],true))throw new RuntimeException('Invalid incident.');
        $pdo->beginTransaction();try{
            ayooP5LockAccount($pdo,$rid);$oid=null;
            if($orderId>0){$q=$pdo->prepare('SELECT id,state FROM ayoo_phase5_cod_obligations WHERE service=\'order\' AND service_id=? AND rider_id=? FOR UPDATE');$q->execute([$orderId,$rid]);$o=$q->fetch(PDO::FETCH_ASSOC);if(!$o)throw new RuntimeException('Rider COD obligation not found.');$oid=(int)$o['id'];if($o['state']!=='settled')$pdo->prepare('UPDATE ayoo_phase5_cod_obligations SET state=\'investigation\' WHERE id=?')->execute([$oid]);}
            $pdo->prepare('INSERT INTO ayoo_phase5_cod_incidents(rider_id,obligation_id,incident_type,reason,recorded_by) VALUES(?,?,?,?,?)')->execute([$rid,$oid,$kind,$reason,$adminId]);
            ayooP5Audit($pdo,$rid,'cod.incident.opened',$oid,null,'admin',$adminId,['type'=>$kind,'reason'=>$reason]);$pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        flash('success','COD incident recorded; unresolved liability preserved.');
    } elseif ($action === 'p5_cod_incident_resolve') {
        if(!ayooP5Enabled())throw new RuntimeException('TEST-only incident review.');
        $incidentId=(int)($_POST['incident_id']??0);$note=postText('resolution_note',1000);
        if($incidentId<1||strlen($note)<10)throw new RuntimeException('A detailed incident resolution note is required.');
        $lookup=$pdo->prepare('SELECT rider_id FROM ayoo_phase5_cod_incidents WHERE id=?');$lookup->execute([$incidentId]);$rid=(int)$lookup->fetchColumn();
        if($rid<1)throw new RuntimeException('Incident not found.');
        $pdo->beginTransaction();try{
            ayooP5LockAccount($pdo,$rid);
            $q=$pdo->prepare('SELECT * FROM ayoo_phase5_cod_incidents WHERE id=? FOR UPDATE');$q->execute([$incidentId]);$incident=$q->fetch(PDO::FETCH_ASSOC);
            if(!$incident||$incident['status']==='resolved')throw new RuntimeException('Incident was already resolved.');
            $pdo->prepare("UPDATE ayoo_phase5_cod_incidents SET status='resolved',resolved_at_utc=UTC_TIMESTAMP(6) WHERE id=? AND status IN ('open','investigating')")->execute([$incidentId]);
            ayooP5Audit($pdo,$rid,'cod.incident.resolved',$incident['obligation_id']===null?null:(int)$incident['obligation_id'],null,'admin',$adminId,['incident_id'=>$incidentId,'reason'=>$note,'cod_liability_written_off'=>false]);
            $pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        flash('success','Incident marked resolved without changing outstanding COD liability.');
    } elseif ($action === 'rider_remittance') {
        if(ayooP5Enabled())throw new RuntimeException('Legacy COD approval is disabled in Phase 5 TEST. Use verified Phase 5 remittance reconciliation.');
        $remittanceId=(int)($_POST['remittance_id']??0);$decision=(string)($_POST['decision']??'');$adminNote=postText('admin_note',255);
        if($remittanceId<=0||!in_array($decision,['confirm','reject'],true))throw new RuntimeException('Invalid remittance decision.');
        $status=$decision==='confirm'?'confirmed':'rejected';$stmt=$pdo->prepare("UPDATE rider_cod_remittances SET status=?,admin_note=?,reviewed_at=NOW(),reviewed_by=? WHERE id=? AND status='pending'");$stmt->execute([$status,$adminNote!==''?$adminNote:null,$adminId,$remittanceId]);if($stmt->rowCount()!==1)throw new RuntimeException('Remittance is already reviewed or missing.');
        adminAudit($pdo,$adminId,'cod_remittance.'.$status,'rider_cod_remittance',$remittanceId);flash('success',$decision==='confirm'?'COD remittance confirmed.':'COD remittance rejected.');

    } elseif ($action === 'social_report') {
        $reportId=(int)($_POST['report_id']??0);$decision=(string)($_POST['decision']??'');if($reportId<=0||!in_array($decision,['hide','dismiss'],true))throw new RuntimeException('Invalid social report action.');
        $st=$pdo->prepare("SELECT * FROM social_reports WHERE id=? AND status='open' LIMIT 1");$st->execute([$reportId]);$r=$st->fetch();if(!$r)throw new RuntimeException('Social report is already reviewed or missing.');
        if($decision==='hide'){if($r['target_type']==='post'&&!empty($r['post_id']))$pdo->prepare("UPDATE social_posts SET status='hidden' WHERE id=?")->execute([(int)$r['post_id']]);if($r['target_type']==='comment'&&!empty($r['comment_id']))$pdo->prepare("UPDATE social_comments SET status='hidden' WHERE id=?")->execute([(int)$r['comment_id']]);}
        $pdo->prepare("UPDATE social_reports SET status=?,reviewed_at=NOW(),reviewed_by=? WHERE id=?")->execute([$decision==='hide'?'reviewed':'dismissed',$adminId,$reportId]);adminAudit($pdo,$adminId,'social_report.'.$decision,'social_report',$reportId);flash('success',$decision==='hide'?'Reported content hidden.':'Report dismissed.');

    } elseif ($action === 'social_post_status') {
        $postId=(int)($_POST['post_id']??0);$status=(string)($_POST['status']??'');if($postId<=0||!in_array($status,['published','hidden','deleted'],true))throw new RuntimeException('Invalid social post update.');
        $pdo->prepare('UPDATE social_posts SET status=? WHERE id=?')->execute([$status,$postId]);if($status!=='published')$pdo->prepare("UPDATE social_reports SET status='reviewed',reviewed_at=NOW(),reviewed_by=? WHERE post_id=? AND status='open'")->execute([$adminId,$postId]);adminAudit($pdo,$adminId,'social_post.status','social_post',$postId,['status'=>$status]);flash('success','Social post updated to '.statusLabel($status).'.');

    } elseif ($action === 'vendor_public_visibility') {
        if (!ayooVendorVisibilityReady($pdo)) throw new RuntimeException('Import 01_VENDORS_VISIBILITY_MIGRATION.sql before using Show / Hide.');
        $vendorId=(int)($_POST['vendor_id']??0);
        $value=(string)($_POST['is_publicly_visible']??'');
        $expected=(string)($_POST['expected_visibility']??'');
        if($vendorId<1||!in_array($value,['0','1'],true)||!in_array($expected,['0','1'],true)||$value===$expected) throw new RuntimeException('Invalid vendor visibility change.');
        $pdo->beginTransaction();
        $lock=$pdo->prepare('SELECT id,is_publicly_visible FROM vendors WHERE id=? FOR UPDATE');$lock->execute([$vendorId]);$current=$lock->fetch(PDO::FETCH_ASSOC);
        if(!$current)throw new RuntimeException('Vendor not found.');
        if((int)$current['is_publicly_visible']!==(int)$expected)throw new RuntimeException('Store visibility changed in another admin session. Refresh and retry.');
        $pdo->prepare('UPDATE vendors SET is_publicly_visible=? WHERE id=?')->execute([(int)$value,$vendorId]);
        adminAudit($pdo,$adminId,'vendor.public_visibility','vendor',$vendorId,['before'=>(int)$expected,'after'=>(int)$value]);
        $pdo->commit();
        flash('success',$value==='1'?'Store shown on AYOO. Usual approval and operating rules still apply.':'Store hidden from customer web/app and operations store pins. Existing orders remain available.');
    } elseif ($action === 'vendor_open') {
        $vendorId=(int)($_POST['vendor_id']??0);$isOpen=(int)($_POST['is_open']??0)===1?1:0;if($vendorId<=0)throw new RuntimeException('Invalid vendor.');$pdo->prepare('UPDATE vendors SET is_open=? WHERE id=?')->execute([$isOpen,$vendorId]);adminAudit($pdo,$adminId,'vendor.store_status','vendor',$vendorId,['is_open'=>$isOpen]);flash('success',$isOpen?'Vendor store opened.':'Vendor store closed.');

    } elseif ($action === 'product_available') {
        $productId=(int)($_POST['product_id']??0);$available=(int)($_POST['is_available']??0)===1?1:0;if($productId<=0)throw new RuntimeException('Invalid product.');
        if(ayooSoReady($pdo)){$owner=$pdo->prepare('SELECT vendor_id FROM products WHERE id=?');$owner->execute([$productId]);$ownerId=(int)$owner->fetchColumn();if(ayooSoIsMaster($pdo,$productId)||ayooSoBranchVendor($pdo,$ownerId))throw new RuntimeException('Use Store Organizer to change this shared product or branch availability.');}
        if($available&&ayooCatalogReady($pdo)){$q=$pdo->prepare('SELECT service_type,regulatory_status,product_type FROM products WHERE id=?');$q->execute([$productId]);$p=$q->fetch();if(!$p)throw new RuntimeException('Product not found.');if($p['service_type']==='pharmacy'&&$p['regulatory_status']!=='approved')throw new RuntimeException('Approve pharmacy compliance before publishing.');if($p['product_type']==='variant'){$v=$pdo->prepare("SELECT COUNT(*) FROM product_variants WHERE product_id=? AND status='active' AND (track_inventory=0 OR stock_quantity>0)");$v->execute([$productId]);if((int)$v->fetchColumn()<1)throw new RuntimeException('This product has no active in-stock variant.');}}
        if(ayooCatalogReady($pdo))$pdo->prepare("UPDATE products SET is_available=?,publication_status=?,catalog_version=catalog_version+1 WHERE id=?")->execute([$available,$available?'published':'unavailable',$productId]);else$pdo->prepare('UPDATE products SET is_available=? WHERE id=?')->execute([$available,$productId]);adminAudit($pdo,$adminId,'product.availability','product',$productId,['is_available'=>$available]);flash('success',$available?'Product marked available.':'Product marked unavailable.');

    } elseif ($action === 'product_compliance_review') {
        if(!ayooCatalogReady($pdo))throw new RuntimeException('Universal catalog database patch is not installed.');$productId=(int)($_POST['product_id']??0);$decision=(string)($_POST['decision']??'');$note=postText('review_note',255);if($productId<1||!in_array($decision,['approved','rejected'],true))throw new RuntimeException('Invalid compliance review.');
        $st=$pdo->prepare("UPDATE product_compliance pc JOIN products p ON p.id=pc.product_id SET pc.review_status=?,pc.reviewed_by=?,pc.reviewed_at=NOW(),pc.review_note=?,p.regulatory_status=?,p.is_available=IF(?='rejected',0,p.is_available),p.publication_status=IF(?='rejected','unavailable',p.publication_status),p.catalog_version=p.catalog_version+1 WHERE pc.product_id=? AND p.service_type='pharmacy'");$st->execute([$decision,$adminId,$note!==''?$note:null,$decision,$decision,$decision,$productId]);if($st->rowCount()<1)throw new RuntimeException('Pharmacy compliance record not found.');adminAudit($pdo,$adminId,'product.compliance_'.$decision,'product',$productId,['note'=>$note]);flash('success','Pharmacy product compliance '.statusLabel($decision).'.');

    } elseif (in_array($action,['trash_move','trash_restore','trash_permanent','trash_empty'],true)) {
        if($action==='trash_empty'){
            if(!adminHasPermission('audit.view',$admin))throw new RuntimeException('Deleted Data access is required for this action.');
            if((string)($_POST['confirmation']??'')!=='EMPTY_TRASH')throw new RuntimeException('Empty Trash was not confirmed.');
            adminEnsureTrashTable($pdo);
            $roots=$pdo->query('SELECT root_entity_type,root_entity_id FROM deleted_data WHERE is_root=1 ORDER BY deleted_at,id')->fetchAll(PDO::FETCH_ASSOC);
            foreach(array_unique(array_column($roots,'root_entity_type')) as $rootType){$cfg=adminTrashTypeConfig((string)$rootType);if(!adminHasPermission((string)$cfg['permission'],$admin))throw new RuntimeException('Your office account cannot permanently delete all record types in Deleted Data.');}
            $deleted=0;$types=[];
            foreach($roots as $root){$rootType=(string)$root['root_entity_type'];$rootId=(int)$root['root_entity_id'];adminPermanentlyDeleteTrash($pdo,$rootType,$rootId);$deleted++;$types[$rootType]=($types[$rootType]??0)+1;}
            adminAudit($pdo,$adminId,'trash.emptied','deleted_data',null,['root_records'=>$deleted,'types'=>$types]);
            flash('success',$deleted===0?'Deleted Data is already empty.':$deleted.' deleted record group'.($deleted===1?'':'s').' permanently erased.');
        }else{
        $type=postText('entity_type',40);$id=(int)($_POST['entity_id']??0);
        if($id<1)throw new RuntimeException('Choose a valid record.');
        $cfg=adminTrashTypeConfig($type);
        if(!adminHasPermission((string)$cfg['permission'],$admin))throw new RuntimeException('Your office account cannot delete this type of record.');
        if($action!=='trash_move'&&!adminHasPermission('audit.view',$admin))throw new RuntimeException('Deleted Data access is required for this action.');
        if($action==='trash_move'){
            $label=adminMoveToTrash($pdo,$type,$id,$adminId);
            adminAudit($pdo,$adminId,'trash.moved',$type,$id,['label'=>$label]);
            flash('success',$label.' moved to Deleted Data.');
        }elseif($action==='trash_restore'){
            $label=adminRestoreTrash($pdo,$type,$id);
            adminAudit($pdo,$adminId,'trash.restored',$type,$id,['label'=>$label]);
            flash('success',$label.' restored to the system.');
        }else{
            if((string)($_POST['confirmation']??'')!=='DELETE')throw new RuntimeException('Permanent deletion was not confirmed.');
            $label=adminPermanentlyDeleteTrash($pdo,$type,$id);
            adminAudit($pdo,$adminId,'trash.permanently_deleted',$type,$id,['label'=>$label]);
            flash('success',$label.' permanently deleted.');
        }
        }

    } elseif ($action === 'staff_create') {
        if(!adminRbacReady($pdo))throw new RuntimeException('Import database/023_admin_rbac_phase1.sql first.');
        $name=postText('name',120);$email=strtolower(postText('email',190));$password=(string)($_POST['password']??'');$level=(string)($_POST['admin_level']??'staff');$title=postText('title',120);$department=postText('department',120);$roleId=(int)($_POST['role_id']??0);
        if($name===''||$email===''||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Enter a valid staff name and email address.');
        if(strlen($password)<8)throw new RuntimeException('Temporary password must be at least 8 characters.');
        if(!in_array($level,['ceo','staff'],true))$level='staff';
        if($level==='ceo'){
            if(($admin['admin_level']??'')!=='master')throw new RuntimeException('Only the Master Admin can create a CEO Administrator.');
            $roleId=(int)($pdo->query("SELECT id FROM admin_roles WHERE role_key='ceo' LIMIT 1")->fetchColumn()?:0);
            if($title==='')$title='Chief Executive Officer';if($department==='')$department='Executive Office';
        }else{
            $st=$pdo->prepare('SELECT role_key FROM admin_roles WHERE id=? LIMIT 1');$st->execute([$roleId]);$roleKey=(string)($st->fetchColumn()?:'');
            if($roleKey===''||$roleKey==='ceo')throw new RuntimeException('Choose a valid office staff role.');
            if($title==='')$title='Office Staff';if($department==='')$department='Administration';
        }
        if(!adminCanAssignRole($pdo,$admin,$roleId))throw new RuntimeException('You cannot assign a role with permissions above your own access.');
        $pdo->beginTransaction();
        $st=$pdo->prepare("INSERT INTO users (role,name,email,phone,password_hash,status) VALUES ('admin',?,?,NULL,?,'active')");$st->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT)]);$newUserId=(int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO admin_profiles (user_id,admin_level,role_id,title,department,created_by) VALUES (?,?,?,?,?,?)')->execute([$newUserId,$level,$roleId,$title,$department,$adminId]);
        adminAudit($pdo,$adminId,'staff.created','user',$newUserId,['level'=>$level,'role_id'=>$roleId,'email'=>$email,'title'=>$title,'department'=>$department]);
        $pdo->commit();flash('success',($level==='ceo'?'CEO Administrator':'Office staff').' account created successfully.');

    } elseif ($action === 'staff_update') {
        if(!adminRbacReady($pdo))throw new RuntimeException('Import database/023_admin_rbac_phase1.sql first.');
        $targetId=(int)($_POST['staff_user_id']??0);$status=(string)($_POST['status']??'');$roleId=(int)($_POST['role_id']??0);
        if($targetId<=0||!in_array($status,['active','suspended'],true))throw new RuntimeException('Invalid staff update.');
        $st=$pdo->prepare("SELECT u.id,u.name,u.status,ap.admin_level,ap.role_id FROM users u JOIN admin_profiles ap ON ap.user_id=u.id WHERE u.id=? AND u.role='admin' LIMIT 1");$st->execute([$targetId]);$target=$st->fetch(PDO::FETCH_ASSOC);if(!$target)throw new RuntimeException('Administration account not found.');
        $targetLevel=(string)$target['admin_level'];
        if($targetLevel==='master')throw new RuntimeException('The Master Admin account is protected and cannot be changed here.');
        if(($admin['admin_level']??'')!=='master'&&$targetLevel!=='staff')throw new RuntimeException('Only the Master Admin can manage CEO access.');
        if($targetId===$adminId&&$status!=='active')throw new RuntimeException('You cannot suspend your own account.');
        if($targetLevel==='ceo'){$roleId=(int)($pdo->query("SELECT id FROM admin_roles WHERE role_key='ceo' LIMIT 1")->fetchColumn()?:0);}else{
            $st=$pdo->prepare('SELECT role_key FROM admin_roles WHERE id=? LIMIT 1');$st->execute([$roleId]);$roleKey=(string)($st->fetchColumn()?:'');if($roleKey===''||$roleKey==='ceo')throw new RuntimeException('Choose a valid office staff role.');
        }
        if(!adminCanAssignRole($pdo,$admin,$roleId))throw new RuntimeException('You cannot assign a role with permissions above your own access.');
        $pdo->beginTransaction();$pdo->prepare('UPDATE admin_profiles SET role_id=? WHERE user_id=?')->execute([$roleId,$targetId]);$pdo->prepare("UPDATE users SET status=? WHERE id=? AND role='admin'")->execute([$status,$targetId]);adminAudit($pdo,$adminId,'staff.updated','user',$targetId,['status'=>$status,'role_id'=>$roleId]);$pdo->commit();flash('success','Administration account updated.');

    } elseif ($action === 'staff_reset_password') {
        if(!adminRbacReady($pdo))throw new RuntimeException('Import database/023_admin_rbac_phase1.sql first.');
        $targetId=(int)($_POST['staff_user_id']??0);$new=(string)($_POST['new_password']??'');if($targetId<=0||strlen($new)<8)throw new RuntimeException('New temporary password must be at least 8 characters.');
        $st=$pdo->prepare("SELECT ap.admin_level FROM users u JOIN admin_profiles ap ON ap.user_id=u.id WHERE u.id=? AND u.role='admin' LIMIT 1");$st->execute([$targetId]);$targetLevel=(string)($st->fetchColumn()?:'');if($targetLevel==='')throw new RuntimeException('Administration account not found.');
        if($targetLevel==='master')throw new RuntimeException('The Master Admin password can only be changed by the Master Admin from System Settings.');
        if(($admin['admin_level']??'')!=='master'&&$targetLevel!=='staff')throw new RuntimeException('Only the Master Admin can reset a CEO password.');
        $pdo->prepare("UPDATE users SET password_hash=? WHERE id=? AND role='admin'")->execute([password_hash($new,PASSWORD_DEFAULT),$targetId]);adminAudit($pdo,$adminId,'staff.password_reset','user',$targetId);flash('success','Temporary password reset successfully.');

    } elseif ($action === 'admin_password') {
        $current=(string)($_POST['current_password']??'');$new=(string)($_POST['new_password']??'');if(strlen($new)<8)throw new RuntimeException('New password must be at least 8 characters.');$stmt=$pdo->prepare("SELECT password_hash FROM users WHERE id=? AND role='admin' LIMIT 1");$stmt->execute([$adminId]);$hash=(string)($stmt->fetchColumn()?:'');if($hash===''||!password_verify($current,$hash))throw new RuntimeException('Current password is incorrect.');$pdo->prepare("UPDATE users SET password_hash=? WHERE id=? AND role='admin'")->execute([password_hash($new,PASSWORD_DEFAULT),$adminId]);session_regenerate_id(true);adminAudit($pdo,$adminId,'admin.password_changed','user',$adminId);flash('success','Admin password changed successfully.');

    } elseif ($action === 'order_status') {
        require_once dirname(__DIR__).'/api/v1/_smart_pabili.php';
        if(ayooSpIsOrder($pdo,(int)($_POST['order_id']??0)))throw new RuntimeException('Shop & Deliver status, cancellation and financial review must use Shopping Operations. Generic overrides cannot bypass shopping, receipt or COD confirmation.');
        $orderId=(int)($_POST['order_id']??0);$status=(string)($_POST['status']??'');$allowed=['pending','accepted','preparing','ready_for_pickup','rider_assigned','picked_up','on_the_way','delivered','cancelled'];if($orderId<=0||!in_array($status,$allowed,true))throw new RuntimeException('Invalid order status.');
        $pdo->beginTransaction();$st=$pdo->prepare('SELECT id,rider_id,payment_method,payment_status FROM orders WHERE id=? FOR UPDATE');$st->execute([$orderId]);$row=$st->fetch();if(!$row)throw new RuntimeException('Order not found.');if(ayooPhase4Enabled()){if($status==='picked_up')throw new RuntimeException('Vendor must confirm HANDED TO RIDER; Admin cannot bypass pickup verification.');if(!empty($row['rider_id']) && ayooPhase4HasHandover($pdo,$orderId,(int)$row['rider_id']) && !in_array($status,['picked_up','on_the_way','delivered'],true))throw new RuntimeException('Verified handover is final and cannot be reverted through this override.');if(in_array($status,['on_the_way','delivered'],true) && ($row['rider_id']===null || !ayooPhase4HasHandover($pdo,$orderId,(int)$row['rider_id'])))throw new RuntimeException('This delivery has no verified vendor handover.');}if(ayooP5Enabled() && $row['payment_method']==='cod' && in_array($status,['delivered','cancelled'],true))throw new RuntimeException('COD completion or cancellation needs the rider collection/release or investigated incident workflow; Admin cannot bypass accountability.');
        $pdo->prepare('UPDATE orders SET status=? WHERE id=?')->execute([$status,$orderId]);$pdo->prepare('INSERT INTO order_status_history (order_id,status,actor_user_id,note) VALUES (?,?,?,?)')->execute([$orderId,$status,$adminId,'Status updated by admin dashboard.']);ayooOrderStatusSystemMessage($pdo,$orderId,$status);if($status==='delivered'&&$row['payment_method']==='cod'&&$row['payment_status']==='unpaid')$pdo->prepare("UPDATE orders SET payment_status='paid' WHERE id=?")->execute([$orderId]);if(in_array($status,['delivered','cancelled'],true)&&!empty($row['rider_id']))$pdo->prepare("UPDATE riders SET online_status='online' WHERE id=?")->execute([(int)$row['rider_id']]);adminAudit($pdo,$adminId,'order.status','order',$orderId,['status'=>$status]);$pdo->commit();flash('success','Order status updated to '.statusLabel($status).'.');

    } elseif ($action === 'pabili_status') {
        $id=(int)($_POST['pabili_id']??0);$status=(string)($_POST['status']??'');$allowed=['pending','rider_assigned','arrived_at_shop','purchased','on_the_way','delivered','cancelled'];if($id<=0||!in_array($status,$allowed,true))throw new RuntimeException('Invalid Pabili status.');
        $pdo->beginTransaction();$st=$pdo->prepare('SELECT rider_id,payment_method,payment_status FROM pabili_requests WHERE id=? FOR UPDATE');$st->execute([$id]);$row=$st->fetch();if(!$row)throw new RuntimeException('Pabili request not found.');if(ayooP5Enabled() && $row['payment_method']==='cod' && in_array($status,['delivered','cancelled','rejected'],true))throw new RuntimeException('COD liability requires an authenticated rider delivery or documented incident review.');$pdo->prepare('UPDATE pabili_requests SET status=?,delivered_at=IF(?="delivered",COALESCE(delivered_at,NOW()),delivered_at) WHERE id=?')->execute([$status,$status,$id]);$pdo->prepare('INSERT INTO pabili_status_history (pabili_id,status,actor_user_id,note) VALUES (?,?,?,?)')->execute([$id,$status,$adminId,'Status updated by admin dashboard.']);if($status==='delivered'&&$row['payment_method']==='cod'&&$row['payment_status']==='unpaid')$pdo->prepare("UPDATE pabili_requests SET payment_status='paid' WHERE id=?")->execute([$id]);if(in_array($status,['delivered','cancelled'],true)&&!empty($row['rider_id']))$pdo->prepare("UPDATE riders SET online_status='online' WHERE id=?")->execute([(int)$row['rider_id']]);adminAudit($pdo,$adminId,'pabili.status','pabili',$id,['status'=>$status]);$pdo->commit();flash('success','Pabili status updated.');

    } elseif ($action === 'pharmacy_status') {
        $id=(int)($_POST['pharmacy_id']??0);$status=(string)($_POST['status']??'');$allowed=['submitted','clarification_requested','quoted','ready_for_rider','rider_assigned','arrived_at_pharmacy','picked_up','on_the_way','delivered','rejected','cancelled'];if($id<=0||!in_array($status,$allowed,true))throw new RuntimeException('Invalid pharmacy status.');
        $pdo->beginTransaction();$st=$pdo->prepare('SELECT rider_id,payment_method,payment_status FROM pharmacy_requests WHERE id=? FOR UPDATE');$st->execute([$id]);$row=$st->fetch();if(!$row)throw new RuntimeException('Pharmacy request not found.');if(ayooP5Enabled() && $row['payment_method']==='cod' && in_array($status,['delivered','cancelled','rejected'],true))throw new RuntimeException('COD liability requires an authenticated rider delivery or documented incident review.');$pdo->prepare('UPDATE pharmacy_requests SET status=?,delivered_at=IF(?="delivered",COALESCE(delivered_at,NOW()),delivered_at) WHERE id=?')->execute([$status,$status,$id]);$pdo->prepare('INSERT INTO pharmacy_request_history (pharmacy_request_id,status,actor_user_id,note) VALUES (?,?,?,?)')->execute([$id,$status,$adminId,'Status updated by admin dashboard.']);if($status==='delivered'&&$row['payment_method']==='cod'&&$row['payment_status']==='unpaid')$pdo->prepare("UPDATE pharmacy_requests SET payment_status='paid' WHERE id=?")->execute([$id]);if(in_array($status,['delivered','rejected','cancelled'],true)&&!empty($row['rider_id']))$pdo->prepare("UPDATE riders SET online_status='online' WHERE id=?")->execute([(int)$row['rider_id']]);adminAudit($pdo,$adminId,'pharmacy.status','pharmacy',$id,['status'=>$status]);$pdo->commit();flash('success','Pharmacy request status updated.');

    } else {
        throw new RuntimeException('Unknown action.');
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ((string)$e->getCode() === '23000') flash('danger','That value already exists or conflicts with an existing record.');
    else flash('danger','Database update failed: '.$e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    flash('danger', $e->getMessage() ?: 'Unable to update record.');
}
redirectBack();
