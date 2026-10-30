<?php
declare(strict_types=1);
/** Admin-only image library. Callers authenticate, check CSRF and products.manage. */
function ayooSoPhotoReady(PDO $p):bool {
    try{return (bool)$p->query('SELECT 1 FROM ayoo_brand_directory_versions WHERE version=12')->fetchColumn();}catch(PDOException $e){return false;}
}
function ayooSoSetProductPhoto(PDO $p,string $brand,int $master,int $version,string $path,int $actor):void {
    if(!$p->inTransaction())throw new LogicException('Photo changes require a transaction.');
    $q=$p->prepare('SELECT m.product_id,p.catalog_version FROM ayoo_so_products m JOIN products p ON p.id=m.product_id WHERE m.id=? AND m.brand_slug=? FOR UPDATE');$q->execute([$master,$brand]);$m=$q->fetch(PDO::FETCH_ASSOC);
    if(!$m)throw new OutOfBoundsException('Choose a product from this brand.');if((int)$m['catalog_version']!==$version)throw new RuntimeException('Product changed. Reload before changing its photo.');
    $p->prepare('UPDATE products SET image_url=?,catalog_version=catalog_version+1 WHERE id=?')->execute([$path,$m['product_id']]);ayooSoMasterChanged($p,(int)$m['product_id']);
    ayooBrandAudit($p,$actor,'organizer.product.photo_updated',null,['brand'=>$brand,'master_id'=>$master,'path'=>$path,'all_assigned_branches'=>true]);
}
function ayooSoProductPhotoUpload(PDO $p,string $brand,array $input,int $actor):array {
    $bytes=ayooBrandAssetBytes($_FILES['image']??[]);$webp=ayooWebpBytes($bytes,720,82,'Product photo');$dir=dirname(__DIR__).'/uploads/brand_shared';
    if(!is_dir($dir)&&!mkdir($dir,0755,true))throw new RuntimeException('Image storage unavailable.');$path='uploads/brand_shared/'.bin2hex(random_bytes(16)).'.webp';$absolute=dirname(__DIR__).'/'.$path;
    if(file_put_contents($absolute,$webp,LOCK_EX)!==strlen($webp))throw new RuntimeException('Unable to store photo.');chmod($absolute,0644);
    try{ayooSoAtomic($p,fn()=>ayooSoSetProductPhoto($p,$brand,(int)($input['master_id']??0),(int)($input['catalog_version']??0),$path,$actor));}catch(Throwable $e){@unlink($absolute);throw $e;}
    return ['image_url'=>'/'.$path,'catalog_version'=>(int)($input['catalog_version']??0)+1];
    // Retain previous shared files: another product or historical reference may still use them.
}
function ayooSoPhotoRow(PDO $p,string $brand,int $id):array {
    if(!ayooSoPhotoReady($p))throw new RuntimeException('Apply image library SQL 012 first.');$q=$p->prepare('SELECT * FROM ayoo_so_image_library WHERE id=? AND brand_slug=?');$q->execute([$id,$brand]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)throw new OutOfBoundsException('Photo does not belong to this brand.');
    if(!preg_match('~^uploads/brand_shared/[a-zA-Z0-9_/-]+\.webp$~D',$row['image_path'])||!is_file(dirname(__DIR__).'/'.$row['image_path']))throw new RuntimeException('Upload the supplied image files to the website uploads folder first.');return $row;
}
function ayooSoPhotoDraft(PDO $p,string $brand,array $row,int $actor,?string $name=null,?string $category=null):array {
    if(!$p->inTransaction())throw new LogicException('Photo import requires a transaction.');
    $name=$name??$row['suggested_name'];$category=$category??$row['category_name'];
    $stable='photo-'.hash('sha256',$row['product_group']);$q=$p->prepare('SELECT m.*,p.name,p.image_url,p.catalog_version FROM ayoo_so_products m JOIN products p ON p.id=m.product_id WHERE m.brand_slug=? ORDER BY m.id');$q->execute([$brand]);$all=$q->fetchAll(PDO::FETCH_ASSOC);$matches=[];$primary=[];$aliases=[];$primaryKey=ayooSoKey($name);$aliasKeys=[];
    foreach(ayooSoJson($row['aliases_json']) as $alias)if(is_string($alias))$aliasKeys[]=ayooSoKey($alias);
    foreach($all as $m){if($m['stable_key']===$stable){$matches=[$m];break;}$key=ayooSoKey($m['name']);if($key===$primaryKey)$primary[]=$m;elseif(in_array($key,$aliasKeys,true))$aliases[]=$m;}
    // The supplied exact name wins over old aliases. This reuses one Master product instead of creating a duplicate.
    if(!$matches)$matches=count($primary)===1?$primary:($primary?:$aliases);
    $added=false;
    if(count($matches)===1){$master=$matches[0];$mid=(int)$master['id'];if(empty($master['image_url']))ayooSoSetProductPhoto($p,$brand,$mid,(int)$master['catalog_version'],$row['image_path'],$actor);}
    elseif(count($matches)>1){ayooSoReview($p,$brand,'photo-ambiguous-'.hash('sha256',$brand.'|'.$row['product_group']),'Photo matches multiple existing products; choose its product manually',['image_id'=>$row['id'],'name'=>$name]);return ['added'=>false,'review'=>true,'master_id'=>null];}
    else{
        // Import review notes stay in the protected review queue; they are not customer-facing product copy.
        $mid=ayooSoMasterCreate($p,$brand,['stable_key'=>$stable,'name'=>$name,'category'=>$category,'price'=>'','description'=>'']);
        $q=$p->prepare('SELECT product_id FROM ayoo_so_products WHERE id=?');$q->execute([$mid]);$pid=(int)$q->fetchColumn();$p->prepare('UPDATE products SET image_url=? WHERE id=?')->execute([$row['image_path'],$pid]);$added=true;
        $p->prepare('UPDATE ayoo_so_products SET review_required=1 WHERE id=?')->execute([$mid]);
        ayooSoReview($p,$brand,'photo-review-'.hash('sha256',$brand.'|'.$row['product_group']),'Confirm photo-derived product identity, meal contents and branch prices before publishing',['image_id'=>$row['id'],'master_id'=>$mid,'observed_contents'=>$row['observed_contents']]);
        // Visible in every branch, but switched off and unpriced until Admin verifies it.
        $p->prepare("INSERT IGNORE INTO ayoo_so_assignments(branch_key,brand_slug,master_id,availability,price_known,revision) SELECT branch_key,brand_slug,?,'out_of_stock',0,? FROM ayoo_so_branches WHERE brand_slug=?")->execute([$mid,ayooSoRevision($p),$brand]);
    }
    $p->prepare('UPDATE ayoo_so_image_library SET master_id=? WHERE brand_slug=? AND product_group=? AND master_id IS NULL')->execute([$mid,$brand,$row['product_group']]);return ['added'=>$added,'review'=>false,'master_id'=>$mid];
}
function ayooSoImportPhotoCatalog(PDO $p,string $brand,int $actor):array {
    if(!ayooSoPhotoReady($p))throw new RuntimeException('Apply image library SQL 012 first.');
    return ayooSoAtomic($p,function()use($p,$brand,$actor){$q=$p->prepare('SELECT brand_slug FROM ayoo_so_brands WHERE brand_slug=? FOR UPDATE');$q->execute([$brand]);if(!$q->fetchColumn())throw new OutOfBoundsException('Brand not found.');
        $q=$p->prepare('SELECT * FROM ayoo_so_image_library WHERE brand_slug=? AND master_id IS NULL ORDER BY id');$q->execute([$brand]);$groups=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row)$groups[$row['product_group']]??=$row;
        $report=['new_drafts'=>0,'existing_reused'=>0,'ambiguous'=>0,'needs_identification'=>0];foreach($groups as $row){if(!$row['importable']){$report['needs_identification']++;continue;}ayooSoPhotoRow($p,$brand,(int)$row['id']);$r=ayooSoPhotoDraft($p,$brand,$row,$actor);$report[$r['review']?'ambiguous':($r['added']?'new_drafts':'existing_reused')]++;}
        ayooBrandAudit($p,$actor,'organizer.photo_catalog.imported',null,['brand'=>$brand,'report'=>$report,'new_products_public'=>false]);return $report;
    });
}
