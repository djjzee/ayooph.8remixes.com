<?php
declare(strict_types=1);
require_once __DIR__.'/_store_organizer_catalog.php';
// Store Organizer uses the shared Pabili road-distance and coverage helpers.
// Checkout/payment callbacks may load this file directly, so do not rely on a
// storefront page having loaded the helper earlier in the request.
require_once __DIR__.'/_pabili_catalog.php';
require_once __DIR__.'/_rider_identity_state.php';
require_once __DIR__.'/_vendor_visibility.php';
require_once __DIR__.'/_brand_hours.php';
final class AyooRidersUnavailable extends RuntimeException {
    public function __construct(public readonly string $reasonCode='no_nearby_rider'){
        parent::__construct(match($reasonCode){
            'approved_purchase_device_required'=>'A nearby rider still needs Smart Pabili payment-device approval. Please contact AYOO support.',
            'rider_session_required','session_expired'=>'A nearby rider needs to reconnect the Rider app and go online again.',
            'gps_expired','gps_unavailable'=>'Waiting for a nearby rider to refresh their GPS location. Please try again shortly.',
            'rider_daily_identity_required'=>'Nearby riders need to complete their daily online verification.',
            'shopping_requires_idle_rider','active_or_queue_conflict'=>'Nearby riders are finishing another booking. Please try again shortly.',
            'routing_unavailable'=>'The rider pickup route could not be checked. Please try again shortly.',
            'cod_allocation_unavailable'=>'Nearby riders do not have enough available COD allocation for this order. Choose E-wallet or AYOO Pay, or try again shortly.',
            'dispatch_disabled','dispatch_unavailable'=>'Rider dispatch is temporarily unavailable. Please contact AYOO support.',
            default=>AYOO_SO_RIDER_MESSAGE,
        });
    }
}
function ayooSoRiderFailureCode(string $message):string {
    $code=trim(explode(':',$message,2)[0]);
    if(in_array($code,['approved_purchase_device_required','rider_session_required','gps_expired','gps_unavailable','rider_daily_identity_required','shopping_requires_idle_rider','active_or_queue_conflict','outside_pickup_radius','outside_pickup_eta','account_not_approved','vehicle_not_verified','outside_service_area','riders_disabled','service_area_inactive','configured_test_rider_required','shopping_funds_or_cod_reconciliation_pending'],true))return $code;
    if(str_contains(strtolower($message),'session'))return 'session_expired';
    if(preg_match('/routing|route|travel time|Routes API/i',$message))return 'routing_unavailable';
    if(preg_match('/allocation|COD|remittance/i',$message))return 'cod_allocation_unavailable';
    return 'rider_not_ready';
}
/** Read-only synthetic booking; never inserts offers, reserves riders or holds money. */
function ayooSoRiderPreflight(PDO $p,array $branch,array $delivery,float $lat,float $lng,string $payment='gcash',float $total=0,?array &$diagnostics=null):?array {
    $diagnostics=['nearby_count'=>0,'reason_code'=>'no_nearby_rider','rejections'=>[]];
    require_once __DIR__.'/_smart_dispatch.php';
    if(!ayooSmartDispatchReady($p)){$diagnostics['reason_code']='dispatch_unavailable';return null;}
    $s=ayooSmartDispatchSettings($p);if(!$s['enabled']){$diagnostics['reason_code']='dispatch_disabled';return null;}
    $defaults=ayooSoJson($branch['defaults_json']??null);$limits=ayooPcLimits($p);
    $s['max_pickup_radius_km']=min((float)$s['max_pickup_radius_km'],$limits['pickup_km']);$s['max_pickup_eta_minutes']=min((float)$s['max_pickup_eta_minutes'],(float)($branch['pickup_eta_minutes']??$defaults['pickup_eta_minutes']??20));
    $booking=['id'=>0,'service'=>'order','status'=>'ready_for_pickup','rider_id'=>null,'payment_method'=>$payment,'payment_status'=>$payment==='cod'?'unpaid':'paid','total'=>$total,'pickup_latitude'=>$branch['latitude'],'pickup_longitude'=>$branch['longitude'],'delivery_latitude'=>$lat,'delivery_longitude'=>$lng,'pickup_to_dropoff_km'=>$delivery['distance_meters']/1000,'pickup_name'=>$branch['display_name'].' Â· '.$branch['branch_name'],'pickup_address'=>$branch['address_text'],'vendor_id'=>(int)$branch['vendor_id']];
    // Same rider query and Candidate scoring as Smart Dispatch; no offer-history writes.
    $latSpan=(float)$s['max_pickup_radius_km']/110.0;$lngSpan=$latSpan/max(0.01,abs(cos(deg2rad((float)$branch['latitude']))));
    $riders=$p->prepare("SELECT r.id rider_id,r.user_id,r.vehicle_type,r.online_status,r.auto_accept_enabled,r.current_latitude,r.current_longitude,r.last_location_at,r.dispatch_available_since,r.updated_at,TIMESTAMPDIFF(SECOND,r.last_location_at,NOW()) gps_age_seconds,u.status account_status,COALESCE((SELECT pa.status FROM partner_applications pa WHERE pa.user_id=r.user_id AND pa.partner_type='rider' ORDER BY pa.id DESC LIMIT 1),'approved') application_status FROM riders r JOIN users u ON u.id=r.user_id WHERE r.online_status IN('online','busy') AND u.status='active' AND r.current_latitude BETWEEN ? AND ? AND r.current_longitude BETWEEN ? AND ? ORDER BY r.id");$riders->execute([(float)$branch['latitude']-$latSpan,(float)$branch['latitude']+$latSpan,(float)$branch['longitude']-$lngSpan,(float)$branch['longitude']+$lngSpan]);$rows=$riders->fetchAll(PDO::FETCH_ASSOC);
    $diagnostics['nearby_count']=count($rows);
    $best=null;foreach($rows as $r){try{
        $candidate=ayooSmartDispatchCandidate($p,$booking,$r,$s,$branch);
        if(!ayooPcDistanceAllowed($limits,(int)$delivery['distance_meters'],$candidate['pickup_distance_meters'])){$diagnostics['rejections']['outside_pickup_radius']=($diagnostics['rejections']['outside_pickup_radius']??0)+1;continue;}
        if(!$best||$candidate['score']>$best['score']||($candidate['score']===$best['score']&&$candidate['pickup_eta_seconds']<$best['pickup_eta_seconds']))$best=$candidate;
    }catch(RuntimeException $e){if($e instanceof PDOException)throw $e;$code=ayooSoRiderFailureCode($e->getMessage());$diagnostics['rejections'][$code]=($diagnostics['rejections'][$code]??0)+1;}}
    if($best)$diagnostics['reason_code']='eligible';
    elseif($diagnostics['rejections']){arsort($diagnostics['rejections']);$diagnostics['reason_code']=(string)array_key_first($diagnostics['rejections']);}
    return $best;
}
function ayooSoRiderPolicy(PDO $p,array $branch,array $booking,int $rider,bool $preflight):void {
    if($preflight&&((int)$booking['id']!==0||($booking['service']??'')!=='order'))throw new LogicException('Invalid branch preflight context.');
    $identity=ayooRiderIdentityState($p,$rider);if($identity['enabled']&&(!$identity['enrolled']||!$identity['verified_today']))throw new RuntimeException('rider_daily_identity_required');
    if(!$preflight||$branch['model']!=='smart_pabili')return;
    $catalogTest=ayooSpCatalogTestCheckout($p,(int)$branch['vendor_id']);
    if(!ayooSpV3Ready($p)||(!$catalogTest&&!ayooPcProviderReady($p)&&!ayooSpV3CashCheckoutReady($p,(int)$branch['vendor_id'])))throw new RuntimeException('verified_purchase_setup_required');
    if(ayooSmartDispatchActiveJob($p,$rider)||ayooSmartDispatchHasQueue($p,$rider))throw new RuntimeException('shopping_requires_idle_rider');
    if($catalogTest)ayooSpCatalogTestRiderSession($p,$rider);
    else{$q=$p->prepare("SELECT 1 FROM ayoo_sp_v3_devices WHERE rider_id=? AND status='approved'");$q->execute([$rider]);if(!$q->fetchColumn())throw new RuntimeException('approved_purchase_device_required');}
    if(!$catalogTest&&function_exists('ayooSpSandboxEnabled')&&ayooSpSandboxEnabled($p)&&((int)ayooSpSandboxConfig($p)['rider_id']!==$rider))throw new RuntimeException('configured_test_rider_required');
}
function ayooSoOrderContext(PDO $p,array $booking):?array {
    if(($booking['service']??'')!=='order'||(int)($booking['id']??0)<1||!ayooSoReady($p))return null;
    $q=$p->prepare('SELECT snapshot_json FROM ayoo_so_order_branches WHERE order_id=?');$q->execute([(int)$booking['id']]);$json=$q->fetchColumn();return $json===false?null:ayooSoJson((string)$json);
}
function ayooSoOverlayBooking(PDO $p,array $booking):array {
    $ctx=ayooSoOrderContext($p,$booking);if(!$ctx)return $booking;
    $booking['pickup_name']=$ctx['name'];$booking['pickup_address']=$ctx['address'];$booking['pickup_latitude']=$ctx['latitude'];$booking['pickup_longitude']=$ctx['longitude'];$booking['fulfillment_mode']=$ctx['model'];$booking['organizer_branch_key']=$ctx['branch_key'];if(array_key_exists('delivery_latitude',$ctx)){$booking['delivery_latitude']=$ctx['delivery_latitude'];$booking['delivery_longitude']=$ctx['delivery_longitude'];$booking['dropoff_address']=$ctx['delivery_address'];}return $booking;
}
function ayooSoDispatchLimit(PDO $p,array $booking,array $route,?array $preflight=null):void {
    $ctx=$preflight?null:ayooSoOrderContext($p,$booking);if(!$ctx)return;
    $leg=ayooPhase2Route((float)$ctx['latitude'],(float)$ctx['longitude'],(float)$booking['delivery_latitude'],(float)$booking['delivery_longitude']);
    if(!ayooPcDistanceAllowed($ctx['limits'],(int)$leg['distance_meters'],(int)$route['distance_meters']))throw new RuntimeException('Branch road-distance coverage exceeded.');
    $maxPickupMinutes=($ctx['model']??'')==='smart_pabili'?90:(int)$ctx['pickup_eta_minutes'];
    if($route['duration_seconds']===null||$route['duration_seconds']>$maxPickupMinutes*60)throw new RuntimeException('Branch pickup ETA exceeded.');
}
function ayooSoBindOrder(PDO $p,array $order):void {
    if(!ayooSoPublicReady($p))return;$b=ayooSoBranchVendor($p,(int)$order['vendor_id']);if(!$b)return;if(!$p->inTransaction())throw new LogicException('Branch order snapshot requires a transaction.');
    $limits=ayooPcLimits($p);$defaults=ayooSoJson($b['defaults_json']);
    $pickupEtaMinutes=$b['model']==='smart_pabili'?90:(int)($b['pickup_eta_minutes']??$defaults['pickup_eta_minutes']??20);
    $p->prepare('INSERT INTO ayoo_so_order_branches(order_id,branch_key,snapshot_json) VALUES(?,?,?)')->execute([$order['id'],$b['branch_key'],json_encode(['branch_key'=>$b['branch_key'],'brand_slug'=>$b['brand_slug'],'name'=>$b['display_name'].' Â· '.$b['branch_name'],'address'=>$b['address_text'],'latitude'=>$b['latitude'],'longitude'=>$b['longitude'],'model'=>$b['model'],'revision'=>$b['revision'],'limits'=>$limits,'pickup_eta_minutes'=>$pickupEtaMinutes,'dispatch_timeout_minutes'=>(int)($defaults['dispatch_timeout_minutes']??15),'delivery_address'=>$order['delivery_address']??null,'delivery_latitude'=>$order['delivery_latitude']??null,'delivery_longitude'=>$order['delivery_longitude']??null],JSON_THROW_ON_ERROR)]);
}
function ayooSoAssertCheckout(PDO $p,int $vendor,?float $lat,?float $lng,string $payment='gcash',float $total=0,?float $purchaseSubtotal=null,string $fulfillment='delivery'):void {
    ayooRequirePublicVendor($p,$vendor);
    if(!ayooSoPublicReady($p)||!($b=ayooSoBranchVendor($p,$vendor)))return;
    $modeColumn=ayooSpReady($p)?'v.fulfillment_mode':"'partner_vendor' fulfillment_mode";
    $q=$p->prepare('SELECT s.revision,s.model,s.status,s.pin_verified,s.owner_verified,v.is_open,'. $modeColumn .',u.status account_status,br.status brand_status,t.active type_active FROM ayoo_so_branches s JOIN vendors v ON v.id=s.vendor_id JOIN users u ON u.id=v.user_id JOIN ayoo_so_brands br ON br.brand_slug=s.brand_slug JOIN ayoo_so_store_types t ON t.id=br.type_id WHERE s.vendor_id=?'.($p->inTransaction()?' FOR UPDATE':''));$q->execute([$vendor]);$current=$q->fetch(PDO::FETCH_ASSOC);
    if($b['model']==='smart_pabili'&&!ayooPcPartnerDiscoveryAllowed($p,(string)$b['brand_slug'],(string)$b['branch_key']))throw new RuntimeException('This Pabili store is temporarily hidden.');
    $catalogTest=ayooSpCatalogTestCheckout($p,$vendor);
    $testPabili=$current&&$current['model']==='smart_pabili'&&($catalogTest||ayooSpSandboxCodCheckout($p,$vendor));
    $currentOwnerReady=$current&&($current['model']==='smart_pabili'||(bool)$current['owner_verified']);$currentPinReady=$current&&($testPabili||(bool)$current['pin_verified']);
    if(!$current||(int)$current['revision']!==(int)$b['revision']||$current['model']!==$current['fulfillment_mode']||$current['account_status']!=='active'||!$current['is_open']||$current['brand_status']!=='active'||!$current['type_active']||(!$catalogTest&&$current['status']!=='active')||!$currentPinReady||!$currentOwnerReady)throw new RuntimeException('This store is not ready for checkout.');
    $ownerReady=$b['model']==='smart_pabili'||(bool)$b['owner_verified'];$pinReady=$testPabili||(bool)$b['pin_verified'];
    if((!$catalogTest&&$b['status']!=='active')||$b['brand_status']!=='active'||!$b['type_active']||!$pinReady||!$ownerReady)throw new RuntimeException('This store is not ready for checkout.');
    if(ayooBrandOperatingStatus($p,$b['branch_key'])['operating_is_open']!==true)throw new RuntimeException('This branch is outside its opening hours.');
    if($fulfillment==='pickup'){if($b['model']!=='partner_vendor')throw new RuntimeException('Smart Pabili requires rider delivery.');$review=ayooBrandReviewForVendor($p,$vendor,$p->inTransaction());if(!$review||!ayooBrandApproved($review)||!ayooFindServiceCityByPoint($p,(float)$b['latitude'],(float)$b['longitude'],'vendor'))throw new RuntimeException('This pickup branch is unavailable.');return;}
    if(!ayooBrandPoint($lat,$lng)||!($route=ayooPcRoute($p,$b,(float)$lat,(float)$lng)))throw new RuntimeException('This branch is unavailable near your delivery address.');
    if($b['model']==='partner_vendor'){$review=ayooBrandReviewForVendor($p,$vendor,$p->inTransaction());if(!$review||!ayooBrandApproved($review))throw new RuntimeException('This partner branch is not approved for ordering.');}
    $defaults=ayooSoJson($b['defaults_json']);
    if($b['model']==='smart_pabili'&&($purchaseSubtotal??$total)>0)ayooPcPurchasePreflight($p,$vendor,(int)round(($purchaseSubtotal??$total)*100));
    // Rider absence is a dispatch state after checkout, not a payment error.
    if($b['model']==='smart_pabili'){if(!ayooPabiliFlowReady($p))throw new RuntimeException('Import the Pabili finding-rider SQL patch before checkout.');return;}
    $diagnostics=null;
    if(!ayooSoRiderPreflight($p,$b,$route,(float)$lat,(float)$lng,$payment,$total,$diagnostics)){
        error_log('[AYOO Pabili rider preflight] '.json_encode(['vendor_id'=>$vendor,'payment_method'=>$payment]+($diagnostics??[]),JSON_UNESCAPED_SLASHES));
        throw new AyooRidersUnavailable($diagnostics['reason_code']??'no_nearby_rider');
    }
}
function ayooSoPaymentSnapshot(PDO $p,int $vendor):array {
    if(!ayooSoPublicReady($p)||!($b=ayooSoBranchVendor($p,$vendor)))return [];
    return ['branch_key'=>$b['branch_key'],'brand_slug'=>$b['brand_slug'],'vendor_id'=>$vendor,'revision'=>(int)$b['revision'],'latitude'=>(string)$b['latitude'],'longitude'=>(string)$b['longitude'],'model'=>$b['model']];
}
function ayooSoValidatePaidBranch(PDO $p,array $store):void {
    $saved=$store['organizer_snapshot']??[];$current=ayooSoPaymentSnapshot($p,(int)$store['vendor_id']);
    if(($saved||$current)&&$saved!==$current)throw new RuntimeException('Selected branch changed while paying. Payment requires review/refund; your branch was not replaced.');
}
function ayooSoRiderError(Throwable $e):?array {
    return $e instanceof AyooRidersUnavailable?['success'=>false,'title'=>'Rider availability','message'=>$e->getMessage(),'code'=>'RIDERS_UNAVAILABLE','reason_code'=>$e->reasonCode,'retryable'=>true]:null;
}
/** Called by the existing dispatch worker. Reuses the current stock and refund ledgers. */
function ayooSoDispatchTimeout(PDO $p,array $booking):bool {
    if(($booking['service']??'')==='order'&&ayooSpIsOrder($p,(int)($booking['id']??0))&&ayooPabiliFlowReady($p)){
        ayooPabiliMaintain($p,(int)$booking['id']);$q=$p->prepare('SELECT status FROM orders WHERE id=?');$q->execute([$booking['id']]);return $q->fetchColumn()==='cancelled';
    }
    $ctx=ayooSoOrderContext($p,$booking);if(!$ctx)return false;
    if($p->inTransaction())throw new LogicException('Dispatch timeout requires its own transaction.');
    $p->beginTransaction();try{
        $q=$p->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');$q->execute([$booking['id']]);$o=$q->fetch(PDO::FETCH_ASSOC);
        if(!$o||$o['status']!=='ready_for_pickup'||$o['rider_id']!==null){$p->commit();return false;}
        $p->prepare('UPDATE ayoo_so_order_branches SET wait_started_at_utc=COALESCE(wait_started_at_utc,UTC_TIMESTAMP(6)) WHERE order_id=?')->execute([$o['id']]);
        $q=$p->prepare('SELECT TIMESTAMPDIFF(SECOND,wait_started_at_utc,UTC_TIMESTAMP(6)) FROM ayoo_so_order_branches WHERE order_id=?');$q->execute([$o['id']]);$seconds=(int)$q->fetchColumn();
        $timeout=max(3,min(60,(int)($ctx['dispatch_timeout_minutes']??15)))*60;if($seconds<$timeout){$p->commit();return false;}
        $note='Riders Unavailable: No eligible rider accepted within the dispatch window. Order cancelled; paid amount follows the existing AYOO Pay refund policy.';
        require_once __DIR__.'/_catalog.php';require_once __DIR__.'/_wallet.php';require_once __DIR__.'/_order_conversation.php';
        if(($ctx['model']??'')==='smart_pabili'){
            // The existing cancellation adapter preserves submitted/pending outflows for investigation.
            ayooSpCancelOperational($p,(int)$o['id'],0,$note);
            $q=$p->prepare('SELECT status FROM orders WHERE id=?');$q->execute([$o['id']]);if($q->fetchColumn()!=='cancelled'){$p->commit();return true;}
        }else{
            $p->prepare("UPDATE orders SET status='cancelled',updated_at=NOW() WHERE id=?")->execute([$o['id']]);
            ayooCatalogRestoreOrderStock($p,(int)$o['id'],'organizer-timeout:'.$o['id']);ayooWalletRefundCancelledOrder($p,(int)$o['id']);
        }
        $p->prepare("UPDATE ayoo_dispatch_offers SET state='invalidated',responded_at_utc=UTC_TIMESTAMP(6) WHERE service='order' AND service_id=? AND state='offered'")->execute([$o['id']]);
        $p->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'cancelled',NULL,?)")->execute([$o['id'],$note]);
        ayooOrderStatusSystemMessage($p,(int)$o['id'],'cancelled',AYOO_SO_RIDER_MESSAGE);
        $p->prepare('INSERT INTO ayoo_brand_directory_audit(actor_id,action,branch_key,details_json) VALUES(NULL,?,?,?)')->execute(['organizer.dispatch.timeout',$ctx['branch_key'],json_encode(['order_id'=>(int)$o['id'],'wait_seconds'=>$seconds],JSON_THROW_ON_ERROR)]);
        $p->commit();return true;
    }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}

