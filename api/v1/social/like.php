<?php
declare(strict_types=1);require_once __DIR__ . '/_social.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$u=ayooSocialCustomer($pdo);$in=ayooInput();$id=(int)($in['post_id']??0);
$chk=$pdo->prepare("SELECT id FROM social_posts WHERE id=? AND status='published'");$chk->execute([$id]);if(!$chk->fetch()) ayooJson(['success'=>false,'message'=>'Post not found.'],404);
$st=$pdo->prepare('SELECT 1 FROM social_likes WHERE post_id=? AND user_id=?');$st->execute([$id,(int)$u['id']]);$liked=(bool)$st->fetchColumn();
if($liked)$pdo->prepare('DELETE FROM social_likes WHERE post_id=? AND user_id=?')->execute([$id,(int)$u['id']]);else$pdo->prepare('INSERT IGNORE INTO social_likes(post_id,user_id) VALUES(?,?)')->execute([$id,(int)$u['id']]);
$count=(int)$pdo->query('SELECT COUNT(*) FROM social_likes WHERE post_id='.(int)$id)->fetchColumn();ayooJson(['success'=>true,'data'=>['liked'=>!$liked,'likes'=>$count]]);
