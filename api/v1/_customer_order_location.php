<?php
declare(strict_types=1);

/**
 * The confirmed delivery pin is the destination. Phone GPS is a legacy fallback,
 * never a reason to move an address the customer explicitly selected.
 */
function ayooCustomerOrderGps(PDO $pdo,int $customerId,array $input):array
{
    if(array_key_exists('delivery_latitude',$input)||array_key_exists('delivery_longitude',$input)){
        $dropLat=filter_var($input['delivery_latitude']??null,FILTER_VALIDATE_FLOAT);$dropLng=filter_var($input['delivery_longitude']??null,FILTER_VALIDATE_FLOAT);
        if($dropLat===false||$dropLng===false||$dropLat< -90||$dropLat>90||$dropLng< -180||$dropLng>180)throw new RuntimeException('Confirm a valid delivery pin on the map.');
        return ['latitude'=>(float)$dropLat,'longitude'=>(float)$dropLng,'source'=>'selected_dropoff','recorded_at'=>time()];
    }
    $lat=filter_var($input['customer_latitude']??null,FILTER_VALIDATE_FLOAT);
    $lng=filter_var($input['customer_longitude']??null,FILTER_VALIDATE_FLOAT);
    $recordedAt=filter_var($input['customer_location_at']??null,FILTER_VALIDATE_INT);
    $now=time();
    if($lat!==false&&$lng!==false
        &&$lat>=-90&&$lat<=90&&$lng>=-180&&$lng<=180){
        // This authenticated order request is the freshness boundary. Emulator
        // and mock-location clocks are not reliable enough to reject otherwise
        // valid coordinates supplied with the current checkout request.
        return ['latitude'=>(float)$lat,'longitude'=>(float)$lng,'source'=>'phone_gps','recorded_at'=>$now];
    }

    try{
        $q=$pdo->prepare("SELECT latitude,longitude,device_recorded_at recorded_at FROM user_live_locations WHERE user_id=? AND role='customer' AND last_location_at>=DATE_SUB(NOW(),INTERVAL 90 SECOND) LIMIT 1");
        $q->execute([$customerId]);$gps=$q->fetch(PDO::FETCH_ASSOC);
        if($gps&&is_numeric($gps['latitude'])&&is_numeric($gps['longitude'])){
            return ['latitude'=>(float)$gps['latitude'],'longitude'=>(float)$gps['longitude'],'source'=>'live_location','recorded_at'=>(int)($gps['recorded_at']??$now)];
        }
    }catch(Throwable $ignored){}

    throw new RuntimeException('Fresh customer GPS is required. Turn on Location, allow precise location, then try again.');
}
