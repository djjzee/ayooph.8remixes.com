param([string]$BaseUrl = 'http://localhost/ayoo')
$ErrorActionPreference = 'Stop'
$BaseUrl = $BaseUrl.TrimEnd('/')
$session = New-Object Microsoft.PowerShell.Commands.WebRequestSession
function Check([bool]$Condition, [string]$Message) {
    if (-not $Condition) { throw $Message }
}
function ExpectStatus([string]$Path, [int]$Expected, [string]$Method = 'GET', [string]$Body = '', [hashtable]$Headers = @{}) {
    [void]$session.Headers.Remove('X-CSRF-Token')
    $args = @{Uri="$BaseUrl$Path"; Method=$Method; WebSession=$session; UseBasicParsing=$true; Headers=$Headers}
    if ($Method -eq 'POST') { $args.ContentType='application/json'; $args.Body=$Body }
    try { $result = Invoke-WebRequest @args; $status = [int]$result.StatusCode }
    catch { if (-not $_.Exception.Response) { throw }; $status = [int]$_.Exception.Response.StatusCode }
    Check ($status -eq $Expected) "$Path expected $Expected, got $status"
}
$login = Invoke-WebRequest "$BaseUrl/rider/" -WebSession $session -UseBasicParsing
Check ($login.Content.Contains('Welcome back,')) 'Login page did not render'
Check (-not $login.Content.Contains('rider_token')) 'Private rider token leaked into page'
$registration = Invoke-WebRequest "$BaseUrl/rider/?view=register" -WebSession $session -UseBasicParsing
Check (([regex]::Matches($registration.Content, 'data-document accept')).Count -eq 9) 'Expected all nine verification photos'
Check ($registration.Content.Contains('Confirm password')) 'Password confirmation missing'
Check ($registration.Content.Contains('Firstname') -and $registration.Content.Contains('Lastname') -and $registration.Content.Contains('Middlename')) 'Separate names missing'
Check ($registration.Content.Contains('passwordStrength')) 'Password strength missing'
Check ($registration.Content.Contains('maxlength="6"')) 'Plate limit missing'
Check ($registration.Content.Contains('<span>+63</span>')) 'Mobile prefix missing'
Check ($registration.Content.Contains('addressPicker')) 'Address picker missing'
Check (([regex]::Matches($registration.Content, 'data-step=')).Count -eq 4) 'Expected four registration steps'
Check ($registration.Content.Contains('uploadProgress')) 'Upload progress missing'
Check (-not $registration.Content.Contains('Your service city')) 'Old service-city instructions remain'
$csrf = [regex]::Match($registration.Content, '"csrf":"([a-f0-9]+)"').Groups[1].Value
Check ($csrf.Length -eq 48) 'CSRF token missing'
foreach ($asset in @('rider-hero.webp','rider.css','rider.js')) { ExpectStatus "/rider/assets/$asset" 200 }
ExpectStatus '/rider/api.php?route=dashboard' 401
ExpectStatus '/rider/api.php?route=profile' 401
ExpectStatus '/rider/api.php?route=register' 405
ExpectStatus '/rider/api.php?route=register' 403 POST '{}'
ExpectStatus '/rider/api.php?route=register' 422 POST '{}' @{'X-CSRF-Token'=$csrf}
ExpectStatus '/rider/api.php?route=orders/accept' 403 POST '{"order_id":1}'
ExpectStatus '/rider/api.php?route=orders/accept' 401 POST '{"order_id":1}' @{'X-CSRF-Token'=$csrf}
ExpectStatus '/rider/api.php?route=../admin/actions' 404
$cities = Invoke-WebRequest "$BaseUrl/rider/api.php?route=cities" -WebSession $session -UseBasicParsing
$cityJson = $cities.Content | ConvertFrom-Json
Check ($cityJson.success -and $cityJson.data.role -eq 'rider') 'Service-city endpoint did not filter for riders'
Write-Output 'PASS: Rider pages, assets, nine documents, city lookup, authentication, CSRF, methods and route restrictions.'
