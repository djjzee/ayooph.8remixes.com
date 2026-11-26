<?php
declare(strict_types=1);
require_once __DIR__.'/_admin.php';
require_once __DIR__.'/_private_contacts.php';
require_once dirname(__DIR__).'/pabili/partner/_core.php';
require_once dirname(__DIR__).'/pabili/partner/_settings.php';
$admin=requireAdminPermission('vendors.manage');$p=adminDb();$id=(int)($_GET['id']??0);
adminContactAccess($p,$admin,'pabili_partner_payment_review.php',$id);
header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');$embedded=($_GET['embed']??'')==='1';header('X-Frame-Options: '.($embedded?'SAMEORIGIN':'DENY'));header("Content-Security-Policy: frame-ancestors ".($embedded?"'self'":"'none'"));
$error='';$ready=ppPersonalReviewReady($p);
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    verifyCsrf();
    try{
        if(!$ready)throw new RuntimeException('Apply the personal GCash review migration first.');
        $source=$_POST['source']??'';$accountId=filter_var($_POST['account_id']??null,FILTER_VALIDATE_INT);$decision=$_POST['decision']??'';$note=trim(is_string($_POST['review_note']??null)?$_POST['review_note']:'');
        $expected=filter_var($_POST['review_id']??null,FILTER_VALIDATE_INT);$fingerprint=$_POST['identity_hash']??'';
        if(!in_array($source,['registration','additional'],true)||$accountId===false||$accountId<0||($source==='registration'&&$accountId!==0)||($source==='additional'&&$accountId<1)||!in_array($decision,['approved','rejected','revoked'],true)||$expected===false||$expected<0||!is_string($fingerprint)||!preg_match('/^[a-f0-9]{64}$/D',$fingerprint)||$note===''||mb_strlen($note)>500)throw new RuntimeException('Choose a valid review action and enter a verification note.');
        if($decision==='approved'&&empty($_POST['confirm_identity']))throw new RuntimeException('Confirm independently verified account ownership first.');
        $p->beginTransaction();ppLockAccount($p,$id);
        $target=null;foreach(ppPersonalAccounts($p,$id) as $r)if($r['source']===$source&&(int)$r['account_id']===$accountId){$target=$r;break;}
        if(!$target||!hash_equals(ppPersonalIdentity($target),$fingerprint)||(int)($target['review_id']??0)!==$expected)throw new RuntimeException('Account or review changed. Reload and review again.');
        $current=$target['status'];
        if(($decision==='revoked'&&$current!=='approved')||($decision!=='revoked'&&!in_array($current,['pending','rejected','revoked'],true))||$current===$decision)throw new RuntimeException('This review action is not valid for the current status.');
        // Identity review only. Append an immutable history event; never alter the enrolled identity or payment permissions.
        $p->prepare('INSERT INTO ayoo_pp_personal_reviews(partner_id,account_source,account_id,identity_hash,decision,reviewed_by,review_note) VALUES(?,?,?,?,?,?,?)')->execute([$id,$source,$accountId,$fingerprint,$decision,(int)$admin['id'],$note]);
        $p->commit();header('Location: ?id='.$id.'&saved=1'.($embedded?'&embed=1':''),true,303);exit;
    }catch(Throwable $e){if($p->inTransaction())$p->rollBack();$error=$e instanceof PDOException?'Unable to save account review. Check database setup.':($e instanceof RuntimeException?$e->getMessage():'Unable to complete review.');}
}
$q=$p->prepare("SELECT a.business_name,b.holder_name,b.mobile_number,b.qr_mime,b.qr_image,b.status FROM ayoo_pp_accounts a JOIN ayoo_pp_payment_accounts b ON b.partner_id=a.id WHERE a.id=? AND b.account_type='personal'");$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);$receivers=ppPersonalAccounts($p,$id);
if(!$row&&!$receivers){$q=$p->prepare('SELECT business_name FROM ayoo_pp_accounts WHERE id=?');$q->execute([$id]);if(!$q->fetchColumn()){http_response_code(404);exit;}}
if(!$row){$q=$p->prepare('SELECT business_name FROM ayoo_pp_accounts WHERE id=?');$q->execute([$id]);$row=['business_name'=>$q->fetchColumn(),'qr_mime'=>null,'qr_image'=>null];}
if(($_GET['image']??'')==='1'){
    if(!in_array($row['qr_mime'],['image/jpeg','image/png'],true)||!$row['qr_image']){http_response_code(404);exit;}
    header('Content-Type: '.$row['qr_mime']);echo $row['qr_image'];exit;
}
$history=[];if($ready){$q=$p->prepare('SELECT account_source,account_id,decision,reviewed_by,review_note,created_at FROM ayoo_pp_personal_reviews WHERE partner_id=? ORDER BY id DESC LIMIT 100');$q->execute([$id]);$history=$q->fetchAll(PDO::FETCH_ASSOC);}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Personal GCash account review</title><link rel="stylesheet" href="/pabili/partner/portal.css"><style>.gc-review{border:1px solid #e4deef;border-radius:12px;padding:16px;margin:12px 0}.gc-head,.gc-actions{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.gc-state{font-size:12px;font-weight:700;padding:6px 10px;background:#f1eef4;border-radius:20px}.gc-approved{color:#166534;background:#dcfce7}.gc-pending{color:#92400e;background:#fef3c7}.gc-rejected,.gc-revoked{color:#991b1b;background:#fee2e2}.gc-actions button{flex:1}.gc-approve{background:#16803d;color:white}.gc-deny{background:#fce8e8;color:#991b1b}.gc-history{border-bottom:1px solid #e4deef;padding:10px 0}.gc-head p{margin:4px 0}.gc-note{font-size:12px;color:#6d627c}</style></head><body><main><?php if(!$embedded):?><a href="pabili_partners.php">← Pabili Partners</a><?php endif;?><section class="panel"><h1><?=ppEsc($row['business_name'])?></h1><h2>Personal GCash Accounts</h2><p>Verify each registered account independently before approving. Approval locks the recorded identity; it is not permission to transfer money.</p><?php if($error):?><p class="error" role="alert"><?=ppEsc($error)?></p><?php endif;?><?php if(isset($_GET['saved'])):?><p role="status">Account review saved.</p><?php endif;?><?php if(!$ready):?><p class="error">Apply 20261126_pabili_partner_personal_reviews.sql to enable approval.</p><?php endif;?>
<?php if(!$receivers):?><p>No personal GCash accounts registered.</p><?php endif;?><?php foreach($receivers as $receiver):$state=(string)$receiver['status'];?><div class="gc-review"><div class="gc-head"><div><b><?=ppEsc($receiver['holder_name'])?></b><p><?=ppEsc($receiver['mobile_number'])?></p><small><?=$receiver['source']==='registration'?'Original registration':'Additional account #'.(int)$receiver['account_id']?></small></div><span class="gc-state gc-<?=ppEsc($state)?>"><?=ppEsc(ucfirst($state))?></span></div>
<?php if($receiver['source']==='registration'&&$row['qr_image']):?><details><summary>View private QR evidence</summary><img style="max-width:100%;max-height:420px" src="?id=<?=$id?>&amp;image=1" alt="Submitted private receiving QR"></details><?php endif;?>
<?php if($ready):?><form method="post" action="?id=<?=$id?><?=$embedded?'&amp;embed=1':''?>"><input type="hidden" name="csrf" value="<?=ppEsc(csrfToken())?>"><input type="hidden" name="source" value="<?=ppEsc($receiver['source'])?>"><input type="hidden" name="account_id" value="<?=(int)$receiver['account_id']?>"><input type="hidden" name="review_id" value="<?=(int)($receiver['review_id']??0)?>"><input type="hidden" name="identity_hash" value="<?=ppEsc(ppPersonalIdentity($receiver))?>">
<label>Verification note / reason<textarea name="review_note" required maxlength="500" placeholder="Record verification method or reason; do not enter PINs or OTPs."></textarea></label>
<?php if($state==='approved'):?><div class="gc-actions"><button class="gc-deny" name="decision" value="revoked">Revoke approval</button></div><p class="gc-note">Approved account details are locked.</p><?php else:?><label class="check"><input type="checkbox" name="confirm_identity" value="1"> I independently verified the account holder and exact mobile number.</label><div class="gc-actions"><?php if($state!=='rejected'):?><button class="gc-deny" name="decision" value="rejected">Reject</button><?php endif;?><button class="gc-approve" name="decision" value="approved">Approve</button></div><?php endif;?></form><?php endif;?></div><?php endforeach;?></section>
<?php if($history):?><section class="panel"><h2>Review history</h2><?php foreach($history as $event):?><div class="gc-history"><b><?=ppEsc(ucfirst($event['decision']))?></b> · <?=ppEsc($event['account_source'])?> #<?=(int)$event['account_id']?> · Admin #<?=(int)$event['reviewed_by']?> · <?=ppEsc($event['created_at'])?> UTC<p><?=ppEsc($event['review_note'])?></p></div><?php endforeach;?></section><?php endif;?></main></body></html>
