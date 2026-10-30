<?php
declare(strict_types=1);

require_once __DIR__.'/_pabili_catalog.php';

/** Prepare one Admin-managed Smart Pabili branch after its exact GPS pin is saved. */
function ayooSoActivateSmartBranch(PDO $p,string $key,int $actor):string {
    $b=ayooSoBranch($p,$key);
    if(!$b||$b['model']!=='smart_pabili')return 'not_smart_pabili';
    if(!ayooBrandPoint($b['latitude'],$b['longitude']))return 'needs_gps';
    if(!ayooPcReady($p)||!ayooSpReady($p)||!ayooSpV3Ready($p))return 'needs_setup';
    $kind=in_array($b['service_kind'],['food','mart','pharmacy','other'],true)?$b['service_kind']:'other';
    $note='Automatically prepared from Store Organizer with an explicit pickup GPS pin.';
    $city=ayooFindServiceCityByPoint($p,(float)$b['latitude'],(float)$b['longitude'],'vendor');
    $p->prepare("UPDATE ayoo_food_branch_candidates SET location_status='pin_verified',allow_public_display=1 WHERE branch_key=?")->execute([$key]);
    $p->prepare("UPDATE ayoo_so_branches SET status='active',pin_verified=1,owner_verified=1,coverage_km=COALESCE(coverage_km,7),pickup_eta_minutes=COALESCE(pickup_eta_minutes,20),review_note=COALESCE(NULLIF(review_note,''),?),revision=? WHERE branch_key=?")->execute([$note,ayooSoRevision($p),$key]);
    $p->prepare("UPDATE ayoo_brand_branch_reviews SET service_city_id=?,menu_source='Admin Store Organizer',permission_note=?,max_route_km=COALESCE(max_route_km,7),reviewed_by=?,reviewed_at=UTC_TIMESTAMP(),revision=revision+1 WHERE branch_key=?")->execute([$city['id']??null,$note,$actor,$key]);
    $p->prepare('INSERT INTO ayoo_pabili_catalog_stores(branch_key,category,listed,pickup_verified,checkout_enabled,review_note,updated_by) VALUES(?,?,1,1,1,?,?) ON DUPLICATE KEY UPDATE category=VALUES(category),listed=1,pickup_verified=1,checkout_enabled=1,review_note=VALUES(review_note),updated_by=VALUES(updated_by),revision=revision+1')->execute([$key,$kind,$note,$actor]);
    $row=null;
    foreach(ayooPcRows($p) as $candidate)if($candidate['branch_key']===$key){$row=$candidate;break;}
    if(!$row)throw new RuntimeException('Automatic Smart Pabili branch setup could not load this branch.');
    $vendor=ayooPcSyncBridge($p,$row,$actor);
    $p->prepare("UPDATE vendors SET business_type=?,address=?,latitude=?,longitude=?,is_open=1,fulfillment_mode='smart_pabili' WHERE id=?")->execute([$kind,$b['address_text'],$b['latitude'],$b['longitude'],$vendor]);
    $p->prepare('UPDATE ayoo_pabili_catalog_stores SET vendor_id=?,listed=1,pickup_verified=1,checkout_enabled=1,revision=revision+1 WHERE branch_key=?')->execute([$vendor,$key]);
    return 'activated';
}
