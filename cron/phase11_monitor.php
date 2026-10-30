<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/admin/_operations_monitor.php';
try{$pdo=require dirname(__DIR__).'/config/database.php';$result=opsRunMonitor($pdo);fwrite(STDOUT,json_encode($result,JSON_UNESCAPED_SLASHES).PHP_EOL);exit($result['status']==='succeeded'||$result['status']==='skipped'?0:1);}catch(Throwable $e){fwrite(STDERR,'Phase 11 monitor failed: '.mb_substr($e->getMessage(),0,500).PHP_EOL);exit(1);}
