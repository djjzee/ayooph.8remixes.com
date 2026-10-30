param([string]$BaseUrl='http://localhost/ayoo')
$ErrorActionPreference='Stop'
$session=New-Object Microsoft.PowerShell.Commands.WebRequestSession
function Check([bool]$ok,[string]$message){if(-not $ok){throw $message}}
function Status([string]$path,[int]$expected,[string]$method='GET',[hashtable]$headers=@{}){
 [void]$session.Headers.Remove('X-CSRF-Token')
 $args=@{Uri="$BaseUrl$path";WebSession=$session;UseBasicParsing=$true;Method=$method;Headers=$headers;SkipHttpErrorCheck=$true}
 if($method -eq 'POST'){$args.ContentType='application/json';$args.Body='{}'}
 $r=Invoke-WebRequest @args;Check ([int]$r.StatusCode -eq $expected) "$path expected $expected, got $($r.StatusCode)"
}
$r=Invoke-WebRequest "$BaseUrl/vendor/register.php" -WebSession $session -UseBasicParsing
Check ($r.Content.Contains('Become an AYOO Partner')) 'Vendor application copy missing'
foreach($field in @('name','email','phone','password','confirm_password','business_name','business_type','address')){Check ($r.Content.Contains("name=`"$field`"")) "Vendor field missing: $field"}
Check ($r.Content.Contains('storeMap')) 'Store pin selector missing'
$csrf=[regex]::Match($r.Content,'"csrf":"([a-f0-9]+)"').Groups[1].Value
Status '/vendor/register_action.php' 405
Status '/vendor/register_action.php' 403 POST
Status '/vendor/register_action.php' 422 POST @{'X-CSRF-Token'=$csrf}
foreach($path in @('/wallet/','/wallet/wallet.css','/wallet/wallet.js','/vendor/assets/register.js')){Status $path 200}
foreach($path in @('/api/v1/wallet/index.php','/api/v1/wallet/methods.php','/wallet/api.php?route=index')){Status $path 401}
foreach($path in @('/api/v1/wallet/topup.php','/api/v1/wallet/withdraw.php','/api/v1/wallet/handoff.php')){Status $path 401 POST}
Status '/api/v1/wallet/webhook.php' 401 POST
Status '/api/v1/wallet/transfer_callback.php' 401 POST
Status '/tools/android-wallet/review.patch' 403
Status '/storage/private/wallet-migration/' 403
Write-Output 'PASS: Vendor fields, map picker, methods, CSRF, Wallet pages, endpoint authentication, webhook/callback protection and private files.'
