<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/config/environment.php';
$base=require dirname(__DIR__).'/config/config.php';
$databases=['test'=>$base['db']];
try { $databases['live']=ayooEnvironmentDatabaseConfig('live',$base['db']); } catch (Throwable $e) {}
$seen=[];
foreach ($databases as $mode=>$db) {
    if (!in_array($db['host'],['localhost','127.0.0.1','::1'],true) || isset($seen[$db['database']])) continue;
    $seen[$db['database']]=true;
    $pdo=ayooEnvironmentPdo($db);
    $sql=file_get_contents(dirname(__DIR__).'/database/034_vendor_staff_accounts.sql');
    foreach (explode(';',$sql) as $statement) if (trim($statement)!=='') $pdo->exec($statement);
    echo "$mode: vendor staff accounts ready\n";
}
