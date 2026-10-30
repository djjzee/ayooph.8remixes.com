<?php
declare(strict_types=1);

/**
 * Curated snapshot of the public Jollibee Philippines menu.
 * This never changes branch prices, stock, hours, ordering, payment, or fulfillment settings.
 */
function ayooSoOfficialJollibeeSnapshot(): array
{
    $path=__DIR__.'/_jollibee_official_menu_snapshot.json';
    if(!is_file($path))throw new RuntimeException('Official Jollibee menu snapshot is missing.');
    $data=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    if(($data['source']??'')!=='https://www.jollibee.com.ph/menu'||empty($data['categories'])||!is_array($data['categories']))throw new RuntimeException('Official Jollibee menu snapshot is invalid.');
    return $data;
}

function ayooSoOfficialMenuKey(string $value): string
{
    $value=mb_strtolower(trim($value));
    $value=str_replace(['&','w/','new spicy'],['and','with','crispy hot'],$value);
    $value=preg_replace('/\bpieces?\b/u','pc',$value)??$value;
    return preg_replace('/[^a-z0-9]+/u','',$value)??$value;
}

function ayooSoOfficialJollibeeName(string $sourceKey,string $name): string
{
    $names=[
        '12849'=>'1-pc. Spicy Chickenjoy, Half Jolly Spaghetti, Reg. Fries with Rice and Reg. Drink',
        '12851'=>'1-pc. Crispy Hot Chickenjoy, Half Jolly Spaghetti, Reg. Fries with Rice and Reg. Drink',
        '4636'=>'1-pc. Spicy Chickenjoy, Half Jolly Spaghetti, Burger Steak with Rice and Reg. Drink',
        '4637'=>'1-pc. Crispy Hot Chickenjoy, Half Jolly Spaghetti, Burger Steak with Rice and Reg. Drink',
        '16368'=>'Family Meal Super Meal C: 6-pc. Chickenjoy Bucket w/ Jolly Spaghetti Family Pan, 3 Rice, 3 Sides and 3 Drinks',
        '16369'=>'Family Meal Super Meal C: 8-pc. Chickenjoy Bucket w/ Jolly Spaghetti Family Pan, 4 Rice, 4 Sides and 4 Drinks',
    ];
    return $names[$sourceKey]??$name;
}

/** One Master record per official item. Cross-listed official items use their first/main category. */
function ayooSoOfficialJollibeeProducts(): array
{
    $snapshot=ayooSoOfficialJollibeeSnapshot();$products=[];$categoryOrder=[];
    foreach($snapshot['categories'] as $categoryIndex=>$category){
        $categoryName=trim((string)($category['category']??''));if($categoryName==='')continue;$categoryOrder[$categoryName]=$categoryIndex+1;
        foreach((array)($category['products']??[]) as $position=>$row){
            $href=trim((string)($row['href']??''));$name=trim((string)($row['name']??''));if($href===''||$name==='')continue;
            $sourceKey=preg_match('~/(\d+)-~',$href,$m)?$m[1]:substr(hash('sha256',$href),0,24);
            if(isset($products[$sourceKey]))continue;
            $products[$sourceKey]=[
                'source_key'=>$sourceKey,'name'=>ayooSoOfficialJollibeeName($sourceKey,$name),'category'=>$categoryName,
                'category_position'=>$position+1,'source_path'=>$href,'official_image'=>trim((string)($row['image']??'')),
                'starting_price'=>is_numeric($row['starting_price']??null)?(float)$row['starting_price']:0.0,
            ];
        }
    }
    return ['captured_at'=>(string)($snapshot['captured_at']??''),'category_order'=>$categoryOrder,'products'=>array_values($products)];
}

