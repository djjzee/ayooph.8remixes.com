<?php
declare(strict_types=1);
require_once __DIR__.'/_store_organizer.php';
require_once dirname(__DIR__).'/api/v1/_pabili_catalog.php';
const AYOO_SO_CSV_FIELDS_LEGACY=['store_type','brand_identifier','branch_identifier','branch_name','address','city','province','latitude','longitude','status','operating_model'];
const AYOO_SO_CSV_FIELDS=['store_type','brand_identifier','branch_identifier','branch_name','address','city','province','latitude','longitude','source_url','review_status','status','operating_model','monday','tuesday','wednesday','thursday','friday','saturday','sunday'];
const AYOO_SO_PRODUCT_CSV_FIELDS=['product_identifier','product_name','category','description','estimated_price','image_filename','availability'];
const AYOO_SO_BRAND_PACKAGE_CSV_FIELDS=['row_type','store_type','brand_identifier','brand_name','brand_status','branch_identifier','branch_name','address','city','province','latitude','longitude','source_url','review_status','status','operating_model','monday','tuesday','wednesday','thursday','friday','saturday','sunday','product_identifier','product_name','category','description','estimated_price','image_filename','availability','branch_price','branch_availability'];

function ayooSoCsvHeader(array $head,array $expected):bool {
    return count($head)===count(array_unique($head))&&!array_diff($expected,$head)&&!array_diff($head,$expected);
}
function ayooSoCsvHours(string $value):?array {
    $value=trim(mb_strtolower(str_replace(['–','—'], '-', $value)));
    if($value==='')return null;
    if(in_array($value,['24 hours','24 hour','24h','open 24 hours'],true))return ['all_day'=>1];
    if(in_array($value,['closed','close'],true))return ['closed'=>1];
    if(!preg_match('/^([01]\d|2[0-3]):([0-5]\d)\s*-\s*([01]\d|2[0-3]):([0-5]\d)$/D',$value,$m)||$m[1].':'.$m[2]===$m[3].':'.$m[4])throw new InvalidArgumentException('Use HH:MM-HH:MM, 24 hours, or closed for every weekday.');
    return ['open'=>$m[1].':'.$m[2],'close'=>$m[3].':'.$m[4]];
}
function ayooSoCsvImage(PDO $p,string $brand,string $filename):?string {
    $filename=trim($filename);if($filename==='')return null;
    if(basename($filename)!==$filename||!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,190}\.webp$/D',$filename))throw new InvalidArgumentException('image_filename must be one uploaded WebP filename without a folder path.');
    if(!ayooSoPhotoReady($p))throw new InvalidArgumentException('Apply the image library migration before using image filenames.');
    $q=$p->prepare("SELECT image_path FROM ayoo_so_image_library WHERE brand_slug=? AND SUBSTRING_INDEX(image_path,'/',-1)=? ORDER BY id");$q->execute([$brand,$filename]);$paths=array_values(array_unique($q->fetchAll(PDO::FETCH_COLUMN)));
    if(count($paths)!==1||!is_file(dirname(__DIR__).'/'.$paths[0]))throw new InvalidArgumentException('Upload exactly one matching WebP to this brand image library first: '.$filename);
    return $paths[0];
}
function ayooSoImportPreview(PDO $p,string $csv,?array $plannedBrand=null):array {
    if(strlen($csv)>2*1024*1024)throw new InvalidArgumentException('CSV must be at most 2 MB.');
    $csv=preg_replace('/^\xEF\xBB\xBF/','',$csv);if(!mb_check_encoding($csv,'UTF-8'))throw new InvalidArgumentException('Save the CSV as UTF-8.');
    $stream=fopen('php://temp','w+');fwrite($stream,$csv);rewind($stream);$head=fgetcsv($stream,0,',','"','');
    $legacy=$head&&ayooSoCsvHeader($head,AYOO_SO_CSV_FIELDS_LEGACY);
    if(!$head&&!$legacy||(!$legacy&&!ayooSoCsvHeader($head?:[],AYOO_SO_CSV_FIELDS))){fclose($stream);throw new InvalidArgumentException('Use the downloadable Branches CSV template without changing its column headings.');}
    $result=[];$seen=[];$seenPhysical=[];$line=1;$brands=[];
    while(($values=fgetcsv($stream,0,',','"',''))!==false){$line++;if(count($values)===1&&trim((string)$values[0])==='')continue;
        if(count($result)>=500){fclose($stream);throw new InvalidArgumentException('Import at most 500 branches per file.');}
        $errors=[];$row=[];$existing=null;
        try{
            if(count($values)!==count($head))throw new InvalidArgumentException('Column count does not match the template.');$row=array_combine($head,$values);if($legacy)foreach(array_diff(AYOO_SO_CSV_FIELDS,AYOO_SO_CSV_FIELDS_LEGACY) as $field)$row[$field]='';
            foreach(['store_type'=>80,'brand_identifier'=>80,'branch_identifier'=>100,'branch_name'=>180,'address'=>600,'city'=>120,'province'=>120] as $field=>$limit)$row[$field]=ayooSoText($row,$field,$limit,true);
            $brand=ayooSoIdentifier($row['brand_identifier']);$key=ayooSoIdentifier($row['branch_identifier'],100);
            $b=$brands[$brand]??=ayooSoBrand($p,$brand);if(!$b&&$plannedBrand&&$plannedBrand['brand_identifier']===$brand)$b=['type_key'=>$plannedBrand['store_type']];if(!$b)throw new InvalidArgumentException('Create this brand in Store Organizer first, or use the Brand Package CSV.');if($b['type_key']!==$row['store_type'])throw new InvalidArgumentException('Store type does not match the brand.');
            if(mb_strlen($row['address'])<8)throw new InvalidArgumentException('Provide a complete physical street address.');
            $row['status']=ayooSoEnum($row,'status',['active','inactive','temporarily_closed']);$row['operating_model']=ayooSoEnum($row,'operating_model',['partner_vendor','smart_pabili']);
            $row['source_url']=ayooSoText($row,'source_url',600);if($row['source_url']!==''&&(!filter_var($row['source_url'],FILTER_VALIDATE_URL)||!str_starts_with(strtolower($row['source_url']),'https://')))throw new InvalidArgumentException('source_url must be a complete HTTPS page.');
            $review=trim((string)($row['review_status']??''));$row['review_status']=$review===''?'needs_review':ayooSoEnum($row,'review_status',['ready','needs_review']);
            $week=[];$filled=0;foreach(['monday','tuesday','wednesday','thursday','friday','saturday','sunday'] as $i=>$day){$week[$i+1]=ayooSoCsvHours((string)($row[$day]??''));if($week[$i+1]!==null)$filled++;}if($filled!==0&&$filled!==7)throw new InvalidArgumentException('Complete all seven weekday columns, or leave all seven blank.');$row['hours']=$filled===7?$week:null;
            $lat=ayooSoText($row,'latitude',30);$lng=ayooSoText($row,'longitude',30);if(($lat==='')!==($lng===''))throw new InvalidArgumentException('Latitude and longitude must be provided together.');
            if($lat!==''&&(!is_numeric($lat)||!is_numeric($lng)||!is_finite((float)$lat)||!is_finite((float)$lng)||(float)$lat<-90||(float)$lat>90||(float)$lng<-180||(float)$lng>180||((float)$lat===0.0&&(float)$lng===0.0)))throw new InvalidArgumentException('Invalid GPS coordinates.');
            $row['latitude']=$lat===''?null:round((float)$lat,7);$row['longitude']=$lng===''?null:round((float)$lng,7);
            if($row['review_status']==='ready'&&($row['latitude']===null||$row['source_url']===''||$row['hours']===null))throw new InvalidArgumentException('Ready rows require an exact pin, HTTPS source and all seven weekday hours.');
            if(isset($seen[$key]))throw new InvalidArgumentException('Duplicate branch identifier in this file (row '.$seen[$key].').');$seen[$key]=$line;
            foreach(['name'=>ayooSoKey($row['branch_name']),'address'=>ayooSoKey($row['address'])] as $part=>$value){$physical=$brand.'|'.$part.'|'.$value;if(isset($seenPhysical[$physical]))throw new InvalidArgumentException('Duplicate branch '.$part.' in this file (row '.$seenPhysical[$physical].').');$seenPhysical[$physical]=$line;}
            $q=$p->prepare('SELECT c.*,s.revision,s.model,s.status organizer_status,s.pin_verified,s.vendor_id FROM ayoo_food_branch_candidates c LEFT JOIN ayoo_so_branches s ON s.branch_key=c.branch_key WHERE c.branch_key=?');$q->execute([$key]);$existing=$q->fetch(PDO::FETCH_ASSOC)?:null;
            if($existing&&$existing['brand_slug']!==$brand)throw new InvalidArgumentException('Branch identifier belongs to another brand.');
            if($existing&&$existing['model']&&$existing['model']!==$row['operating_model'])throw new InvalidArgumentException('Change the operating model in the reviewed branch editor.');
            $q=$p->prepare('SELECT branch_key FROM ayoo_food_branch_candidates WHERE brand_slug=? AND branch_key<>? AND (branch_name=? OR address_text=?)');$q->execute([$brand,$key,$row['branch_name'],$row['address']]);if($q->fetchColumn())throw new InvalidArgumentException('A branch already has this name or address. Reuse its stable branch identifier.');
            $pinChanged=!$existing||(string)$existing['address_text']!==$row['address']||(string)$existing['city']!==$row['city']||(string)$existing['province']!==$row['province']||($existing['latitude']===null?null:round((float)$existing['latitude'],7))!==$row['latitude']||($existing['longitude']===null?null:round((float)$existing['longitude'],7))!==$row['longitude'];
            // Partner vendors retain their account approval. Smart Pabili uses the supplied
            // coordinates immediately as an editable pickup pin and may be publicly listed.
            if($row['operating_model']==='partner_vendor'&&$row['status']==='active'&&(!$existing||$pinChanged||$existing['organizer_status']!=='active'||!$existing['pin_verified']||!$existing['vendor_id']))throw new InvalidArgumentException('New or changed partner branches must be imported inactive, then approved in the branch editor.');
            $row['pin_changed']=$pinChanged;$row['expected_revision']=$existing&&$existing['revision']!==null?(int)$existing['revision']:null;
            $row['expected_candidate_hash']=$existing?ayooSoCandidateHash($existing):null;
        }catch(InvalidArgumentException $e){$errors[]=$e->getMessage();}
        $result[]=['line'=>$line,'row'=>$row,'action'=>$existing?'update':'insert','errors'=>$errors];
    }fclose($stream);if(!$result)throw new InvalidArgumentException('CSV has no branches.');
    return ['rows'=>$result,'valid'=>count(array_filter($result,fn($r)=>!$r['errors'])),'invalid'=>count(array_filter($result,fn($r)=>(bool)$r['errors']))];
}
function ayooSoProductImportPreview(PDO $p,string $brand,string $csv,?array $plannedBrand=null):array {
    if(strlen($csv)>2*1024*1024)throw new InvalidArgumentException('CSV must be at most 2 MB.');
    if(!ayooSoBrand($p,$brand)&&(!$plannedBrand||$plannedBrand['brand_identifier']!==$brand))throw new OutOfBoundsException('Brand not found.');$csv=preg_replace('/^\xEF\xBB\xBF/','',$csv);if(!mb_check_encoding($csv,'UTF-8'))throw new InvalidArgumentException('Save the CSV as UTF-8.');
    $stream=fopen('php://temp','w+');fwrite($stream,$csv);rewind($stream);$head=fgetcsv($stream,0,',','"','');if(!$head||!ayooSoCsvHeader($head,AYOO_SO_PRODUCT_CSV_FIELDS)){fclose($stream);throw new InvalidArgumentException('Use the downloadable Products CSV template without changing its column headings.');}
    $rows=[];$seen=[];$line=1;
    while(($values=fgetcsv($stream,0,',','"',''))!==false){$line++;if(count($values)===1&&trim((string)$values[0])==='')continue;if(count($rows)>=500)throw new InvalidArgumentException('Import at most 500 products per file.');$errors=[];$row=[];$existing=null;
        try{if(count($values)!==count($head))throw new InvalidArgumentException('Column count does not match the template.');$row=array_combine($head,$values);$key=ayooSoIdentifier(ayooSoText($row,'product_identifier',80,true));$row['product_identifier']=$key;$row['product_name']=ayooSoText($row,'product_name',180,true);$row['category']=ayooSoText($row,'category',100,true);$row['description']=ayooSoText($row,'description',10000);if(trim((string)($row['availability']??''))==='')$row['availability']='available';$row['availability']=ayooSoEnum($row,'availability',['available','unavailable']);
            $raw=trim((string)$row['estimated_price']);$minor=$raw===''?0:ayooCatalogMoneyMinor($raw,'estimated price');if($minor>10000000)throw new InvalidArgumentException('Estimated price is too high.');if($row['availability']==='available'&&$minor<1)throw new InvalidArgumentException('Available products require a positive estimated price.');$row['price_minor']=$minor;
            if(isset($seen[$key]))throw new InvalidArgumentException('Duplicate product_identifier in this file (row '.$seen[$key].').');$seen[$key]=$line;$row['image_path']=ayooSoCsvImage($p,$brand,ayooSoText($row,'image_filename',200));
            $q=$p->prepare('SELECT m.id master_id,m.product_id,m.category_id,m.price_known,m.review_required,p.name,p.description,p.category,p.price,p.image_url,p.catalog_version,p.publication_status,p.is_available FROM ayoo_so_products m JOIN products p ON p.id=m.product_id WHERE m.brand_slug=? AND m.stable_key=?');$q->execute([$brand,$key]);$existing=$q->fetch(PDO::FETCH_ASSOC)?:null;$row['expected_catalog_version']=$existing?(int)$existing['catalog_version']:null;
        }catch(InvalidArgumentException $e){$errors[]=$e->getMessage();}
        $rows[]=['line'=>$line,'row'=>$row,'action'=>$existing?'update':'insert','errors'=>$errors];
    }fclose($stream);if(!$rows)throw new InvalidArgumentException('CSV has no products.');return ['brand'=>$brand,'rows'=>$rows,'valid'=>count(array_filter($rows,fn($r)=>!$r['errors'])),'invalid'=>count(array_filter($rows,fn($r)=>(bool)$r['errors']))];
}

