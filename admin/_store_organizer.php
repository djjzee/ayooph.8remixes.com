<?php
declare(strict_types=1);
require_once __DIR__.'/_brand_branches.php';
require_once __DIR__.'/_brand_assets.php';
require_once dirname(__DIR__).'/api/v1/_store_organizer.php';
require_once dirname(__DIR__).'/api/v1/_catalog.php';

function ayooSoText(array $in,string $key,int $limit,bool $required=false):string {
    if(isset($in[$key])&&!is_scalar($in[$key]))throw new InvalidArgumentException('Invalid '.$key.'.');
    $s=trim((string)($in[$key]??''));
    if(($required&&$s==='')||mb_strlen($s)>$limit||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/',$s))throw new InvalidArgumentException('Check '.$key.'.');return $s;
}
function ayooSoIdentifier(string $id,int $limit=80):string {
    if(!preg_match('/^[a-z0-9][a-z0-9_-]{0,'.($limit-1).'}$/D',$id))throw new InvalidArgumentException('Use a stable identifier containing lowercase letters, numbers, hyphens or underscores.');return $id;
}
function ayooSoEnum(array $in,string $key,array $allowed):string {
    $v=ayooSoText($in,$key,40,true);if(!in_array($v,$allowed,true))throw new InvalidArgumentException('Invalid '.$key.'.');return $v;
}
function ayooSoAtomic(PDO $p,callable $fn):mixed {
    if($p->inTransaction())throw new LogicException('Organizer action needs its own transaction.');
    $p->beginTransaction();try{$r=$fn();$p->commit();return $r;}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
function ayooSoMasterCreate(PDO $p,string $brand,array $in):int {
    if(!$p->inTransaction())throw new LogicException('Master creation requires a transaction.');
    $key=ayooSoIdentifier(ayooSoText($in,'stable_key',80,true));$name=ayooSoText($in,'name',180,true);
    $q=$p->prepare('SELECT id FROM ayoo_so_products WHERE brand_slug=? AND stable_key=? FOR UPDATE');$q->execute([$brand,$key]);if($q->fetchColumn())throw new InvalidArgumentException('This product identifier already exists.');
    $owner=ayooSoOwner($p,$brand);$category=ayooSoText($in,'category',100,true);$cid=ayooSoCategory($p,$brand,$category);
    $price=trim((string)($in['price']??''));$minor=$price===''?0:ayooCatalogMoneyMinor($price);if($minor>10000000)throw new InvalidArgumentException('Price is too high.');
    $b=ayooSoBrand($p,$brand);$service=$b['service_kind']==='other'?'general':$b['service_kind'];
    // Unpriced imports stay drafts. No placeholder price is substituted.
    $p->prepare("INSERT INTO products(vendor_id,name,description,category,service_type,price,base_price_minor,publication_status,is_available,pabili_price_mode) VALUES(?,?,?,?,?,?,?,'draft',0,'estimated')")->execute([$owner,$name,ayooSoText($in,'description',10000),$category,$service,$minor/100,$minor]);$pid=(int)$p->lastInsertId();
    $p->prepare('INSERT INTO ayoo_so_products(brand_slug,category_id,product_id,stable_key,price_known) VALUES(?,?,?,?,?)')->execute([$brand,$cid,$pid,$key,$minor>0?1:0]);$mid=(int)$p->lastInsertId();
    $p->prepare('INSERT IGNORE INTO vendor_product_categories(vendor_id,name) VALUES(?,?)')->execute([$owner,$category]);return $mid;
}
/** Preview contains only stored assignments and new values, never executable SQL. */
function ayooSoBulkPreview(PDO $p,string $brand,array $in):array {
    $op=ayooSoEnum($in,'operation',['assign','remove','availability','price','category']);
    $masters=array_values(array_unique(array_filter(array_map('intval',(array)($in['master_ids']??[])),fn($n)=>$n>0)));
    $branches=array_values(array_unique(array_map('strval',(array)($in['branch_keys']??[]))));
    if(!$masters||count($masters)>500||count($branches)>500)throw new InvalidArgumentException('Choose 1–500 products and at most 500 branches.');
    $q=$p->prepare('SELECT id,product_id FROM ayoo_so_products WHERE brand_slug=? AND id IN ('.implode(',',array_fill(0,count($masters),'?')).')');$q->execute([$brand,...$masters]);if(count($q->fetchAll())!==count($masters))throw new InvalidArgumentException('Products must belong to this brand.');
    if(!empty($in['all_branches']))$branches=array_column(ayooSoBranches($p,$brand),'branch_key');
    if($op!=='category'&&!$branches)throw new InvalidArgumentException('Choose branches.');
    $all=array_column(ayooSoBranches($p,$brand),'branch_key');foreach($branches as $key)if(!in_array($key,$all,true))throw new InvalidArgumentException('A selected branch belongs to another brand.');
    if(count($masters)*max(1,count($branches))>10000)throw new InvalidArgumentException('Select fewer products or branches per batch.');
    $value=null;
    if($op==='availability')$value=ayooSoEnum($in,'availability',['available','out_of_stock','hidden','not_sold']);
    if($op==='price'){$sku=$p->prepare("SELECT p.id FROM ayoo_so_products m JOIN products p ON p.id=m.product_id WHERE m.brand_slug=? AND m.id IN (".implode(',',array_fill(0,count($masters),'?')).") AND p.product_type='variant' LIMIT 1");$sku->execute([$brand,...$masters]);if($sku->fetchColumn())throw new InvalidArgumentException('Bulk base price applies to products without SKUs. Open each branch product to edit SKU prices.');$value=($in['price']??'')===''?null:ayooCatalogMoneyMinor($in['price']);if($value!==null&&($value<1||$value>10000000))throw new InvalidArgumentException('Enter a positive price or leave empty to inherit.');}
    if($op==='category'){$value=(int)($in['category_id']??0);$q=$p->prepare('SELECT 1 FROM ayoo_so_categories WHERE id=? AND brand_slug=?');$q->execute([$value,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Choose a category belonging to this brand.');}
    $changes=[];foreach($branches as $branch){$current=[];foreach(ayooSoAssignments($p,$branch) as $r)$current[(int)$r['master_id']]=$r;foreach($masters as $mid){$a=$current[$mid]??null;$changes[]=['branch_key'=>$branch,'master_id'=>$mid,'assignment_id'=>$a?(int)$a['id']:null,'revision'=>$a?(int)$a['revision']:null,'old_price_minor'=>$a['price_override_minor']??null,'old_availability'=>$a['availability']??null,'new_value'=>$value];}}
    return ['operation'=>$op,'brand'=>$brand,'master_ids'=>$masters,'branch_keys'=>$branches,'value'=>$value,'changes'=>$changes];
}
function ayooSoBulkApply(PDO $p,array $batch):array {
    if(!$p->inTransaction())throw new LogicException('Bulk apply requires a transaction.');
    $brand=$batch['brand'];$op=$batch['operation'];$revision=ayooSoRevision($p);$changed=0;
    // Lock master rows before assignment writes so conflicting bulk/default saves serialize.
    $lock=$p->prepare('SELECT id FROM ayoo_so_products WHERE brand_slug=? AND id=? FOR UPDATE');foreach($batch['master_ids'] as $mid){$lock->execute([$brand,$mid]);if(!$lock->fetchColumn())throw new RuntimeException('A product changed. Preview again.');}
    if($op==='category'){$q=$p->prepare('SELECT name FROM ayoo_so_categories WHERE id=? AND brand_slug=?');$q->execute([$batch['value'],$brand]);$name=$q->fetchColumn();if($name===false)throw new RuntimeException('Category changed. Preview again.');foreach($batch['master_ids'] as $mid){$p->prepare('UPDATE products p JOIN ayoo_so_products m ON m.product_id=p.id SET p.category=?,p.catalog_version=p.catalog_version+1,m.category_id=? WHERE m.id=? AND m.brand_slug=?')->execute([$name,$batch['value'],$mid,$brand]);$p->prepare('UPDATE ayoo_so_assignments SET revision=? WHERE master_id=?')->execute([$revision,$mid]);$changed++;}return ['changed'=>$changed];}
    foreach($batch['changes'] as $change){$q=$p->prepare('SELECT * FROM ayoo_so_assignments WHERE branch_key=? AND master_id=? FOR UPDATE');$q->execute([$change['branch_key'],$change['master_id']]);$a=$q->fetch(PDO::FETCH_ASSOC);if(($a?(int)$a['revision']:null)!==$change['revision'])throw new RuntimeException('An assignment changed. Preview again.');
        if($op==='assign'){if(!$a){$p->prepare("INSERT INTO ayoo_so_assignments(branch_key,brand_slug,master_id,availability,revision) VALUES(?,?,?,'hidden',?)")->execute([$change['branch_key'],$brand,$change['master_id'],$revision]);$changed++;}continue;}
        if(!$a)continue;
        // Retain historical assignment identifiers and mappings when removing from sale.
        if($op==='remove')$p->prepare("UPDATE ayoo_so_assignments SET availability='not_sold',revision=? WHERE id=?")->execute([$revision,$a['id']]);
        elseif($op==='availability')$p->prepare('UPDATE ayoo_so_assignments SET availability=?,revision=? WHERE id=?')->execute([$batch['value'],$revision,$a['id']]);
        elseif($op==='price')$p->prepare('UPDATE ayoo_so_assignments SET price_override_minor=?,price_known=?,revision=? WHERE id=?')->execute([$batch['value'],$batch['value']!==null?1:0,$revision,$a['id']]);$changed++;
    }return ['changed'=>$changed];
}
function ayooSoStage(PDO $p,int $actor,string $kind,string $scope,array $preview):string {
    $json=json_encode($preview,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$hash=hash('sha256',$json);$ttl=$kind==='brand_package'?'24 HOUR':'30 MINUTE';
    $q=$p->prepare('SELECT id,state,expires_at FROM ayoo_so_import_batches WHERE actor_id=? AND kind=? AND scope_key=? AND content_hash=?');$q->execute([$actor,$kind,$scope,$hash]);$old=$q->fetch(PDO::FETCH_ASSOC);
    if($old&&($old['state']==='applied'||strtotime($old['expires_at'].' UTC')>time()))return $old['id'];
    if($old){$p->prepare("UPDATE ayoo_so_import_batches SET state='preview',expires_at=UTC_TIMESTAMP()+INTERVAL $ttl WHERE id=?")->execute([$old['id']]);return $old['id'];}
    $id=bin2hex(random_bytes(20));$p->prepare("INSERT INTO ayoo_so_import_batches(id,actor_id,kind,scope_key,content_hash,preview_json,expires_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP()+INTERVAL $ttl)")->execute([$id,$actor,$kind,$scope,$hash,$json]);return $id;
}
function ayooSoBatch(PDO $p,string $id,int $actor,bool $lock=false):array {
    $q=$p->prepare('SELECT * FROM ayoo_so_import_batches WHERE id=? AND actor_id=?'.($lock?' FOR UPDATE':''));$q->execute([$id,$actor]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)throw new OutOfBoundsException('Preview not found.');return $r;
}
function ayooSoApplyBatch(PDO $p,string $id,int $actor):array {
    return ayooSoAtomic($p,function()use($p,$id,$actor){$r=ayooSoBatch($p,$id,$actor,true);if($r['state']==='applied')return ayooSoJson($r['report_json']);if($r['state']!=='preview'||strtotime($r['expires_at'].' UTC')<=time())throw new RuntimeException('Preview expired. Upload or preview again.');
        if($r['kind']!=='bulk_products')throw new RuntimeException('CSV imports have been retired. Historical batch records remain read-only.');
        $data=ayooSoJson($r['preview_json']);$report=ayooSoBulkApply($p,$data);
        $p->prepare("UPDATE ayoo_so_import_batches SET state='applied',report_json=?,applied_at=UTC_TIMESTAMP() WHERE id=?")->execute([json_encode($report,JSON_THROW_ON_ERROR),$id]);
        ayooBrandAudit($p,$actor,'organizer.'.$r['kind'].'.applied',null,['batch'=>$id,'scope'=>$r['scope_key'],'report'=>$report]);return $report;});
}
