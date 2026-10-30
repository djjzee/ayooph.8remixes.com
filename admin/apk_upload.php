<?php
declare(strict_types=1);
require_once __DIR__ . '/_stage2.php';
$admin = requireAdminPermission('apps.manage');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { header('Location: index.php?section=apps'); exit; }
verifyCsrf();

$catalog = [
    'customer' => ['folder'=>'customer','file'=>'ayoo-customer.apk','label'=>'AYOO Customer App'],
    'vendor'   => ['folder'=>'vendor','file'=>'ayoo-vendor.apk','label'=>'AYOO Vendor App'],
    'rider'    => ['folder'=>'rider','file'=>'ayoo-rider.apk','label'=>'AYOO Rider App'],
];
$appKey = (string)($_POST['app_key'] ?? '');
if (!isset($catalog[$appKey])) { flash('danger','Invalid AYOO app selection.'); header('Location: index.php?section=apps'); exit; }

function uploadLimitBytes(string $value): int {
    $value=trim($value); if($value==='')return 0; $last=strtolower(substr($value,-1)); $n=(float)$value;
    return match($last){'g'=>(int)($n*1024*1024*1024),'m'=>(int)($n*1024*1024),'k'=>(int)($n*1024),default=>(int)$n};
}
function uploadErrorMessage(int $code): string {
    return match($code){
        UPLOAD_ERR_INI_SIZE=>'APK is larger than the server upload_max_filesize setting.',
        UPLOAD_ERR_FORM_SIZE=>'APK is larger than the allowed form upload size.',
        UPLOAD_ERR_PARTIAL=>'APK upload was interrupted. Please upload again.',
        UPLOAD_ERR_NO_FILE=>'Choose an APK file first.',
        UPLOAD_ERR_NO_TMP_DIR=>'Server temporary upload folder is missing.',
        UPLOAD_ERR_CANT_WRITE=>'Server could not save the uploaded APK.',
        UPLOAD_ERR_EXTENSION=>'A server extension stopped the APK upload.',
        default=>'APK upload failed.'
    };
}

$file = $_FILES['apk'] ?? null;
if (!is_array($file)) { flash('danger','No APK was received. The file may be larger than your PHP post_max_size setting.'); header('Location: index.php?section=apps'); exit; }
$error=(int)($file['error']??UPLOAD_ERR_NO_FILE);
if($error!==UPLOAD_ERR_OK){flash('danger',uploadErrorMessage($error));header('Location: index.php?section=apps');exit;}
$tmp=(string)($file['tmp_name']??'');$original=(string)($file['name']??'');$size=(int)($file['size']??0);
if($tmp===''||!is_uploaded_file($tmp)){flash('danger','Invalid upload source. Please select the APK again.');header('Location: index.php?section=apps');exit;}
if(strtolower(pathinfo($original,PATHINFO_EXTENSION))!=='apk'){flash('danger','Only .apk Android application files are accepted.');header('Location: index.php?section=apps');exit;}
if($size<=0){flash('danger','The uploaded APK is empty.');header('Location: index.php?section=apps');exit;}
$hardLimit=300*1024*1024;
if($size>$hardLimit){flash('danger','APK is larger than the AYOO Admin 300 MB safety limit.');header('Location: index.php?section=apps');exit;}

// APK files are ZIP containers. Check the signature first, then AndroidManifest.xml when ZipArchive is available.
$fh=@fopen($tmp,'rb');$sig=$fh?fread($fh,4):'';if($fh)fclose($fh);
if(substr((string)$sig,0,2)!=='PK'){flash('danger','This file does not look like a valid APK package.');header('Location: index.php?section=apps');exit;}
if(class_exists('ZipArchive')){
    $zip=new ZipArchive();$opened=$zip->open($tmp);
    if($opened!==true||$zip->locateName('AndroidManifest.xml')===false){if($opened===true)$zip->close();flash('danger','APK validation failed: AndroidManifest.xml was not found.');header('Location: index.php?section=apps');exit;}
    $zip->close();
}

$cfg=$catalog[$appKey];$dir=__DIR__.'/apks/'.$cfg['folder'];
if(!is_dir($dir)&&!mkdir($dir,0755,true)&&!is_dir($dir)){flash('danger','Unable to create the APK storage folder. Check server permissions.');header('Location: index.php?section=apps');exit;}
if(!is_writable($dir)){flash('danger','APK storage folder is not writable. Set write permission for admin/apks/'.$cfg['folder'].'.');header('Location: index.php?section=apps');exit;}
$final=$dir.'/'.$cfg['file'];$incoming=$dir.'/.incoming-'.bin2hex(random_bytes(6)).'.apk';
if(!move_uploaded_file($tmp,$incoming)){flash('danger','Server could not move the uploaded APK into storage.');header('Location: index.php?section=apps');exit;}
@chmod($incoming,0644);
$backup=$dir.'/.previous-'.bin2hex(random_bytes(4)).'.apk';$hadOld=is_file($final);
if($hadOld&&!@rename($final,$backup)){@unlink($incoming);flash('danger','Could not replace the existing APK. Check file permissions.');header('Location: index.php?section=apps');exit;}
if(!@rename($incoming,$final)){
    if($hadOld&&is_file($backup))@rename($backup,$final);@unlink($incoming);flash('danger','Could not activate the new APK. Previous build was preserved.');header('Location: index.php?section=apps');exit;
}
@chmod($final,0644);if(is_file($backup))@unlink($backup);
clearstatcache(true,$final);

try { adminAudit(adminDb(),(int)$admin['id'],'apk.upload','mobile_app',null,['app'=>$appKey,'filename'=>$cfg['file'],'original_name'=>$original,'size_bytes'=>(int)filesize($final),'sha256'=>hash_file('sha256',$final)]); } catch(Throwable $e) {}
flash('success',$cfg['label'].' uploaded successfully. It is now the current downloadable APK.');
header('Location: index.php?section=apps');exit;
