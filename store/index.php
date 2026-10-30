<?php
declare(strict_types=1);
$ayooStorePageId=(int)($_GET['id']??0);
if($ayooStorePageId<=0){http_response_code(404);echo 'Store not found.';exit;}
require dirname(__DIR__).'/index.php';
