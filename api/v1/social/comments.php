<?php
declare(strict_types=1);
require_once __DIR__.'/_social.php';
$pdo=ayooDb();$id=(int)($_GET['post_id']??0);
$photo=ayooHasUserProfilePhotoColumn($pdo)?'u.profile_photo':'NULL';
$st=$pdo->prepare("SELECT sc.id,sc.comment,sc.created_at,u.name,$photo AS profile_photo FROM social_comments sc JOIN users u ON u.id=sc.user_id JOIN social_posts p ON p.id=sc.post_id AND p.status='published' WHERE sc.post_id=? AND sc.status='visible' ORDER BY sc.id DESC LIMIT 100");
$st->execute([$id]);$comments=$st->fetchAll();foreach($comments as &$comment){$comment['profile_photo']=!empty($comment['profile_photo'])?'/'.ltrim((string)$comment['profile_photo'],'/'):null;}unset($comment);
ayooJson(['success'=>true,'data'=>['comments'=>$comments]]);