function ayooSoOfficialJollibeeLocalPhotos(PDO $p,array $catalog): array
{
    $result=['exact'=>[],'position'=>[]];if(!ayooSoPhotoReady($p))return $result;
    $rows=$p->query("SELECT * FROM ayoo_so_image_library WHERE brand_slug='jollibee' ORDER BY image_path,id")->fetchAll(PDO::FETCH_ASSOC);
    $categoryAliases=['Family Super Meals'=>'Family Meals','Jolly Spaghetti & Palabok'=>'Spaghetti & Palabok','Desserts & Sweet Pies'=>'Desserts & Pies','Jollibee Kids Meal'=>'Kids Meals'];
    foreach($rows as $row){
        $keys=[ayooSoOfficialMenuKey((string)$row['suggested_name'])];foreach(ayooSoJson($row['aliases_json']) as $alias)if(is_string($alias))$keys[]=ayooSoOfficialMenuKey($alias);
        foreach(array_unique(array_filter($keys)) as $key)$result['exact'][$key][]=$row;
        foreach($categoryAliases as $official=>$library)if($row['category_name']===$library)$result['position'][$official][]=$row;
        if(!in_array($row['category_name'],$categoryAliases,true))$result['position'][$row['category_name']][]=$row;
    }
    // Position is safe only when the supplied set exactly mirrors the official category, plus the known 7-of-8 Super Meals set.
    $officialCounts=[];foreach($catalog['products'] as $row)$officialCounts[$row['category']]=($officialCounts[$row['category']]??0)+1;
    foreach($result['position'] as $category=>$rows){
        usort($rows,static fn($a,$b)=>strcmp((string)$a['image_path'],(string)$b['image_path']));
        if(count($rows)!==($officialCounts[$category]??-1)&&!($category==='Super Meals'&&count($rows)===7&&($officialCounts[$category]??0)===8))unset($result['position'][$category]);
        else $result['position'][$category]=$rows;
    }
    return $result;
}

