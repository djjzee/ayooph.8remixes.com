<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/admin/_city_catalog.php';
require_once dirname(__DIR__).'/api/v1/_pricing.php';
function checkCatalog(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
$catalog=adminPhilippineCityCatalog();
checkCatalog(count($catalog)===149,'Expected all 149 PSA-listed cities');
checkCatalog(count(array_unique(array_column($catalog,'code')))===149,'City codes must be unique');
checkCatalog(count(array_filter($catalog,static fn($row)=>str_contains($row['name'],'Iligan')))===1,'Iligan missing');
$naga=['name'=>'City of Naga','province'=>'Cebu'];
$match=adminCatalogCityMatch($naga,[['city_name'=>'Naga City','province_name'=>'Camarines Sur','id'=>1],['city_name'=>'Naga City','province_name'=>'Cebu','id'=>2]]);
checkCatalog(($match['id']??0)===2,'Duplicate city names must match the right province');
$base=require dirname(__DIR__).'/config/config.php';
checkCatalog(in_array($base['db']['host'],['localhost','127.0.0.1'],true),'Quote test requires local DB');
$pdo=ayooEnvironmentPdo($base['db']);
$quote=ayooDeliveryQuote($pdo,'order',8.228,124.245,14.5995,120.9842);
checkCatalog($quote['distance_km']>50,'Expected outside-radius test delivery');
checkCatalog($quote['delivery_fee']>=0,'Nationwide delivery quote must remain available');
echo "PASS: 149-city catalog, province disambiguation and nationwide delivery quote\n";
