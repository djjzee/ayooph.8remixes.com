<?php
declare(strict_types=1);
require_once __DIR__.'/_admin.php';
$admin=requireAdminPermission('settings.manage');

const AYOO_AVIF_BATCH=4;
const AYOO_AVIF_MAX_SOURCE_BYTES=26214400;

function ayooAvifRoot(): string { return realpath(dirname(__DIR__)) ?: dirname(__DIR__); }
function ayooAvifExcluded(string $relative): bool {
    $first=strtolower(strtok(str_replace('\\','/',$relative),'/') ?: '');
    return in_array($first,['.git','config','database','release','patches','tests','cli','cgi-bin'],true);
}
function ayooAvifSources(): array {
    $root=ayooAvifRoot();$rows=[];
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::LEAVES_ONLY,RecursiveIteratorIterator::CATCH_GET_CHILD);
    foreach($iterator as $file){
        if(!$file->isFile()||$file->isLink())continue;
        $relative=str_replace('\\','/',substr($file->getPathname(),strlen($root)+1));
        if(ayooAvifExcluded($relative))continue;
        if(!preg_match('/\.(?:jpe?g|png|webp)$/i',$relative))continue;
        $target=$file->getPathname().'.avif';
        $ready=is_file($target)&&filesize($target)>0&&filemtime($target)>=filemtime($file->getPathname());
        $rows[]=['path'=>$file->getPathname(),'relative'=>$relative,'target'=>$target,'bytes'=>$file->getSize(),'ready'=>$ready];
    }
    usort($rows,static fn($a,$b)=>($a['ready']<=>$b['ready'])?:strcasecmp($a['relative'],$b['relative']));
    return $rows;
}
function ayooAvifEngine(): string {
    if(class_exists('Imagick')&&in_array('AVIF',array_map('strtoupper',Imagick::queryFormats('AVIF')),true))return 'imagick';
    if(function_exists('imageavif')&&function_exists('imagecreatefromstring'))return 'gd';
    return '';
}
function ayooAvifRewriteBlock(): string {
    return "# AYOO_AVIF_DELIVERY_BEGIN\nRewriteEngine On\nRewriteCond %{HTTP_ACCEPT} image/avif [NC]\nRewriteCond %{REQUEST_FILENAME}.avif -f\nRewriteRule ^(.+\\.(?:jpe?g|png|webp))$ \$1.avif [T=image/avif,L,NC]\n<IfModule mod_headers.c>\nHeader append Vary Accept\n</IfModule>\n# AYOO_AVIF_DELIVERY_END";
}
function ayooAvifDeliveryInstalled(): bool {
    $file=ayooAvifRoot().'/.htaccess';return is_file($file)&&str_contains((string)file_get_contents($file),'# AYOO_AVIF_DELIVERY_BEGIN');
}
function ayooAvifEnableDelivery(): void {
    $file=ayooAvifRoot().'/.htaccess';$current=is_file($file)?(string)file_get_contents($file):'';$block=ayooAvifRewriteBlock();
    if(preg_match('/# AYOO_AVIF_DELIVERY_BEGIN.*?# AYOO_AVIF_DELIVERY_END/s',$current))$next=(string)preg_replace('/# AYOO_AVIF_DELIVERY_BEGIN.*?# AYOO_AVIF_DELIVERY_END/s',$block,$current,1);
    else $next=rtrim($current)."\n\n".$block."\n";
    $temp=$file.'.avif-tmp';if(file_put_contents($temp,$next,LOCK_EX)===false)throw new RuntimeException('The website root .htaccess is not writable. Use File Manager to upload the patch .htaccess manually.');
    if(!@rename($temp,$file)){@unlink($temp);throw new RuntimeException('Could not activate the root .htaccess rule.');}
}
function ayooAvifConvert(array $row,int $quality): array {
    if($row['bytes']<=0||$row['bytes']>AYOO_AVIF_MAX_SOURCE_BYTES)return ['ok'=>false,'path'=>$row['relative'],'message'=>'Skipped: source is empty or larger than 25 MB.'];
    $engine=ayooAvifEngine();if($engine==='')return ['ok'=>false,'path'=>$row['relative'],'message'=>'Server PHP has no AVIF encoder (Imagick AVIF or GD imageavif).'];
    $temp=$row['target'].'.'.bin2hex(random_bytes(4)).'.tmp';
    try {
        if($engine==='imagick'){
            $image=new Imagick();$image->readImage($row['path']);
            if($image->getNumberImages()>1)throw new RuntimeException('Animated image kept in its original format.');
            $image->setIteratorIndex(0);if(method_exists($image,'autoOrient'))$image->autoOrient();
            $image->stripImage();$image->setImageFormat('avif');$image->setImageCompressionQuality($quality);
            if(!$image->writeImage($temp))throw new RuntimeException('Imagick could not write AVIF.');
            $image->clear();$image->destroy();
        }else{
            $bytes=file_get_contents($row['path']);if($bytes===false)throw new RuntimeException('Source cannot be read.');
            $size=@getimagesizefromstring($bytes);if(!$size||($size[0]*$size[1])>50000000)throw new RuntimeException('Image dimensions are too large for safe shared-host conversion.');
            $image=@imagecreatefromstring($bytes);if(!$image)throw new RuntimeException('PHP GD cannot decode this image.');
            if(function_exists('exif_read_data')&&preg_match('/\.jpe?g$/i',$row['path'])){
                $orientation=(int)(@exif_read_data($row['path'])['Orientation']??1);
                $rotated=match($orientation){3=>imagerotate($image,180,0),6=>imagerotate($image,-90,0),8=>imagerotate($image,90,0),default=>$image};
                if($rotated!==false&&$rotated!==$image){imagedestroy($image);$image=$rotated;}
            }
            imagealphablending($image,false);imagesavealpha($image,true);
            if(!imageavif($image,$temp,$quality))throw new RuntimeException('PHP GD could not write AVIF.');
            imagedestroy($image);
        }
        if(!is_file($temp)||filesize($temp)<=0)throw new RuntimeException('Empty AVIF output.');
        if(is_file($row['target'])&&!unlink($row['target']))throw new RuntimeException('Old AVIF cannot be replaced.');
        if(!rename($temp,$row['target']))throw new RuntimeException('AVIF could not be moved into place.');
        @chmod($row['target'],0644);@touch($row['target'],filemtime($row['path']));
        return ['ok'=>true,'path'=>$row['relative'],'before'=>$row['bytes'],'after'=>filesize($row['target']),'message'=>'Converted'];
    }catch(Throwable $e){@unlink($temp);return ['ok'=>false,'path'=>$row['relative'],'message'=>$e->getMessage()];}
}

