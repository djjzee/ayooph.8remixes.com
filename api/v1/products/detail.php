<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_bootstrap.php';
require_once dirname(__DIR__).'/_catalog.php';
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
try{$id=(int)($_GET['id']??0);if($id<1)throw new InvalidArgumentException('Product is required.');ayooJson(['success'=>true,'data'=>ayooCatalogDetail(ayooDb(),$id,null,true)]);}catch(OutOfBoundsException $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],404);}catch(InvalidArgumentException $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}catch(Throwable $e){error_log('[AYOO catalog detail] '.$e->getMessage());ayooJson(['success'=>false,'message'=>'Unable to load this product.'],409);}
