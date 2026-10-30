<?php
declare(strict_types=1);
require_once __DIR__.'/_stage2.php';
$admin=requireAdmin();
if(!in_array((string)($admin['admin_level']??''),['master','ceo'],true)){http_response_code(403);exit('Master Admin / CEO access required.');}
header('Location: integrations.php',true,303);exit;
