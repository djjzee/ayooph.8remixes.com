<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_bootstrap.php';
require_once dirname(__DIR__).'/_vendor_visibility.php';
require_once dirname(__DIR__).'/_customer_push.php';
header('Cache-Control: private, no-store');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$db=ayooDb();$u=ayooAuthUser($db);if($u['role']!=='customer')ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
try {
$id=max(0,(int)($_GET['id']??0));$before=max(0,(int)($_GET['before_id']??0));
$s=$db->prepare("SELECT c.*,v.business_name AS vendor_name FROM customer_push_content c LEFT JOIN vendors v ON v.id=c.vendor_id WHERE c.status='published' AND c.approved=1 AND (c.vendor_id IS NULL OR ".ayooVendorPublicSql($db,'v').") AND (?=0 OR c.id=?) AND (?=0 OR c.id<?) ORDER BY c.id DESC LIMIT 40");$s->execute([$id,$id,$before,$before]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);$items=[];
foreach($rows as $c)if(ayooPushContentAvailable($db,$c)&&ayooPushAudience($db,$c,(int)$u['id'])) {
 $items[]=['id'=>(int)$c['id'],'kind'=>$c['kind'],'title'=>$c['title'],'push_message'=>$c['push_message'],'body_html'=>$id?ayooPushCleanHtml($c['body_html']):'',
 'cover_image'=>$c['cover_image'],'vendor_name'=>$c['vendor_name'],'vendor_id'=>$c['vendor_id'],'product_id'=>$c['product_id'],'starts_at'=>$c['starts_at'],'expires_at'=>$c['expires_at'],'published_at'=>$c['published_at']];
}
if($id&&!$items)ayooJson(['success'=>false,'message'=>'This article or deal is no longer available.'],404);
ayooJson(['success'=>true,'data'=>['content'=>$items,'next_before_id'=>count($rows)===40?(int)end($rows)['id']:null]]);
} catch(Throwable $e){error_log('[AYOO customer news] '.get_class($e));ayooJson(['success'=>false,'message'=>'News and promotions are temporarily unavailable.'],503);}
