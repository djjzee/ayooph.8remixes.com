<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/_bootstrap.php';

function ayooGoogleConfig():array {
 $mode=strtoupper(ayooEnvironmentMode());$value=fn($key)=>ayooEnv($key.'_'.$mode,ayooEnv($key));
 return ['client_id'=>$value('GOOGLE_OAUTH_CLIENT_ID'),'client_secret'=>$value('GOOGLE_OAUTH_CLIENT_SECRET'),'redirect_uri'=>$value('GOOGLE_OAUTH_REDIRECT_URI')];
}
function ayooGoogleReady(array $c):bool {
 $uri=parse_url($c['redirect_uri']);return str_ends_with($c['client_id'],'.apps.googleusercontent.com')&&$c['client_secret']!==''&&$uri&&(($uri['scheme']??'')==='https'||(($uri['scheme']??'')==='http'&&in_array($uri['host']??'',['localhost','127.0.0.1'],true)));
}
function ayooGoogleB64(string $bytes):string{return rtrim(strtr(base64_encode($bytes),'+/','-_'),'=');}
function ayooGoogleChallenge(string $verifier):string {return ayooGoogleB64(hash('sha256',$verifier,true));}
function ayooGoogleHttp(string $url,?array $post=null):array {
 if(!in_array($url,['https://oauth2.googleapis.com/token','https://www.googleapis.com/oauth2/v1/certs'],true)||!function_exists('curl_init'))throw new RuntimeException('Google sign-in is temporarily unavailable.');
 $curl=curl_init($url);curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>20,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Accept: application/json']]);
 if($post!==null)curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);
 $raw=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_close($curl);
 if(!is_string($raw)||strlen($raw)>524288||$status!==200)throw new RuntimeException('Google sign-in could not be verified. Please try again.');
 $data=json_decode($raw,true);if(!is_array($data))throw new RuntimeException('Invalid Google sign-in response.');return $data;
}
function ayooGooglePresenterAllowed(string $presenter,string $audience,array $presenters):bool {
 if(hash_equals($audience,$presenter)||in_array($presenter,$presenters,true))return true;
 // Every Android OAuth client in the same Google Cloud project shares the
 // numeric project prefix with the web client used as this token's audience.
 // This keeps the verifier strict while allowing Customer, Vendor and Rider
 // builds to use their own package/signing-certificate OAuth clients.
 if(!preg_match('/^([0-9]+)-[A-Za-z0-9_-]+\.apps\.googleusercontent\.com$/',$audience,$audienceParts))return false;
 return preg_match('/^'.preg_quote($audienceParts[1],'/').'-[A-Za-z0-9_-]+\.apps\.googleusercontent\.com$/',$presenter)===1;
}
function ayooGoogleVerifyIdToken(string $jwt,string $audience,?string $nonce=null,?array $certs=null,array $presenters=[]):array {
 $parts=explode('.',$jwt);if(count($parts)!==3)throw new RuntimeException('Invalid Google identity token.');
 $decode=fn($part)=>base64_decode(strtr($part,'-_','+/'),true);
 $header=json_decode($decode($parts[0])?:'',true);$claims=json_decode($decode($parts[1])?:'',true);$signature=$decode($parts[2]);
 if(!is_array($header)||!is_array($claims)||($header['alg']??'')!=='RS256'||!is_string($signature))throw new RuntimeException('Invalid Google identity token.');
 $certs??=ayooGoogleHttp('https://www.googleapis.com/oauth2/v1/certs');$cert=$certs[$header['kid']??'']??null;
 if(!is_string($cert)||openssl_verify($parts[0].'.'.$parts[1],$signature,$cert,OPENSSL_ALGO_SHA256)!==1)throw new RuntimeException('Google identity signature is invalid.');
 $presenterOk=!isset($claims['azp'])||(is_string($claims['azp'])&&ayooGooglePresenterAllowed($claims['azp'],$audience,$presenters));
 $aud=$claims['aud']??null;$audOk=is_string($aud)?hash_equals($audience,$aud):(is_array($aud)&&in_array($audience,$aud,true)&&isset($claims['azp'])&&$presenterOk);
 if(!$audOk||!$presenterOk||!in_array($claims['iss']??'',['https://accounts.google.com','accounts.google.com'],true)||!is_numeric($claims['exp']??null)||(int)$claims['exp']<=time()||!is_numeric($claims['iat']??null)||(int)$claims['iat']>time()+60||($nonce!==null&&!hash_equals($nonce,(string)($claims['nonce']??'')))||($claims['email_verified']??false)!==true||!filter_var($claims['email']??'',FILTER_VALIDATE_EMAIL)||!is_string($claims['sub']??null)||$claims['sub']==='')throw new RuntimeException('Google identity could not be verified.');
 return ['subject'=>$claims['sub'],'email'=>strtolower($claims['email']),'first_name'=>trim((string)($claims['given_name']??'')),'last_name'=>trim((string)($claims['family_name']??'')),'hosted_domain'=>(string)($claims['hd']??'')];
}
function ayooGoogleCreateEnrollment(PDO $pdo,array $profile):string {
 $proof=bin2hex(random_bytes(32));$state=bin2hex(random_bytes(32));
 $pdo->prepare("DELETE FROM customer_google_flows WHERE expires_at<=UTC_TIMESTAMP()")->execute();
 $pdo->prepare("INSERT INTO customer_google_flows(state_hash,channel,client_challenge,server_verifier,nonce,stage,enrollment_hash,profile_json,expires_at) VALUES(?,'android',?,?,?,'enrollment',?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 MINUTE))")
  ->execute([hash('sha256',$state),hash('sha256',$state.'challenge'),bin2hex(random_bytes(32)),bin2hex(random_bytes(32)),hash('sha256',$proof),json_encode($profile,JSON_THROW_ON_ERROR)]);
 return $proof;
}
function ayooGoogleFindCustomer(PDO $pdo,array $profile):?array {
 $st=$pdo->prepare('SELECT u.* FROM customer_google_identities i JOIN users u ON u.id=i.user_id WHERE i.google_subject=?');$st->execute([$profile['subject']]);$user=$st->fetch();
 if(!$user){$st=$pdo->prepare('SELECT * FROM users WHERE LOWER(email)=? LIMIT 1');$st->execute([$profile['email']]);$user=$st->fetch();if($user){
   if(!str_ends_with($profile['email'],'@gmail.com')&&$profile['hosted_domain']==='')throw new RuntimeException('Log in with your AYOO password to use this existing email account.');
   if(($user['role']??'')!=='customer'||($user['status']??'')!=='active')throw new RuntimeException('An active AYOO Customer account is required.');
   $pdo->prepare('INSERT INTO customer_google_identities(google_subject,user_id) VALUES(?,?)')->execute([$profile['subject'],(int)$user['id']]);
 }}
 if($user&&(($user['role']??'')!=='customer'||($user['status']??'')!=='active'))throw new RuntimeException('An active AYOO Customer account is required.');return $user?:null;
}
function ayooGoogleEnrollment(PDO $pdo,string $proof,bool $lock=false):?array {
 if($proof==='')return null;if(!preg_match('/^[a-f0-9]{64}$/',$proof))throw new RuntimeException('Sign in with Google again to finish registration.');
 $st=$pdo->prepare("SELECT * FROM customer_google_flows WHERE enrollment_hash=? AND stage='enrollment' AND expires_at>UTC_TIMESTAMP()".($lock?' FOR UPDATE':''));$st->execute([hash('sha256',$proof)]);$flow=$st->fetch();if(!$flow)throw new RuntimeException('Google registration expired. Sign in with Google again.');$profile=json_decode($flow['profile_json'],true);if(!is_array($profile))throw new RuntimeException('Invalid Google registration.');return ['flow'=>$flow,'profile'=>$profile];
}
