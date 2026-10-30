<?php
declare(strict_types=1);require_once __DIR__ . '/_social.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);$pdo=ayooDb();$in=ayooInput();$id=(int)($in['post_id']??0);$st=$pdo->prepare("UPDATE social_posts SET shares=shares+1 WHERE id=? AND status='published'");$st->execute([$id]);ayooJson(['success'=>true]);
