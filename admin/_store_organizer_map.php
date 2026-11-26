<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_store_organizer.php';
require_once dirname(__DIR__).'/api/v1/_pabili_catalog.php';
function ayooSoMapEntities(PDO $p,array $old):array {
    if(!ayooSoReady($p))return $old;$rows=ayooSoBranches($p);$branches=[];$vendors=[];foreach($rows as $r){$branches[$r['branch_key']]=true;if($r['vendor_id'])$vendors[(string)$r['vendor_id']]=true;}
    $old=array_values(array_filter($old,fn($r)=>$r['type']!=='store'||(!isset($branches[$r['branch_key']??''])&&!isset($vendors[(string)$r['id']])&&!ayooSoIsCatalogVendor($p,(int)$r['id']))));
    $physical=[];if($vendors){$q=$p->prepare('SELECT v.id,v.is_open,u.status FROM vendors v JOIN users u ON u.id=v.user_id WHERE v.id IN ('.implode(',',array_fill(0,count($vendors),'?')).')');$q->execute(array_keys($vendors));foreach($q->fetchAll(PDO::FETCH_ASSOC) as $v)$physical[(int)$v['id']]=$v;}
    foreach($rows as $b){if($b['model']==='smart_pabili'&&!ayooPcPartnerDiscoveryAllowed($p,(string)$b['brand_slug'],(string)$b['branch_key']))continue;if(!ayooMapValidPoint($b['latitude'],$b['longitude']))continue;$hours=ayooBrandOperatingStatus($p,$b['branch_key']);$v=$physical[(int)$b['vendor_id']]??null;
        $status=$b['status'];if($status==='active'&&$hours['operating_is_open']!==true)$status='outside_operating_hours';
        $enabled=$status==='active'&&$b['pin_verified']&&$b['owner_verified']&&$b['brand_status']==='active'&&$b['type_active']&&$v&&$v['status']==='active'&&$v['is_open'];
        $old[]=$hours+['type'=>'store','id'=>'branch-'.$b['branch_key'],'branch_key'=>$b['branch_key'],'name'=>$b['display_name'].' · '.$b['branch_name'],'branch_name'=>$b['branch_name'],'brand_name'=>$b['display_name'],'organizer_brand'=>$b['brand_slug'],'organizer_store_type'=>$b['type_key'],'organizer_store_type_name'=>$b['store_type_name'],'organizer_model'=>$b['model'],'organizer_status'=>$status,'pin_verified'=>(bool)$b['pin_verified'],'logo_url'=>$b['effective_logo']?'/'.ltrim($b['effective_logo'],'/'):null,'address'=>$b['address_text'],'latitude'=>(float)$b['latitude'],'longitude'=>(float)$b['longitude'],'account_status'=>$v['status']??'pending','online_status'=>$enabled?'online':'offline','store_status'=>$enabled?'open':'closed','ordering_status'=>$enabled?'enabled':'unavailable','is_open'=>(bool)$enabled,'app_online'=>false,'last_seen_at'=>null,'presence_age_seconds'=>null,'directory_status'=>$b['pin_verified']?'Reviewed pickup':'For verification'];
    }return $old;
}
