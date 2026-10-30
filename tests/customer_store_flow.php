<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/config/environment.php';
$base=require dirname(__DIR__).'/config/config.php';
if(ayooEnvironmentMode()!=='test'||!in_array($base['db']['host'],['localhost','127.0.0.1'],true))throw new RuntimeException('Local TEST database required.');
require_once dirname(__DIR__).'/api/v1/browser/_checkout_common.php';
require_once dirname(__DIR__).'/api/v1/_wallet.php';
$pdo=ayooEnvironmentPdo($base['db']);$suffix=bin2hex(random_bytes(6));$users=[];$orders=[];$vendorId=0;$cityId=0;$postId=0;$events=[];
function checkFlow(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function apiFlow(string $path,?array $data=null,?string $token=null,int $expected=200):array {
 $headers="Accept: application/json\r\nX-AYOO-Environment: test\r\n";if($token)$headers.="Authorization: Bearer $token\r\n";if($data!==null)$headers.="Content-Type: application/json\r\n";
 $context=stream_context_create(['http'=>['method'=>$data===null?'GET':'POST','header'=>$headers,'ignore_errors'=>true,'timeout'=>30,'content'=>$data===null?'':json_encode($data)]]);
 $raw=file_get_contents('http://ayoo.test/api/v1/'.$path,false,$context);$status=(int)substr($http_response_header[0]??'',9,3);$json=json_decode((string)$raw,true);
 checkFlow($status===$expected,"$path: expected $expected, got $status: ".($json['message']??'invalid response'));return $json['data']??[];
}
function tokenFlow(PDO $pdo,int $id):string{$token=bin2hex(random_bytes(32));$pdo->prepare('INSERT INTO api_tokens(user_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 1 HOUR))')->execute([$id,hash('sha256',$token)]);return $token;}
function checkoutIdFlow():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);}
function createUserFlow(PDO $pdo,string $role,string $suffix):int{$pdo->prepare("INSERT INTO users(role,name,email,password_hash,status) VALUES(?,?,?,?,'active')")->execute([$role,'QA '.$role,'qa-'.$role.'-'.$suffix.'@example.invalid',password_hash('QATest!12345',PASSWORD_DEFAULT)]);return (int)$pdo->lastInsertId();}
try {
 // The portable migration must be repeatable on an already upgraded schema.
 $sql=file_get_contents(dirname(__DIR__).'/database/031_customer_fulfillment.sql');foreach(explode(';',$sql) as $statement){if(trim($statement)!==''){$st=$pdo->query($statement);if($st)$st->closeCursor();}}
 $sql=file_get_contents(dirname(__DIR__).'/database/032_vendor_branding.sql');foreach(explode(';',$sql) as $statement){if(trim($statement)!==''){$st=$pdo->query($statement);if($st)$st->closeCursor();}}
 $sql=file_get_contents(dirname(__DIR__).'/database/033_vendor_posters_popular.sql');for($pass=0;$pass<2;$pass++)foreach(explode(';',$sql) as $statement){if(trim($statement)!==''){$st=$pdo->query($statement);if($st)$st->closeCursor();}}
 $vendorUid=createUserFlow($pdo,'vendor',$suffix);$users[]=$vendorUid;$vendorToken=tokenFlow($pdo,$vendorUid);
 $pdo->prepare("INSERT INTO vendors(user_id,business_name,business_type,address,latitude,longitude,is_open) VALUES(?,?,'food','QA store address',14.6,121,1)")->execute([$vendorUid,'QA Store '.$suffix]);$vendorId=(int)$pdo->lastInsertId();
 $pdo->prepare('INSERT INTO products(vendor_id,name,category,price,stock_quantity,is_available) VALUES(?,?,?,?,100,1)')->execute([$vendorId,'QA Test Item','QA Category',100]);$productId=(int)$pdo->lastInsertId();
 $riderUid=createUserFlow($pdo,'rider',$suffix);$users[]=$riderUid;$riderToken=tokenFlow($pdo,$riderUid);$pdo->prepare("INSERT INTO riders(user_id,online_status,current_latitude,current_longitude,last_location_at) VALUES(?,'online',14.6,121,NOW())")->execute([$riderUid]);
 $polygon=json_encode(['type'=>'Polygon','coordinates'=>[[[120,14],[122,14],[122,15],[120,15],[120,14]]]]);
 $pdo->prepare("INSERT INTO service_cities(city_key,city_name,boundary_geojson,is_active,allow_customers,allow_vendors,allow_riders) VALUES(?,?,?,1,1,1,1)")->execute(['qa-customer-store-'.$suffix,'QA service area',$polygon]);$cityId=(int)$pdo->lastInsertId();
 $image=imagecreatetruecolor(64,64);imagefill($image,0,0,imagecolorallocate($image,140,40,210));ob_start();imagepng($image);$imageData=base64_encode(ob_get_clean());imagedestroy($image);
 $email='qa-customer-'.$suffix.'@example.invalid';$phone='+639'.random_int(100000000,999999999);
 $signup=apiFlow('auth/register.php',['name'=>'QA Customer','email'=>$email,'phone'=>$phone,'password'=>'QATest!12345','birth_date'=>'2000-01-01','address'=>'QA home address','latitude'=>14.6,'longitude'=>121,'valid_id_front_base64'=>$imageData,'valid_id_back_base64'=>$imageData],null,201);$customerId=(int)$signup['user']['id'];$users[]=$customerId;$token=$signup['token'];
 apiFlow('auth/login.php',['identifier'=>'0'.substr($phone,3),'password'=>'QATest!12345']);
 $profile=apiFlow('profile/photo.php',['image_base64'=>$imageData],$token);checkFlow(str_ends_with($profile['profile_photo'],'.webp'),'Customer photo was not WebP');
 $pdo->prepare("INSERT INTO social_posts(vendor_id,media_type,media_path,media_mime,caption,status) VALUES(?,'image','/admin/assets/ayoo-logo-full.webp','image/webp','QA post','published')")->execute([$vendorId]);$postId=(int)$pdo->lastInsertId();apiFlow('social/comment.php',['post_id'=>$postId,'comment'=>'QA comment'],$token);
 $comments=apiFlow('social/comments.php?post_id='.$postId);checkFlow(($comments['comments'][0]['profile_photo']??null)===$profile['profile_photo'],'Comment avatar does not match current profile');
 $logo=apiFlow('vendor/store/branding.php',['kind'=>'logo','image_base64'=>$imageData],$vendorToken);$banner=apiFlow('vendor/store/branding.php',['kind'=>'banner','image_base64'=>$imageData],$vendorToken);checkFlow($logo['logo_url']!==$banner['banner_url'],'Logo and banner must be separate files');$logoSize=getimagesize(dirname(__DIR__).$logo['logo_url']);$bannerSize=getimagesize(dirname(__DIR__).$banner['banner_url']);checkFlow($logoSize[0]===720&&$logoSize[1]===720,'Logo frame must be square');checkFlow($bannerSize[0]===1800&&$bannerSize[1]===600&&$bannerSize['mime']==='image/webp','Banner must keep the 3:1 WebP frame');
 $poster=apiFlow('vendor/store/branding.php',['kind'=>'poster','image_base64'=>$imageData],$vendorToken);$posterSize=getimagesize(dirname(__DIR__).$poster['poster_url']);checkFlow($posterSize[0]===1600&&$posterSize[1]===900&&$posterSize['mime']==='image/webp','Poster must use 16:9 WebP frame');
 $profile=apiFlow('vendor/store/profile.php',null,$vendorToken)['profile'];checkFlow($profile['banner_url']===$banner['banner_url']&&$profile['poster_url']===$poster['poster_url'],'Poster upload replaced the store banner');
 apiFlow('vendor/store/branding.php',['kind'=>'banner','image_base64'=>$imageData],$token,403);
 apiFlow('vendor/store/branding.php',['kind'=>'poster','image_base64'=>$imageData],$token,403);
 $productInput=['id'=>$productId,'name'=>'QA Test Item','category'=>'QA Category','price'=>100,'stock_quantity'=>100,'is_available'=>true,'is_popular'=>true];
 $saved=apiFlow('vendor/products/save.php',$productInput,$vendorToken)['product'];checkFlow($saved['is_popular']===true,'Popular did not save in app API');
 $listed=apiFlow('vendor/products/index.php',null,$vendorToken)['products'];checkFlow($listed[0]['is_popular']===true,'Popular missing from product list');
 $productInput['is_popular']=false;checkFlow(apiFlow('vendor/products/save.php',$productInput,$vendorToken)['product']['is_popular']===false,'Popular cannot be switched off');
 // Exercise the actual portal multipart upload, including its CSRF boundary.
 $cookies=[];
 $portal=function(string $path,string $method='GET',string $body='',string $type='')use(&$cookies):array {
  $headers="X-AYOO-Environment: test\r\n";if($cookies)$headers.='Cookie: '.implode('; ',array_map(fn($key,$value)=>$key.'='.$value,array_keys($cookies),$cookies))."\r\n";if($type)$headers.="Content-Type: $type\r\n";
  $ctx=stream_context_create(['http'=>['method'=>$method,'header'=>$headers,'content'=>$body,'ignore_errors'=>true,'follow_location'=>0,'timeout'=>30]]);$raw=file_get_contents('http://ayoo.test/vendor/'.$path,false,$ctx);foreach($http_response_header as $header)if(preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i',$header,$match))$cookies[$match[1]]=$match[2];return [(int)substr($http_response_header[0],9,3),(string)$raw];
 };
 $portal('login.php');[$status]=$portal('login.php','POST',http_build_query(['identifier'=>'qa-vendor-'.$suffix.'@example.invalid','password'=>'QATest!12345']),'application/x-www-form-urlencoded');checkFlow($status===302,'Portal fixture login failed');
 [$status,$html]=$portal('index.php');checkFlow($status===200&&str_contains($html,'vendorLogoUpload')&&str_contains($html,'vendorBannerUpload')&&str_contains($html,'vendorPosterUpload')&&str_contains($html,'productPopular'),'Portal branding controls missing');checkFlow((bool)preg_match('/csrf:("[^"\r\n]+")/',$html,$csrfMatch),'Portal CSRF not found');$csrf=json_decode($csrfMatch[1],true);
 [$status,$csrfResponse]=$portal('branding_upload.php','POST',http_build_query(['kind'=>'logo','csrf'=>'bad']),'application/x-www-form-urlencoded');checkFlow($status===403,'Branding upload did not enforce CSRF; HTTP '.$status.' '.substr(strip_tags($csrfResponse),0,500));
 $boundary='AYOOQA'.$suffix;
 $body='--'.$boundary."\r\n".'Content-Disposition: form-data; name="csrf"'."\r\n\r\n".$csrf."\r\n--".$boundary."\r\n".'Content-Disposition: form-data; name="kind"'."\r\n\r\nlogo\r\n--".$boundary."\r\n".'Content-Disposition: form-data; name="image"; filename="qa.png"'."\r\nContent-Type: image/png\r\n\r\n".base64_decode($imageData)."\r\n--".$boundary."--\r\n";
 [$status,$response]=$portal('branding_upload.php','POST',$body,'multipart/form-data; boundary='.$boundary);$result=json_decode($response,true);checkFlow($status===200&&($result['success']??false),'Portal logo upload failed');$logo=$result['data'];
 [$status,$response]=$portal('action.php','POST',json_encode(['action'=>'product_save','csrf'=>$csrf]+array_replace($productInput,['is_popular'=>true])),'application/json');checkFlow($status===200&&(json_decode($response,true)['success']??false),'Portal Popular save failed');
 [$status,$response]=$portal('feed.php?section=products');checkFlow((int)json_decode($response,true)['data']['products'][0]['is_popular']===1,'Portal Popular missing');
 $posterBody=str_replace("\r\n\r\nlogo\r\n", "\r\n\r\nposter\r\n",$body);[$status,$response]=$portal('branding_upload.php','POST',$posterBody,'multipart/form-data; boundary='.$boundary);$result=json_decode($response,true);checkFlow($status===200&&($result['success']??false),'Portal poster upload failed');$poster=$result['data'];
 $portal('logout.php');
 $home=apiFlow('home.php');$store=array_values(array_filter($home['stores'],fn($s)=>(int)$s['id']===$vendorId))[0];checkFlow($store['logo_url']===$logo['logo_url']&&$store['banner_url']===$banner['banner_url'],'Home branding mismatch');checkFlow($store['poster_url']===$poster['poster_url']&&$store['products'][0]['is_popular']===true,'Home poster or Popular mismatch');checkFlow(in_array('QA Category',$store['categories'],true),'Product category missing');
 $items=[['product_id'=>$productId,'quantity'=>1]];$quote=apiFlow('browser/cart_quote.php',['items'=>$items,'fulfillment_method'=>'pickup']);checkFlow((float)$quote['delivery_fee']===0.0&&(float)$quote['total']===(float)$quote['subtotal']+(float)($quote['customer_platform_fee']??0)-(float)($quote['discount_amount']??0),'Pickup must have no delivery fee and must retain the configured platform fee');
 apiFlow('browser/cart_quote.php',['items'=>$items,'fulfillment_method'=>'pickup','scheduled_for'=>'not-a-time'],null,422);
 apiFlow('browser/cart_quote.php',['items'=>$items,'fulfillment_method'=>'pickup','scheduled_for'=>gmdate('Y-m-d\TH:i:s\Z',time()+300)],null,422);
 $scheduled=gmdate('Y-m-d\TH:i:s\Z',time()+7200);
 $snapshot=ayooBrowserBuildPaymentSnapshot($pdo,$items,'',0,0,['fulfillment_method'=>'pickup','scheduled_for'=>$scheduled]);checkFlow($snapshot['fulfillment_method']==='pickup'&&!empty($snapshot['scheduled_for'])&&(float)$snapshot['delivery_fee']===0.0,'PayMongo snapshot lost pickup or schedule');
 $pdo->beginTransaction();ayooWalletInit($pdo,$customerId);$creditKey='qa-credit-'.$suffix;ayooWalletPost($pdo,$creditKey,['user:'.$customerId=>100000,'system:clearing'=>-100000],'Temporary TEST credit');$pdo->commit();$events[]=$creditKey;
 apiFlow('browser/checkout.php',['items'=>$items,'fulfillment_method'=>'pickup','payment_method'=>'cod'],$token,422);
 $scheduledQuote=apiFlow('browser/cart_quote.php',['items'=>$items,'fulfillment_method'=>'pickup','scheduled_for'=>$scheduled]);
 $checkout=apiFlow('browser/checkout.php',['items'=>$items,'fulfillment_method'=>'pickup','scheduled_for'=>$scheduled,'payment_method'=>'wallet','checkout_request_id'=>checkoutIdFlow(),'quoted_total'=>$scheduledQuote['total']],$token,201);$orderId=(int)$checkout['orders'][0]['id'];$orders[]=$orderId;$events[]='charge:order:'.$orderId;
 $row=$pdo->query('SELECT * FROM orders WHERE id='.$orderId)->fetch();checkFlow($row['fulfillment_method']==='pickup'&&(float)$row['rider_earning']===0.0&&$row['rider_id']===null&&$row['delivery_address']==='QA store address','Pickup order metadata incorrect');
 apiFlow('vendor/orders/status.php',['order_id'=>$orderId,'status'=>'accepted'],$vendorToken,409);
 $list=apiFlow('vendor/orders/index.php',$data=null,$vendorToken);$listed=array_values(array_filter($list['orders'],fn($order)=>(int)$order['id']===$orderId))[0];checkFlow($listed['can_prepare']===false&&!empty($listed['scheduled_label']),'Upcoming schedule missing from merchant');
 $pdo->prepare('UPDATE orders SET fulfillment_release_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE) WHERE id=?')->execute([$orderId]);
 foreach(['accepted','preparing','ready_for_pickup'] as $status)apiFlow('vendor/orders/status.php',['order_id'=>$orderId,'status'=>$status],$vendorToken);
 $available=apiFlow('rider/orders/available.php',null,$riderToken);checkFlow(!in_array($orderId,array_column($available['orders'],'id'),true),'Customer pickup leaked into Rider jobs');apiFlow('rider/orders/accept.php',['order_id'=>$orderId],$riderToken,409);
 apiFlow('vendor/orders/status.php',['order_id'=>$orderId,'status'=>'delivered'],$vendorToken);$events[]='settlement:order:'.$orderId;
 $done=$pdo->query('SELECT status,rider_id FROM orders WHERE id='.$orderId)->fetch();checkFlow($done['status']==='delivered'&&$done['rider_id']===null,'Pickup completion failed');
 apiFlow('vendor/orders/status.php',['order_id'=>$orderId,'status'=>'delivered'],$vendorToken,409);
 $history=apiFlow('orders/index.php',null,$token);checkFlow($history['orders'][0]['status_label']==='Collected','Customer pickup status unclear');
 // Delivery schedules still charge a delivery fee and cannot be completed by a merchant.
 $deliveryInput=['items'=>$items,'fulfillment_method'=>'delivery','scheduled_for'=>$scheduled,'delivery_address'=>'QA delivery','delivery_latitude'=>14.61,'delivery_longitude'=>121.01,'payment_method'=>'wallet'];$deliveryQuote=apiFlow('browser/cart_quote.php',$deliveryInput);$delivery=apiFlow('browser/checkout.php',$deliveryInput+['checkout_request_id'=>checkoutIdFlow(),'quoted_total'=>$deliveryQuote['total']],$token,201);$deliveryId=(int)$delivery['orders'][0]['id'];$orders[]=$deliveryId;$events[]='charge:order:'.$deliveryId;
 checkFlow((float)$delivery['delivery_fee']>0,'Delivery fee disappeared');apiFlow('vendor/orders/status.php',['order_id'=>$deliveryId,'status'=>'accepted'],$vendorToken,409);
 $pdo->prepare("UPDATE orders SET status='ready_for_pickup' WHERE id=?")->execute([$deliveryId]);$available=apiFlow('rider/orders/available.php',null,$riderToken);checkFlow(!in_array($deliveryId,array_column($available['orders'],'id'),true),'Future delivery leaked into Rider jobs');apiFlow('vendor/orders/status.php',['order_id'=>$deliveryId,'status'=>'delivered'],$vendorToken,409);
 echo "PASS: signup/login, shared comment avatar, isolated logo/banner/poster, app and portal Popular settings, pickup zero fee, paid handover, schedule gates, Rider exclusion, payment snapshot and migration reruns\n";
} finally {
 // Only fixture IDs and their files are removed; reverse fixture wallet entries first.
 $uids=$users;if(!$uids){$st=$pdo->prepare('SELECT id FROM users WHERE email LIKE ?');$st->execute(['qa-%-'.$suffix.'@example.invalid']);$uids=array_map('intval',$st->fetchAll(PDO::FETCH_COLUMN));}
 if($pdo->inTransaction())$pdo->rollBack();$pdo->beginTransaction();
 if($events){$st=$pdo->prepare('SELECT id FROM ayoo_wallet_events WHERE event_key IN('.implode(',',array_fill(0,count($events),'?')).')');$st->execute($events);$ids=array_map('intval',$st->fetchAll(PDO::FETCH_COLUMN));if($ids){$in=implode(',',$ids);foreach($pdo->query("SELECT account_id,SUM(amount_cents) delta FROM ayoo_wallet_entries WHERE event_id IN($in) GROUP BY account_id")->fetchAll() as $entry)$pdo->prepare('UPDATE ayoo_wallet_accounts SET balance_cents=balance_cents-? WHERE id=?')->execute([(int)$entry['delta'],(int)$entry['account_id']]);$pdo->exec("DELETE FROM ayoo_wallet_entries WHERE event_id IN($in)");$pdo->exec("DELETE FROM ayoo_wallet_events WHERE id IN($in)");}}
 foreach($uids as $uid){$st=$pdo->prepare('SELECT profile_photo FROM users WHERE id=?');$st->execute([$uid]);$files=[$st->fetchColumn()];$st=$pdo->prepare('SELECT id_front_path,id_back_path FROM customer_identity_documents WHERE user_id=?');$st->execute([$uid]);$identity=$st->fetch();if($identity)$files=array_merge($files,array_values($identity));if($vendorId){$st=$pdo->prepare('SELECT logo_path,banner_path,poster_path FROM vendors WHERE id=? AND user_id=?');$st->execute([$vendorId,$uid]);if($brand=$st->fetch())$files=array_merge($files,array_values($brand));}foreach($files as $relative){if(!is_string($relative)||!str_starts_with($relative,'uploads/'))continue;$path=realpath(dirname(__DIR__).'/'.$relative);$root=realpath(dirname(__DIR__).'/uploads');if($path&&$root&&str_starts_with($path,$root.DIRECTORY_SEPARATOR)){chmod($path,0660);if(!unlink($path))throw new RuntimeException('QA file cleanup failed');}}}
 if($uids){$in=implode(',',$uids);$orderSt=$pdo->query("SELECT id FROM orders WHERE customer_id IN($in)");$allOrders=array_map('intval',$orderSt->fetchAll(PDO::FETCH_COLUMN));if($allOrders){$orderIn=implode(',',$allOrders);$pdo->exec("DELETE FROM ayoo_phase2_operating_expenses WHERE order_id IN($orderIn)");$pdo->exec("DELETE FROM ayoo_phase2_dispatch WHERE order_id IN($orderIn)");$pdo->exec("DELETE FROM ayoo_phase3_order_financials WHERE order_id IN($orderIn)");$pdo->exec("DELETE FROM ayoo_phase2_order_financials WHERE order_id IN($orderIn)");$pdo->exec("DELETE FROM orders WHERE id IN($orderIn)");}$pdo->exec("DELETE FROM ayoo_phase3_checkout_requests WHERE customer_id IN($in)");$pdo->exec("DELETE FROM ayoo_wallet_accounts WHERE user_id IN($in)");$pdo->exec("DELETE FROM users WHERE id IN($in)");}
 if($cityId)$pdo->prepare('DELETE FROM service_cities WHERE id=?')->execute([$cityId]);$pdo->commit();
}
