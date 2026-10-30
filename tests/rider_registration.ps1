param([string]$BaseUrl='http://localhost/ayoo', [string]$Php='C:/wamp64/bin/php/php8.4.0/php.exe')
$ErrorActionPreference='Stop'
$suffix=[guid]::NewGuid().ToString('N').Substring(0,12)
$helper=Join-Path $PSScriptRoot 'rider_registration_fixture.php'
function Fixture($Action) {
    $output=& $Php -n -d extension_dir=C:/wamp64/bin/php/php8.4.0/ext -d extension=pdo_mysql -d extension=gd $helper $Action $suffix
    if($LASTEXITCODE -ne 0){throw "Fixture $Action failed: $output"}
    return $output
}
try {
    $fixture=Fixture 'setup' | ConvertFrom-Json
    $photos=@{}
    foreach($key in @('profile_image','or_image','cr_image','license_front_image','license_back_image','license_selfie_image','motor_front_image','motor_back_image','motor_side_image')){$photos[$key]=$fixture.image}
    $phoneDigits='9'+(([convert]::ToInt64($suffix,16) % 1000000000).ToString('D9'))
    $body=@{first_name='Registration';last_name='QA';middle_name='Test';email=$fixture.email;phone="0$phoneDigits";password='Test-only-Password123';vehicle_plate='qa1234';address='QA registration address';service_latitude=-58;service_longitude=10;verification=$photos}
    $uri=$BaseUrl.TrimEnd('/')+'/api/v1/rider/auth/register.php'
    $photos.Remove('profile_image')
    try { Invoke-WebRequest $uri -Method POST -ContentType 'application/json' -Body ($body|ConvertTo-Json -Depth 5 -Compress) -UseBasicParsing | Out-Null; throw 'Missing picture was accepted' }
    catch {if(-not $_.Exception.Response -or [int]$_.Exception.Response.StatusCode -ne 422){throw}}
    $photos['profile_image']=$fixture.image
    $response=Invoke-WebRequest $uri -Method POST -ContentType 'application/json' -Body ($body|ConvertTo-Json -Depth 5 -Compress) -UseBasicParsing
    if($response.StatusCode -ne 201 -or -not ($response.Content|ConvertFrom-Json).success){throw 'Registration failed'}
    Fixture 'verify'
    foreach($identifier in @("0$phoneDigits", "+63$phoneDigits", $phoneDigits)) {
        try { Invoke-WebRequest ($BaseUrl.TrimEnd('/')+'/api/v1/rider/auth/login.php') -Method POST -ContentType 'application/json' -Body (@{identifier=$identifier;password=$body.password}|ConvertTo-Json -Compress) -UseBasicParsing | Out-Null; throw 'Pending rider login was accepted' }
        catch {if(-not $_.Exception.Response -or [int]$_.Exception.Response.StatusCode -ne 403){throw}}
    }
    Write-Output 'PASS: local and +63 mobile login formats resolve the same pending account'
    $auth=Fixture 'activate'|ConvertFrom-Json
    $headers=@{Authorization="Bearer $($auth.token)"}
    function ExpectApi($Path,$Payload,$Status) {
        try {$response=Invoke-WebRequest ($BaseUrl.TrimEnd('/')+$Path) -Method POST -Headers $headers -ContentType 'application/json' -Body ($Payload|ConvertTo-Json -Depth 5 -Compress) -UseBasicParsing; $actual=[int]$response.StatusCode}
        catch {if(-not $_.Exception.Response){throw};$actual=[int]$_.Exception.Response.StatusCode}
        if($actual -ne $Status){throw "$Path expected $Status, got $actual"}
    }
    ExpectApi '/api/v1/rider/status/toggle.php' @{online_status='online'} 422
    ExpectApi '/api/v1/rider/status/toggle.php' @{online_status='online';latitude=-58;longitude=10} 422
    ExpectApi '/api/v1/rider/status/toggle.php' @{online_status='online';latitude=-60;longitude=10} 200
    Fixture 'idle-online'
    foreach($service in @('orders','pabili','pharmacy')) {
        $available=Invoke-WebRequest ($BaseUrl.TrimEnd('/')+"/api/v1/rider/$service/available.php") -Headers $headers -UseBasicParsing
        if($available.StatusCode -ne 200){throw 'Inside-area rider cannot receive jobs'}
    }

    ExpectApi '/api/v1/rider/location/update.php' @{latitude=-58;longitude=10} 200
    ExpectApi '/api/v1/rider/orders/accept.php' @{order_id=1} 409
    ExpectApi '/api/v1/rider/pabili/accept.php' @{id=1} 409
    ExpectApi '/api/v1/rider/pharmacy/accept.php' @{id=1} 409
    Write-Output 'PASS: registration outside service area, online GPS enforcement and outside-area booking restrictions'
    Fixture 'busy'|Out-Null
    $location=(Invoke-WebRequest ($BaseUrl.TrimEnd('/')+'/api/v1/rider/location/update.php') -Method POST -Headers $headers -ContentType 'application/json' -Body '{"latitude":-58,"longitude":10}' -UseBasicParsing).Content|ConvertFrom-Json
    if($location.data.online_status -ne 'busy'){throw 'Busy delivery was interrupted outside area'}
    Fixture 'idle'
    ExpectApi '/api/v1/vendor/auth/register.php' @{name='QA';email='vendor-'+$fixture.email;phone="0$phoneDigits";password='Test-only-Password123';business_name='QA';business_type='food';address='QA';latitude=-58;longitude=10} 422
    Write-Output 'PASS: vendor registration remains restricted to a service-area store pin'

    $now=[DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
    foreach($case in @(@{gps=@{};expected=$false},@{gps=@{customer_latitude=-58;customer_longitude=10;customer_location_at=$now};expected=$false},@{gps=@{customer_latitude=-60;customer_longitude=10;customer_location_at=$now};expected=$true},@{gps=@{customer_latitude=-60;customer_longitude=10;customer_location_at=$now-600};expected=$false})) {
        $policy=(Invoke-WebRequest ($BaseUrl.TrimEnd('/')+'/api/v1/payment-options.php') -Method POST -ContentType 'application/json' -Body ($case.gps|ConvertTo-Json -Compress) -UseBasicParsing).Content|ConvertFrom-Json
        if($policy.data.cod_available -ne $case.expected -or -not $policy.data.online_available){throw 'GPS payment policy failed'}
    }
    Fixture 'customer'|Out-Null
    $cod=@{payment_method='cod';customer_latitude=-58;customer_longitude=10;customer_location_at=$now;vendor_id=1;delivery_address='QA';delivery_latitude=-58;delivery_longitude=10;items=@(@{product_id=1;quantity=1})}
    ExpectApi '/api/v1/orders/create.php' $cod 422
    ExpectApi '/api/v1/browser/checkout.php' $cod 422
    $cod.buy_from='QA';$cod.item_list='QA';$cod.pickup_latitude=-60;$cod.pickup_longitude=10
    ExpectApi '/api/v1/pabili/create.php' $cod 422
    $cod.requested_items='QA'
    ExpectApi '/api/v1/pharmacy/create.php' $cod 422
    Write-Output 'PASS: customer GPS decides COD; stale/missing/outside GPS uses online-only; all checkout APIs enforce it'


} finally { Fixture 'cleanup' }