if($_SERVER['REQUEST_METHOD']==='POST'){
    header('Content-Type: application/json; charset=utf-8');
    verifyCsrf();
    try{
        if(($_POST['action']??'')==='enable_delivery'){
            ayooAvifEnableDelivery();echo json_encode(['success'=>true,'installed'=>ayooAvifDeliveryInstalled()]);exit;
        }
        if(($_POST['action']??'')!=='convert_batch')throw new RuntimeException('Unknown action.');
        $quality=max(35,min(80,(int)($_POST['quality']??58)));
        $all=ayooAvifSources();$pending=array_values(array_filter($all,static fn($r)=>!$r['ready']));
        $results=[];foreach(array_slice($pending,0,AYOO_AVIF_BATCH) as $row)$results[]=ayooAvifConvert($row,$quality);
        $after=ayooAvifSources();$remaining=count(array_filter($after,static fn($r)=>!$r['ready']));
        echo json_encode(['success'=>true,'results'=>$results,'remaining'=>$remaining,'total'=>count($after),'ready'=>count($after)-$remaining],JSON_UNESCAPED_SLASHES);exit;
    }catch(Throwable $e){http_response_code(422);echo json_encode(['success'=>false,'message'=>$e->getMessage()]);exit;}
}

$rows=ayooAvifSources();$ready=count(array_filter($rows,static fn($r)=>$r['ready']));$pending=count($rows)-$ready;$engine=ayooAvifEngine();$deliveryInstalled=ayooAvifDeliveryInstalled();
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Image Optimizer · AYOO Admin</title><link rel="stylesheet" href="assets/admin.css?v=28"><style>
body{background:#f5f4fa;color:#211927}.optimizer{max-width:1050px;margin:28px auto;padding:0 18px}.hero,.card{background:#fff;border:1px solid #e7e1ee;border-radius:20px;padding:22px;box-shadow:0 8px 28px #32124a0c}.hero{background:linear-gradient(135deg,#29123f,#711bc4);color:#fff}.hero a{color:#fff}.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:18px 0}.stat{background:#fff;border-radius:16px;padding:17px;border:1px solid #e7e1ee}.stat b{font-size:28px;display:block}.controls{display:flex;gap:12px;align-items:end;flex-wrap:wrap}.controls label{display:grid;gap:6px}.controls select,.controls button{font:inherit;padding:12px 16px;border-radius:12px}.controls button{border:0;background:#8a24d6;color:#fff;font-weight:800;cursor:pointer}.controls button:disabled{opacity:.55}.notice{padding:13px;border-radius:12px;margin:14px 0;background:#f1e9ff}.notice.bad{background:#ffe7ea;color:#8a1830}.progress{height:12px;border-radius:999px;background:#e9e4ef;overflow:hidden;margin:16px 0}.progress i{display:block;height:100%;background:linear-gradient(90deg,#ff00a8,#7824d4);width:0}.log{max-height:320px;overflow:auto;font:12px ui-monospace,monospace;background:#17131d;color:#f5effa;padding:14px;border-radius:14px}.log div{padding:4px 0;border-bottom:1px solid #ffffff12}.sample{width:100%;border-collapse:collapse}.sample td,.sample th{padding:10px;border-bottom:1px solid #eee;text-align:left}.ok{color:#18794e}.wait{color:#986500}@media(max-width:650px){.stats{grid-template-columns:1fr}.sample th:nth-child(2),.sample td:nth-child(2){display:none}}
</style></head><body><main class="optimizer"><section class="hero"><a href="index.php?section=settings">← Back to System Settings</a><h1>AYOO Image Optimizer</h1><p>Creates AVIF copies while keeping every original image as a safe fallback. Modern browsers receive AVIF automatically; unsupported clients continue receiving JPG, PNG or WebP.</p></section>
<section class="stats"><div class="stat"><small>Images found</small><b id="total"><?=count($rows)?></b></div><div class="stat"><small>AVIF ready</small><b id="ready"><?=$ready?></b></div><div class="stat"><small>Waiting</small><b id="remaining"><?=$pending?></b></div></section>
<section class="card"><div class="controls"><label>AVIF quality<select id="quality"><option value="50">Smaller · 50</option><option value="58" selected>Balanced · 58</option><option value="68">Sharper · 68</option><option value="76">Highest · 76</option></select></label><button id="start" <?=$engine===''||$pending===0?'disabled':''?>>Convert waiting images to AVIF</button><button id="enable" <?=$deliveryInstalled?'disabled':''?>><?=$deliveryInstalled?'AVIF delivery enabled':'Enable AVIF delivery'?></button></div>
<p class="notice <?=$deliveryInstalled?'':'bad'?>" id="deliveryStatus"><b>Website delivery:</b> <?=$deliveryInstalled?'Enabled — compatible browsers receive AVIF automatically.':'Not enabled — converted AVIF files exist, but normal image URLs still serve their original format.'?></p>
<?php if($engine===''):?><p class="notice bad"><b>AVIF encoder unavailable.</b> Ask the hosting provider to enable Imagick with AVIF or PHP GD imageavif. No files were changed.</p><?php else:?><p class="notice">Encoder: <b><?=e(strtoupper($engine))?></b>. Originals are never deleted. Updated source images can be converted again.</p><?php endif;?>
<div class="progress"><i id="bar"></i></div><p id="status">Ready.</p><div class="log" id="log"><div>Scan complete: <?=count($rows)?> compatible source images.</div></div></section>
<section class="card" style="margin-top:18px"><h2>Sample scan</h2><div style="overflow:auto"><table class="sample"><thead><tr><th>File</th><th>Source size</th><th>Status</th></tr></thead><tbody><?php foreach(array_slice($rows,0,80) as $row):?><tr><td><?=e($row['relative'])?></td><td><?=number_format($row['bytes']/1024,1)?> KB</td><td class="<?=$row['ready']?'ok':'wait'?>"><?=$row['ready']?'AVIF ready':'Waiting'?></td></tr><?php endforeach;?></tbody></table></div></section></main>
<script>
const csrf=<?=json_encode(csrfToken())?>,start=document.getElementById('start'),log=document.getElementById('log'),statusText=document.getElementById('status'),bar=document.getElementById('bar');
function line(text,ok=true){const row=document.createElement('div');row.textContent=(ok?'✓ ':'• ')+text;row.style.color=ok?'#b7f5cf':'#ffbac7';log.prepend(row)}
async function run(){start.disabled=true;let initial=Number(document.getElementById('remaining').textContent)||1;while(true){statusText.textContent='Converting safely…';const body=new URLSearchParams({csrf,action:'convert_batch',quality:document.getElementById('quality').value});let response,data;try{response=await fetch('image_optimizer.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body});data=await response.json()}catch(error){line('Connection stopped: '+error.message,false);break}if(!response.ok||!data.success){line(data.message||'Conversion stopped.',false);break}(data.results||[]).forEach(item=>line(item.path+' — '+item.message,item.ok));document.getElementById('total').textContent=data.total;document.getElementById('ready').textContent=data.ready;document.getElementById('remaining').textContent=data.remaining;bar.style.width=Math.max(0,Math.min(100,(initial-data.remaining)/initial*100))+'%';if(data.remaining===0){statusText.textContent='All supported images now have AVIF copies.';bar.style.width='100%';break}if(!(data.results||[]).some(item=>item.ok)){statusText.textContent='Stopped because the remaining files could not be converted.';break}}start.disabled=Number(document.getElementById('remaining').textContent)===0}
start?.addEventListener('click',run);
document.getElementById('enable')?.addEventListener('click',async event=>{const button=event.currentTarget;button.disabled=true;statusText.textContent='Enabling AVIF delivery…';try{const body=new URLSearchParams({csrf,action:'enable_delivery'}),response=await fetch('image_optimizer.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body}),data=await response.json();if(!response.ok||!data.success)throw new Error(data.message||'Could not enable AVIF delivery.');button.textContent='AVIF delivery enabled';const box=document.getElementById('deliveryStatus');box.classList.remove('bad');box.innerHTML='<b>Website delivery:</b> Enabled — compatible browsers receive AVIF automatically.';statusText.textContent='AVIF delivery is active.'}catch(error){button.disabled=false;line(error.message,false);statusText.textContent='AVIF delivery was not enabled.'}});
</script></body></html>
