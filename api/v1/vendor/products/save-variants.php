<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/_store_organizer_vendor.php';
require_once dirname(__DIR__) . '/_vendor.php';
require_once dirname(__DIR__,2) . '/_catalog.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooVendorContext($pdo);$vendorId=(int)$ctx['vendor']['vendor_id'];$in=ayooInput();$id=(int)($in['id']??0);
try{
 if($id<1)throw new InvalidArgumentException('Save the base product before adding variants.');
 $in['service_type']=ayooCatalogServiceForBusinessType((string)($ctx['vendor']['business_type']??''));
 if(ayooSoVendorBranch($pdo,$vendorId)&&empty($in['modifier_groups']))unset($in['modifier_groups']);
 if($saved=ayooSoVendorSave($pdo,$vendorId,$in,(int)$ctx['user']['id']))ayooJson(['success'=>true,'message'=>'Branch prices and availability updated.','data'=>$saved]);
 $current=ayooCatalogDetail($pdo,$id,$vendorId,false);
 if(empty($in['modifier_groups'])&&$current['modifier_groups']){$in['modifier_groups']=array_map(static function(array $g):array{return ['name'=>$g['name'],'kind'=>$g['kind'],'selection_mode'=>$g['selection_mode'],'min_select'=>$g['min_select'],'max_select'=>$g['max_select'],'allow_quantity'=>$g['allow_quantity'],'allow_note'=>$g['allow_note'],'free_selection_count'=>$g['free_selection_count'],'options'=>array_map(static fn(array $o):array=>['name'=>$o['name'],'price_delta_minor'=>$o['price_delta_minor'],'is_default'=>$o['is_default'],'max_quantity'=>$o['max_quantity'],'linked_variant_id'=>$o['linked_variant_id']],$g['options'])];},$current['modifier_groups']);}
 $in['catalog_schema_version']=2;$saved=ayooCatalogSaveAggregate($pdo,$vendorId,$in);ayooJson(['success'=>true,'message'=>'Product variants updated.','data'=>$saved]);
}catch(OutOfBoundsException $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],404);}catch(InvalidArgumentException $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}catch(RuntimeException $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],409);}catch(Throwable $e){error_log('[AYOO save variants] '.$e->getMessage());ayooJson(['success'=>false,'message'=>'Unable to save product variants.'],500);}
