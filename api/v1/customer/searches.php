<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_bootstrap.php';
$pdo=ayooDb();$user=ayooAuthUser($pdo);if(($user['role']??'')!=='customer')ayooJson(['success'=>false,'message'=>'Customer account required.'],403);$uid=(int)$user['id'];
if(($_SERVER['REQUEST_METHOD']??'')==='POST'){$q=trim((string)(ayooInput()['query']??''));if($q!==''&&mb_strlen($q)<=180){$s=$pdo->prepare('INSERT INTO customer_recent_searches (user_id,query,last_used_at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE last_used_at=NOW()');$s->execute([$uid,$q]);$pdo->prepare('DELETE FROM customer_recent_searches WHERE user_id=? AND id NOT IN (SELECT id FROM (SELECT id FROM customer_recent_searches WHERE user_id=? ORDER BY last_used_at DESC LIMIT 20) x)')->execute([$uid,$uid]);}ayooJson(['success'=>true]);}
if(($_SERVER['REQUEST_METHOD']??'')==='DELETE'){$q=trim((string)(ayooInput()['query']??''));$pdo->prepare('DELETE FROM customer_recent_searches WHERE user_id=? AND query=?')->execute([$uid,$q]);ayooJson(['success'=>true]);}
if(($_SERVER['REQUEST_METHOD']??'')==='GET'){$s=$pdo->prepare('SELECT query FROM customer_recent_searches WHERE user_id=? ORDER BY last_used_at DESC LIMIT 12');$s->execute([$uid]);ayooJson(['success'=>true,'data'=>['recent_searches'=>array_values(array_map('strval',$s->fetchAll(PDO::FETCH_COLUMN)))]]);}ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
