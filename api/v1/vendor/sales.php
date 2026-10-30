<?php
declare(strict_types=1);
require_once __DIR__.'/_vendor.php';
require_once dirname(__DIR__).'/_vendor_sales_report.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooVendorContext($pdo);
try{ayooJson(['success'=>true,'data'=>ayooVendorSalesReport($pdo,(int)$ctx['vendor']['vendor_id'],$_GET)]);}
catch(InvalidArgumentException $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}
catch(Throwable $e){error_log('[AYOO vendor sales] '.$e->getMessage());ayooJson(['success'=>false,'message'=>'Sales report is temporarily unavailable.'],503);}
