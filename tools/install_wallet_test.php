<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once dirname(__DIR__).'/config/environment.php';
if(ayooEnvironmentMode()!=='test')throw new RuntimeException('This installer only updates the TEST database.');
$pdo=require dirname(__DIR__).'/config/database.php';
$backupDir=dirname(__DIR__).'/storage/private/wallet-migration';
if(!is_dir($backupDir)&&!mkdir($backupDir,0770,true))throw new RuntimeException('Schema backup folder could not be created.');
$schema=$pdo->query('SHOW CREATE TABLE orders')->fetch(PDO::FETCH_NUM);
if(file_put_contents($backupDir.'/orders-snapshot-'.date('Ymd_His').'.sql',(string)$schema[1],LOCK_EX)===false)throw new RuntimeException('Schema snapshot could not be saved.');
$sql=file_get_contents(dirname(__DIR__).'/database/027_ayoo_wallet.sql');
foreach(explode(';',$sql) as $statement)if(trim($statement)!=='')$pdo->exec($statement);
echo "AYOO Pay migration installed in TEST. Existing rows preserved.\n";