/** Rider and customer tracking use the immutable pickup selected at checkout, even during rollout rollback. */
function ayooSoOverlayOrderRow(PDO $p,array $row):array {
    if(!empty($row['_organizer_pickup_loaded']))return $row;$row['_organizer_pickup_loaded']=true;
    $context=ayooSoOrderContext($p,['service'=>'order','id'=>$row['id']??0]);if(!$context)return $row;
    $row['business_name']=$context['name'];$row['vendor_name']=$context['name'];$row['vendor_address']=$context['address'];$row['vendor_latitude']=$context['latitude'];$row['vendor_longitude']=$context['longitude'];$row['organizer_branch_key']=$context['branch_key'];if(array_key_exists('delivery_latitude',$context)){$row['delivery_latitude']=$context['delivery_latitude'];$row['delivery_longitude']=$context['delivery_longitude'];$row['delivery_address']=$context['delivery_address'];}return $row;
}

/** Installed apps send offer IDs; immutable shopping items retain real products.id foreign keys. */
function ayooSoAlternativeKeys(PDO $p,int $order,array $alternatives):array {
    if(!$alternatives||!ayooSoReady($p))return $alternatives;
    $q=$p->prepare('SELECT snapshot_json FROM ayoo_so_order_branches WHERE order_id=?');$q->execute([$order]);if(!$q->fetchColumn())return $alternatives;
    $q=$p->prepare('SELECT product_id,configuration_snapshot FROM order_items WHERE order_id=?');$q->execute([$order]);$keys=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $item){$id=(int)$item['product_id'];$keys[$id]=$id;$snapshot=ayooSoJson($item['configuration_snapshot']);$offer=$snapshot['organizer']['offer_id']??null;if($offer)$keys[(int)$offer]=$id;}
    $out=[];foreach($alternatives as $id=>$choice){if(!isset($keys[(int)$id]))throw new InvalidArgumentException('A pre-approved alternative does not belong to this branch order.');$canonical=$keys[(int)$id];if(isset($out[$canonical])&&$out[$canonical]!==$choice)throw new InvalidArgumentException('Use one explicit pre-approved alternative per product.');$out[$canonical]=$choice;}return $out;
}
