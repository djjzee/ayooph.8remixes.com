<?php
declare(strict_types=1);
require_once __DIR__.'/_store_organizer.php';
/** ID-free configuration identity. Prices/stock/images belong to the branch overlay. */
function ayooSoDefinitionKey(array $detail,?PDO $db=null):string {
    $p=$detail['product'];$shape=['description'=>$p['description'],'type'=>$p['product_type'],'service'=>$p['service_type'],'unit'=>$p['sale_unit'],'step'=>$p['quantity_step'],'attributes'=>[],'variants'=>[],'groups'=>[],'bundles'=>[]];
    foreach($detail['attributes'] as $a)$shape['attributes'][]=[$a['name'],array_column($a['values'],'value')];
    foreach($detail['variants'] as $v)if($v['status']!=='archived')$shape['variants'][]=[ayooSoVariantKey($v),$v['title']];
    foreach($detail['modifier_groups'] as $g){if($g['status']==='archived')continue;$options=[];foreach($g['options'] as $o)if($o['status']!=='archived')$options[]=[$o['name'],$o['max_quantity'],$o['is_default'],ayooSoLinkedDefinition($db,$o['linked_variant_id'])];$shape['groups'][]=[$g['name'],$g['kind'],$g['selection_mode'],$g['is_required'],$g['min_select'],$g['max_select'],$g['allow_quantity'],$g['allow_note'],$g['free_selection_count'],$options];}
    foreach($detail['bundle_groups'] as $g){$cs=[];foreach($g['components'] as $c)$cs[]=[$c['product_name'],$c['variant_title'],$c['quantity'],$c['is_default'],ayooSoLinkedDefinition($db,$c['variant_id']),ayooSoProductReference($db,$c['product_id'])];$shape['bundles'][]=[$g['name'],$g['min_select'],$g['max_select'],$cs];}
    $shape['rules']=[];if($db){$rules=$db->prepare('SELECT r.*,g.name group_name,o.name option_name FROM product_modifier_variant_rules r JOIN product_modifier_groups g ON g.id=r.group_id LEFT JOIN product_modifier_options o ON o.id=r.option_id WHERE g.product_id=? ORDER BY g.name,o.name,r.rule');$rules->execute([$p['id']]);foreach($rules->fetchAll(PDO::FETCH_ASSOC) as $rule)$shape['rules'][]=[$rule['group_name'],$rule['option_name'],ayooSoLinkedDefinition($db,(int)$rule['variant_id']),$rule['rule']];}
    return hash('sha256',ayooSoKey($p['name']).'|'.json_encode($shape,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function ayooSoCloneInput(array $d,int $master,array $productMap,array $variantMap):array {
    $p=$d['product'];$attributes=[];$keys=[];
    foreach($d['attributes'] as $a){$values=[];foreach($a['values'] as $v){$key='source-value-'.$v['id'];$keys[$v['id']]=$key;$values[]=['key'=>$key,'value'=>$v['value'],'swatch'=>$v['swatch']];}$attributes[]=['name'=>$a['name'],'values'=>$values];}
    $variants=[];foreach($d['variants'] as $v){if($v['status']==='archived')continue;$valueKeys=[];foreach($v['values'] as $value){if(!isset($keys[$value['value_id']]))throw new RuntimeException('A legacy SKU has incomplete attribute links.');$valueKeys[]=$keys[$value['value_id']];}$variants[]=['title'=>$v['title'],'sku'=>$v['sku'],'barcode'=>$v['barcode'],'price'=>$v['price_minor']/100,'value_keys'=>$valueKeys,'stock_quantity'=>'','track_inventory'=>false,'status'=>'active','image_url'=>$v['image_url']];}
    $groups=array_values(array_filter($d['modifier_groups'],fn($g)=>$g['status']!=='archived'));foreach($groups as &$group)$group['options']=array_values(array_filter($group['options'],fn($o)=>$o['status']!=='archived'));unset($group);foreach($groups as &$g)foreach($g['options'] as &$o){$legacy=$o['linked_variant_id'];if($legacy!==null&&!isset($variantMap[$legacy]))throw new RuntimeException('Linked add-on inventory requires a reviewed master SKU mapping.');$o['linked_variant_id']=$legacy===null?null:$variantMap[$legacy];}unset($g,$o);
    $bundles=$d['bundle_groups'];foreach($bundles as &$g)foreach($g['components'] as &$c){if(!isset($productMap[$c['product_id']]))throw new RuntimeException('A bundle component has no reviewed brand mapping.');$c['product_id']=$productMap[$c['product_id']];if($c['variant_id']!==null){if(!isset($variantMap[$c['variant_id']]))throw new RuntimeException('A bundle SKU has no reviewed master mapping.');$c['variant_id']=$variantMap[$c['variant_id']];}}unset($g,$c);
    return ['id'=>$master,'name'=>$p['name'],'description'=>$p['description'],'category'=>$p['category']?:'Needs category review','service_type'=>$p['service_type'],'product_type'=>$p['product_type'],'publication_status'=>$p['price']>0?'published':'draft','price'=>$p['regular_price'],'sale_unit'=>$p['sale_unit'],'quantity_step'=>$p['quantity_step'],'max_order_quantity'=>$p['max_order_quantity']??'','stock_quantity'=>'','pabili_price_mode'=>$p['pabili_price_mode'],'attributes'=>$attributes,'variants'=>$variants,'modifier_groups'=>$groups,'bundle_groups'=>$bundles,'compliance'=>$d['compliance']??[]];
}
function ayooSoBranchConfiguration(array $detail):array {
    $out=['variants'=>[],'options'=>[],'groups'=>[],'bundles'=>[]];
    foreach($detail['variants'] as $v)if($v['status']!=='archived')$out['variants'][ayooSoVariantKey($v)]=['price_minor'=>$v['price_minor'],'status'=>$v['status'],'sku'=>$v['sku']];
    foreach($detail['modifier_groups'] as $g){$out['groups'][$g['name']]=$g['status'];foreach($g['options'] as $o)$out['options'][ayooSoOptionKey($g['name'],$o['name'])]=['price_delta_minor'=>$o['price_delta_minor'],'status'=>$o['status']];}
    foreach($detail['bundle_groups'] as $g)foreach($g['components'] as $c)$out['bundles'][hash('sha256',json_encode([$g['name'],$c['product_name'],$c['variant_title']],JSON_UNESCAPED_UNICODE))]=['price_delta_minor'=>$c['price_delta_minor']];
    return $out;
}

function ayooSoLinkedDefinition(?PDO $p,?int $variant):?array {
    if(!$variant)return null;if(!$p)return ['unresolved_variant_id'=>$variant];
    $q=$p->prepare('SELECT v.id,v.title,p.name,p.description,p.product_type FROM product_variants v JOIN products p ON p.id=v.product_id WHERE v.id=?');$q->execute([$variant]);$v=$q->fetch(PDO::FETCH_ASSOC);if(!$v)return ['missing_variant_id'=>$variant];
    $q=$p->prepare('SELECT a.name attribute,v.value FROM product_variant_value_links l JOIN product_variant_attribute_values v ON v.id=l.value_id JOIN product_variant_attributes a ON a.id=v.attribute_id WHERE l.variant_id=? ORDER BY a.name,v.value');$q->execute([$variant]);$values=$q->fetchAll(PDO::FETCH_ASSOC);
    return [$v['name'],$v['description'],$v['product_type'],$v['title'],$values];
}

function ayooSoProductReference(?PDO $p,int $product):array {
    if(!$p)return ['unresolved_product_id'=>$product];$q=$p->prepare('SELECT name,description,service_type,product_type,sale_unit,quantity_step,max_order_quantity FROM products WHERE id=?');$q->execute([$product]);return $q->fetch(PDO::FETCH_ASSOC)?:['missing_product_id'=>$product];
}