function ayooSoCsvString(array $head,array $rows):string {
    $f=fopen('php://temp','w+');fputcsv($f,$head,',','"','');foreach($rows as $row)fputcsv($f,array_map(fn($key)=>(string)($row[$key]??''),$head),',','"','');rewind($f);$csv=(string)stream_get_contents($f);fclose($f);return $csv;
}

/** One AI-fillable CSV, safely separated into the existing normalized importers. */
function ayooSoBrandPackagePreview(PDO $p,string $csv):array {
    if(strlen($csv)>4*1024*1024)throw new InvalidArgumentException('Brand Package CSV must be at most 4 MB.');
    $csv=preg_replace('/^\xEF\xBB\xBF/','',$csv);if(!mb_check_encoding($csv,'UTF-8'))throw new InvalidArgumentException('Save the CSV as UTF-8.');
    $f=fopen('php://temp','w+');fwrite($f,$csv);rewind($f);$head=fgetcsv($f,0,',','"','');if(!$head||!ayooSoCsvHeader($head,AYOO_SO_BRAND_PACKAGE_CSV_FIELDS)){fclose($f);throw new InvalidArgumentException('Use the downloadable AYOO Brand Package CSV without changing its headings.');}
    $brandRows=[];$branches=[];$products=[];$overrides=[];$line=1;
    while(($values=fgetcsv($f,0,',','"',''))!==false){$line++;if(count($values)===1&&trim((string)$values[0])==='')continue;if($line>2002)throw new InvalidArgumentException('Import at most 2,000 rows per Brand Package.');if(count($values)!==count($head))throw new InvalidArgumentException('Column count does not match the template on row '.$line.'.');$row=array_combine($head,$values);$type=strtolower(trim((string)$row['row_type']));if($type==='')continue;
        if($type==='brand')$brandRows[]=['line'=>$line,'row'=>$row];
        elseif($type==='branch')$branches[]=$row;
        elseif($type==='product')$products[]=$row;
        elseif($type==='branch_product')$overrides[]=['line'=>$line,'row'=>$row];
        else throw new InvalidArgumentException('row_type must be brand, branch, product, or branch_product (row '.$line.').');
    }fclose($f);
    if(count($brandRows)!==1)throw new InvalidArgumentException('The package needs exactly one brand row.');
    $raw=$brandRows[0]['row'];$planned=[
        'brand_identifier'=>ayooSoIdentifier(ayooSoText($raw,'brand_identifier',80,true)),
        'brand_name'=>ayooSoText($raw,'brand_name',160,true),
        'store_type'=>ayooSoIdentifier(ayooSoText($raw,'store_type',80,true)),
        'brand_status'=>trim((string)$raw['brand_status'])===''?'active':ayooSoEnum($raw,'brand_status',['draft','active']),
    ];
    $q=$p->prepare('SELECT id FROM ayoo_so_store_types WHERE type_key=? AND active=1');$q->execute([$planned['store_type']]);$planned['type_id']=(int)$q->fetchColumn();if($planned['type_id']<1)throw new InvalidArgumentException('store_type is not an active Store Organizer type.');
    $existing=ayooSoBrand($p,$planned['brand_identifier']);if($existing&&($existing['display_name']!==$planned['brand_name']||$existing['type_key']!==$planned['store_type']))throw new InvalidArgumentException('Existing brand name or store type does not match this package.');$planned['action']=$existing?'update':'insert';
    if(!$branches&&!$products)throw new InvalidArgumentException('Add at least one branch or product row.');
    foreach($branches as &$row){$row['brand_identifier']=$planned['brand_identifier'];$row['store_type']=$planned['store_type'];if(trim((string)$row['operating_model'])==='')$row['operating_model']='smart_pabili';if(trim((string)$row['status'])==='')$row['status']='active';}unset($row);
    $branchPreview=$branches?ayooSoImportPreview($p,ayooSoCsvString(AYOO_SO_CSV_FIELDS,$branches),$planned):['rows'=>[],'valid'=>0,'invalid'=>0];
    $productPreview=$products?ayooSoProductImportPreview($p,$planned['brand_identifier'],ayooSoCsvString(AYOO_SO_PRODUCT_CSV_FIELDS,$products),$planned):['brand'=>$planned['brand_identifier'],'rows'=>[],'valid'=>0,'invalid'=>0];
    $branchKeys=array_fill_keys(array_map(fn($r)=>(string)$r['row']['branch_identifier'],$branchPreview['rows']),true);$productKeys=array_fill_keys(array_map(fn($r)=>(string)$r['row']['product_identifier'],$productPreview['rows']),true);$seen=[];$overrideRows=[];
    foreach($overrides as $item){$errors=[];$r=$item['row'];try{$branch=ayooSoIdentifier(ayooSoText($r,'branch_identifier',100,true));$product=ayooSoIdentifier(ayooSoText($r,'product_identifier',80,true));$pair=$branch.'|'.$product;if(isset($seen[$pair]))throw new InvalidArgumentException('Duplicate branch/product override (row '.$seen[$pair].').');$seen[$pair]=$item['line'];
            if(!isset($branchKeys[$branch])){$q=$p->prepare('SELECT 1 FROM ayoo_so_branches WHERE branch_key=? AND brand_slug=?');$q->execute([$branch,$planned['brand_identifier']]);if(!$q->fetchColumn())throw new InvalidArgumentException('branch_identifier is not in this package or brand.');}
            if(!isset($productKeys[$product])){$q=$p->prepare('SELECT 1 FROM ayoo_so_products WHERE brand_slug=? AND stable_key=?');$q->execute([$planned['brand_identifier'],$product]);if(!$q->fetchColumn())throw new InvalidArgumentException('product_identifier is not in this package or brand.');}
            $price=trim((string)$r['branch_price']);if($price!==''){$minor=ayooCatalogMoneyMinor($price,'branch price');if($minor<1||$minor>10000000)throw new InvalidArgumentException('Use a positive branch price up to PHP 100,000.');}else $minor=null;
            $availability=strtolower(trim((string)$r['branch_availability']));if($availability==='')$availability='available';if($availability==='unavailable')$availability='out_of_stock';if(!in_array($availability,['available','out_of_stock','not_sold','hidden'],true))throw new InvalidArgumentException('branch_availability must be available, unavailable, out_of_stock, not_sold, or hidden.');
            $r=['branch_identifier'=>$branch,'product_identifier'=>$product,'price_minor'=>$minor,'availability'=>$availability];
        }catch(InvalidArgumentException $e){$errors[]=$e->getMessage();}
        $overrideRows[]=['line'=>$item['line'],'row'=>$r,'errors'=>$errors];
    }
    $invalid=(int)$branchPreview['invalid']+(int)$productPreview['invalid']+count(array_filter($overrideRows,fn($r)=>(bool)$r['errors']));
    return ['brand'=>$planned,'branches'=>$branchPreview,'products'=>$productPreview,'overrides'=>$overrideRows,'valid'=>(int)$branchPreview['valid']+(int)$productPreview['valid']+count($overrideRows)-count(array_filter($overrideRows,fn($r)=>(bool)$r['errors'])),'invalid'=>$invalid];
}

