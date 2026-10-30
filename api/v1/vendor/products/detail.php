<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/_store_organizer_vendor.php';
require_once dirname(__DIR__).'/_vendor.php';
require_once dirname(__DIR__,2).'/_catalog.php';
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooVendorContext($pdo);
try{$id=(int)($_GET['id']??0);if($id<1)throw new InvalidArgumentException('Product is required.');ayooJson(['success'=>true,'data'=>ayooSoVendorDetail($pdo,(int)$ctx['vendor']['vendor_id'],$id)??ayooCatalogDetail($pdo,$id,(int)$ctx['vendor']['vendor_id'],false)]);}catch(OutOfBoundsException $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],404);}catch(InvalidArgumentException $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}catch(Throwable $e){error_log('[AYOO vendor catalog detail] '.$e->getMessage());ayooJson(['success'=>false,'message'=>'Unable to load this product.'],500);}
