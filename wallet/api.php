<?php
declare(strict_types=1);
require_once __DIR__.'/_web.php';
$user=walletWebUser();if(!$user)ayooJson(['success'=>false,'message'=>'Open AYOO Pay from your signed-in account.'],401);
$route=(string)($_GET['route']??'index');$routes=['index'=>'GET','methods'=>'GET','topup'=>'POST','withdraw'=>'POST','status'=>'GET'];
if(!isset($routes[$route]))ayooJson(['success'=>false,'message'=>'Unknown wallet action.'],404);
if(($_SERVER['REQUEST_METHOD']??'')!==$routes[$route])ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
if($routes[$route]==='POST'&&!hash_equals((string)$_SESSION['wallet_csrf'],(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'')))ayooJson(['success'=>false,'message'=>'Refresh your wallet page before continuing.'],403);
$_SERVER['HTTP_AUTHORIZATION']='Bearer '.(string)$_SESSION['wallet_token'];session_write_close();
require dirname(__DIR__).'/api/v1/wallet/'.$route.'.php';
