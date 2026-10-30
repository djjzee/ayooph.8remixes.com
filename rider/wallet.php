<?php
declare(strict_types=1);
require_once __DIR__.'/_portal.php';
if(!riderSignedIn()){header('Location: ./');exit;}
require_once dirname(__DIR__).'/api/v1/wallet/_common.php';
$_SERVER['HTTP_AUTHORIZATION']='Bearer '.(string)$_SESSION['rider_token'];$user=ayooAuthUser(ayooDb());
try{header('Location: '.ayooWalletHandoff(ayooDb(),(int)$user['id']));}catch(Throwable $e){http_response_code(503);header('Content-Type: text/html; charset=utf-8');echo '<p>'.riderH($e->getMessage()).'</p><a href="./">Back to Rider Portal</a>';}
