<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_bootstrap.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$user=ayooAuthUser($pdo);if(($user['role']??'')!=='customer')ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
$in=ayooInput();$name=trim((string)$user['name']);$email=trim((string)($in['email']??''));$phone=trim((string)($in['phone']??''));
if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))ayooJson(['success'=>false,'message'=>'Enter a valid email address.'],422);
if($phone!==''&&!preg_match('/^[0-9+() -]{7,30}$/',$phone))ayooJson(['success'=>false,'message'=>'Enter a valid phone number.'],422);
$q=$pdo->prepare('SELECT id FROM users WHERE id<>? AND ((?<>\'\' AND email=?) OR (?<>\'\' AND phone=?)) LIMIT 1');$q->execute([(int)$user['id'],$email,$email,$phone,$phone]);if($q->fetch())ayooJson(['success'=>false,'message'=>'That email or phone number is already in use.'],409);
$u=$pdo->prepare('UPDATE users SET email=?,phone=? WHERE id=?');$u->execute([$email!==''?$email:null,$phone!==''?$phone:null,(int)$user['id']]);
ayooJson(['success'=>true,'message'=>'Profile updated.','data'=>['user'=>['id'=>(int)$user['id'],'name'=>$name,'email'=>$email!==''?$email:null,'phone'=>$phone!==''?$phone:null,'profile_photo'=>!empty($user['profile_photo'])?'/'.ltrim((string)$user['profile_photo'],'/'):null]]]);
