<?php
declare(strict_types=1);
require_once __DIR__.'/_stage2.php';
require_once dirname(__DIR__).'/api/v1/_smart_pabili_shopping.php';
$admin=requireAdminPermission('finance.manage');$pdo=adminDb();$actor=(int)$admin['id'];$error='';
// Central pricing uses the same settings table as the existing checkout engine.
$secureCategories=['readiness'=>'COD Readiness','fund'=>'Purchase Funds','merchants'=>'Merchant & Branch Verification','devices'=>'Rider Device Approval','policy'=>'Pilot & Payment Limits','approvals'=>'Independent Approvals','advances'=>'Rider Personal Advances','reconciliation'=>'Reconciliation','evidence'=>'Receipt & Photo Review','incidents'=>'Incidents & Recovery'];
$secureRequested=($_GET['view']??'')==='pricing'&&isset($_GET['secure']);
$secureTab=$secureRequested?(string)$_GET['secure']:'readiness';
if($secureRequested&&!isset($secureCategories[$secureTab])){http_response_code(404);exit('Finance category not found.');}
if(($_GET['view']??'')==='advanced'&&($_SERVER['REQUEST_METHOD']??'GET')==='GET'&&!isset($_GET['proof_id'])){
 $query=['view'=>'pricing','secure'=>isset($_GET['rider_id'])?'devices':'readiness'];
 if(isset($_GET['rider_id']))$query['rider_id']=(int)$_GET['rider_id'];
 header('Location: smart_pabili_v3.php?'.http_build_query($query));exit;
}
if(($_GET['view']??'')==='pricing'&&!$secureRequested&&!isset($_GET['proof_id'])){
 require_once dirname(__DIR__).'/api/v1/_pricing.php';
 require_once dirname(__DIR__).'/api/v1/_service_area.php';
 if(!adminHasPermission('settings.manage',$admin)||!in_array((string)($admin['admin_level']??''),['master','ceo'],true)){http_response_code(403);exit('Master/CEO settings permission required.');}
 $masterLegacyTab=(string)($_GET['tab']??'');
 // Read-only API capability probe. Never invokes the execute endpoint or changes financial state.
 $qrPreflight=null;
 if(($_SERVER['REQUEST_METHOD']??'')==='POST'&&($_POST['pricing_action']??'')==='qr_preflight'){
  verifyCsrf();$qrPreflight=[];
  $qr=trim((string)($_POST['probe_qr']??''));$transfer=trim((string)($_POST['probe_transfer']??''));
  try{
   if(ayooFinancialLivemode()!==1)throw new RuntimeException('Select LIVE financial mode for this read-only check.');
   if($qr!==''&&(strlen($qr)<20||strlen($qr)>4096||preg_match('/[\x00-\x1f\x7f]/',$qr)))throw new RuntimeException('Enter the complete decoded QR text, not an image URL.');
   if($transfer!==''&&!preg_match('/^tr_[A-Za-z0-9_-]{6,120}$/D',$transfer))throw new RuntimeException('Enter an existing PayMongo transfer ID beginning with tr_.');
   require_once dirname(__DIR__).'/api/v1/browser/payments/_paymongo.php';
   $cfg=ayooPaymongoSettings(true);ayooPaymongoAssertConfigured($cfg);
   $shape=static function(array $r):string {
    $resource=$r['data']??$r;
    if(is_array($resource)&&array_is_list($resource))$resource=$resource[0]??[];
    if(!is_array($resource))return 'Unexpected response structure';
    $fields=$resource['attributes']??$resource;
    if(!is_array($fields))return 'Unexpected attributes structure';
    $keys=array_filter(array_keys($fields),static fn($k)=>is_string($k)&&preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,63}$/D',$k));
    return implode(', ',array_slice(array_values($keys),0,45));
   };
   $probe=static function(string $label,callable $call)use(&$qrPreflight):void{
    try{$qrPreflight[$label]=['ok'=>true,'detail'=>$call()];}
    catch(Throwable $ex){$code=(int)$ex->getCode();$qrPreflight[$label]=['ok'=>false,'detail'=>$code>=400&&$code<=599?'Provider HTTP '.$code.' — request not verified.':'Request failed or response contract unknown.'];}
   };
   $probe('LIVE wallet access',static function()use($cfg,$shape):string{
    $r=ayooPaymongoApi('GET','/v2/wallets',null,$cfg);
    $rows=$r['data']??null;if(!is_array($rows)||!array_is_list($rows))throw new RuntimeException('Unknown wallet list shape.');
    $active=0;foreach($rows as $row){$attr=$row['attributes']??$row;if(is_array($attr)&&($attr['livemode']??null)===true&&($attr['status']??'')==='activated')$active++;}
    return 'Wallets returned: '.count($rows).'; explicitly LIVE and activated: '.$active.'. Fields: '.$shape($r);
   });
   if($qr!=='')$probe('QR dry decode',static function()use($cfg,$qr,$shape):string{
    $r=ayooPaymongoApi('POST','/v3/qr/mpm/dry/decode',['nation'=>'ph','qr_string'=>$qr],$cfg);
    return 'Decoded response received; no transfer requested. Fields: '.$shape($r);
   });
   if($transfer!=='')$probe('Existing transfer lookup',static function()use($cfg,$transfer,$shape):string{
    $r=ayooPaymongoApi('GET','/v2/transfers/'.rawurlencode($transfer),null,$cfg);
    $resource=$r['data']??$r;$attr=$resource['attributes']??[];
    if(($resource['id']??'')!==$transfer||!is_array($attr))throw new RuntimeException('Unknown transfer response shape.');
    $status=$attr['status']??null;$status=is_string($status)&&preg_match('/^[a-z_]{1,32}$/D',$status)?$status:'unknown';
    $fee=is_int($attr['fee']??null)&&$attr['fee']>=0?'PHP '.number_format($attr['fee']/100,2):'not confirmed';
    return 'Status: '.$status.'; fee: '.$fee.'; explicit LIVE: '.(($attr['livemode']??null)===true?'yes':'not confirmed').'. Fields: '.$shape($r);
   });
  }catch(Throwable $ex){$qrPreflight['Setup']=['ok'=>false,'detail'=>$ex instanceof RuntimeException&&get_class($ex)===RuntimeException&&in_array($ex->getMessage(),['Select LIVE financial mode for this read-only check.','Enter the complete decoded QR text, not an image URL.','Enter an existing PayMongo transfer ID beginning with tr_.'],true)?$ex->getMessage():'LIVE provider configuration could not be verified.'];}
 }

 if(($_SERVER['REQUEST_METHOD']??'')==='POST'&&($_POST['pricing_action']??'')==='store_payment_sources'){
  verifyCsrf();
  try{
   $new=($_POST['personal_ewallet']??'0')==='1'?'1':'0';
   if($new==='1'&&!ayooSpCashReady($pdo))throw new RuntimeException('Install the existing cash advance ledger first.');
   $pdo->beginTransaction();
   $q=$pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key='master_personal_ewallet_enabled' FOR UPDATE");$q->execute();$old=$q->fetchColumn();
   $pdo->prepare("INSERT INTO system_settings(setting_key,setting_value,setting_group,description,updated_by) VALUES('master_personal_ewallet_enabled',?,'smart_dispatch','Allow external personal e-wallet purchase declarations for rider-funded LIVE COD.',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)")->execute([$new,$actor]);
   $pdo->prepare('INSERT INTO admin_audit_logs(admin_user_id,action,entity_type,details_json,ip_address) VALUES(?,?,?,?,?)')->execute([$actor,'master_store_payment_sources.saved','system_settings',json_encode(['before'=>$old,'after'=>$new],JSON_THROW_ON_ERROR),substr((string)($_SERVER['REMOTE_ADDR']??''),0,64)]);
   $pdo->commit();header('Location: smart_pabili_v3.php?view=pricing&city='.(int)($_GET['city']??0).'#store-payment-form');exit;
  }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();$storeSourceError=$ex instanceof PDOException?'Payment source save failed.':$ex->getMessage();}
 }

 if($masterLegacyTab==='password'){header('Location: account.php');exit;}
 $masterLegacyAllowed=['commissions','delivery','smart_pabili','cod','vendor','rider','security','business-delivery','business-pabili','business-rider-pricing','business-pharmacy','business-commission','business-payout','smart-dispatch','business-system'];
 if($masterLegacyTab!==''&&!in_array($masterLegacyTab,$masterLegacyAllowed,true)){http_response_code(404);exit('Settings category not found.');}
 if($masterLegacyTab!==''&&!adminHasPermission('settings.view',$admin)){http_response_code(403);exit('Settings view permission required.');}
 $cities=[];
 if(ayooServiceCitiesTableReady($pdo)){
  $cities=$pdo->query("SELECT id,city_name,province_name,is_active,CASE WHEN boundary_geojson IS NOT NULL AND boundary_geojson<>'' THEN 1 ELSE 0 END boundary_ready FROM service_cities ORDER BY city_name")->fetchAll(PDO::FETCH_ASSOC);
 }
 $cityId=(int)($_GET['city']??0);$selected=null;
 foreach($cities as $city)if((int)$city['id']===$cityId)$selected=$city;
 if($cityId&&!$selected){http_response_code(404);exit('Service city not found.');}
 $profile=ayooMasterDeliveryProfile($pdo,$cityId?:null);
 $all=ayooSettings($pdo);
 $enabled=$cityId?($all['master_city_'.$cityId.'_enabled']??'0')==='1':true;
 $engine=ayooSettingFloat($pdo,'rider_pricing_enabled',1)>=0.5;
 $commission=ayooMasterCommissionProfile($pdo,$cityId?:null);
 $commissionActive=$commission!==null;
 $commissionOverride=$cityId&&($all['master_city_'.$cityId.'_comm_enabled']??'0')==='1';
 $commission=$commission??['vendor'=>5.0,'smart'=>5.0,'partner'=>3.0,'rider'=>0.0];
 $commissionFields=['vendor'=>'Vendor Partner — deducted from merchandise sales','smart'=>'Smart Pabili — customer service fee on estimated items','partner'=>'Pabili Partner — customer service fee on estimated items','rider'=>'Rider — deducted from base + distance earnings'];
 require_once dirname(__DIR__).'/api/v1/_smart_dispatch.php';
 $vehicle=ayooMasterVehicleCoverage($pdo,$cityId?:null);
 $vehicleActive=$vehicle!==null;
 $vehicleOverride=$cityId&&($all['master_city_'.$cityId.'_vehicle_enabled']??'0')==='1';
 $vehicle=$vehicle??['bicycle_pickup_km'=>3,'bicycle_delivery_km'=>3,'bicycle_total_km'=>5,'motorcycle_pickup_km'=>5,'motorcycle_delivery_km'=>7,'motorcycle_total_km'=>12];
 $fare=ayooMasterVehicleFareProfile($pdo,$cityId?:null);
 $fareActive=$fare!==null;$fareOverride=$cityId&&($all['master_city_'.$cityId.'_fare_enabled']??'0')==='1';
 $fare=$fare??['bicycle_base'=>min(25,max(0,$profile['customer_base']-$profile['cost_reserve']-$profile['minimum_margin'])),'bicycle_per_km'=>min(8,$profile['per_km']),'motorcycle_base'=>min(32,max(0,$profile['customer_base']-$profile['cost_reserve']-$profile['minimum_margin'])),'motorcycle_per_km'=>$profile['per_km']];
 $incentive=ayooMasterIncentiveProfile($pdo,$cityId?:null);
 $incentiveActive=$incentive!==null;
 $incentiveOverride=$cityId&&($all['master_city_'.$cityId.'_incentive_enabled']??'0')==='1';
 $incentive=$incentive??['included_pickup_km'=>1,'pickup_per_km'=>5,'shopping_base'=>5,'max_bonus'=>10];
 $incentiveFields=['included_pickup_km'=>['Included pickup distance',10,'km'],'pickup_per_km'=>['Extra pickup pay per km',50,'PHP'],'shopping_base'=>['Shopping bonus',100,'PHP'],'max_bonus'=>['Maximum total bonus per order',100,'PHP']];
 $error='';
 if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&($_POST['pricing_action']??'')==='incentive'){
  verifyCsrf();
  try{
   $inherit=$cityId&&($_POST['inherit_incentive']??'')==='1';$disable=!$cityId&&($_POST['disable_incentive']??'')==='1';
   $prefix=$cityId?'master_city_'.$cityId.'_incentive_':'master_global_incentive_';
   $values=[$prefix.'enabled'=>($inherit||$disable)?'0':'1'];
   if(!$inherit&&!$disable){
    if(!$engine||!ayooSmartDispatchReady($pdo)||!ayooSpV3Ready($pdo))throw new RuntimeException('Official road pricing and secure Smart Pabili dispatch are required.');
    if($cityId&&(!(int)$selected['is_active']||!(int)$selected['boundary_ready']))throw new RuntimeException('Activate this city and configure its boundary first.');
    if(!$profile['guard'])throw new RuntimeException('Save delivery pricing and reserve settings first.');
    foreach($incentiveFields as $key=>[$label,$max,$unit]){
     $raw=$_POST[$key]??null;
     if(!is_scalar($raw)||!is_numeric($raw)||!is_finite((float)$raw)||(float)$raw<0||(float)$raw>$max)throw new RuntimeException('Invalid incentive: '.$label);
     $values[$prefix.$key]=(string)round((float)$raw,2);
    }
   }
   $pdo->beginTransaction();$old=[];$get=$pdo->prepare('SELECT setting_value FROM system_settings WHERE setting_key=? FOR UPDATE');
   $put=$pdo->prepare("INSERT INTO system_settings(setting_key,setting_value,setting_group,description,updated_by) VALUES(?,?,'smart_dispatch','Master funded incentive.',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)");
   ksort($values);foreach($values as $key=>$value){$get->execute([$key]);$old[$key]=$get->fetchColumn();$put->execute([$key,$value,$actor]);}
   $pdo->prepare('INSERT INTO admin_audit_logs(admin_user_id,action,entity_type,details_json,ip_address) VALUES(?,?,?,?,?)')->execute([$actor,'master_incentive.saved','system_settings',json_encode(['city_id'=>$cityId,'livemode'=>ayooFinancialLivemode(),'before'=>$old,'after'=>$values],JSON_THROW_ON_ERROR),substr((string)($_SERVER['REMOTE_ADDR']??''),0,64)]);
   $pdo->commit();header('Location: smart_pabili_v3.php?view=pricing&city='.$cityId.'&incentive_saved=1');exit;
  }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();$error=$ex instanceof PDOException?'Incentive save failed; no changes committed.':$ex->getMessage();}
 }
 if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&($_POST['pricing_action']??'')==='fare'){
  verifyCsrf();
  try{
   $inherit=$cityId&&($_POST['inherit_fare']??'')==='1';$disable=!$cityId&&($_POST['disable_fare']??'')==='1';
   $prefix=$cityId?'master_city_'.$cityId.'_fare_':'master_global_fare_';
   $values=[$prefix.'enabled'=>($inherit||$disable)?'0':'1'];
   if(!$inherit&&!$disable){
    if(!$engine||!ayooSmartDispatchReady($pdo)||!ayooSpV3Ready($pdo))throw new RuntimeException('Official road pricing and secure Smart Pabili dispatch are required.');
    if($cityId&&(!(int)$selected['is_active']||!(int)$selected['boundary_ready']))throw new RuntimeException('Activate this city and configure its boundary first.');
    $candidate=[];
    foreach(['bicycle','motorcycle'] as $type)foreach(['base','per_km'] as $leg){
     $key=$type.'_'.$leg;$raw=$_POST[$key]??null;
     if(!is_scalar($raw)||!is_numeric($raw)||!is_finite((float)$raw)||(float)$raw<0||(float)$raw>200)throw new RuntimeException('Invalid vehicle fare.');
     $candidate[$key]=round((float)$raw,2);$values[$prefix.$key]=(string)$candidate[$key];
    }
    if(!ayooMasterVehicleFareAffordable($candidate,$profile))throw new RuntimeException('Each vehicle base must fit the customer base less the reserve and minimum margin; per-km pay cannot exceed the customer per-km rate.');
   }
   $pdo->beginTransaction();
   $old=[];$get=$pdo->prepare('SELECT setting_value FROM system_settings WHERE setting_key=? FOR UPDATE');
   $put=$pdo->prepare("INSERT INTO system_settings(setting_key,setting_value,setting_group,description,updated_by) VALUES(?,?,'smart_dispatch','Master vehicle fare.',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)");
   ksort($values);foreach($values as $key=>$value){$get->execute([$key]);$old[$key]=$get->fetchColumn();$put->execute([$key,$value,$actor]);}
   $pdo->prepare('INSERT INTO admin_audit_logs(admin_user_id,action,entity_type,details_json,ip_address) VALUES(?,?,?,?,?)')->execute([$actor,'master_vehicle_fare.saved','system_settings',json_encode(['city_id'=>$cityId,'livemode'=>ayooFinancialLivemode(),'before'=>$old,'after'=>$values],JSON_THROW_ON_ERROR),substr((string)($_SERVER['REMOTE_ADDR']??''),0,64)]);
   $pdo->commit();header('Location: smart_pabili_v3.php?view=pricing&city='.$cityId.'&fare_saved=1');exit;
  }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();$error=$ex instanceof PDOException?'Vehicle fare save failed; no changes committed.':$ex->getMessage();}
 }
 if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&($_POST['pricing_action']??'')==='vehicle'){
  verifyCsrf();
  try{
   $inherit=$cityId&&($_POST['inherit_vehicle']??'')==='1';
   $disable=!$cityId&&($_POST['disable_vehicle']??'')==='1';
   $prefix=$cityId?'master_city_'.$cityId.'_vehicle_':'master_global_vehicle_';
   $values=[$prefix.'enabled'=>($inherit||$disable)?'0':'1'];
   if(!$inherit&&!$disable){
    if(!ayooSmartDispatchReady($pdo))throw new RuntimeException('Install existing Smart Dispatch migration first.');
    if($cityId&&(!(int)$selected['is_active']||!(int)$selected['boundary_ready']))throw new RuntimeException('Activate this city and configure its boundary first.');
    foreach(['bicycle','motorcycle'] as $type){
     $limits=[];
     foreach(['pickup','delivery','total'] as $leg){
      $key=$type.'_'.$leg.'_km';$raw=$_POST[$key]??null;
      if(!is_scalar($raw)||!is_numeric($raw)||!is_finite((float)$raw)||(float)$raw<0.5||(float)$raw>50)throw new RuntimeException('Distance must be between 0.5 and 50 km.');
      $limits[$leg]=round((float)$raw,2);$values[$prefix.$key]=(string)$limits[$leg];
     }
     if($limits['total']<max($limits['pickup'],$limits['delivery']))throw new RuntimeException('Total distance must be at least the larger of pickup and delivery distance.');
    }
   }
   $pdo->beginTransaction();
   $old=[];$get=$pdo->prepare('SELECT setting_value FROM system_settings WHERE setting_key=? FOR UPDATE');
   $put=$pdo->prepare("INSERT INTO system_settings(setting_key,setting_value,setting_group,description,updated_by) VALUES(?,?,'smart_dispatch','Master vehicle coverage.',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)");
   ksort($values);
   foreach($values as $key=>$value){$get->execute([$key]);$old[$key]=$get->fetchColumn();$put->execute([$key,$value,$actor]);}
   $pdo->prepare('INSERT INTO admin_audit_logs(admin_user_id,action,entity_type,details_json,ip_address) VALUES(?,?,?,?,?)')->execute([$actor,'master_vehicle.saved','system_settings',json_encode(['city_id'=>$cityId,'livemode'=>ayooFinancialLivemode(),'before'=>$old,'after'=>$values],JSON_THROW_ON_ERROR),substr((string)($_SERVER['REMOTE_ADDR']??''),0,64)]);
   $pdo->commit();
   header('Location: smart_pabili_v3.php?view=pricing&city='.$cityId.'&vehicle_saved=1');exit;
  }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();$error=$ex instanceof PDOException?'Vehicle settings save failed; no changes committed.':$ex->getMessage();}
 }
 if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&($_POST['pricing_action']??'')==='commission'){
  verifyCsrf();
  try{
   $inherit=$cityId&&($_POST['inherit_commission']??'')==='1';
   $disable=!$cityId&&($_POST['disable_commission']??'')==='1';
   $prefix=$cityId?'master_city_'.$cityId.'_comm_':'master_global_comm_';
   $values=[$prefix.'enabled'=>($inherit||$disable)?'0':'1'];
   if(!$inherit&&!$disable){
    if(!$engine)throw new RuntimeException('Enable official road-distance pricing first.');
    if($cityId&&(!(int)$selected['is_active']||!(int)$selected['boundary_ready']))throw new RuntimeException('Activate this city and configure its boundary first.');
    foreach($commissionFields as $key=>$label){
     $raw=$_POST['commission_'.$key]??null;
     if(!is_scalar($raw)||!is_numeric($raw)||!is_finite((float)$raw)||(float)$raw<0||(float)$raw>50)throw new RuntimeException('Commission must be between 0 and 50 percent.');
     $values[$prefix.$key]=(string)round((float)$raw,2);
    }
   }
   $pdo->beginTransaction();
   $old=[];$get=$pdo->prepare('SELECT setting_value FROM system_settings WHERE setting_key=? FOR UPDATE');
   $put=$pdo->prepare("INSERT INTO system_settings(setting_key,setting_value,setting_group,description,updated_by) VALUES(?,?,'smart_dispatch','Master commission pricing.',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)");
   ksort($values);
   foreach($values as $key=>$value){$get->execute([$key]);$old[$key]=$get->fetchColumn();$put->execute([$key,$value,$actor]);}
   $pdo->prepare('INSERT INTO admin_audit_logs(admin_user_id,action,entity_type,details_json,ip_address) VALUES(?,?,?,?,?)')->execute([$actor,'master_commission.saved','system_settings',json_encode(['city_id'=>$cityId,'livemode'=>ayooFinancialLivemode(),'before'=>$old,'after'=>$values],JSON_THROW_ON_ERROR),substr((string)($_SERVER['REMOTE_ADDR']??''),0,64)]);
   $pdo->commit();
   header('Location: smart_pabili_v3.php?view=pricing&city='.$cityId.'&commission_saved=1');exit;
  }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();$error=$ex instanceof PDOException?'Commission save failed; no rates changed.':$ex->getMessage();}
 }
 $fields=['customer_base'=>['Customer delivery base fee',0,200,1],'rider_base'=>['Rider base earnings',0,200,1],'per_km'=>['Additional fee per road km (customer and rider)',0,50,1],'included_km'=>['Included delivery distance (km)',0,10,0.1],'cost_reserve'=>['Estimated costs reserve per order',0,50,1],'minimum_margin'=>['Minimum delivery margin after reserve',0,30,1]];
 if($masterLegacyTab===''&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&!in_array(($_POST['pricing_action']??''),['commission','vehicle','fare','incentive','store_payment_sources','qr_preflight'],true)){
  verifyCsrf();
  try{
   if(!$engine)throw new RuntimeException('Official road-distance pricing is disabled. Enable it through existing settings first.');
   $inherit=$cityId&&($_POST['inherit']??'')==='1';
   $candidate=[];
   if(!$inherit){
    if($cityId&&(!(int)$selected['is_active']||!(int)$selected['boundary_ready']))throw new RuntimeException('Activate this city and configure its boundary first.');
    foreach($fields as $key=>[$label,$min,$max,$step]){
     $raw=$_POST[$key]??null;
     if(!is_scalar($raw)||!is_numeric($raw)||!is_finite((float)$raw)||(float)$raw<$min||(float)$raw>$max)throw new RuntimeException('Invalid value: '.$label);
     $candidate[$key]=round((float)$raw,2);
    }
    $distanceMode=(string)($_POST['distance_mode']??'started');
    if(!in_array($distanceMode,['started','proportional'],true))throw new RuntimeException('Invalid distance billing mode.');
    if(!ayooMasterDeliverySpreadValid($candidate))throw new RuntimeException('Customer base must cover rider base, estimated costs reserve and minimum margin. No subsidy allowed in this delivery fare configuration.');
   }
   $prefix=$cityId?'master_city_'.$cityId.'_':'master_global_';
   $values=[];
   if($cityId)$values[$prefix.'enabled']=$inherit?'0':'1';
   if(!$inherit){
    foreach(['customer_base','rider_base','per_km'] as $key)$values[$cityId?$prefix.$key:(['customer_base'=>'rider_pricing_customer_base','rider_base'=>'rider_pricing_rider_base','per_km'=>'rider_pricing_per_started_km'][$key])]=(string)$candidate[$key];
    foreach(['cost_reserve','minimum_margin','included_km'] as $key)$values[$prefix.$key]=(string)$candidate[$key];
    $values[$prefix.'distance_mode']=$distanceMode;
    $values[$prefix.'guard']='1';
   }
   $pdo->beginTransaction();
   $old=[];$get=$pdo->prepare('SELECT setting_value FROM system_settings WHERE setting_key=? FOR UPDATE');
   $put=$pdo->prepare("INSERT INTO system_settings(setting_key,setting_value,setting_group,description,updated_by) VALUES(?,?,'smart_dispatch','Master delivery pricing.',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)");
   ksort($values);
   foreach($values as $key=>$value){$get->execute([$key]);$old[$key]=$get->fetchColumn();$put->execute([$key,$value,$actor]);}
   $pdo->prepare('INSERT INTO admin_audit_logs(admin_user_id,action,entity_type,details_json,ip_address) VALUES(?,?,?,?,?)')->execute([$actor,'master_pricing.saved','system_settings',json_encode(['city_id'=>$cityId,'livemode'=>ayooFinancialLivemode(),'before'=>$old,'after'=>$values],JSON_THROW_ON_ERROR),substr((string)($_SERVER['REMOTE_ADDR']??''),0,64)]);
   $pdo->commit();
   header('Location: smart_pabili_v3.php?view=pricing&city='.$cityId.'&saved=1');exit;
  }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();$error=$ex instanceof PDOException?'Save failed; no rates changed.':$ex->getMessage();}
 }
 // API bootstrap defaults to JSON; this authenticated admin response is HTML.
 header('Content-Type: text/html; charset=utf-8',true);
 header('Cache-Control: no-store, private',true);
 require_once __DIR__.'/_sidebar.php';
 $masterNonce=base64_encode(random_bytes(18));
 header("Content-Security-Policy: default-src 'none'; script-src 'self' 'nonce-".$masterNonce."'; style-src 'self' 'nonce-".$masterNonce."' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",true);
 ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AYOO Master Settings</title><link rel="stylesheet" href="assets/admin.css?v=28"><link rel="stylesheet" href="assets/settings-help.css?v=1"><style nonce="<?=e($masterNonce)?>">

 .mp{max-width:1440px;margin:0 auto 24px;min-width:0;font:14px/1.5 system-ui,sans-serif;color:#202638;--mp-accent:#8b269e;--mp-border:#e5e7ec}
 .mp a{color:var(--mp-accent)}.mp h2{font-size:17px;line-height:1.35;margin:0 0 8px}.mp h3{font-size:14px;color:#303849;margin:0 0 10px}.mp p{color:#687184;margin:0 0 12px}.mp .mp-summary{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:16px}.mp .mp-summary p{margin:0}.mp .mp-mode{font-size:11px;font-weight:700;letter-spacing:.04em;border:1px solid var(--mp-border);background:white;padding:4px 8px;border-radius:5px;color:#455066}.mp .mp-city{background:#fff;border:1px solid var(--mp-border);border-radius:10px;padding:14px 16px;margin-bottom:18px}.mp .mp-city form{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.mp .mp-city select{flex:1;min-width:160px;max-width:420px}.mp .mp-city p{margin:8px 0 0;font-size:12px}.mp .mp-layout{display:grid;grid-template-columns:190px minmax(0,1fr);gap:20px;align-items:start}.mp .mp-nav{position:sticky;top:14px;max-height:calc(100vh - 32px);overflow:auto;min-width:0;background:#fff;border:1px solid var(--mp-border);border-radius:10px;padding:8px}.mp .mp-nav details{border:0;margin:0}.mp .mp-nav summary{padding:9px 8px;cursor:pointer;color:#6b7280;font-size:11px;font-weight:700;letter-spacing:.04em}.mp .mp-nav a{display:block;padding:8px 10px;border-radius:6px;color:#4b5563;font-size:13px;text-decoration:none;line-height:1.4}.mp .mp-nav a:hover{background:#f6f3f8}.mp .mp-nav a.active,.mp .mp-nav a[aria-current=page]{background:#f4eaf7;color:#76218a;font-weight:700}.mp .mp-content{min-width:0}.mp .mp-accordion{background:white;border:1px solid var(--mp-border);border-radius:10px;margin:0 0 10px;overflow:clip;scroll-margin-top:14px}.mp .mp-accordion>summary{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:16px 18px;cursor:pointer;list-style:none;font-weight:650;font-size:15px}.mp .mp-accordion>summary::-webkit-details-marker{display:none}.mp .mp-accordion>summary small{display:block;font-size:12px;font-weight:400;color:#687184;margin-top:3px}.mp .mp-accordion>summary::after{content:'+';font-size:20px;color:#697386;font-weight:400;flex:none}.mp .mp-accordion[open]>summary{border-bottom:1px solid var(--mp-border)}.mp .mp-accordion[open]>summary::after{content:'−'}.mp .mp-accordion[data-dirty=true]>summary small::after{content:' · Unsaved changes';color:#92531b;font-weight:600}.mp .mp-accordion section{padding:18px;margin:0;border:0;background:transparent}.mp .mp-accordion section>h2:first-child{display:none}.mp .mp-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:14px 0}.mp .field{padding:12px;border:1px solid var(--mp-border);border-radius:8px;min-width:0;background:#fff}.mp .r{display:flex;align-items:flex-start;justify-content:space-between;gap:8px;min-height:36px}.mp label{font-weight:600;font-size:13px}.mp output{font-size:14px;font-weight:700;color:var(--mp-accent);white-space:nowrap;font-variant-numeric:tabular-nums}.mp input[type=range]{display:block;width:100%;min-width:0;accent-color:var(--mp-accent);cursor:pointer;margin:12px 0 4px}.mp .mp-exact{display:flex;align-items:center;gap:6px;margin-top:7px;font-size:11px;color:#687184}.mp .mp-exact input{width:92px;min-width:0;font:inherit;font-size:13px;padding:5px 7px;border:1px solid #dce0e7;border-radius:5px;background:white;color:#202638}.mp .mp-vehicle-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:14px 0}.mp .mp-vehicle{border:1px solid var(--mp-border);padding:12px;border-radius:9px;background:#f9fafb;min-width:0}.mp .mp-vehicle .field{margin:8px 0}.mp .mp-pricing-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(210px,.62fr);gap:16px;align-items:start}.mp .mp-pricing-grid .mp-fields{grid-template-columns:1fr;margin-top:0}.mp .mp-preview{position:sticky;top:14px;background:#f8f9fb;border:1px solid var(--mp-border);border-radius:9px;padding:14px;min-width:0}.mp .mp-preview .field{padding:9px}.mp .cards{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:12px 0}.mp .cards div{border:1px solid var(--mp-border);background:white;border-radius:7px;padding:10px;font-size:12px;color:#687184;min-width:0}.mp .cards strong{display:block;font-size:19px;color:#202638;overflow-wrap:anywhere;font-variant-numeric:tabular-nums}.mp .mp-preview .cards{grid-template-columns:1fr}.mp .mp-preview p{font-size:12px;margin:9px 0}.mp .mp-note{margin:12px 0;color:#687184;font-size:12px}.mp .mp-note summary{cursor:pointer;font-weight:600;color:#495365}.mp .mp-note p{margin-top:8px}.mp button,.mp select{font:inherit}.mp button{border:0;background:var(--mp-accent);color:white;padding:9px 13px;border-radius:7px;font-weight:600;cursor:pointer}.mp button:disabled{opacity:.45;cursor:not-allowed}.mp button.mp-secondary{background:white;border:1px solid #dce0e7;color:#455066}.mp #probe_qr,.mp #probe_transfer{display:block;box-sizing:border-box;width:100%;min-width:0;max-width:100%;border:1px solid #dce0e7;border-radius:7px;background:#fff;padding:10px;font:inherit;color:#202638;margin:6px 0 12px}.mp select{padding:9px;border:1px solid #dce0e7;border-radius:7px;background:white;color:#202638}.mp .mp-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap;position:sticky;bottom:0;background:white;border-top:1px solid var(--mp-border);padding:12px 0 0;margin-top:16px}.mp .mp-actions .mp-dirty{font-size:12px;color:#687184;margin-right:auto}.mp .mp-actions[data-dirty=true] .mp-dirty{color:#92531b;font-weight:600}.mp .alert{color:#9b4825;background:#fff5ee;padding:10px;border-radius:7px}.mp .ok{color:#16714e}.mp .mp-content>.alert,.mp .mp-content>.ok{margin-bottom:12px}.mp .master-legacy{min-width:0}.mp .master-legacy .settings-workspace{display:block;margin:0}.mp .master-legacy .settings-local-nav{display:none}.mp .master-legacy .settings-category-area{min-width:0}.mp .master-legacy .settings-fields-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.mp .master-legacy .settings-fields-grid.one-column{grid-template-columns:1fr}.mp .master-legacy .settings-form-actions{position:static}.mp :focus-visible{outline:2px solid #a855b5;outline-offset:3px}
 @media(max-width:1250px){.mp .mp-pricing-grid{grid-template-columns:1fr}.mp .mp-preview{position:static}.mp .mp-preview .cards{grid-template-columns:repeat(3,minmax(0,1fr))}.mp .mp-pricing-grid .mp-fields{grid-template-columns:repeat(2,minmax(0,1fr))}}
 @media(max-width:1050px){.mp .mp-layout{grid-template-columns:160px minmax(0,1fr);gap:12px}.mp .mp-vehicle-grid,.mp .mp-fields,.mp .mp-pricing-grid .mp-fields{grid-template-columns:1fr}}
 @media(max-width:760px){.mp .mp-layout{display:block}.mp .mp-nav{position:static;max-height:none;margin-bottom:14px}.mp .mp-nav details>div{display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}.mp .mp-accordion>summary{padding:13px}.mp .mp-accordion section{padding:12px}.mp .mp-fields,.mp .mp-vehicle-grid,.mp .mp-pricing-grid .mp-fields,.mp .master-legacy .settings-fields-grid{grid-template-columns:1fr}.mp .mp-preview .cards,.mp .cards{grid-template-columns:1fr}.mp .mp-actions{position:static}}

 </style></head><body><div class="app-shell">
 <?=adminSidebar($admin,'mastersettings',[],adminRbacReady())?>
 <div class="sidebar-scrim" data-menu-close></div><main class="main ayoo-main"><header class="topbar ayoo-topbar"><button class="menu-btn" type="button" data-menu aria-label="Open navigation">☰</button><div class="topbar-title"><span class="top-kicker">BUSINESS CONTROL</span><h1>Master System Settings</h1><p>Manage pricing, commissions, vehicles and funded incentives.</p></div><div class="topbar-right"><a class="btn ghost" href="smart_pabili_v3.php">Payment Settings</a><div class="top-admin"><div class="avatar"><?=e(strtoupper(substr((string)$admin['name'],0,1)))?></div><div><b><?=e($admin['name'])?></b><small><?=e((string)(($admin['role_name']??'')?:adminLevelLabel((string)($admin['admin_level']??''))))?></small></div></div></div></header><div class="mp">
 <div class="mp-summary"><p><span class="mp-mode"><?=ayooFinancialLivemode()===1?'LIVE':'TEST'?> MODE</span> &nbsp; Rates apply to new bookings only.</p><a href="smart_pabili_v3.php?view=pricing&amp;secure=readiness">Finance approvals</a></div>
 <?php
 $mpPricingLinks=['pricing-form'=>'Delivery Pricing','commission-form'=>'Commissions','vehicle-form'=>'Vehicle Coverage','fare-form'=>'Vehicle Earnings','incentive-form'=>'Rider Incentives','operations'=>'Profit & Operations','store-payment-form'=>'Rider Store Payments'];
 $mpLegacyGroups=['SYSTEM & OPERATIONS'=>['business-system'=>'General & Support','smart-dispatch'=>'Smart Dispatch','cod'=>'COD Policy','vendor'=>'Vendor Payouts','rider'=>'Rider Payouts','security'=>'Security','smart_pabili'=>'Pabili Approval'], 'ADVANCED / FALLBACK'=>['business-rider-pricing'=>'Advanced Road Rates','commissions'=>'Versioned Commissions','delivery'=>'Versioned Delivery Rules','business-delivery'=>'Legacy Delivery','business-pabili'=>'Pabili Pricing','business-pharmacy'=>'Pharmacy Pricing','business-commission'=>'Fallback Commission','business-payout'=>'Fallback Payouts']];
 $mpPanel=(!empty($storeSourceError)||$qrPreflight!==null)?'store-payment-form':'pricing-form';foreach(['commission_saved'=>'commission-form','vehicle_saved'=>'vehicle-form','fare_saved'=>'fare-form','incentive_saved'=>'incentive-form'] as $flag=>$target)if(isset($_GET[$flag]))$mpPanel=$target;
 if($error) $mpPanel=['commission'=>'commission-form','vehicle'=>'vehicle-form','fare'=>'fare-form','incentive'=>'incentive-form'][(string)($_POST['pricing_action']??'')]??'pricing-form';
 $mpBase='smart_pabili_v3.php?view=pricing&city='.$cityId;
 ?>
 <?php if($masterLegacyTab===''):?>
 <section id="city-pricing" class="mp-city"><form method="get"><input type="hidden" name="view" value="pricing"><label for="city">Pricing area</label><select id="city" name="city"><option value="0">Global default</option><?php foreach($cities as $c):?><option value="<?=(int)$c['id']?>" <?=$cityId===(int)$c['id']?'selected':''?>><?=e($c['city_name'].' · '.$c['province_name'])?><?=!(int)$c['is_active']?' (inactive)':(!(int)$c['boundary_ready']?' (no boundary)':'')?></option><?php endforeach;?></select><button type="submit" class="mp-secondary">Open city</button></form><p><?=$cityId?($enabled?'Delivery pricing override active.':'Delivery rates inherit global until saved.'):'Global defaults apply where no city override exists.'?> Store location selects the pricing area.</p></section>
 <?php endif;?>
 <div class="mp-layout"><nav class="mp-nav" aria-label="Master settings categories">
 <details <?=$masterLegacyTab===''?'open':''?>><summary>PRICING &amp; VEHICLES</summary><div><?php foreach($mpPricingLinks as $id=>$label):?><a href="<?=e($mpBase.'#'.$id)?>" data-master-panel="<?=e($id)?>" <?=$masterLegacyTab===''&&$mpPanel===$id?'aria-current="page"':''?>><?=e($label)?></a><?php endforeach;?></div></details>
 <?php foreach($mpLegacyGroups as $group=>$links):?><details <?=isset($links[$masterLegacyTab])?'open':''?>><summary><?=e($group)?></summary><div><?php foreach($links as $tab=>$label):?><a <?=$masterLegacyTab===$tab?'aria-current="page"':''?> href="<?=e($mpBase.'&tab='.$tab)?>"><?=e($label)?></a><?php endforeach;?></div></details><?php endforeach;?>
 <details><summary>PAYMENT &amp; SECURITY</summary><div><?php foreach($secureCategories as $key=>$label):?><a href="smart_pabili_v3.php?view=pricing&amp;secure=<?=e($key)?>"><?=e($label)?></a><?php endforeach;?></div></details>
 <details><summary>OTHER CONTROLS</summary><div><?php if(adminHasPermission('riders.manage',$admin)&&adminHasPermission('riders.view',$admin)):?><a href="shared_trips.php?view=settings">Shared Delivery Policy</a><?php endif;?><a href="smart_pabili_v3.php">Payment &amp; Store Models</a><?php if(adminHasPermission('promos.view',$admin)):?><a href="index.php?section=promos">Promotions</a><?php endif;?><a href="index.php?section=audit">Audit History</a><a href="account.php">My Account</a></div></details>
 </nav><div class="mp-content">
 <?php if($masterLegacyTab!==''):
  require_once __DIR__.'/_phase1_settings.php';
  $masterSettingsEmbedded=true;$phase1Definition=[];$phase1Values=[];
  if(ayooPhase1Ready($pdo)){$phase1Definition=ayooPhase1Definition();$phase1Values=ayooPhase1Settings($pdo);}
  $settings=adminSettings($pdo);$csrf=csrfToken();$masterFlash=takeFlash();
 ?>
 <?php if($masterFlash):?><p class="alert" role="status"><?=e((string)$masterFlash['message'])?></p><?php endif;?>
 <div class="master-legacy"><?php if(in_array($masterLegacyTab,['commissions','delivery','smart_pabili','cod','vendor','rider','security'],true)&&!isset($phase1Definition[$masterLegacyTab])):?><section class="panel"><h2>Financial settings unavailable</h2><p>The existing versioned financial settings migration is required. No settings were changed.</p></section><?php else:require __DIR__.'/_settings_panel.php';endif;?></div></div></div></div></main></div><script src="assets/admin.js?v=24"></script><script src="assets/settings-help.js?v=1" defer></script></body></html><?php exit;endif;?>

 <?php if($error):?><p class="alert" role="alert"><?=e($error)?></p><?php elseif(isset($_GET['incentive_saved'])):?><p class="ok">Incentive profile saved for new eligible LIVE cash COD orders.</p><?php elseif(isset($_GET['fare_saved'])):?><p class="ok">Vehicle fare profile saved for new eligible LIVE cash COD orders.</p><?php elseif(isset($_GET['vehicle_saved'])):?><p class="ok">Vehicle coverage saved. New dispatch decisions use the selected profile.</p><?php elseif(isset($_GET['commission_saved'])):?><p class="ok">Commission settings saved. New quotes use the selected commission profile.</p><?php elseif(isset($_GET['saved'])):?><p class="ok">Pricing saved. New quotes use the selected profile.</p><?php endif;?>

 <?php if(!$engine):?><p class="alert">Road-distance pricing is disabled; editing is unavailable.</p><?php endif;?>
 <details class="mp-accordion" id="panel-pricing-form" data-master-section="pricing-form" <?=$mpPanel==='pricing-form'?'open':''?>><summary><span>Delivery pricing<small>Customer fees, standard earnings and reserve.</small></span></summary>
 <form method="post" id="pricing-form"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>">
 <section><h2>Delivery fee &amp; rider earnings</h2><p>Choose how delivery distance is charged. Time and remote allowances remain separate.</p><div class="mp-pricing-grid"><div><div class="field"><label for="distance_mode">Distance billing</label><select id="distance_mode" name="distance_mode"><option value="started" <?=$profile['distance_mode']==='started'?'selected':''?>>Legacy — every started kilometre</option><option value="proportional" <?=$profile['distance_mode']==='proportional'?'selected':''?>>Included distance + proportional extra KM</option></select><p class="mp-note">Select proportional to include the first kilometre. The saved mode applies to new quotes only.</p></div><div class="mp-fields">
 <?php foreach($fields as $key=>[$label,$min,$max,$step]):$value=(float)$profile[$key];$max=max($max,(int)ceil($value));?><div class="field"><div class="r"><label for="<?=e($key)?>"><?=e($label)?></label><output id="<?=e($key)?>_value"><?=$key==='included_km'?e(number_format($value,2).' km'):'₱'.e(number_format($value,2))?></output></div><input type="range" name="<?=e($key)?>" id="<?=e($key)?>" min="<?=$min?>" max="<?=$max?>" step="0.01" value="<?=e((string)$value)?>"></div><?php endforeach;?></div><details class="mp-note"><summary>How margin protection works</summary><p>Delivery fees must cover standard rider pay, the cost reserve and minimum delivery margin. This does not guarantee total order profit after promotions, fees, tax or shares.</p></details></div><aside class="mp-preview"><h3>Live delivery preview</h3><div class="field"><div class="r"><label for="km">Sample road delivery distance</label><output id="km_value">2 km</output></div><input type="range" id="km" min="0" max="12" step="0.1" value="2"></div><div class="cards"><div>Customer delivery<strong id="customer-preview">—</strong></div><div>Rider earns<strong id="rider-preview">—</strong></div><div>Margin after reserve<strong id="margin-preview">—</strong></div></div><p id="preview-status" aria-live="polite"></p><p>Excludes tips, time/remote additions and other transaction costs.</p></aside></div><div class="mp-actions"><span class="mp-dirty">No unsaved changes</span><button type="button" class="mp-secondary" data-master-reset hidden>Cancel changes</button><button id="save" type="submit" <?=$engine?'':'disabled'?>>Save pricing</button>
 <?php if($cityId&&$enabled):?><button type="submit" name="inherit" value="1" formnovalidate <?=$engine?'':'disabled'?>>Use global default</button><?php endif;?></div></section></form></details>
 <details class="mp-accordion" id="panel-commission-form" data-master-section="commission-form" <?=$mpPanel==='commission-form'?'open':''?>><summary><span>Commissions<small>Vendor, Smart Pabili, Pabili Partner and Rider.</small></span></summary>
 <form method="post" id="commission-form"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="pricing_action" value="commission">
 <section><h2>Commission settings</h2><p><?=$commissionActive?($commissionOverride?'Active city commission override.':'Global master commission profile applies.'):'Master commission is not active. The values below are suggested launch rates, not current live rates. Save to activate.'?></p>
 <div class="mp-fields"><?php foreach($commissionFields as $key=>$label):?><div class="field"><div class="r"><label for="commission_<?=e($key)?>"><?=e($label)?></label><output id="commission_<?=e($key)?>_value"><?=e(number_format($commission[$key],2))?>%</output></div><input type="range" name="commission_<?=e($key)?>" id="commission_<?=e($key)?>" min="0" max="50" step="0.01" value="<?=e((string)$commission[$key])?>" data-unit="%" data-places="2"></div><?php endforeach;?></div>
 <details class="mp-note"><summary>How this setting works</summary><p>Vendor Partner commission is deducted from the store payout. Assisted-purchase fees are charged to the customer on the estimated merchandise subtotal, then locked at checkout. Rider commission applies only to the base + distance fare in the official road-distance engine; tips, time and remote allowances are protected. Separate non-store Pabili and Pharmacy requests retain existing commission rules.</p></details>
 <div class="mp-actions"><span class="mp-dirty">No unsaved changes</span><button type="button" class="mp-secondary" data-master-reset hidden>Cancel changes</button><button type="submit" <?=$engine?'':'disabled'?>>Save commission rates</button>
 <?php if($commissionOverride):?><button name="inherit_commission" value="1" type="submit">Inherit global commission</button><?php elseif(!$cityId&&$commissionActive):?><button name="disable_commission" value="1" type="submit">Return to legacy commission</button><?php endif;?>
 </div></section></form></details>
 <details class="mp-accordion" id="panel-vehicle-form" data-master-section="vehicle-form" <?=$mpPanel==='vehicle-form'?'open':''?>><summary><span>Vehicle coverage<small>Pickup, delivery and combined road distances.</small></span></summary>
 <form method="post" id="vehicle-form"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="pricing_action" value="vehicle">
 <section><h2>Vehicle distance limits</h2><p><?=$vehicleActive?($vehicleOverride?'Active city vehicle coverage override.':'Global vehicle coverage applies.'):'Suggested limits only. Existing dispatch rules remain active until you save.'?></p>
 <div class="mp-vehicle-grid"><?php foreach(['bicycle'=>'Bicycle','motorcycle'=>'Motorcycle'] as $type=>$title):?><div class="mp-vehicle"><h3><?=e($title)?></h3>
 <?php foreach(['pickup'=>'Maximum rider-to-store distance','delivery'=>'Maximum store-to-customer distance','total'=>'Maximum combined road distance'] as $leg=>$label):$key=$type.'_'.$leg.'_km';?><div class="field"><div class="r"><label for="<?=e($key)?>"><?=e($label)?></label><output id="<?=e($key)?>_value"><?=e(number_format($vehicle[$key],1))?> km</output></div><input type="range" name="<?=e($key)?>" id="<?=e($key)?>" min="0.5" max="50" step="0.5" value="<?=e((string)$vehicle[$key])?>" data-unit=" km" data-places="1"></div><?php endforeach;?></div><?php endforeach;?></div>
 <details class="mp-note"><summary>How this setting works</summary><p>Applies to new rider matching and acceptance of store orders. Actual road routes are checked; existing branch/catalog safety limits, payment eligibility and rider verification still apply. Already assigned orders are not repriced. Separate vehicle rates and capped incentives are configured below.</p></details>
 <div class="mp-actions"><span class="mp-dirty">No unsaved changes</span><button type="button" class="mp-secondary" data-master-reset hidden>Cancel changes</button><button type="submit">Save vehicle coverage</button>
 <?php if($vehicleOverride):?><button name="inherit_vehicle" value="1" type="submit">Inherit global coverage</button><?php elseif(!$cityId&&$vehicleActive):?><button name="disable_vehicle" value="1" type="submit">Return to legacy coverage</button><?php endif;?>
 </div></section></form></details>
 <details class="mp-accordion" id="panel-fare-form" data-master-section="fare-form" <?=$mpPanel==='fare-form'?'open':''?>><summary><span>Vehicle earnings<small>Separate bicycle and motorcycle fare profiles.</small></span></summary>
 <form method="post" id="fare-form"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="pricing_action" value="fare">
 <section><h2>Vehicle flat rates &amp; per-kilometre earnings</h2><p><?=$fareActive?($fareOverride?'Active city fare override.':'Global vehicle fare profile applies.'):'Suggested values only. Save to activate for new eligible orders.'?></p>
 <?php if($fareActive&&!ayooMasterVehicleFareAffordable($fare,$profile)):?><p class="alert">Current delivery pricing conflicts with the vehicle fare profile. New quotes fall back to standard rider earnings until corrected.</p><?php endif;?>
 <div class="mp-vehicle-grid"><?php foreach(['bicycle'=>'Bicycle','motorcycle'=>'Motorcycle'] as $type=>$title):?><div class="mp-vehicle"><h3><?=e($title)?></h3>
 <?php foreach(['base'=>'Gross flat rate at 0 km','per_km'=>'Gross pay per billable road kilometre'] as $leg=>$label):$key=$type.'_'.$leg;?><div class="field"><div class="r"><label for="fare_<?=e($key)?>"><?=e($label)?></label><output id="fare_<?=e($key)?>_value">₱<?=e(number_format($fare[$key],2))?></output></div><input type="range" name="<?=e($key)?>" id="fare_<?=e($key)?>" min="0" max="200" step="0.01" value="<?=e((string)$fare[$key])?>" data-prefix="₱" data-places="2"></div><?php endforeach;?></div><?php endforeach;?></div>
 <details class="mp-note"><summary>How this setting works</summary><p>LIVE rider-funded COD Smart Pabili and Pabili Partner only. Both fare options are locked at checkout, using the booked store-to-customer distance and rider commission. Tips and time/remote allowances are protected. Customer total does not change when a rider is assigned. Existing orders and other payment models retain their recorded rates. A later incompatible delivery profile falls back to standard earnings. Full transaction profit protection is not yet implemented.</p></details>
 <div class="mp-actions"><span class="mp-dirty">No unsaved changes</span><button type="button" class="mp-secondary" data-master-reset hidden>Cancel changes</button><button type="submit" <?=$engine?'':'disabled'?>>Save vehicle fares</button>
 <?php if($fareOverride):?><button name="inherit_fare" value="1" type="submit">Inherit global fares</button><?php elseif(!$cityId&&$fareActive):?><button name="disable_fare" value="1" type="submit">Return to standard fares</button><?php endif;?>
 </div></section></form></details>
 <details class="mp-accordion" id="panel-incentive-form" data-master-section="incentive-form" <?=$mpPanel==='incentive-form'?'open':''?>><summary><span>Rider incentives<small>Funded pickup and shopping bonuses.</small></span></summary>
 <form method="post" id="incentive-form"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="pricing_action" value="incentive">
 <section><h2>Funded pickup &amp; shopping incentives</h2><p><?=$incentiveActive?($incentiveOverride?'Active city incentive override.':'Global incentive profile applies.'):'Suggested values only. Save to activate for new eligible orders.'?></p>
 <div class="mp-fields"><?php foreach($incentiveFields as $key=>[$label,$max,$unit]):?><div class="field"><div class="r"><label for="inc_<?=e($key)?>"><?=e($label)?></label><output id="inc_<?=e($key)?>_value"><?=e(number_format($incentive[$key],2).' '.$unit)?></output></div><input type="range" name="<?=e($key)?>" id="inc_<?=e($key)?>" min="0" max="<?=$max?>" step="0.01" value="<?=e((string)$incentive[$key])?>" data-unit=" <?=e($unit)?>" data-places="2"></div><?php endforeach;?></div>
 <details class="mp-note"><summary>How this setting works</summary><p>Applies only to new LIVE rider-funded assisted-purchase COD bookings. Shopping bonus plus actual road pickup bonus is capped by the booked service and delivery revenue after recorded rider pay, developer share, configured reserve and recorded secure fee. No extra customer charge. The actual funded bonus may be zero. No automatic waiting compensation or unfunded reward payouts.</p></details>
 <div class="mp-actions"><span class="mp-dirty">No unsaved changes</span><button type="button" class="mp-secondary" data-master-reset hidden>Cancel changes</button><button type="submit" <?=$engine?'':'disabled'?>>Save funded incentives</button>
 <?php if($incentiveOverride):?><button name="inherit_incentive" value="1" type="submit">Inherit global incentives</button><?php elseif(!$cityId&&$incentiveActive):?><button name="disable_incentive" value="1" type="submit">Disable incentives</button><?php endif;?>
 </div></section></form></details>
 <details class="mp-accordion" id="panel-store-payment-form" data-master-section="store-payment-form" <?=$mpPanel==='store-payment-form'?'open':''?>><summary><span>Rider store payments<small>External personal advances and protected funding sources.</small></span></summary>
 <section><h2>Payment sources</h2><p>Global policy for new and existing eligible rider-funded LIVE COD purchases. Changing the switch does not move money.</p>
 <?php if(!empty($storeSourceError)):?><p class="alert"><?=e($storeSourceError)?></p><?php endif;?>
 <form method="post" id="store-payment-form"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="pricing_action" value="store_payment_sources">
 <div class="mp-fields"><div class="field"><h3>Personal cash</h3><p><?=ayooSpCashReady($pdo)?'Existing cash advance ledger available.':'Cash ledger unavailable.'?></p></div>
 <div class="field"><h3>Personal GCash / Maya</h3><label><input type="checkbox" name="personal_ewallet" value="1" <?=ayooSpPersonalWalletEnabled($pdo)?'checked':''?>> Allow already-paid external e-wallet declarations</label><p>Actual transaction reference and receipt required. No AYOO transfer is made.</p></div>
 <div class="field"><h3>AYOO Pay / Rider Earnings</h3><p>Locked — requires verified outgoing provider and atomic wallet reservation / debit / reversal ledger.</p></div>
 <div class="field"><h3>AYOO Funds</h3><p>Existing secure merchant funding flow only. Rider-funded COD is not eligible; provider and device gates remain mandatory.</p></div></div>
 <details class="mp-note" open><summary>LIVE merchant payment readiness</summary>
 <p>Outgoing merchant execution and status polling are not yet implemented for an approved provider contract. Incoming QR Ph checkout does not provide this capability.</p>
 <?php if(ayooFinancialLivemode()===1&&ayooSpV3Ready($pdo)):try{ayooSpV3LiveGate($pdo);$gateReason='Configuration checks passed; outgoing adapter still pending.';}catch(RuntimeException $ex){$gateReason=explode(':',$ex->getMessage(),2)[0];}catch(Throwable $ex){$gateReason='Readiness check unavailable.';}?><p>Current configuration gate: <?=e($gateReason)?></p><?php endif;?>
 <p>Required: verified funded provider wallet, merchant identity validation, outgoing execution and status contract, fees and reconciliation, owner authorization, and source-specific wallet reservations. No toggle on this page releases the outgoing kill switch.</p>
 <p><a href="smart_pabili_v3.php?view=pricing&amp;secure=readiness">Open secure payment / device approvals</a></p></details>
 <button type="submit">Save payment policy</button></form>
 <div class="field"><h3>Check PayMongo LIVE API access (no money sent)</h3>
 <p>Uses the existing server-side LIVE key. Only wallet listing, QR dry decode and retrieval of an existing transfer are permitted. A successful check does not authorize outgoing execution.</p>
 <form method="post" autocomplete="off"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="pricing_action" value="qr_preflight">
 <label for="probe_qr">Optional: decoded merchant QR text</label><textarea id="probe_qr" name="probe_qr" maxlength="4096" rows="3" class="input" placeholder="Paste QR text (not a secret key)" autocomplete="off"></textarea>
 <label for="probe_transfer">Optional: existing outgoing transfer ID</label><input id="probe_transfer" name="probe_transfer" maxlength="123" placeholder="tr_..." autocomplete="off">
 <button type="submit">Check LIVE API Access</button></form>
 <?php if($qrPreflight!==null):foreach($qrPreflight as $label=>$check):?><p class="<?=$check['ok']?'ok':'alert'?>"><strong><?=e($label)?> — <?=$check['ok']?'Response received':'Not verified'?></strong><br><?=e($check['detail'])?></p><?php endforeach;endif;?>
 </div></section></details>
 <details class="mp-accordion" id="panel-operations" data-master-section="operations"><summary><span>Profit &amp; operations<small>Order activity and recorded settlement share.</small></span></summary><section id="operations"><h2>Operations &amp; settled revenue</h2>
 <?php
 $ops=null;$settled=null;
 require_once dirname(__DIR__).'/api/v1/_record_visibility.php';
 try{
  $mode=ayooFinancialLivemode();
  $q=$pdo->prepare("SELECT COUNT(*) total,SUM(status='ready_for_pickup' AND rider_id IS NULL) waiting,SUM(status IN('rider_assigned','picked_up','on_the_way')) active FROM orders o WHERE financial_livemode=? AND created_at>=CURDATE() AND ".ayooTrashPredicate($pdo,'order','o'));$q->execute([$mode]);$ops=$q->fetch(PDO::FETCH_ASSOC);
  $q=$pdo->prepare("SELECT COUNT(*) total,COALESCE(SUM(CAST(JSON_UNQUOTE(JSON_EXTRACT(s.settlement_json,'$.platform_net_cents')) AS SIGNED)),0) net_cents FROM ayoo_sp_orders s JOIN orders o ON o.id=s.order_id WHERE o.financial_livemode=? AND s.financial_state='settled' AND s.settled_at_utc>=UTC_TIMESTAMP()-INTERVAL 30 DAY AND JSON_VALID(s.settlement_json)");$q->execute([$mode]);$settled=$q->fetch(PDO::FETCH_ASSOC);
 }catch(Throwable $ex){error_log('[AYOO master operations] '.$ex->getMessage());}
 ?>
 <p>All cities, selected financial mode. Today's store orders and last 30 days of recorded assisted-purchase settlements; not a bank balance or final company profit.</p>
 <?php if($ops):?><div class="cards"><div>Orders today<strong><?=(int)$ops['total']?></strong></div><div>Waiting for rider<strong><?=(int)$ops['waiting']?></strong></div><div>Active deliveries<strong><?=(int)$ops['active']?></strong></div></div><?php endif;?>
 <?php if($settled):?><div class="cards"><div>Settled assisted orders<strong><?=(int)$settled['total']?></strong></div><div>Recorded platform share<strong>₱<?=e(number_format((int)$settled['net_cents']/100,2))?></strong></div></div><?php else:?><p>Settlement report unavailable.</p><?php endif;?>
 <p>Growth Fund: no spendable balance is created from this report. Rewards, referrals, loyalty and promotional subsidies remain disabled until a funded liability ledger and atomic redemption are available.</p><p><a href="settlements.php">Open settlement records</a> · <a href="pabili_partners.php">Manage Pabili Partners</a> · <a href="operators.php">Manage Operators</a></p></section>
 </details>
 <details class="mp-note"><summary>Advanced feature availability</summary><section><p>Legacy commission, dispatch and payment management remain accessible. When the master commission profile is active, it takes priority for new store orders.</p><p><a href="smart_pabili_v3.php?view=pricing&amp;tab=commissions">Advanced financial / fallback rules</a> · <a href="smart_pabili_v3.php?view=pricing&amp;tab=smart-dispatch">Smart Dispatch</a> · <a href="smart_pabili_v3.php">COD &amp; payment settings</a></p><p>Vehicle-specific prepaid/vendor fares, automatic waiting pay, funded rewards, growth fund spending and full order-level profit protection are not activated by this release.</p></section></details>

 </div></div></div></main></div><script nonce="<?=e($masterNonce)?>">
 (()=>{const keys=['customer_base','rider_base','per_km','included_km','cost_reserve','minimum_margin','km'];const get=id=>document.getElementById(id);const money=n=>'₱'+n.toFixed(2);const render=()=>{const v={};for(const k of keys){v[k]=Number(get(k).value);get(k+'_value').textContent=(k==='km'||k==='included_km')?v[k]+' km':money(v[k]);}const proportional=get('distance_mode').value==='proportional';const d=proportional?Math.max(0,(Math.round(v.km*1000)-Math.round(v.included_km*1000))/1000):Math.ceil(v.km-0.0000001),c=v.customer_base+d*v.per_km,r=v.rider_base+d*v.per_km,m=c-r-v.cost_reserve;get('customer-preview').textContent=money(c);get('rider-preview').textContent=money(r);get('margin-preview').textContent=money(m);const ok=m+0.000001>=v.minimum_margin;get('preview-status').textContent=ok?'Delivery spread meets the target.':'Increase customer fee or lower the rider base/reserve before saving.';get('preview-status').className=ok?'ok':'alert';get('save').disabled=!ok||<?= $engine?'false':'true' ?>;};for(const k of keys)get(k).addEventListener('input',render);get('distance_mode').addEventListener('change',render);render();})();
 document.querySelectorAll('.mp input[type="range"][data-places]').forEach(el=>{const output=document.getElementById(el.id+'_value');const update=()=>{if(output)output.textContent=(el.dataset.prefix||'')+Number(el.value).toFixed(Number(el.dataset.places))+(el.dataset.unit||'');};el.addEventListener('input',update);update();});

 // Native details keep the form accessible without JavaScript. Keep only one open.
 const sections=[...document.querySelectorAll('[data-master-section]')];
 const links=[...document.querySelectorAll('[data-master-panel]')];
 function selectPanel(id,scroll=false){
  const target=sections.find(el=>el.dataset.masterSection===id);if(!target)return;
  sections.forEach(el=>{el.open=el===target;});
  links.forEach(a=>{if(a.dataset.masterPanel===id)a.setAttribute('aria-current','page');else a.removeAttribute('aria-current');});
  if(scroll)target.scrollIntoView({block:'start'});
 }
 sections.forEach(el=>el.querySelector('summary').addEventListener('click',ev=>{ev.preventDefault();if(el.open){el.open=false;links.forEach(a=>a.removeAttribute('aria-current'));}else{selectPanel(el.dataset.masterSection);}}));
 links.forEach(a=>a.addEventListener('click',ev=>{if(!sections.length)return;ev.preventDefault();selectPanel(a.dataset.masterPanel,true);history.replaceState(null,'','#'+a.dataset.masterPanel);}));
 const initial=location.hash.slice(1);if(sections.some(el=>el.dataset.masterSection===initial))selectPanel(initial,true);
 // Exact amount inputs are presentation-only; the original named range remains the submitted field.
 document.querySelectorAll('.mp-content input[type="range"]').forEach(range=>{
  if(!range.name)return;
  const wrap=document.createElement('label');wrap.className='mp-exact';wrap.textContent='Exact value';
  const n=document.createElement('input');n.type='number';n.min=range.min;n.max=range.max;n.step=range.step;n.value=range.value;n.setAttribute('aria-label','Exact value: '+(range.labels?.[0]?.textContent||range.name));wrap.append(n);range.after(wrap);
  range.addEventListener('input',()=>{n.value=range.value;});
  n.addEventListener('change',()=>{if(n.value===''||!n.checkValidity()){n.value=range.value;return;}range.value=n.value;n.value=range.value;range.dispatchEvent(new Event('input',{bubbles:true}));});
 });
 const dirty=new Set();
 document.querySelectorAll('.mp-content form[method="post"]').forEach(form=>{
  const ranges=[...form.querySelectorAll('input[type="range"][name],select[name="distance_mode"]')];if(!ranges.length)return;
  const original=ranges.map(el=>el.value),status=form.querySelector('.mp-dirty'),bar=form.querySelector('.mp-actions'),reset=form.querySelector('[data-master-reset]');
  const update=()=>{const changed=ranges.some((el,i)=>el.value!==original[i]);if(changed)dirty.add(form);else dirty.delete(form);if(status)status.textContent=changed?'Unsaved changes':'No unsaved changes';if(bar)bar.dataset.dirty=String(changed);const panel=form.closest('[data-master-section]');if(panel)panel.dataset.dirty=String(changed);if(reset)reset.hidden=!changed;};
  form.addEventListener('input',update);form.addEventListener('change',update);reset?.addEventListener('click',()=>{ranges.forEach((el,i)=>{el.value=original[i];el.dispatchEvent(new Event('input',{bubbles:true}));if(el.tagName==='SELECT')el.dispatchEvent(new Event('change',{bubbles:true}));});update();});
  form.addEventListener('submit',ev=>{if([...dirty].some(other=>other!==form)&&!confirm('Other sections have unsaved changes. Save this section and discard the others?')){ev.preventDefault();return;}dirty.clear();});update();
 });
 window.addEventListener('beforeunload',ev=>{if(dirty.size){ev.preventDefault();ev.returnValue='';}});

 </script><script src="assets/admin.js?v=24"></script></body></html><?php exit;
}
if(!ayooSpV3Ready($pdo)){http_response_code(503);exit('Install the Model 2 V3 SQL migration first.');}
if(!ayooSpV3Finance($pdo,$actor)){http_response_code(403);exit('Finance access required.');}
if(isset($_GET['proof_id'])){
 $q=$pdo->prepare('SELECT p.* FROM ayoo_sp_v3_proofs p JOIN orders o ON o.id=p.order_id WHERE p.id=? AND o.financial_livemode=?');$q->execute([(int)$_GET['proof_id'],ayooFinancialLivemode()]);$p=$q->fetch(PDO::FETCH_ASSOC);if(!$p){http_response_code(404);exit;}
 $path=dirname(__DIR__).'/storage/private/model2-proofs/'.basename($p['optimized_path']);
 $bytes=ayooSpV3Decrypt($pdo,(string)file_get_contents($path));if(!hash_equals($p['sha256'],hash('sha256',$bytes))){http_response_code(409);exit('Evidence integrity check failed.');}
 $pdo->prepare('INSERT INTO admin_audit_logs(admin_user_id,action,entity_type,entity_id,details_json,ip_address) VALUES(?,?,?,?,?,?)')->execute([$actor,'model2.proof_view','order',(int)$p['order_id'],json_encode(['proof_id'=>(int)$p['id']]),$_SERVER['REMOTE_ADDR']??'']);
 header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');header('Content-Type: image/webp');echo $bytes;exit;
}
// MySQL DDL implicitly commits: run the one-time installation outside a transaction.
if(($_SERVER['REQUEST_METHOD']??'')==='POST'&&($_POST['action']??'')==='cash_install'){
 verifyCsrf();
 try{
  ayooSpCashInstall($pdo);
  $pdo->prepare('INSERT INTO admin_audit_logs(admin_user_id,action,entity_type,entity_id,details_json,ip_address) VALUES(?,?,?,?,?,?)')->execute([$actor,'model2.cash_install','system',null,json_encode(['schema'=>'20261119_rider_cash_advances'],JSON_THROW_ON_ERROR),$_SERVER['REMOTE_ADDR']??'']);
  header('Location: smart_pabili_v3.php'.($secureRequested?'?view=pricing&secure='.rawurlencode($secureTab):((($_GET['view']??'')==='advanced')?'?view=pricing&secure=readiness':'')));exit;
 }catch(Throwable $e){$error=$e instanceof PDOException?'Cash ledger installation unavailable. Check database permissions.':$e->getMessage();}
}
if(($_SERVER['REQUEST_METHOD']??'')==='POST'&&($_POST['action']??'')!=='cash_install'){
 verifyCsrf();try{$pdo->beginTransaction();$action=(string)($_POST['action']??'');
  if($action==='propose'){
   $kind=(string)($_POST['kind']??'');$payload=[];
   $numbers=['vendor_id','rider_id','order_id','recipient_id','actual_cents','incident_id','available_cents','pending_cents','restricted_cents'];
   $texts=['classification','pilot_area','consent_evidence','qr_string','label','association_evidence','ownership_evidence','device_hash','source_reference','itemized_note','store_acknowledgment','resolution'];
   foreach(array_merge($numbers,$texts) as $key)if(isset($_POST[$key])&&$_POST[$key]!=='')$payload[$key]=in_array($key,$numbers,true)?(int)$_POST[$key]:trim((string)$_POST[$key]);
   if($kind==='recipient')$payload['kind']=(string)($_POST['recipient_kind']??'merchant_qr');
   if($kind==='settings'){$key=(string)($_POST['setting']??'');$payload=[$key=>$key==='pilot_areas'?trim((string)($_POST['value']??'')):(int)($_POST['value']??0)];}
   ayooSpV3Change($pdo,$actor,$kind,$payload,(string)($_POST['reason']??''));
  }elseif($action==='approve')ayooSpV3Approve($pdo,(int)$_POST['change_id'],$actor);
  elseif($action==='live_cash_cod'){
   $q=$pdo->prepare("SELECT admin_level FROM admin_profiles WHERE user_id=?");$q->execute([$actor]);
   if(!in_array($q->fetchColumn(),['master','ceo'],true)||ayooFinancialLivemode()!==1)throw new RuntimeException('LIVE rider-funded COD requires Master or CEO authorization.');
   if(!ayooSpV2Ready($pdo)||!ayooSpCashReady($pdo))throw new RuntimeException('Install the purchase and cash advance ledgers first.');
   $enable=($_POST['enable']??'')==='1'?1:0;
   $pdo->prepare("UPDATE ayoo_sp_v3_settings SET cash_enabled=?,revision=revision+1,updated_at_utc=UTC_TIMESTAMP(6) WHERE livemode=1")->execute([$enable]);
  }
  elseif($action==='freeze'){
   if(mb_strlen(trim((string)($_POST['reason']??'')))<10)throw new RuntimeException('Enter a meaningful freeze reason.');
   $pdo->prepare('UPDATE ayoo_sp_v3_stores SET frozen=1,revision=revision+1 WHERE vendor_id=?')->execute([(int)$_POST['vendor_id']]);
  }elseif($action==='proof_review'){
   $q=$pdo->prepare("SELECT p.order_id FROM ayoo_sp_v3_proofs p JOIN orders o ON o.id=p.order_id WHERE p.id=? AND o.financial_livemode=? FOR UPDATE");$q->execute([(int)$_POST['proof_id'],ayooFinancialLivemode()]);$id=$q->fetchColumn();if(!$id)throw new RuntimeException('Proof not found.');
   if(mb_strlen(trim((string)($_POST['reason']??'')))<10)throw new RuntimeException('Record what you checked: items, amount, branch and image anomalies.');
   $state=($_POST['decision']??'')==='accept'?'reviewed':'rejected';
   $pdo->prepare('UPDATE ayoo_sp_v3_proofs SET state=?,reviewed_by=? WHERE id=?')->execute([$state,$actor,(int)$_POST['proof_id']]);
   if($state==='rejected')ayooSpV3Incident($pdo,(int)$id,$actor,'proof_rejected',(string)$_POST['reason']);else ayooSpV3Settle($pdo,(int)$id);
  }elseif($action==='cash_review'){
   ayooSpCashFinanceDecision($pdo,(int)($_POST['claim_id']??0),$actor,(string)($_POST['decision']??''),(string)($_POST['reason']??''),(string)($_POST['reimbursement_reference']??''));
  }elseif($action==='settle')ayooSpV3Settle($pdo,(int)$_POST['order_id']);
  elseif($action==='close_test_incident'){
   if(!ayooPaymentIsTest()||ayooFinancialLivemode()!==0)throw new RuntimeException('TEST-only incident reset is unavailable in LIVE mode.');
   $incident=(int)($_POST['incident_id']??0);$q=$pdo->prepare("SELECT i.order_id FROM ayoo_sp_v3_incidents i JOIN orders o ON o.id=i.order_id JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE i.id=? AND i.status='open' AND o.financial_livemode=0 AND (s.sandbox=1 OR EXISTS(SELECT 1 FROM ayoo_sp_catalog_test_orders t WHERE t.order_id=o.id)) FOR UPDATE");$q->execute([$incident]);$orderId=(int)$q->fetchColumn();if($orderId<1)throw new RuntimeException('Open TEST incident not found.');
   $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_attempts WHERE order_id=? AND status NOT IN('failed','blocked')");$q->execute([$orderId]);if($q->fetchColumn()||ayooSpV2PaidByFloat($pdo,$orderId))throw new RuntimeException('Payment may have moved. Use independent Finance reconciliation instead.');
   $reason=trim((string)($_POST['reason']??''));if(mb_strlen($reason)<10)throw new RuntimeException('Enter why this no-money TEST hold can be reset.');
   $pdo->prepare("UPDATE ayoo_sp_v3_incidents SET status='closed',resolution_json=? WHERE id=?")->execute([json_encode(['resolution'=>'test_no_money_moved','reason'=>$reason,'actor'=>$actor],JSON_THROW_ON_ERROR),$incident]);
  }
  else throw new RuntimeException('Unsupported action.');
  $pdo->prepare('INSERT INTO admin_audit_logs(admin_user_id,action,entity_type,entity_id,details_json,ip_address) VALUES(?,?,?,?,?,?)')->execute([$actor,'model2.v3.'.$action,'order',(int)($_POST['order_id']??0)?:null,json_encode(['enable'=>$action==='live_cash_cod'?$enable:null,'change_id'=>$_POST['change_id']??null,'vendor_id'=>$_POST['vendor_id']??null,'proof_id'=>$_POST['proof_id']??null,'reason'=>mb_substr((string)($_POST['reason']??''),0,1000)],JSON_THROW_ON_ERROR),$_SERVER['REMOTE_ADDR']??'']);
  $pdo->commit();header('Location: smart_pabili_v3.php'.($secureRequested?'?view=pricing&secure='.rawurlencode($secureTab):((($_GET['view']??'')==='advanced')?'?view=pricing&secure=readiness':'')));exit;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof PDOException?'Update failed. No financial change was committed.':$e->getMessage();}
}
$mode=ayooFinancialLivemode();$settings=ayooSpV3Settings($pdo);
$advanced=$secureRequested||($_GET['view']??'')==='advanced';
if(!$advanced){
 require_once dirname(__DIR__).'/api/v1/_record_visibility.php';
 $cashReady=ayooSpCashReady($pdo);$schemaReady=ayooSpV2Ready($pdo);
 $cashEnabled=!empty($settings['cash_enabled'])||!empty($settings['model2_enabled']);
 $cashOperational=$mode===1&&$cashReady&&$schemaReady&&$cashEnabled;
 $q=$pdo->prepare('SELECT admin_level FROM admin_profiles WHERE user_id=?');$q->execute([$actor]);$canEnable=$mode===1&&in_array($q->fetchColumn(),['master','ceo'],true);
 $qrReady=false;try{if($mode===1){ayooSpV3LiveGate($pdo);$qrReady=!empty($settings['model2_enabled']);}}catch(RuntimeException $ex){}
 $recent=[];$recentError=false;
 try{
  $q=$pdo->prepare("SELECT o.id,o.order_no,o.status,o.rider_id,o.total,o.payment_method,o.vendor_id,o.subtotal,o.financial_livemode,s.prepaid_provider_reference,f.state funding_state FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id LEFT JOIN ayoo_sp_purchase_funding f ON f.order_id=o.id WHERE o.financial_livemode=? AND s.execution_mode='secure_v3' ORDER BY o.id DESC LIMIT 12");$q->execute([$mode]);
  foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
   $row['removed']=ayooRecordIsDeleted($pdo,'order',(int)$row['id']);
   $row['block']=null;
   if(!$row['removed']&&$row['status']==='ready_for_pickup'&&$row['rider_id']===null&&ayooSpV3LiveCashCodOrder($row)){
    $block=($row['funding_state']??'')!=='awaiting_advance'?'pabili_funding_state_unready':ayooSpV3CashCheckoutBlock($pdo,(int)$row['vendor_id'],ayooSpCents($row['subtotal']),true);
    if($block!==null)$row['block']=ayooSpV3DispatchBlockMessage($block);
   }
   $recent[]=$row;
  }
 }catch(Throwable $ex){$recentError=true;}
 // API bootstrap defaults to JSON; this authenticated admin response is HTML.
 header('Content-Type: text/html; charset=utf-8',true);
 header('Cache-Control: no-store, private',true);
 header("Content-Security-Policy: default-src 'none'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",true);
 ?><!doctype html>
 <html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AYOO · Store &amp; Payment Settings</title><link rel="stylesheet" href="assets/admin.css?v=27">
 <style>
 .simple-settings{max-width:1080px;margin:32px auto;padding:0 20px 48px;color:#202537;font:15px/1.55 system-ui,sans-serif}.simple-settings h1{font-size:28px;line-height:1.25;margin:12px 0 4px}.simple-settings h2{font-size:19px;margin:0 0 10px}.simple-settings p{margin:6px 0 14px}.simple-settings .ss-muted{color:#626b7c}.simple-settings .ss-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}.simple-settings .ss-panel{background:#fff;border:1px solid #dce0e8;border-radius:12px;padding:20px;margin:16px 0;min-width:0}.simple-settings .ss-grid .ss-panel{margin:0;display:flex;flex-direction:column}.simple-settings .ss-grid a{margin-top:auto}.simple-settings .ss-row{display:flex;align-items:center;justify-content:space-between;gap:18px;padding:14px 0;border-bottom:1px solid #e5e7ed}.simple-settings .ss-row:last-child{border-bottom:0}.simple-settings .ss-status{font-weight:650;color:#9b4825}.simple-settings .ss-ok{color:#16714e}.simple-settings .ss-link{color:#8c169c;text-decoration:underline;text-underline-offset:3px}.simple-settings .ss-table{overflow:auto}.simple-settings table{width:100%;border-collapse:collapse;white-space:normal}.simple-settings th,.simple-settings td{padding:12px;text-align:left;border-bottom:1px solid #e5e7ed;vertical-align:top}.simple-settings th{font-size:13px;color:#626b7c}.simple-settings .ss-alert{background:#fff5ee;border:1px solid #efd3c0;border-radius:8px;padding:12px}.simple-settings .ss-head{display:flex;justify-content:space-between;gap:12px;align-items:start;flex-wrap:wrap}.simple-settings .ss-panel form{margin:0}.simple-settings .ss-button{display:inline-block;text-decoration:none;background:#a000b0;color:white;border:0;border-radius:8px;padding:10px 16px;font:inherit;font-weight:600;cursor:pointer;text-align:center}.simple-settings .ss-secondary{background:#fff;color:#70217d;border:1px solid #d9c7df}.simple-settings .ss-divider{margin-top:22px}@media(max-width:760px){.simple-settings{padding:0 14px 32px;margin:16px auto}.simple-settings .ss-grid{grid-template-columns:1fr}.simple-settings .ss-row{align-items:flex-start;flex-direction:column}}
 </style></head><body><div class="app-shell"><?php require_once __DIR__.'/_sidebar.php';?><?=adminSidebar($admin,'mastersettings',[],adminRbacReady())?><div class="sidebar-scrim" data-menu-close></div><main class="main ayoo-main"><header class="topbar ayoo-topbar"><button class="menu-btn" type="button" data-menu aria-label="Open navigation">☰</button><div class="topbar-title"><span class="top-kicker">BUSINESS CONTROL</span><h1>Payment &amp; Store Models</h1><p>Store payment rules and purchase funding.</p></div></header><div class="simple-settings">
 <a class="ss-link" href="index.php">Back to Admin</a><?php if(in_array($admin['admin_level']??'',['master','ceo'],true)&&adminHasPermission('settings.manage',$admin)):?> · <a class="ss-link" href="?view=pricing">Master System Settings</a><?php endif;?>
 <div class="ss-head"><div><h1>Store &amp; Payment Settings</h1><p class="ss-muted">Manage three store types and their payment rules.</p></div><strong><?= $mode===1?'LIVE mode':'TEST mode' ?></strong></div>
 <?php if($error):?><p role="alert" class="ss-alert"><?=e($error)?></p><?php endif;?>
 <div class="ss-grid">
 <section class="ss-panel"><h2>Vendor Partner</h2><p class="ss-muted">Store manages its own products, accepts orders in the Vendor App and prepares the order for pickup.</p><p><strong>Payment:</strong> existing vendor settlement. Do not pay the same order again at pickup.</p><a class="ss-button ss-secondary" href="index.php?section=vendors">Manage Vendors</a></section>
 <section class="ss-panel"><h2>Smart Pabili</h2><p class="ss-muted">AYOO Admin manages the store catalog, products and prices. Rider shops at the selected branch.</p><p><strong>Payment policy:</strong> genuine Business / Merchant QR Ph; no personal QR.</p><a class="ss-button ss-secondary" href="store_organizer.php">Manage Store Catalog</a></section>
 <section class="ss-panel"><h2>Pabili Partner</h2><p class="ss-muted">Partner manages products, prices and store hours in its own portal.</p><p><strong>Payment policy:</strong> genuine Business QR or approved Personal GCash registered to that partner. Personal outgoing transfer is not yet supported.</p><a class="ss-button ss-secondary" href="pabili_partners.php">Manage Partners &amp; GCash</a></section>
 </div>
 <section class="ss-panel"><h2>Payment settings</h2>
 <div class="ss-row"><div><strong>Cash on delivery (COD)</strong><p class="ss-muted">Verified customer ID, eligible rider and available COD capacity.</p></div><span>Existing COD rules</span></div>
 <div class="ss-row"><div><strong>Rider-funded store purchase</strong><p class="ss-muted">Rider pays the cashier using personal funds and records the receipt. No AYOO transfer.</p><span class="ss-status <?=$cashOperational?'ss-ok':''?>"><?=$cashOperational?'Enabled':($mode!==1?'LIVE only':'Not ready')?></span></div>
 <?php if($canEnable&&$cashReady&&$schemaReady):?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="live_cash_cod"><input type="hidden" name="enable" value="<?=!empty($settings['cash_enabled'])?'0':'1'?>"><button class="ss-button <?=!empty($settings['cash_enabled'])?'ss-secondary':''?>"><?=!empty($settings['cash_enabled'])?'Disable dedicated COD':'Enable LIVE rider-funded COD'?></button></form><?php endif;?>
 </div>
 <div class="ss-row"><div><strong>AYOO-funded Business QR payment</strong><p class="ss-muted">Scan merchant QR, confirm recipient and exact cashier total. Requires an authorized outgoing payment provider and actual available funds.</p></div><span class="ss-status <?=$qrReady?'ss-ok':''?>"><?=$qrReady?'Provider configured — per-order checks apply':'Not available — provider authorization required'?></span></div>
 <div class="ss-row"><div><strong>AYOO-funded Personal GCash</strong><p class="ss-muted">Only approved accounts belonging to the specific Pabili Partner may be eligible when an authorized transfer integration is implemented.</p></div><span class="ss-status">Not integrated</span></div>
 <?php if(!$cashReady||!$schemaReady):?><p class="ss-alert">Purchase ledger setup is incomplete. <a class="ss-link" href="?view=pricing&amp;secure=readiness">Open Advanced Finance</a>.</p><?php endif;?>
 </section>
 <section class="ss-panel"><h2>Recent shopping orders</h2><p class="ss-muted">Check whether orders are waiting, assigned, cancelled or moved to Trash. This view never changes an order.</p>
 <?php if($recentError):?><p class="ss-alert">Some order details could not be loaded. Check Advanced Finance or server logs.</p><?php endif;?>
 <?php if(!$recent&&!$recentError):?><p>No recent shopping orders in this mode.</p><?php endif;?>
 <?php if($recent):?><div class="ss-table"><table><thead><tr><th>Order</th><th>Total</th><th>Status</th><th>Dispatch / funding</th></tr></thead><tbody>
 <?php foreach($recent as $row):?><tr><td><?=e($row['order_no'])?></td><td>₱<?=e(number_format((float)$row['total'],2))?> · <?=e(strtoupper($row['payment_method']))?></td><td><?=e($row['removed']?'In Trash':ucwords(str_replace('_',' ',$row['status'])))?></td><td><?php if($row['removed']):?>Hidden from rider listings. <a class="ss-link" href="index.php?section=trash">View Trash</a><?php elseif($row['block']):?><?=e($row['block'])?><?php elseif($row['rider_id']!==null):?>Assigned rider #<?=(int)$row['rider_id']?><?php elseif($row['status']==='ready_for_pickup'):?>Waiting for rider; eligibility checks apply.<?php else:?><?=e($row['funding_state']??'No funding record')?><?php endif;?></td></tr><?php endforeach;?>
 </tbody></table></div><?php endif;?>
 </section>
 <p class="ss-divider"><a class="ss-link" href="?view=pricing&amp;secure=readiness">Advanced Finance &amp; Security</a> · <a class="ss-link" href="smart_pabili.php">Shopping operations</a></p>
 </div></main></div><script src="assets/admin.js?v=24"></script></body></html><?php exit;
}
try{$fund=ayooSpV3Fund($pdo);}catch(Throwable $e){$fund=['hold'=>$e->getMessage()];}
$changes=$pdo->query('SELECT id,kind,reason,proposed_by,approved_by,status,payload_json FROM ayoo_sp_v3_changes WHERE livemode='.$mode.' ORDER BY id DESC LIMIT 100')->fetchAll();
$stores=$pdo->query('SELECT vendor_id,classification,pilot_area,enabled,frozen FROM ayoo_sp_v3_stores')->fetchAll();
$orders=$pdo->query("SELECT o.id,o.order_no,o.status,s.secure_state,s.financial_state,s.actual_cents,s.secure_fee_cents,s.collected_cents,s.refunded_cents FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE s.execution_mode='secure_v3' AND o.financial_livemode=$mode ORDER BY o.id DESC LIMIT 100")->fetchAll();
$proofs=$pdo->query("SELECT p.id,p.order_id,p.kind,p.state FROM ayoo_sp_v3_proofs p JOIN orders o ON o.id=p.order_id WHERE o.financial_livemode=$mode ORDER BY p.id DESC LIMIT 100")->fetchAll();
$incidents=$pdo->query("SELECT i.id,i.order_id,i.kind,i.status,i.note FROM ayoo_sp_v3_incidents i JOIN orders o ON o.id=i.order_id WHERE o.financial_livemode=$mode ORDER BY i.id DESC LIMIT 100")->fetchAll();
$cashReady=ayooSpCashReady($pdo);
$q=$pdo->prepare("SELECT admin_level FROM admin_profiles WHERE user_id=?");$q->execute([$actor]);$canEnableLiveCash=$mode===1&&in_array($q->fetchColumn(),['master','ceo'],true);
$liveCashEnabled=!empty($settings['cash_enabled']);

$codChecks=[
 ['Payment mode',$mode===1,'Switch to the correct LIVE environment.'],
 ['Rider-funded COD',!empty($settings['model2_enabled'])||$liveCashEnabled,'Enable LIVE rider-funded COD below. No AYOO outgoing transfer is activated.'],
 ['V2 purchase schema',ayooSpV2Ready($pdo),'Apply the existing V2 database migration.'],
 ['Cash Advance Ledger',$cashReady,'Use Install Cash Advance Ledger below.']
];
$codRows=[];$codReadError=false;$deviceApproved=null;
$lookupRider=filter_var($_GET['rider_id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
try{
 $q=$pdo->prepare("SELECT o.id,o.order_no,o.status,o.vendor_id,o.subtotal,o.financial_livemode,o.payment_method,s.prepaid_provider_reference,f.state funding_state FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id LEFT JOIN ayoo_sp_purchase_funding f ON f.order_id=o.id WHERE s.execution_mode='secure_v3' AND o.financial_livemode=? AND o.payment_method='cod' AND o.status NOT IN ('delivered','cancelled','rejected') AND (o.rider_id IS NULL OR o.rider_id=0) ORDER BY o.id DESC LIMIT 50");
 $q->execute([$mode]);
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
  $reason=null;
  if(!ayooSpV3LiveCashCodOrder($row))$reason='Different funding route: review the order and its reservation.';
  elseif($row['funding_state']===null)$reason=ayooSpV3DispatchBlockMessage('pabili_funding_record_missing');
  elseif($row['funding_state']!=='awaiting_advance')$reason=ayooSpV3DispatchBlockMessage('pabili_funding_state_unready');
  else{$block=ayooSpV3CashCheckoutBlock($pdo,(int)$row['vendor_id'],ayooSpCents($row['subtotal']),true);if($block!==null)$reason=ayooSpV3DispatchBlockMessage($block);}
  $row['readiness']=$reason;$codRows[]=$row;
 }
 if($lookupRider){$q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_devices WHERE rider_id=? AND status='approved'");$q->execute([$lookupRider]);$deviceApproved=(bool)$q->fetchColumn();}
}catch(Throwable $ex){$codReadError=true;}

$cashClaims=$cashReady?$pdo->query("SELECT c.id,c.order_id,c.rider_id,c.amount_cents,c.status,c.reviewed_by,c.declared_at_utc,c.reimbursement_reference,c.request_key FROM ayoo_sp_rider_cash_advances c WHERE c.livemode=$mode ORDER BY c.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC):[];
function v3Fields(array $fields):void{foreach($fields as $key=>$label)echo '<label>'.e($label).'<input name="'.e($key).'" required></label>';}
function v3Start(string $kind):void{echo '<form method="post"><input type="hidden" name="csrf" value="'.e(csrfToken()).'"><input type="hidden" name="action" value="propose"><input type="hidden" name="kind" value="'.e($kind).'">';}
function v3End():void{v3Fields(['reason'=>'Reason / evidence reference (10+ characters)']);echo '<button class="btn primary">Submit for independent Finance approval</button></form>';}
// API bootstrap defaults to JSON; this authenticated admin response is HTML.
 header('Content-Type: text/html; charset=utf-8',true);
 header('Cache-Control: no-store, private',true);
 header("Content-Security-Policy: default-src 'none'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",true);
 require_once __DIR__.'/_sidebar.php';
 $canMaster=in_array((string)($admin['admin_level']??''),['master','ceo'],true)&&adminHasPermission('settings.manage',$admin);
 ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AYOO Master Settings · <?=e($secureCategories[$secureTab])?></title><link rel="stylesheet" href="assets/admin.css?v=28"><style>
 .mp{max-width:1440px;margin:0 auto 24px;min-width:0;font:14px/1.5 system-ui,sans-serif;color:#202638;--mp-accent:#8b269e;--mp-border:#e5e7ec}
 .mp a{color:var(--mp-accent)}.mp h2{font-size:17px;line-height:1.35;margin:0 0 8px}.mp h3{font-size:14px;color:#303849;margin:0 0 10px}.mp p{color:#687184;margin:0 0 12px}.mp .mp-summary{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:16px}.mp .mp-summary p{margin:0}.mp .mp-mode{font-size:11px;font-weight:700;letter-spacing:.04em;border:1px solid var(--mp-border);background:white;padding:4px 8px;border-radius:5px;color:#455066}.mp .mp-city{background:#fff;border:1px solid var(--mp-border);border-radius:10px;padding:14px 16px;margin-bottom:18px}.mp .mp-city form{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.mp .mp-city select{flex:1;min-width:160px;max-width:420px}.mp .mp-city p{margin:8px 0 0;font-size:12px}.mp .mp-layout{display:grid;grid-template-columns:190px minmax(0,1fr);gap:20px;align-items:start}.mp .mp-nav{position:sticky;top:14px;max-height:calc(100vh - 32px);overflow:auto;min-width:0;background:#fff;border:1px solid var(--mp-border);border-radius:10px;padding:8px}.mp .mp-nav details{border:0;margin:0}.mp .mp-nav summary{padding:9px 8px;cursor:pointer;color:#6b7280;font-size:11px;font-weight:700;letter-spacing:.04em}.mp .mp-nav a{display:block;padding:8px 10px;border-radius:6px;color:#4b5563;font-size:13px;text-decoration:none;line-height:1.4}.mp .mp-nav a:hover{background:#f6f3f8}.mp .mp-nav a.active,.mp .mp-nav a[aria-current=page]{background:#f4eaf7;color:#76218a;font-weight:700}.mp .mp-content{min-width:0}.mp .mp-accordion{background:white;border:1px solid var(--mp-border);border-radius:10px;margin:0 0 10px;overflow:clip;scroll-margin-top:14px}.mp .mp-accordion>summary{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:16px 18px;cursor:pointer;list-style:none;font-weight:650;font-size:15px}.mp .mp-accordion>summary::-webkit-details-marker{display:none}.mp .mp-accordion>summary small{display:block;font-size:12px;font-weight:400;color:#687184;margin-top:3px}.mp .mp-accordion>summary::after{content:'+';font-size:20px;color:#697386;font-weight:400;flex:none}.mp .mp-accordion[open]>summary{border-bottom:1px solid var(--mp-border)}.mp .mp-accordion[open]>summary::after{content:'−'}.mp .mp-accordion[data-dirty=true]>summary small::after{content:' · Unsaved changes';color:#92531b;font-weight:600}.mp .mp-accordion section{padding:18px;margin:0;border:0;background:transparent}.mp .mp-accordion section>h2:first-child{display:none}.mp .mp-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:14px 0}.mp .field{padding:12px;border:1px solid var(--mp-border);border-radius:8px;min-width:0;background:#fff}.mp .r{display:flex;align-items:flex-start;justify-content:space-between;gap:8px;min-height:36px}.mp label{font-weight:600;font-size:13px}.mp output{font-size:14px;font-weight:700;color:var(--mp-accent);white-space:nowrap;font-variant-numeric:tabular-nums}.mp input[type=range]{display:block;width:100%;min-width:0;accent-color:var(--mp-accent);cursor:pointer;margin:12px 0 4px}.mp .mp-exact{display:flex;align-items:center;gap:6px;margin-top:7px;font-size:11px;color:#687184}.mp .mp-exact input{width:92px;min-width:0;font:inherit;font-size:13px;padding:5px 7px;border:1px solid #dce0e7;border-radius:5px;background:white;color:#202638}.mp .mp-vehicle-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:14px 0}.mp .mp-vehicle{border:1px solid var(--mp-border);padding:12px;border-radius:9px;background:#f9fafb;min-width:0}.mp .mp-vehicle .field{margin:8px 0}.mp .mp-pricing-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(210px,.62fr);gap:16px;align-items:start}.mp .mp-pricing-grid .mp-fields{grid-template-columns:1fr;margin-top:0}.mp .mp-preview{position:sticky;top:14px;background:#f8f9fb;border:1px solid var(--mp-border);border-radius:9px;padding:14px;min-width:0}.mp .mp-preview .field{padding:9px}.mp .cards{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:12px 0}.mp .cards div{border:1px solid var(--mp-border);background:white;border-radius:7px;padding:10px;font-size:12px;color:#687184;min-width:0}.mp .cards strong{display:block;font-size:19px;color:#202638;overflow-wrap:anywhere;font-variant-numeric:tabular-nums}.mp .mp-preview .cards{grid-template-columns:1fr}.mp .mp-preview p{font-size:12px;margin:9px 0}.mp .mp-note{margin:12px 0;color:#687184;font-size:12px}.mp .mp-note summary{cursor:pointer;font-weight:600;color:#495365}.mp .mp-note p{margin-top:8px}.mp button,.mp select{font:inherit}.mp button{border:0;background:var(--mp-accent);color:white;padding:9px 13px;border-radius:7px;font-weight:600;cursor:pointer}.mp button:disabled{opacity:.45;cursor:not-allowed}.mp button.mp-secondary{background:white;border:1px solid #dce0e7;color:#455066}.mp #probe_qr,.mp #probe_transfer{display:block;box-sizing:border-box;width:100%;min-width:0;max-width:100%;border:1px solid #dce0e7;border-radius:7px;background:#fff;padding:10px;font:inherit;color:#202638;margin:6px 0 12px}.mp select{padding:9px;border:1px solid #dce0e7;border-radius:7px;background:white;color:#202638}.mp .mp-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap;position:sticky;bottom:0;background:white;border-top:1px solid var(--mp-border);padding:12px 0 0;margin-top:16px}.mp .mp-actions .mp-dirty{font-size:12px;color:#687184;margin-right:auto}.mp .mp-actions[data-dirty=true] .mp-dirty{color:#92531b;font-weight:600}.mp .alert{color:#9b4825;background:#fff5ee;padding:10px;border-radius:7px}.mp .ok{color:#16714e}.mp .mp-content>.alert,.mp .mp-content>.ok{margin-bottom:12px}.mp .master-legacy{min-width:0}.mp .master-legacy .settings-workspace{display:block;margin:0}.mp .master-legacy .settings-local-nav{display:none}.mp .master-legacy .settings-category-area{min-width:0}.mp .master-legacy .settings-fields-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.mp .master-legacy .settings-fields-grid.one-column{grid-template-columns:1fr}.mp .master-legacy .settings-form-actions{position:static}.mp :focus-visible{outline:2px solid #a855b5;outline-offset:3px}
 @media(max-width:1250px){.mp .mp-pricing-grid{grid-template-columns:1fr}.mp .mp-preview{position:static}.mp .mp-preview .cards{grid-template-columns:repeat(3,minmax(0,1fr))}.mp .mp-pricing-grid .mp-fields{grid-template-columns:repeat(2,minmax(0,1fr))}}
 @media(max-width:1050px){.mp .mp-layout{grid-template-columns:160px minmax(0,1fr);gap:12px}.mp .mp-vehicle-grid,.mp .mp-fields,.mp .mp-pricing-grid .mp-fields{grid-template-columns:1fr}}
 @media(max-width:760px){.mp .mp-layout{display:block}.mp .mp-nav{position:static;max-height:none;margin-bottom:14px}.mp .mp-nav details>div{display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}.mp .mp-accordion>summary{padding:13px}.mp .mp-accordion section{padding:12px}.mp .mp-fields,.mp .mp-vehicle-grid,.mp .mp-pricing-grid .mp-fields,.mp .master-legacy .settings-fields-grid{grid-template-columns:1fr}.mp .mp-preview .cards,.mp .cards{grid-template-columns:1fr}.mp .mp-actions{position:static}}

 .sf-content{min-width:0}.sf-content .panel{background:white;border:1px solid #e5e7ec;border-radius:10px;padding:18px;margin:0 0 14px;min-width:0;overflow-wrap:anywhere}.sf-content .panel h2{margin-bottom:12px}.sf-content form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;align-items:end;padding:12px 0;margin:0 0 10px;border-bottom:1px solid #e5e7ec}.sf-content form:last-child{border-bottom:0;margin-bottom:0}.sf-content form label{display:flex;flex-direction:column;gap:6px;min-width:0}.sf-content form input:not([type=hidden]),.sf-content select,.mp #probe_qr,.mp #probe_transfer{box-sizing:border-box;max-width:100%;width:100%;min-width:0;border:1px solid #dce0e7;border-radius:7px;background:#fff;padding:10px;font:inherit;color:#202638}.sf-content form button{width:fit-content;max-width:100%;white-space:normal;text-align:left}.sf-content .btn.danger{background:#a32c39;color:#fff}.sf-content .btn.ghost{background:#fff;border:1px solid #dce0e7;color:#455066}.sf-content .sf-table{overflow:auto;max-width:100%;margin-bottom:14px}.sf-content table{border-collapse:collapse;width:100%;font-size:12px;text-align:left}.sf-content th,.sf-content td{padding:10px;border-bottom:1px solid #e5e7ec;text-align:left;vertical-align:top}.sf-content th{background:#f8f9fb;color:#455066}.sf-metrics{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin:10px 0 14px}.sf-metrics>div,.sf-record{border:1px solid #e5e7ec;border-radius:8px;padding:12px;margin-bottom:10px;min-width:0}.sf-metrics small{display:block;color:#687184}.sf-metrics strong{display:block;font-size:19px;overflow-wrap:anywhere}.sf-record summary{cursor:pointer;font-weight:600}.sf-record dl{display:grid;grid-template-columns:minmax(110px,1fr) minmax(0,2fr);gap:6px;margin:12px 0 0}.sf-record dd{margin:0;overflow-wrap:anywhere}.sf-content .panel article.panel{background:#f8f9fb}.sf-content .sf-title{font-size:20px;margin:0 0 10px}.sf-content .sf-help{font-size:12px}.sf-content .sf-return{margin-bottom:12px}
 @media(max-width:1050px){.sf-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:760px){.sf-content form,.sf-metrics{grid-template-columns:1fr}.sf-content .panel{padding:12px}.sf-content .sf-record dl{grid-template-columns:1fr}}
 </style></head><body><div class="app-shell"><?=adminSidebar($admin,'mastersettings',[],adminRbacReady())?><div class="sidebar-scrim" data-menu-close></div><main class="main ayoo-main"><header class="topbar ayoo-topbar"><button class="menu-btn" type="button" data-menu aria-label="Open navigation">☰</button><div class="topbar-title"><span class="top-kicker">BUSINESS CONTROL</span><h1>Master System Settings</h1><p>Payment &amp; Security</p></div></header><div class="mp"><div class="mp-summary"><p><span class="mp-mode"><?=$mode?'LIVE':'TEST'?> MODE</span> &nbsp; Protected finance controls</p><a href="smart_pabili_test.php">Online Model 2 Test</a></div>
 <div class="mp-layout"><nav class="mp-nav" aria-label="Master settings categories">
 <?php if($canMaster):?><details><summary>PRICING &amp; VEHICLES</summary><div><?php foreach(['pricing-form'=>'Delivery Pricing','commission-form'=>'Commissions','vehicle-form'=>'Vehicle Coverage','fare-form'=>'Vehicle Earnings','incentive-form'=>'Rider Incentives','operations'=>'Profit & Operations','store-payment-form'=>'Rider Store Payments'] as $id=>$label):?><a href="smart_pabili_v3.php?view=pricing#<?=e($id)?>"><?=e($label)?></a><?php endforeach;?></div></details>
 <?php foreach(['SYSTEM & OPERATIONS'=>['business-system'=>'General & Support','smart-dispatch'=>'Smart Dispatch','cod'=>'COD Policy','vendor'=>'Vendor Payouts','rider'=>'Rider Payouts','security'=>'Security','smart_pabili'=>'Pabili Approval'],'ADVANCED / FALLBACK'=>['business-rider-pricing'=>'Advanced Road Rates','commissions'=>'Versioned Commissions','delivery'=>'Versioned Delivery Rules','business-delivery'=>'Legacy Delivery','business-pabili'=>'Pabili Pricing','business-pharmacy'=>'Pharmacy Pricing','business-commission'=>'Fallback Commission','business-payout'=>'Fallback Payouts']] as $group=>$links):?><details><summary><?=e($group)?></summary><div><?php foreach($links as $tab=>$label):?><a href="smart_pabili_v3.php?view=pricing&amp;tab=<?=e($tab)?>"><?=e($label)?></a><?php endforeach;?></div></details><?php endforeach;?><?php endif;?>
 <details open><summary>PAYMENT &amp; SECURITY</summary><div><?php foreach($secureCategories as $key=>$label):?><a <?=$key===$secureTab?'aria-current="page"':''?> href="smart_pabili_v3.php?view=pricing&amp;secure=<?=e($key)?>"><?=e($label)?></a><?php endforeach;?></div></details>
 <details><summary>OTHER CONTROLS</summary><div><a href="smart_pabili_v3.php">Payment &amp; Store Models</a><?php if($canMaster):?><a href="smart_pabili_v3.php?view=pricing#store-payment-form">PayMongo API Check</a><?php endif;?><a href="account.php">My Account</a></div></details></nav>
 <div class="mp-content sf-content"><h2 class="sf-title"><?=e($secureCategories[$secureTab])?></h2><p class="sf-help">Outgoing LIVE transfers remain locked pending verified provider integration. Input amounts ending in “cents” are centavos (100 = ₱1). Existing approvals and evidence requirements apply.</p><?php if($error):?><p role="alert" class="alert"><?=e($error)?></p><?php endif;?>
<?php if($secureTab==='readiness'):?><section class="panel" id="cod-readiness">
<h2>COD Booking Readiness</h2>
<p>Start here when a rider cannot accept a Smart Pabili COD job. COD capacity is a collection limit, not store payment money. An approved personal GCash account verifies the receiver, not an outgoing transfer.</p>
<p><strong>Rider-funded COD:</strong> the rider may pay the store using personal funds, record the real receipt and collect customer cash. AYOO-funded electronic transfers require separate provider and funding approval.</p>
<table style="width:100%;border-collapse:collapse"><thead><tr><th scope="col" style="text-align:left">Requirement</th><th scope="col" style="text-align:left">Status / next step</th></tr></thead><tbody>
<?php foreach($codChecks as [$label,$ready,$next]):?><tr style="border-bottom:1px solid #ddd"><td style="padding:10px"><?=e($label)?></td><td style="padding:10px"><strong style="color:<?=$ready?'#16744b':'#a53b21'?>"><?=$ready?'Ready':'Needs setup'?></strong><?php if(!$ready):?><br><?=e($next)?><?php endif;?></td></tr><?php endforeach;?>
</tbody></table>
<?php if($canEnableLiveCash):?><form method="post" style="margin-top:12px"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="live_cash_cod"><input type="hidden" name="enable" value="<?=$liveCashEnabled?'0':'1'?>"><p>Rider pays using their own funds; AYOO never transfers money automatically. Existing COD and purchase safeguards remain.</p><button class="btn <?=$liveCashEnabled?'danger':'primary'?>"><?=$liveCashEnabled?'Disable dedicated rider-funded COD':'Enable LIVE rider-funded COD'?></button></form><?php endif;?>
<?php if(!$cashReady):?><form method="post" style="margin-top:12px"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="cash_install"><button class="btn primary">Install Cash Advance Ledger</button></form><?php endif;?>
<p><a href="?view=pricing&amp;secure=devices">Rider device approval</a> · <a href="?view=pricing&amp;secure=policy">Model 2 policy</a> · <a href="pabili_partners.php">Pabili Partners / GCash</a></p>
<h3>Unassigned COD orders</h3>
<?php if($codReadError):?><p role="alert">Some readiness data could not be loaded. Check the database schema and permissions.</p><?php endif;?>
<?php if(!$codRows):?><p>No unassigned V3 COD orders found in this payment mode.</p><?php endif;?>
<?php foreach($codRows as $row):?><article style="padding:12px 0;border-bottom:1px solid #ddd"><strong><?=e($row['order_no'])?> · Store #<?=(int)$row['vendor_id']?></strong><br>Store subtotal ₱<?=e(number_format((float)$row['subtotal'],2))?> · <?=e($row['funding_state']??'Missing funding record')?><br><span style="color:<?=$row['readiness']===null?'#16744b':'#a53b21'?>"><?=e($row['readiness']??'Cash purchase route ready; rider eligibility and device checks still apply.')?></span></article><?php endforeach;?>
</section><?php endif;?><?php if($secureTab==='fund'):?><section class="panel"><h2>Purchase Fund</h2><?php if(isset($fund['hold'])):?><p class="alert"><?=e($fund['hold'])?></p><?php else:?><div class="sf-metrics"><?php foreach(['available_cents'=>'Available purchase funds','reserved_cents'=>'Reserved','pending_cents'=>'Pending incoming','restricted_cents'=>'Restricted / liabilities','shortfall_cents'=>'Shortfall','unreflected_outgoing_cents'=>'Outgoing not yet reflected','spent_cents'=>'Spent'] as $k=>$label):if(!array_key_exists($k,$fund))continue;?><div><small><?=e($label)?></small><strong>₱<?=e(number_format((int)$fund[$k]/100,2))?></strong></div><?php endforeach;?></div><p><?=e((string)($fund['fund_source_label']??''))?> · Statement #<?=(int)($fund['snapshot_id']??0)?></p><?php endif;?><p>Pending incoming payments, COD allocation and rider earnings are never spendable Purchase Fund cash. Statements require two Finance reviewers and expire after five minutes.</p></section><?php endif;?>
<?php if($secureTab==='merchants'):?><section class="panel"><h2>Branch enrollment</h2><?php v3Start('store');v3Fields(['vendor_id'=>'Existing Vendor Portal store ID','pilot_area'=>'Pilot area','consent_evidence'=>'Participation/location evidence reference']);?><label>Classification<select name="classification"><option value="unaffiliated_chain">Admin-managed unaffiliated retail branch</option><option value="verified_pabili_partner">Verified small-store Pabili partner</option></select></label><?php v3End();?></section>
<section class="panel"><h2>Merchant QR verification / rotation</h2><p>Business/merchant QR Ph only. Personal GCash and InstaPay transfer QR are not accepted. Independently check the account owner and branch relationship. QR display text alone is insufficient. Rotation freezes old recipient approval. Do not paste passwords or identity documents.</p><?php v3Start('recipient');v3Fields(['vendor_id'=>'Store ID','qr_string'=>'Complete QR payload from independently verified store','label'=>'Verified account label','association_evidence'=>'Store/account association evidence','ownership_evidence'=>'Independent ownership check reference']);?><select name="recipient_kind"><option value="merchant_qr">Merchant QR Ph</option><option value="business_gcash">Business GCash</option></select><?php v3End();?></section><?php endif;?>
<?php if($secureTab==='fund'):?><section class="panel"><h2>Fund statement</h2><?php v3Start('fund');v3Fields(['available_cents'=>'Actual available balance (centavos)','pending_cents'=>'Pending incoming balance (centavos)','restricted_cents'=>'Restricted balance (centavos)','source_reference'=>'Authentic statement reference']);v3End();?></section><?php endif;?>
<?php if($secureTab==='devices'):?><section class="panel" id="rider-device-review"><h2>Rider device review</h2><p>Check the rider’s existing binding before proposing approval. Two Finance reviewers are still required.</p><form method="get"><input type="hidden" name="view" value="pricing"><input type="hidden" name="secure" value="devices"><label>Check rider device by Rider ID <input type="number" min="1" name="rider_id" value="<?=$lookupRider?:''?>" required></label><button class="btn primary">Check rider</button></form>
<?php if($codReadError):?><p class="alert">Some device/readiness data could not be loaded.</p><?php endif;?><?php if($deviceApproved!==null):?><p>Rider #<?=$lookupRider?>: <strong><?=$deviceApproved?'Approved device record exists':'No separate QR payment device record'?></strong>. Ordinary rider-funded LIVE COD can use the existing rider account if no separate device record exists. Outgoing QR payments still require an approved device.</p><?php endif;?>
<?php v3Start('device');v3Fields(['rider_id'=>'Rider ID','device_hash'=>'Installation binding shown in rider app']);v3End();?></section><?php endif;?>
<?php if($secureTab==='policy'):?><section class="panel" id="pilot-policy"><h2>Pilot policy</h2><?php v3Start('settings');?><select name="setting"><?php foreach(['model2_enabled','merchant_cap','rider_day_cap','recipient_day_cap','global_day_cap','fee_reserve','fee_verified','safety_buffer','pilot_areas'] as $key):?><option><?=e($key)?></option><?php endforeach;?></select><?php v3Fields(['value'=>'Value: 0/1, centavos, or comma-separated pilot areas']);v3End();?></section><?php endif;?>
<?php if($secureTab==='incidents'):?><section class="panel"><h2>Controlled exceptions</h2><?php v3Start('receiptless');v3Fields(['order_id'=>'Order ID','actual_cents'=>'Confirmed outgoing retail amount','itemized_note'=>'Itemized purchase details','store_acknowledgment'=>'Independently checked store acknowledgment']);v3End();v3Start('incident');v3Fields(['incident_id'=>'Incident ID']);?><select name="resolution"><option>evidence_reviewed</option><option>recovery_pending</option><option>closed_no_money_moved</option></select><?php v3End();?></section><?php endif;?>
<?php if($secureTab==='approvals'):?><section class="panel"><h2>Independent approval queue</h2><?php if(!$changes):?><p>No proposals in this mode.</p><?php endif;?><?php foreach($changes as $c):?><p>#<?=(int)$c['id']?> <?=e($c['kind'].' · '.$c['status'].' · '.$c['reason'])?> · proposed by <?=(int)$c['proposed_by']?></p><details class="sf-record"><summary>Review proposed values</summary><?php $preview=json_decode($c['payload_json'],true);if(!is_array($preview))$preview=[];unset($preview['qr_encrypted']);?><dl><?php foreach($preview as $key=>$val):?><dt><?=e(ucwords(str_replace('_',' ',(string)$key)))?></dt><dd><?=e(is_scalar($val)?(string)$val:(string)json_encode($val))?></dd><?php endforeach;?></dl></details><?php if($c['status']==='pending'&&(int)$c['proposed_by']!==$actor):?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="approve"><input type="hidden" name="change_id" value="<?=(int)$c['id']?>"><button class="btn primary">Independently approve #<?=(int)$c['id']?></button></form><?php endif;endforeach;?></section><?php endif;?>
<?php if($secureTab==='merchants'):?><section class="panel"><h2>Branches / emergency freeze</h2><?php if(!$stores):?><p>No enrolled branches.</p><?php endif;?><?php foreach($stores as $s):?><div class="sf-record"><strong>Store #<?=(int)$s['vendor_id']?></strong><p><?=e(ucwords(str_replace('_',' ',$s['classification'])))?> · <?=e($s['pilot_area'])?> · <?=$s['frozen']?'Frozen':($s['enabled']?'Enabled':'Disabled')?></p></div><form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="freeze"><input type="hidden" name="vendor_id" value="<?=(int)$s['vendor_id']?>"><input name="reason" placeholder="Freeze reason" required><button class="btn danger">Freeze branch now</button></form><?php endforeach;?></section><?php endif;?>
<?php if($secureTab==='advances'):?><section class="panel"><h2>Rider Personal Advances</h2>
<p>Personal cash and externally paid e-wallet advances are tracked separately from rider earnings and COD. Verify the receipt and pickup/drop-off photos. A second Finance reviewer must attest to an actual external reimbursement.</p>
<?php if(!$cashReady):?>
 <p>Install the cash-advance ledger once. Existing QR and orders remain unchanged.</p>
 <form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="cash_install"><button class="btn primary">Install Cash Advance Ledger</button></form>
<?php endif;?>
<?php if(!$cashClaims):?><p>No personal advances in this mode.</p><?php endif;?><?php foreach($cashClaims as $claim):?>
 <article class="panel">
  <p><strong>Claim #<?=(int)$claim['id']?> · Order <?=(int)$claim['order_id']?></strong><br>
  Rider #<?=(int)$claim['rider_id']?> · ₱<?=e(number_format(((int)$claim['amount_cents'])/100,2))?> · <?=e($claim['status'])?><br>
  Declared <?=e((string)$claim['declared_at_utc'])?><br>Source: <?=e(ayooSpPersonalWalletSource($claim))?><?php if(ayooSpPersonalWalletSource($claim)!=='rider_cash'):?> · Declared reference: <?=e(substr((string)$claim['request_key'],strlen(ayooSpPersonalWalletSource($claim))+1))?><?php endif;?></p>
  <?php if($claim['status']==='declared'):?>
  <p>Approve only after delivered order, exact cashier amount and independently reviewed receipt, pickup and drop-off images.</p>
  <form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="cash_review"><input type="hidden" name="claim_id" value="<?=(int)$claim['id']?>">
    <label>Evidence review notes <input name="reason" minlength="12" maxlength="1000" required></label>
    <button name="decision" value="approve" class="btn primary">Approve verified claim</button>
    <button name="decision" value="reject" class="btn danger">Dispute / open incident</button>
  </form>
  <?php elseif($claim['status']==='approved'):?>
    <?php if((int)$claim['reviewed_by']!==$actor):?>
    <form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="cash_review"><input type="hidden" name="decision" value="reimburse"><input type="hidden" name="claim_id" value="<?=(int)$claim['id']?>">
      <label>Verified bank/GCash transaction reference <input name="reimbursement_reference" minlength="8" maxlength="160" required></label>
      <label>Independent payout evidence checked <input name="reason" minlength="12" maxlength="1000" required></label>
      <button class="btn primary">Record actual external reimbursement</button>
    </form>
    <?php else:?><p>Second Finance reviewer required to record actual payout.</p><?php endif;?>
  <?php elseif($claim['status']==='reimbursed'):?>
    <?php if(str_starts_with((string)$claim['reimbursement_reference'],'COD-RETAINED-')):?>
      <p><strong>Recovered from customer COD cash.</strong> Rider kept the verified retail advance; no AYOO bank/GCash payout was sent. Check the net COD remittance in COD Management.</p>
    <?php else:?>
      <p>Verified external payout reference: <?=e((string)$claim['reimbursement_reference'])?></p>
    <?php endif;?>
  <?php endif;?>
 </article>
<?php endforeach;?>
</section><?php endif;?><?php if($secureTab==='reconciliation'):?><section class="panel"><h2>Reconciliation</h2><div class="sf-table"><table><thead><tr><th>Order</th><th>Order status</th><th>Secure state</th><th>Finance state</th><th>Retail</th><th>Fee</th><th>Collected</th><th>Refunded</th></tr></thead><tbody><?php foreach($orders as $o):?><tr><td><?=e($o['order_no'])?> (#<?=(int)$o['id']?>)</td><td><?=e($o['status'])?></td><td><?=e($o['secure_state'])?></td><td><?=e($o['financial_state'])?></td><?php foreach(['actual_cents','secure_fee_cents','collected_cents','refunded_cents'] as $key):?><td><?=$o[$key]===null?'—':'₱'.e(number_format((int)$o[$key]/100,2))?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></div><?php if(!$orders):?><p>No orders in this mode.</p><?php endif;?><p>Delivery, customer receipt, reviewed evidence, exact outgoing payment and no open incident are required for earnings release.</p><form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="settle"><input type="number" name="order_id" placeholder="Order ID" required><button class="btn primary">Recheck settlement</button></form></section><?php endif;?>
<?php if($secureTab==='evidence'):?><section class="panel"><h2>Private evidence review</h2><?php if(!$proofs):?><p>No proof records in this mode.</p><?php endif;?><?php foreach($proofs as $p):?><p>Order <?=(int)$p['order_id']?> · <?=e($p['kind'].' · '.$p['state'])?> · <a href="?proof_id=<?=(int)$p['id']?>" target="_blank" rel="noopener">View protected photo</a></p><form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="proof_review"><input type="hidden" name="proof_id" value="<?=(int)$p['id']?>"><input name="reason" placeholder="What was checked" required><button name="decision" value="accept">Accept evidence</button><button name="decision" value="reject">Flag for investigation</button></form><?php endforeach;?></section><?php endif;?><?php if($secureTab==='incidents'):?><section class="panel"><h2>Incidents / recovery holds</h2><?php if(!$incidents):?><p>No incidents in this mode.</p><?php endif;?><?php foreach($incidents as $i):?><article class="panel"><p><b>Order <?=(int)$i['order_id']?> · <?=e($i['kind'])?></b><br><?=e($i['status'].' · '.$i['note'])?></p><?php if(!$mode&&$i['status']==='open'):?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="close_test_incident"><input type="hidden" name="incident_id" value="<?=(int)$i['id']?>"><input name="reason" placeholder="Why no TEST money moved" minlength="10" required><button class="btn ghost">Reset TEST hold</button></form><?php endif;?></article><?php endforeach;?></section><?php endif;?></div></div></div></main></div><script src="assets/admin.js?v=24"></script></body></html>