function ayooSoSyncOfficialJollibeeMenu(PDO $p,string $brand,int $actor): array
{
    if($brand!=='jollibee')return ['official_products'=>0,'created'=>0,'reused'=>0,'photos_local'=>0,'photos_official'=>0];
    $catalog=ayooSoOfficialJollibeeProducts();$photos=ayooSoOfficialJollibeeLocalPhotos($p,$catalog);
    return ayooSoAtomic($p,function()use($p,$brand,$actor,$catalog,$photos){
        $q=$p->prepare('SELECT brand_slug FROM ayoo_so_brands WHERE brand_slug=? FOR UPDATE');$q->execute([$brand]);if(!$q->fetchColumn())throw new OutOfBoundsException('Jollibee brand not found.');
        foreach($catalog['category_order'] as $name=>$order){$id=ayooSoCategory($p,$brand,$name);$p->prepare('UPDATE ayoo_so_categories SET active=1,sort_order=? WHERE id=?')->execute([$order*10,$id]);}
        $q=$p->prepare('SELECT m.*,p.name,p.description,p.image_url,p.publication_status FROM ayoo_so_products m JOIN products p ON p.id=m.product_id WHERE m.brand_slug=? ORDER BY m.id FOR UPDATE');$q->execute([$brand]);$masters=$q->fetchAll(PDO::FETCH_ASSOC);
        $byStable=[];$byName=[];$byId=[];foreach($masters as $master){$byStable[$master['stable_key']]=$master;$byName[ayooSoOfficialMenuKey((string)$master['name'])][]=$master;$byId[(int)$master['id']]=$master;}
        $legacyAliases=[
            '12849'=>['Spicy Chickenjoy with Spaghetti, Rice, Fries and Drink'],
            '101777'=>['Chickenjoy with Spaghetti, Rice, Fries and Drink'],
            '100289'=>['Chickenjoy with Spaghetti, Burger Steak, Rice and Drink'],
            '104203'=>['Chickenjoy with Spaghetti, Rice, Yumburger and Drink'],
        ];
        $reserved=[];foreach($legacyAliases as $sourceKey=>$aliases)foreach($aliases as $alias){$candidates=$byName[ayooSoOfficialMenuKey($alias)]??[];if(count($candidates)===1)$reserved[(int)$candidates[0]['id']]=$sourceKey;}
        $created=0;$reused=0;$localPhotos=0;$officialPhotos=0;$branchPricesSeeded=0;$used=[];$revision=ayooSoRevision($p);
        foreach($catalog['products'] as $item){
            $startingMinor=(int)round(max(0,(float)$item['starting_price'])*100);
            $photoRow=null;$exact=$photos['exact'][ayooSoOfficialMenuKey($item['name'])]??[];
            if(count($exact)===1)$photoRow=$exact[0];elseif(isset($photos['position'][$item['category']][$item['category_position']-1]))$photoRow=$photos['position'][$item['category']][$item['category_position']-1];
            $stable='official-'.$item['source_key'];$matches=[];
            if(isset($byStable[$stable]))$matches=[$byStable[$stable]];
            if(!$matches){$keys=[ayooSoOfficialMenuKey($item['name'])];foreach($legacyAliases[$item['source_key']]??[] as $alias)$keys[]=ayooSoOfficialMenuKey($alias);foreach($keys as $key)foreach($byName[$key]??[] as $candidate)if(!isset($used[$candidate['id']]))$matches[$candidate['id']]=$candidate;}
            if(!$matches&&$photoRow&&!empty($photoRow['master_id'])){$candidate=$byId[(int)$photoRow['master_id']]??null;if($candidate&&!isset($used[$candidate['id']])&&(!isset($reserved[(int)$candidate['id']])||$reserved[(int)$candidate['id']]===$item['source_key']))$matches=[$candidate];}
            if(count($matches)===1){$master=array_values($matches)[0];$mid=(int)$master['id'];$pid=(int)$master['product_id'];$reused++;}
            else{$mid=ayooSoMasterCreate($p,$brand,['stable_key'=>$stable,'name'=>$item['name'],'category'=>$item['category'],'price'=>$startingMinor>0?number_format($startingMinor/100,2,'.',''):'','description'=>'']);$q=$p->prepare('SELECT product_id FROM ayoo_so_products WHERE id=?');$q->execute([$mid]);$pid=(int)$q->fetchColumn();$master=['image_url'=>''];$created++;}
            $used[$mid]=true;$categoryId=ayooSoCategory($p,$brand,$item['category']);$image=(string)($master['image_url']??'');
            if($image===''){
                if($photoRow&&is_file(dirname(__DIR__).'/'.$photoRow['image_path'])){$image=$photoRow['image_path'];$localPhotos++;}
                elseif(preg_match('~^https://(?:cdn\.okya\.co|ucarecdn\.com|www\.jollibee\.com\.ph)/~',$item['official_image'])){$image=$item['official_image'];$officialPhotos++;}
            }
            $p->prepare('UPDATE ayoo_so_products SET category_id=?,review_required=0 WHERE id=?')->execute([$categoryId,$mid]);
            $p->prepare("UPDATE products SET name=?,category=?,description=CASE WHEN description IS NULL OR description='' THEN ? ELSE description END,image_url=?,price=CASE WHEN (base_price_minor IS NULL OR base_price_minor=0) AND ?>0 THEN ?/100 ELSE price END,base_price_minor=CASE WHEN (base_price_minor IS NULL OR base_price_minor=0) AND ?>0 THEN ? ELSE base_price_minor END,pabili_price_mode='estimated',publication_status=CASE WHEN publication_status='archived' THEN publication_status ELSE 'published' END,is_available=CASE WHEN publication_status='archived' THEN 0 ELSE 1 END,catalog_version=catalog_version+1 WHERE id=?")->execute([$item['name'],$item['category'],'',$image?:null,$startingMinor,$startingMinor,$startingMinor,$startingMinor,$pid]);
            if($startingMinor>0)$p->prepare('UPDATE ayoo_so_products SET price_known=1 WHERE id=? AND price_known=0')->execute([$mid]);
            $p->prepare("INSERT IGNORE INTO ayoo_so_assignments(branch_key,brand_slug,master_id,availability,price_known,revision) SELECT branch_key,brand_slug,?,'out_of_stock',0,? FROM ayoo_so_branches WHERE brand_slug=?")->execute([$mid,$revision,$brand]);
            if($startingMinor>0){$seed=$p->prepare('UPDATE ayoo_so_assignments SET price_override_minor=?,price_known=1,revision=? WHERE master_id=? AND brand_slug=? AND (price_override_minor IS NULL OR price_known=0)');$seed->execute([$startingMinor,$revision,$mid,$brand]);$branchPricesSeeded+=$seed->rowCount();}
            if($photoRow)$p->prepare('UPDATE ayoo_so_image_library SET master_id=COALESCE(master_id,?) WHERE id=?')->execute([$mid,$photoRow['id']]);
        }
        // Older uploaded/imported Jollibee products may not have a current official detail page.
        // Give only still-unpriced rows a conservative category-median estimate so every branch
        // has an editable amount. Known branch prices are never overwritten.
        $allPrices=[];$categoryPrices=[];foreach($catalog['products'] as $item){$minor=(int)round(max(0,(float)$item['starting_price'])*100);if($minor>0){$allPrices[]=$minor;$categoryPrices[$item['category']][]=$minor;}}
        $median=static function(array $values):int{sort($values,SORT_NUMERIC);$n=count($values);return $n?$values[(int)floor(($n-1)/2)]:0;};$globalEstimate=$median($allPrices);
        $categoryEstimates=[];foreach($categoryPrices as $name=>$values)$categoryEstimates[$name]=$median($values);
        $categoryAliases=['Family Meals'=>'Family Super Meals','Spaghetti & Palabok'=>'Jolly Spaghetti & Palabok','Desserts & Pies'=>'Desserts & Sweet Pies','Kids Meals'=>'Jollibee Kids Meal'];
        $q=$p->prepare('SELECT m.id,m.product_id,c.name category_name FROM ayoo_so_products m LEFT JOIN ayoo_so_categories c ON c.id=m.category_id WHERE m.brand_slug=?');$q->execute([$brand]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $masterRow){$category=(string)($masterRow['category_name']??'');$officialCategory=$categoryAliases[$category]??$category;$fallback=$categoryEstimates[$officialCategory]??$globalEstimate;if($fallback<=0)continue;$p->prepare("UPDATE products SET price=?/100,base_price_minor=?,pabili_price_mode='estimated',catalog_version=catalog_version+1 WHERE id=? AND (base_price_minor IS NULL OR base_price_minor=0)")->execute([$fallback,$fallback,(int)$masterRow['product_id']]);$p->prepare('UPDATE ayoo_so_products SET price_known=1 WHERE id=? AND price_known=0')->execute([(int)$masterRow['id']]);$seed=$p->prepare('UPDATE ayoo_so_assignments SET price_override_minor=?,price_known=1,revision=? WHERE master_id=? AND brand_slug=? AND (price_override_minor IS NULL OR price_known=0)');$seed->execute([$fallback,$revision,(int)$masterRow['id'],$brand]);$branchPricesSeeded+=$seed->rowCount();}
        if(ayooPcReady($p))$p->prepare('UPDATE ayoo_pabili_catalog_stores ps JOIN ayoo_so_branches b ON b.branch_key=ps.branch_key SET ps.revision=ps.revision+1 WHERE b.brand_slug=?')->execute([$brand]);
        // Self-register the new setting on upgraded installations; no separate SQL import is required.
        $settingTable=$p->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='ayoo_phase1_financial_settings'");$settingTable->execute();if($settingTable->fetchColumn())$p->prepare("INSERT IGNORE INTO ayoo_phase1_financial_settings(setting_key,default_value,setting_group,display_label) VALUES('smart_pabili_price_buffer_pct','20','smart_pabili','Default Estimated Price Approval Buffer')")->execute();
        $report=['official_products'=>count($catalog['products']),'created'=>$created,'reused'=>$reused,'photos_local'=>$localPhotos,'photos_official'=>$officialPhotos,'branch_prices_seeded'=>$branchPricesSeeded,'captured_at'=>$catalog['captured_at'],'prices_changed'=>$branchPricesSeeded>0,'branch_availability_changed'=>false];
        ayooBrandAudit($p,$actor,'organizer.official_menu.synced',null,['brand'=>$brand,'source'=>'https://www.jollibee.com.ph/menu']+$report);return $report;
    });
}