function ayooSoBrandPackageApply(PDO $p,array $preview,int $actor):array {
    if(!$p->inTransaction())throw new LogicException('Brand Package import needs a transaction.');if(!empty($preview['invalid']))throw new InvalidArgumentException('Correct every preview error before applying.');$b=$preview['brand'];
    $q=$p->prepare('SELECT brand_slug FROM ayoo_so_brands WHERE brand_slug=? FOR UPDATE');$q->execute([$b['brand_identifier']]);$exists=(bool)$q->fetchColumn();
    if(!$exists){$p->prepare("INSERT INTO ayoo_food_brands(slug,display_name,primary_cuisine) VALUES(?,?,'')")->execute([$b['brand_identifier'],$b['brand_name']]);$p->prepare('INSERT INTO ayoo_so_brands(brand_slug,type_id,status,defaults_json) VALUES(?,?,?,?)')->execute([$b['brand_identifier'],$b['type_id'],$b['brand_status'],json_encode(['coverage_km'=>50,'pickup_eta_minutes'=>20,'dispatch_timeout_minutes'=>15],JSON_THROW_ON_ERROR)]);}
    $branchReport=$preview['branches']['rows']?ayooSoImportApply($p,$preview['branches'],$actor):['inserted'=>0,'updated'=>0,'rows'=>[]];
    $prepared=0;if($preview['branches']['rows']){require_once __DIR__.'/_pabili_catalog.php';$catalogRows=array_column(ayooPcRows($p),null,'branch_key');foreach($preview['branches']['rows'] as $item){$r=$item['row'];if($r['operating_model']!=='smart_pabili'||$r['latitude']===null||$r['longitude']===null)continue;$branch=ayooSoBranch($p,$r['branch_identifier']);if(!$branch||$branch['vendor_id'])continue;$catalog=$catalogRows[$r['branch_identifier']]??null;if(!$catalog)throw new RuntimeException('Unable to prepare the Smart Pabili branch '.$r['branch_identifier'].'.');ayooPcSyncBridge($p,$catalog,$actor);$prepared++;}}
    $productReport=$preview['products']['rows']?ayooSoProductImportApply($p,$preview['products'],$actor):['inserted'=>0,'updated'=>0,'assignments_added'=>0,'rows'=>[]];
    $overrideCount=0;foreach($preview['overrides'] as $item){$r=$item['row'];$q=$p->prepare('SELECT a.id,a.revision FROM ayoo_so_assignments a JOIN ayoo_so_products m ON m.id=a.master_id WHERE a.branch_key=? AND a.brand_slug=? AND m.stable_key=? FOR UPDATE');$q->execute([$r['branch_identifier'],$b['brand_identifier'],$r['product_identifier']]);$a=$q->fetch(PDO::FETCH_ASSOC);if(!$a)throw new RuntimeException('Branch product assignment was not created for row '.$item['line'].'.');$input=['revision'=>(int)$a['revision'],'availability'=>$r['availability'],'preserve_inherited'=>true,'price_source'=>'AYOO Brand Package CSV row '.$item['line']];if($r['price_minor']!==null)$input['price']=number_format($r['price_minor']/100,2,'.','');ayooSoSaveBranchProduct($p,$r['branch_identifier'],(int)$a['id'],$input,$actor);$overrideCount++;}
    $p->prepare('UPDATE ayoo_so_brands SET status=?,revision=revision+1 WHERE brand_slug=?')->execute([$b['brand_status'],$b['brand_identifier']]);ayooBrandAudit($p,$actor,'organizer.brand_package.imported',null,['brand'=>$b['brand_identifier'],'brand_created'=>!$exists,'branches'=>$branchReport,'products'=>$productReport,'branch_overrides'=>$overrideCount]);
    return ['brand'=>$b['brand_identifier'],'brand_created'=>!$exists,'branches'=>$branchReport,'smart_pabili_branches_prepared'=>$prepared,'products'=>$productReport,'branch_overrides'=>$overrideCount];
}
function ayooSoCandidateHash(array $r):string {
    $v=[];foreach(['branch_key','brand_slug','branch_name','address_text','city','province','latitude','longitude','location_status','review_status','linked_vendor_id','allow_public_display'] as $key)$v[$key]=$r[$key]===null?null:(string)$r[$key];return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR));
}
function ayooSoImportApply(PDO $p,array $preview,int $actor):array {
    if(!$p->inTransaction())throw new LogicException('Import needs a transaction.');if(!empty($preview['invalid']))throw new InvalidArgumentException('Correct all row errors and preview again.');
    $counts=['inserted'=>0,'updated'=>0,'rows'=>[]];
    foreach($preview['rows'] as $item){if($item['errors'])throw new InvalidArgumentException('Invalid import row.');$r=$item['row'];$key=$r['branch_identifier'];
        $q=$p->prepare('SELECT * FROM ayoo_food_branch_candidates WHERE branch_key=? FOR UPDATE');$q->execute([$key]);$old=$q->fetch(PDO::FETCH_ASSOC)?:null;
        if(($old?ayooSoCandidateHash($old):null)!==$r['expected_candidate_hash'])throw new RuntimeException('Branch changed after preview (row '.$item['line'].'). Preview again.');
        if($old&&$r['pin_changed']){$q=$p->prepare("SELECT o.id FROM orders o WHERE o.vendor_id IN (SELECT vendor_id FROM ayoo_so_branches WHERE branch_key=? UNION SELECT vendor_id FROM ayoo_brand_branch_reviews WHERE branch_key=? UNION SELECT vendor_id FROM ayoo_pabili_catalog_stores WHERE branch_key=?) AND o.status NOT IN('delivered','cancelled','rejected') LIMIT 1 FOR UPDATE");$q->execute([$key,$key,$key]);if($q->fetchColumn())throw new RuntimeException('A branch with active orders cannot be relocated (row '.$item['line'].').');}
        $q=$p->prepare('SELECT revision FROM ayoo_so_branches WHERE branch_key=? FOR UPDATE');$q->execute([$key]);$revision=$q->fetchColumn();if(($revision===false?null:(int)$revision)!==$r['expected_revision'])throw new RuntimeException('Branch settings changed after preview.');
        $q=$p->prepare('SELECT 1 FROM ayoo_so_brands s JOIN ayoo_so_store_types t ON t.id=s.type_id WHERE s.brand_slug=? AND t.type_key=? FOR UPDATE');$q->execute([$r['brand_identifier'],$r['store_type']]);if(!$q->fetchColumn())throw new RuntimeException('Brand type changed after preview.');
        $q=$p->prepare('SELECT branch_key FROM ayoo_food_branch_candidates WHERE brand_slug=? AND branch_key<>? AND (branch_name=? OR address_text=?) FOR UPDATE');$q->execute([$r['brand_identifier'],$key,$r['branch_name'],$r['address']]);if($q->fetchColumn())throw new RuntimeException('A duplicate branch was added after preview.');
        $ready=($r['review_status']??'needs_review')==='ready';$pinReady=$r['latitude']!==null&&$r['longitude']!==null;$public=$pinReady?1:0;
        if(!$old){$p->prepare("INSERT INTO ayoo_food_branch_candidates(branch_key,brand_slug,branch_name,address_text,city,province,latitude,longitude,reference_url,research_basis,location_status,allow_public_display) VALUES(?,?,?,?,?,?,?,?,?,'admin_csv_import',?,?)")->execute([$key,$r['brand_identifier'],$r['branch_name'],$r['address'],$r['city'],$r['province'],$r['latitude'],$r['longitude'],$r['source_url']?:null,$pinReady?'pin_verified':'needs_pin_verification',$public]);$counts['inserted']++;}
        else{$p->prepare("UPDATE ayoo_food_branch_candidates SET branch_name=?,address_text=?,city=?,province=?,latitude=?,longitude=?,reference_url=COALESCE(NULLIF(?,''),reference_url),location_status=?,allow_public_display=? WHERE branch_key=?")->execute([$r['branch_name'],$r['address'],$r['city'],$r['province'],$r['latitude'],$r['longitude'],$r['source_url']??'',$pinReady?'pin_verified':'needs_pin_verification',$public,$key]);$counts['updated']++;}
        $smartCoverage=(float)(ayooPcLimits($p)['delivery_km']??50);$coverage=$r['operating_model']==='smart_pabili'?$smartCoverage:null;$branchStatus=$r['operating_model']==='smart_pabili'&&$pinReady?'active':$r['status'];
        $p->prepare('INSERT INTO ayoo_so_branches(branch_key,brand_slug,model,status,coverage_km,pin_verified,revision) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),coverage_km=IF(VALUES(model)=\'smart_pabili\',VALUES(coverage_km),coverage_km),pin_verified=VALUES(pin_verified),revision=VALUES(revision)')->execute([$key,$r['brand_identifier'],$r['operating_model'],$branchStatus,$coverage,$pinReady?1:0,ayooSoRevision($p)]);
        // Preserve recorded sources, reviews, service-city access and fulfillment/account switches.
        $serviceCity=null;if($pinReady){$city=ayooFindServiceCityByPoint($p,(float)$r['latitude'],(float)$r['longitude'],'vendor');$serviceCity=$city['id']??null;}
        $note=$r['operating_model']==='smart_pabili'?($pinReady?'Editable Smart Pabili pickup pin imported; public listing enabled.':'Smart Pabili branch imported without a usable pin.'):($ready?'Admin applied a CSV row marked ready; partner activation still requires account review.':'Partner CSV import marked needs review.');
        $p->prepare('INSERT INTO ayoo_brand_branch_reviews(branch_key,service_city_id,max_route_km,menu_source,permission_note,reviewed_by,reviewed_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE service_city_id=COALESCE(VALUES(service_city_id),service_city_id),max_route_km=IF(?=\'smart_pabili\',VALUES(max_route_km),max_route_km),menu_source=COALESCE(NULLIF(VALUES(menu_source),\'\'),menu_source),permission_note=VALUES(permission_note),reviewed_by=VALUES(reviewed_by),reviewed_at=VALUES(reviewed_at),revision=revision+1')->execute([$key,$serviceCity,$r['operating_model']==='smart_pabili'?$smartCoverage:5.00,$r['source_url']??'',$note,$actor,$r['operating_model']]);
        $brandRow=ayooSoBrand($p,$r['brand_identifier']);$kind=$brandRow['service_kind']==='other'?'other':$brandRow['service_kind'];$listed=$r['operating_model']==='smart_pabili'&&$pinReady?1:0;$p->prepare('INSERT INTO ayoo_pabili_catalog_stores(branch_key,category,listed,pickup_verified,checkout_enabled) VALUES(?,?,?,?,0) ON DUPLICATE KEY UPDATE category=VALUES(category),listed=VALUES(listed),pickup_verified=VALUES(pickup_verified),revision=revision+1')->execute([$key,$kind,$listed,$pinReady?1:0]);
        if(!empty($r['hours'])){$q=$p->prepare("INSERT INTO ayoo_brand_branch_hours(branch_key,weekday,opens_at,closes_at,is_closed,is_24_hours,source_kind,source_url,researched_at,updated_by) VALUES(?,?,?,?,?,?,'admin_csv_import',?,UTC_DATE(),?) ON DUPLICATE KEY UPDATE opens_at=VALUES(opens_at),closes_at=VALUES(closes_at),is_closed=VALUES(is_closed),is_24_hours=VALUES(is_24_hours),source_kind=VALUES(source_kind),source_url=VALUES(source_url),researched_at=VALUES(researched_at),updated_by=VALUES(updated_by)");foreach($r['hours'] as $day=>$hours){$q->execute([$key,$day,$hours['open']??null,$hours['close']??null,!empty($hours['closed'])?1:0,!empty($hours['all_day'])?1:0,$r['source_url']?:null,$actor]);}}
        $p->prepare("INSERT IGNORE INTO ayoo_so_assignments(branch_key,brand_slug,master_id,availability,price_known,revision) SELECT ?,m.brand_slug,m.id,IF(p.publication_status='published' AND p.is_available=1 AND m.price_known=1,'available','out_of_stock'),m.price_known,? FROM ayoo_so_products m JOIN products p ON p.id=m.product_id WHERE m.brand_slug=?")->execute([$key,ayooSoRevision($p),$r['brand_identifier']]);
        ayooBrandAudit($p,$actor,'organizer.branch.imported',$key,['line'=>$item['line'],'action'=>$item['action'],'pin_saved_automatically'=>$pinReady]);$counts['rows'][]=['line'=>$item['line'],'branch_key'=>$key,'action'=>$item['action']];
    }return $counts;
}
function ayooSoProductImportApply(PDO $p,array $preview,int $actor):array {
    if(!$p->inTransaction())throw new LogicException('Product import needs a transaction.');$brand=(string)$preview['brand'];$q=$p->prepare('SELECT brand_slug FROM ayoo_so_brands WHERE brand_slug=? FOR UPDATE');$q->execute([$brand]);if(!$q->fetchColumn())throw new OutOfBoundsException('Brand not found.');if(!empty($preview['invalid']))throw new InvalidArgumentException('Correct all product row errors and preview again.');
    $report=['inserted'=>0,'updated'=>0,'assignments_added'=>0,'rows'=>[]];$revision=ayooSoRevision($p);
    foreach($preview['rows'] as $item){$r=$item['row'];$q=$p->prepare('SELECT m.id master_id,m.product_id,p.catalog_version FROM ayoo_so_products m JOIN products p ON p.id=m.product_id WHERE m.brand_slug=? AND m.stable_key=? FOR UPDATE');$q->execute([$brand,$r['product_identifier']]);$existing=$q->fetch(PDO::FETCH_ASSOC)?:null;if(($existing?(int)$existing['catalog_version']:null)!==$r['expected_catalog_version'])throw new RuntimeException('Product changed after preview (row '.$item['line'].'). Preview again.');
        $cid=ayooSoCategory($p,$brand,$r['category']);$minor=(int)$r['price_minor'];$available=$r['availability']==='available'&&$minor>0;
        if(!$existing){$mid=ayooSoMasterCreate($p,$brand,['stable_key'=>$r['product_identifier'],'name'=>$r['product_name'],'category'=>$r['category'],'price'=>$minor?number_format($minor/100,2,'.',''):'','description'=>$r['description']]);$q=$p->prepare('SELECT product_id FROM ayoo_so_products WHERE id=?');$q->execute([$mid]);$pid=(int)$q->fetchColumn();$p->prepare('UPDATE products SET image_url=?,publication_status=?,is_available=?,catalog_version=catalog_version+1 WHERE id=?')->execute([$r['image_path'],$available?'published':'unavailable',$available?1:0,$pid]);$p->prepare('UPDATE ayoo_so_products SET review_required=0 WHERE id=?')->execute([$mid]);$report['inserted']++;}
        else{$mid=(int)$existing['master_id'];$pid=(int)$existing['product_id'];$sql='UPDATE products SET name=?,description=?,category=?,price=?,base_price_minor=?,pabili_price_mode=\'estimated\',catalog_version=catalog_version+1';$args=[$r['product_name'],$r['description'],$r['category'],$minor/100,$minor];if($r['image_path']!==null){$sql.=',image_url=?';$args[]=$r['image_path'];}if($available)$sql.=',publication_status=\'published\',is_available=1';$sql.=' WHERE id=?';$args[]=$pid;$p->prepare($sql)->execute($args);$p->prepare('UPDATE ayoo_so_products SET category_id=?,price_known=?,review_required=0 WHERE id=?')->execute([$cid,$minor>0?1:0,$mid]);$report['updated']++;}
        $before=$p->prepare('SELECT COUNT(*) FROM ayoo_so_assignments WHERE master_id=?');$before->execute([$mid]);$oldCount=(int)$before->fetchColumn();$p->prepare("INSERT IGNORE INTO ayoo_so_assignments(branch_key,brand_slug,master_id,availability,price_known,revision) SELECT branch_key,brand_slug,?, ?, ?, ? FROM ayoo_so_branches WHERE brand_slug=?")->execute([$mid,$available?'available':'out_of_stock',$minor>0?1:0,$revision,$brand]);$before->execute([$mid]);$report['assignments_added']+=(int)$before->fetchColumn()-$oldCount;$report['rows'][]=['line'=>$item['line'],'product_identifier'=>$r['product_identifier'],'action'=>$existing?'update':'insert'];
    }ayooBrandAudit($p,$actor,'organizer.products.imported',null,['brand'=>$brand,'report'=>$report,'branch_overrides_preserved'=>true]);return $report;
}
