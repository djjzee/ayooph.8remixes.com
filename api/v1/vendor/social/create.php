<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_vendor.php';
require_once dirname(__DIR__, 2) . '/_image.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);

function ayooSocialMp4Duration(string $file): ?float
{
    $data=@file_get_contents($file); if(!is_string($data)||$data==='') return null;
    $pos=strpos($data,'mvhd'); if($pos===false) return null;
    $payload=$pos+4; if(strlen($data)<$payload+32) return null;
    $version=ord($data[$payload] ?? "\0");
    if($version===1){
        $timescale=unpack('N',substr($data,$payload+20,4))[1]??0;
        $hi=unpack('N',substr($data,$payload+24,4))[1]??0; $lo=unpack('N',substr($data,$payload+28,4))[1]??0;
        if($timescale<=0) return null; return (($hi*4294967296.0)+$lo)/$timescale;
    }
    $timescale=unpack('N',substr($data,$payload+12,4))[1]??0;
    $duration=unpack('N',substr($data,$payload+16,4))[1]??0;
    return $timescale>0 ? $duration/$timescale : null;
}
function ayooSocialVideoDuration(string $file, string $mime): ?float
{
    if(function_exists('shell_exec')){
        $cmd='ffprobe -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 '.escapeshellarg($file).' 2>/dev/null';
        $raw=@shell_exec($cmd); if(is_string($raw)&&is_numeric(trim($raw))) return (float)trim($raw);
    }
    return $mime==='video/mp4' ? ayooSocialMp4Duration($file) : null;
}

$pdo=ayooDb();$ctx=ayooVendorContext($pdo);$vid=(int)$ctx['vendor']['vendor_id'];
$caption=trim((string)($_POST['caption']??''));$productId=(int)($_POST['product_id']??0);if(mb_strlen($caption)>2000)ayooJson(['success'=>false,'message'=>'Caption is too long.'],422);
if(!isset($_FILES['media'])||!is_array($_FILES['media']))ayooJson(['success'=>false,'message'=>'Choose a photo or video.'],422);$f=$_FILES['media'];
if(($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)ayooJson(['success'=>false,'message'=>'Media upload failed.'],422);
$tmp=(string)($f['tmp_name']??'');if($tmp===''||!is_uploaded_file($tmp))ayooJson(['success'=>false,'message'=>'Invalid uploaded media.'],422);
$finfo=new finfo(FILEINFO_MIME_TYPE);$mime=(string)($finfo->file($tmp)?:'');$videos=['video/mp4'=>'mp4','video/webm'=>'webm'];
if($productId>0){$st=$pdo->prepare('SELECT id FROM products WHERE id=? AND vendor_id=?');$st->execute([$productId,$vid]);if(!$st->fetch())ayooJson(['success'=>false,'message'=>'Linked product does not belong to your store.'],422);}else{$productId=null;}
$root=dirname(__DIR__,4);$dir=$root.'/uploads/social';ayooEnsureImageDirectory($dir);
$imageInfo=@getimagesize($tmp);
if(is_array($imageInfo)){
    $binary=ayooUploadedImageBytes($f,10*1024*1024,'Social image');
    $name=ayooSaveWebpImage($binary,$dir,'v'.$vid.'_social',1080,78,'Social image');
    $type='image';$mime='image/webp';$path='/uploads/social/'.$name;
}elseif(isset($videos[$mime])){
    if((int)($f['size']??0)>30*1024*1024)ayooJson(['success'=>false,'message'=>'Video must be 30 MB or smaller.'],422);
    $duration=ayooSocialVideoDuration($tmp,$mime);
    if($duration===null) ayooJson(['success'=>false,'message'=>'Unable to verify video length. Please upload an MP4 up to 1 minute.'],422);
    if($duration>60.25) ayooJson(['success'=>false,'message'=>'Video must be 1 minute (60 seconds) or shorter.'],422);
    $type='video';$ext=$videos[$mime];$name='v'.$vid.'-'.bin2hex(random_bytes(8)).'.'.$ext;$target=$dir.'/'.$name;
    if(!move_uploaded_file($tmp,$target))ayooJson(['success'=>false,'message'=>'Unable to save video.'],500);$path='/uploads/social/'.$name;
}else ayooJson(['success'=>false,'message'=>'Use an image, MP4 or WEBM file.'],422);
$st=$pdo->prepare('INSERT INTO social_posts(vendor_id,product_id,media_type,media_path,media_mime,caption) VALUES(?,?,?,?,?,?)');
$st->execute([$vid,$productId,$type,$path,$mime,$caption!==''?$caption:null]);
ayooJson(['success'=>true,'message'=>$type==='image'?'Post published with optimized WebP image.':'Post published.','data'=>['id'=>(int)$pdo->lastInsertId()]]);
