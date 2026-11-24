<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$entry=file_get_contents($root.'/admin/pabili_stores.php');
$organizer=file_get_contents($root.'/api/v1/_store_organizer.php');
$requireLine="require_once dirname(__DIR__).'/api/v1/_store_organizer.php';";
if(!str_contains($entry,$requireLine))throw new RuntimeException('Pabili Stores does not load the required Store Organizer helper.');
if(strpos($entry,$requireLine)>strpos($entry,"ayooSoReady(\$pdo)"))
    throw new RuntimeException('Pabili Stores uses ayooSoReady before loading its source.');
if(!str_contains($organizer,'function ayooSoReady(')||!str_contains($organizer,'function ayooSoBranch('))
    throw new RuntimeException('Expected shared Organizer function definitions are absent.');
if(!str_contains($entry,"require_once __DIR__.'/_pabili_catalog.php'"))
    throw new RuntimeException('Pabili catalog dependency was accidentally removed.');
if(!str_contains($entry,"header('Location: store_organizer.php');exit;")||!str_contains($entry,'$legacyMaintenance'))throw new RuntimeException('Default old URL must redirect to Organizer.');
if(!str_contains($entry,'ayooSoBranch($pdo,$target)')||!str_contains($entry,'ayooSoBrand($pdo,$brandTarget)')||!str_contains($entry,"\$action==='new_store'"))throw new RuntimeException('Legacy writes must not edit managed branches or shared branding or create new branches.');
require_once $root.'/api/v1/_store_organizer.php';
if(!function_exists('ayooSoReady')||!function_exists('ayooSoBranch'))
    throw new RuntimeException('Organizer helper did not define its functions when loaded.');
echo "Pabili Stores GET/POST Organizer includes and shared functions verified.\\n";
