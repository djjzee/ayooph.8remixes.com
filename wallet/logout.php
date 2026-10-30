<?php
declare(strict_types=1);
require_once __DIR__.'/_web.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Location: ./');exit;}
if(!hash_equals((string)$_SESSION['wallet_csrf'],(string)($_POST['csrf']??'')))ayooJson(['success'=>false,'message'=>'Refresh before signing out.'],403);
if(!empty($_SESSION['wallet_token']))ayooDb()->prepare('DELETE FROM api_tokens WHERE token_hash=?')->execute([hash('sha256',(string)$_SESSION['wallet_token'])]);
$_SESSION=[];session_regenerate_id(true);header('Location: ./');
