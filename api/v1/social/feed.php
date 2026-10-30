<?php
declare(strict_types=1);
require_once __DIR__ . '/_social.php';
require_once dirname(__DIR__).'/_vendor_visibility.php';
$pdo=ayooDb();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
$user=ayooSocialOptionalUser($pdo);
$userId=(int)($user['id'] ?? 0);
$mode=(string)($_GET['mode'] ?? 'for_you');
$limit=max(1,min(60,(int)($_GET['limit'] ?? 10)));
$offset=max(0,(int)($_GET['offset'] ?? 0));
$vendorId=max(0,(int)($_GET['vendor_id'] ?? 0));
$where="sp.status='published' AND vu.status='active' AND ".ayooTrashPredicate($pdo,'social_post','sp')." AND ".ayooTrashPredicate($pdo,'vendor','v')." AND ".ayooVendorPublicSql($pdo,'v');
$params=[$userId,$userId];
if($mode==='following'){
    if($userId<=0) ayooJson(['success'=>true,'data'=>['posts'=>[],'has_more'=>false]]);
    $where.=' AND EXISTS (SELECT 1 FROM social_follows sf2 WHERE sf2.customer_id=? AND sf2.vendor_id=sp.vendor_id)';
    $params[]=$userId;
}
if($vendorId>0){
    $where.=' AND sp.vendor_id=?';
    $params[]=$vendorId;
}
$photoSelect=(function_exists('ayooHasUserProfilePhotoColumn') && ayooHasUserProfilePhotoColumn($pdo)) ? 'vu.profile_photo vendor_profile_photo,' : 'NULL vendor_profile_photo,';
$sql="SELECT sp.*,v.business_name vendor_name,COALESCE(vp.emoji,'🛍️') vendor_emoji,".$photoSelect."p.name product_name,
      (SELECT COUNT(*) FROM social_likes slc WHERE slc.post_id=sp.id) likes_count,
      (SELECT COUNT(*) FROM social_comments scc WHERE scc.post_id=sp.id AND scc.status='visible') comments_count,
      EXISTS(SELECT 1 FROM social_likes sl WHERE sl.post_id=sp.id AND sl.user_id=?) liked,
      EXISTS(SELECT 1 FROM social_follows sf WHERE sf.vendor_id=sp.vendor_id AND sf.customer_id=?) following
      FROM social_posts sp JOIN vendors v ON v.id=sp.vendor_id JOIN users vu ON vu.id=v.user_id LEFT JOIN vendor_profiles vp ON vp.vendor_id=v.id LEFT JOIN products p ON p.id=sp.product_id
      WHERE $where
      ORDER BY following DESC,(likes_count*3 + comments_count*4 + sp.shares*2 + LEAST(sp.views,500)/20) DESC,sp.id DESC LIMIT $limit OFFSET $offset";
$st=$pdo->prepare($sql);$st->execute($params);$rows=$st->fetchAll();
$posts=array_map('ayooSocialPostPayload',$rows);
ayooJson(['success'=>true,'data'=>['posts'=>$posts,'has_more'=>count($posts)===$limit]]);
