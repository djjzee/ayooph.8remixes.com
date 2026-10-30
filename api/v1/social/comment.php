<?php
declare(strict_types=1);require_once __DIR__ . '/_social.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$u=ayooSocialCustomer($pdo);$in=ayooInput();$id=(int)($in['post_id']??0);$comment=trim((string)($in['comment']??''));if($comment===''||mb_strlen($comment)>500) ayooJson(['success'=>false,'message'=>'Comment must be 1-500 characters.'],422);
$pdo->prepare("INSERT INTO social_comments(post_id,user_id,comment) SELECT id,?,? FROM social_posts WHERE id=? AND status='published'")->execute([(int)$u['id'],$comment,$id]);
if($pdo->lastInsertId()==='0') ayooJson(['success'=>false,'message'=>'Post not found.'],404);ayooJson(['success'=>true,'message'=>'Comment posted.']);
