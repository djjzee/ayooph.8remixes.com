<?php
declare(strict_types=1);
/** Private seller settings drafts. Never a payment or checkout authorization. */
function ppSettingsReady(PDO $p):bool{
    try{$p->query('SELECT partner_id,hours_json,banner_webp,poster_webp,pickup_address,pickup_latitude,pickup_longitude,revision FROM ayoo_pp_settings LIMIT 0');return true;}catch(PDOException $e){return false;}
}
function ppSettings(PDO $p,int $id,bool $lock=false):?array{
    if(!ppSettingsReady($p))return null;
    $q=$p->prepare('SELECT * FROM ayoo_pp_settings WHERE partner_id=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function ppDraftInit(PDO $p,int $id):void{
    if(!$p->inTransaction())throw new LogicException('Draft transaction required.');
    if(!ppSettingsReady($p))throw new RuntimeException('Settings database setup is not installed. Contact AYOO.');
    $p->prepare('INSERT INTO ayoo_pp_settings(partner_id) VALUES(?) ON DUPLICATE KEY UPDATE partner_id=VALUES(partner_id)')->execute([$id]);
}
function ppDraftHours(array $input):array{
    $out=[];
    for($d=1;$d<=7;$d++){
        $r=$input[$d]??null;if(!is_array($r))throw new RuntimeException('Complete all seven days.');
        $mode=$r['mode']??'';if(!in_array($mode,['closed','all_day','hours'],true))throw new RuntimeException('Choose a valid schedule for each day.');
        $open=$r['open']??'';$close=$r['close']??'';
        if($mode==='hours'&&(!is_string($open)||!is_string($close)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$open)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$close)||$open===$close))throw new RuntimeException('Enter valid opening and closing times, or choose Closed / 24 hours.');
        $out[$d]=match($mode){'closed'=>['closed'=>1],'all_day'=>['all_day'=>1],default=>['open'=>$open,'close'=>$close]};
    }
    return $out;
}
function ppDraftBanner(string $kind,?array $file=null):string{
    if(!in_array($kind,['banner','poster'],true))throw new RuntimeException('Invalid banner format.');
    $f=$file??$_FILES['image']??null;
    if(!is_array($f)||($f['error']??null)!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name'])||filesize($f['tmp_name'])>5*1024*1024)throw new RuntimeException('Choose a JPG, PNG or WebP image up to 5 MB.');
    $info=@getimagesize($f['tmp_name']);if(!$info||!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)||$info[0]*$info[1]>16000000)throw new RuntimeException('Unsupported image or image exceeds 16 megapixels.');
    [$expectedW,$expectedH]=$kind==='banner'?[1080,360]:[960,540];
    if($info[2]!==IMAGETYPE_WEBP||$info[0]!==$expectedW||$info[1]!==$expectedH)throw new RuntimeException('Confirm the banner crop before submitting.');
    if(!function_exists('imagewebp')||!function_exists('imagecreatefromstring'))throw new RuntimeException('WebP image processing is unavailable.');
    $src=@imagecreatefromstring(file_get_contents($f['tmp_name']));if(!$src)throw new RuntimeException('Invalid image.');
    if($info[2]===IMAGETYPE_JPEG&&function_exists('exif_read_data')){
        $o=(int)(@exif_read_data($f['tmp_name'])['Orientation']??1);
        if(in_array($o,[2,5,7],true))imageflip($src,IMG_FLIP_HORIZONTAL);
        if($o===4)imageflip($src,IMG_FLIP_VERTICAL);
        $angle=match($o){3=>180,5,8=>90,6,7=>-90,default=>0};
        if($angle&&($rot=imagerotate($src,$angle,0))){imagedestroy($src);$src=$rot;}
    }
    [$w,$h]=$kind==='banner'?[1080,360]:[960,540];$sw=imagesx($src);$sh=imagesy($src);
    $cw=min($sw,$sh*$w/$h);$ch=$cw*$h/$w;$dst=imagecreatetruecolor($w,$h);imagefill($dst,0,0,imagecolorallocate($dst,255,255,255));
    imagecopyresampled($dst,$src,0,0,(int)(($sw-$cw)/2),(int)(($sh-$ch)/2),$w,$h,max(1,(int)$cw),max(1,(int)$ch));
    ob_start();$ok=imagewebp($dst,null,80);$bytes=ob_get_clean();imagedestroy($src);imagedestroy($dst);
    if(!$ok||!$bytes)throw new RuntimeException('Unable to optimize image.');return $bytes;
}
function ppDraftImage(array $draft,string $kind):?string{
    if(!in_array($kind,['banner','poster'],true))return null;
    $bytes=$draft[$kind.'_webp']??null;return is_string($bytes)&&$bytes!==''?$bytes:null;
}
function ppPersonalAccountsReady(PDO $p):bool{
    try{$p->query('SELECT id,partner_id,holder_name,mobile_number,qr_mime,qr_image,qr_fingerprint,qr_payload_encrypted,status FROM ayoo_pp_personal_accounts LIMIT 0');return true;}catch(PDOException $e){return false;}
}
function ppPersonalReviewReady(PDO $p):bool{
    try{$p->query('SELECT id,partner_id,account_source,account_id,identity_hash,decision,reviewed_by,review_note,created_at FROM ayoo_pp_personal_reviews LIMIT 0');return true;}catch(PDOException $e){return false;}
}
function ppPersonalIdentity(array $row):string{
    return hash('sha256',json_encode([(string)$row['source'],(int)$row['account_id'],(string)$row['holder_name'],(string)$row['mobile_number'],(string)($row['qr_fingerprint']??'')],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function ppPersonalAccounts(PDO $p,int $id):array{
    // The original registration and every additional account remain immutable.
    $q=$p->prepare("SELECT 'registration' source,0 account_id,holder_name,mobile_number,qr_mime,qr_image,qr_fingerprint,qr_payload_encrypted,status FROM ayoo_pp_payment_accounts WHERE partner_id=? AND account_type='personal' AND provider='gcash'");$q->execute([$id]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    if(ppPersonalAccountsReady($p)){
        $q=$p->prepare("SELECT 'additional' source,id account_id,holder_name,mobile_number,qr_mime,qr_image,qr_fingerprint,qr_payload_encrypted,status FROM ayoo_pp_personal_accounts WHERE partner_id=? ORDER BY id");$q->execute([$id]);$rows=array_merge($rows,$q->fetchAll(PDO::FETCH_ASSOC));
    }
    if($rows&&ppPersonalReviewReady($p)){
        $q=$p->prepare('SELECT r.* FROM ayoo_pp_personal_reviews r JOIN (SELECT MAX(id) latest FROM ayoo_pp_personal_reviews WHERE partner_id=? GROUP BY account_source,account_id) x ON x.latest=r.id');$q->execute([$id]);$reviews=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$reviews[$r['account_source'].':'.$r['account_id']]=$r;
        foreach($rows as &$row){
            $r=$reviews[$row['source'].':'.$row['account_id']]??null;
            if($r&&hash_equals((string)$r['identity_hash'],ppPersonalIdentity($row))){$row['status']=$r['decision'];$row['review_id']=(int)$r['id'];$row['reviewed_at']=$r['created_at'];}
        }unset($row);
    }
    return $rows;
}
function ppAddReceivingAccount(PDO $p,int $id,array $post):void{
    if(!$p->inTransaction())throw new LogicException('Payment intake transaction required.');
    if(!ppPersonalAccountsReady($p))throw new RuntimeException('Additional GCash accounts are not set up yet. Contact AYOO.');
    $q=$p->prepare("SELECT password_hash FROM ayoo_pp_accounts WHERE id=? AND status<>'suspended' FOR UPDATE");$q->execute([$id]);$hash=$q->fetchColumn();
    $password=$post['current_password']??null;if(!is_string($password)||strlen($password)>72||!is_string($hash)||!password_verify($password,$hash))throw new RuntimeException('Current password is incorrect.');
    // Force personal GCash and pending status; ignore any posted provider/status.
    [,,$name,$mobile]=ppPaymentInput(['payment_type'=>'personal','payment_provider'=>'gcash','payment_holder'=>$post['payment_holder']??null,'payment_mobile'=>$post['payment_mobile']??null]);
    foreach(ppPersonalAccounts($p,$id) as $existing)if($existing['mobile_number']===$mobile)throw new RuntimeException('This GCash number is already registered for your store.');
    [$mime,$image,$fingerprint,$encrypted]=ppPaymentQr($p);
    $p->prepare("INSERT INTO ayoo_pp_personal_accounts(partner_id,holder_name,mobile_number,qr_mime,qr_image,qr_fingerprint,qr_payload_encrypted,status) VALUES(?,?,?,?,?,?,?,'pending')")->execute([$id,$name,$mobile,$mime,$image,$fingerprint,$encrypted]);
}

/** Structured location is separate from existing address/coordinate fields for legacy compatibility. */
function ppLocationPartsReady(PDO $p):bool{
    try{$p->query('SELECT partner_id,city,province,pending_city,pending_province FROM ayoo_pp_location_parts LIMIT 0');return true;}catch(PDOException $e){return false;}
}
function ppLocationParts(PDO $p,int $id):array{
    if(!ppLocationPartsReady($p))return [];
    $q=$p->prepare('SELECT city,province,pending_city,pending_province FROM ayoo_pp_location_parts WHERE partner_id=?');$q->execute([$id]);return $q->fetch(PDO::FETCH_ASSOC)?:[];
}
function ppSaveLocationParts(PDO $p,int $id,string $city,string $province,bool $pending=false):void{
    if(!$p->inTransaction())throw new LogicException('Location transaction required.');
    if(!ppLocationPartsReady($p))throw new RuntimeException('Unable to save location. Please try again after AYOO completes the database update.');
    if($pending)$p->prepare('INSERT INTO ayoo_pp_location_parts(partner_id,pending_city,pending_province) VALUES(?,?,?) ON DUPLICATE KEY UPDATE pending_city=VALUES(pending_city),pending_province=VALUES(pending_province)')->execute([$id,$city,$province]);
    else $p->prepare('INSERT INTO ayoo_pp_location_parts(partner_id,city,province) VALUES(?,?,?) ON DUPLICATE KEY UPDATE city=VALUES(city),province=VALUES(province),pending_city=NULL,pending_province=NULL')->execute([$id,$city,$province]);
}
