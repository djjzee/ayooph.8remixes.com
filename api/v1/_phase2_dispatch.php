<?php
declare(strict_types=1);
require_once __DIR__.'/_phase2_delivery.php';
require_once __DIR__.'/_phase5_cod.php';

/** Normal order offers only. Legacy, Pabili and Pharmacy stay unchanged. */
function ayooPhase2CodCheck(PDO $pdo,array $settings,array $rider,array $order):void {
 if((string)$order['payment_method']!=='cod')return;
 if(ayooP5Enabled()){ayooP5CheckOffer($pdo,(int)$rider['rider_id'],ayooCodNetExposure($pdo,'order',(int)$order['id'],$order['total']),$settings);return;}
 $userId=(int)$rider['user_id'];$riderId=(int)$rider['rider_id'];
 if((string)($settings['require_verified_rider_cod']??'0')==='1') {
  $q=$pdo->prepare("SELECT COUNT(*) FROM partner_applications WHERE user_id=? AND partner_type='rider' AND status='approved'");$q->execute([$userId]);
  if(!(int)$q->fetchColumn())throw new RuntimeException('COD requires an approved rider account.');
 }
 if((string)($settings['block_over_limit_cod']??'0')!=='1'&&(string)($settings['block_overdue_cod']??'0')!=='1')return;
 // Existing COD liabilities across all three service categories, less confirmed remittances.
 $sql="SELECT COALESCE(SUM(amount),0) money FROM (
 SELECT total amount FROM orders WHERE rider_id=? AND payment_method='cod' AND status IN ('rider_assigned','picked_up','on_the_way','delivered')
 UNION ALL SELECT total FROM pabili_requests WHERE rider_id=? AND payment_method='cod' AND status IN ('rider_assigned','arrived_at_shop','purchased','on_the_way','delivered')
 UNION ALL SELECT total FROM pharmacy_requests WHERE rider_id=? AND payment_method='cod' AND status IN ('rider_assigned','arrived_at_pharmacy','picked_up','on_the_way','delivered')
 ) a";
 $q=$pdo->prepare($sql);$q->execute([$riderId,$riderId,$riderId]);$liability=(float)$q->fetchColumn();
 $q=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM rider_cod_remittances WHERE rider_id=? AND status='confirmed'");$q->execute([$riderId]);$confirmed=(float)$q->fetchColumn();
 $outstanding=max(0.0,$liability-$confirmed);
 if(($settings['block_over_limit_cod']??'0')==='1'&&$outstanding+(float)$order['total']>(float)$settings['rider_cod_limit']+0.001)throw new RuntimeException('COD capacity limit reached for this rider.');
 if(($settings['block_overdue_cod']??'0')==='1'&&$outstanding>0.001) {
  // Conservative age check (aggregate remittance records do not allocate payment to each order).
  $q=$pdo->prepare("SELECT MIN(delivered_at) FROM (SELECT updated_at delivered_at FROM orders WHERE rider_id=? AND payment_method='cod' AND status='delivered' UNION ALL SELECT delivered_at FROM pabili_requests WHERE rider_id=? AND payment_method='cod' AND status='delivered' UNION ALL SELECT delivered_at FROM pharmacy_requests WHERE rider_id=? AND payment_method='cod' AND status='delivered') a");
  $q->execute([$riderId,$riderId,$riderId]);$earliest=$q->fetchColumn();
  if($earliest&&time()-strtotime((string)$earliest)>(int)$settings['remittance_deadline_hours']*3600)throw new RuntimeException('Overdue COD remittance requires Admin review.');
 }
}

function ayooPhase2Offer(PDO $pdo,array $row,array $rider,array $settings):array {
 $rLat=isset($rider['current_latitude'])?(float)$rider['current_latitude']:null;
 $rLng=isset($rider['current_longitude'])?(float)$rider['current_longitude']:null;
 $vLat=isset($row['vendor_latitude'])?(float)$row['vendor_latitude']:null;
 $vLng=isset($row['vendor_longitude'])?(float)$row['vendor_longitude']:null;
 if(!ayooPhase2Coords($rLat,$rLng)||!ayooPhase2Coords($vLat,$vLng))throw new RuntimeException('Fresh GPS and vendor map pins are required.');
 $approved=$pdo->prepare("SELECT 1 FROM partner_applications WHERE user_id=? AND partner_type='rider' AND status='approved' LIMIT 1");$approved->execute([(int)$rider['user_id']]);
 if(!$approved->fetchColumn())throw new RuntimeException('Only approved riders can receive this delivery.');
 $pdo->prepare('INSERT IGNORE INTO ayoo_phase2_dispatch(order_id,first_offer_at) VALUES (?,UTC_TIMESTAMP())')->execute([(int)$row['id']]);
 $q=$pdo->prepare('SELECT TIMESTAMPDIFF(SECOND,first_offer_at,UTC_TIMESTAMP()) FROM ayoo_phase2_dispatch WHERE order_id=?');$q->execute([(int)$row['id']]);
 $seconds=(int)$q->fetchColumn();$radius=ayooPhase2DispatchRadius($settings,$seconds);
 // GPS great-circle is only a low-cost lower-bound filter, never used for charges/incentives.
 $dLat=deg2rad($vLat-$rLat);$dLng=deg2rad($vLng-$rLng);$h=sin($dLat/2)**2+cos(deg2rad($rLat))*cos(deg2rad($vLat))*sin($dLng/2)**2;
 $lowerBound=6371.0088*2*atan2(sqrt($h),sqrt(max(0.0,1-$h)));
 if($lowerBound>$radius+0.01)throw new RuntimeException('Outside current rider search radius.');
 ayooPhase2CodCheck($pdo,$settings,$rider,$row);
 $route=ayooPhase2Route($rLat,$rLng,$vLat,$vLng);
 if($route['distance_meters']>$radius*1000+0.001)throw new RuntimeException('Routed pickup is outside current search radius.');
 return ['distance_meters'=>$route['distance_meters'],'distance_km'=>round($route['distance_meters']/1000,3),'pickup_eta_seconds'=>$route['duration_seconds'], 'incentive'=>ayooPhase2PickupPay($settings,$route['distance_meters']),'search_radius_km'=>$radius];
}
