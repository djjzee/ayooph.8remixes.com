<?php
declare(strict_types=1);
require_once __DIR__.'/_admin.php';
require_once dirname(__DIR__).'/api/v1/_smart_pabili.php';
require_once dirname(__DIR__).'/api/v1/_smart_pabili_personal_qr.php';
require_once dirname(__DIR__).'/pabili/partner/_core.php';
$admin=requireAdminPermission('vendors.manage');$pdo=adminDb();$actor=(int)$admin['id'];
if(!ayooSpV3Finance($pdo,$actor)){http_response_code(403);exit('Finance access required.');}
header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
$err='';$ok='';$partnerId=(int)($_REQUEST['partner_id']??0);
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 verifyCsrf();
 try{
  $action=(string)($_POST['action']??'');
  $pdo->beginTransaction();
  if($action==='propose'){
   $source=is_string($_POST['source']??null)?$_POST['source']:'';
   $id=filter_var($_POST['account_id']??null,FILTER_VALIDATE_INT);
   if($id===false)throw new RuntimeException('Select an approved seller account.');
   if(empty($_POST['confirm_verified']))throw new RuntimeException('Independently verify the account owner and scanned destination first.');
   $bindingId=ayooPersonalQrPropose($pdo,$actor,$partnerId,$source,(int)$id,
      (string)($_POST['qr_string']??''),(string)($_POST['verification_note']??''));
   $ok='QR binding #'.$bindingId.' proposed. A DIFFERENT authorized Finance admin must approve it.';
  }elseif($action==='approve'){
   ayooPersonalQrApprove($pdo,$actor,(int)($_POST['binding_id']??0));
   $ok='Personal GCash QR binding approved. Outbound payments remain gated by separate PayMongo and pilot controls.';
  }elseif($action==='revoke'){
   ayooPersonalQrRevoke($pdo,$actor,(int)($_POST['binding_id']??0));
   $ok='QR binding revoked immediately.';
  }elseif($action==='review_first_use'){
   $orderId=(int)($_POST['order_id']??0);$recipientId=(int)($_POST['recipient_id']??0);
   if($orderId<1||$recipientId<1)throw new RuntimeException('Assigned order and approved recipient IDs required.');
   $changeId=ayooSpV3Change($pdo,$actor,'personal_first_use',
     ['order_id'=>$orderId,'recipient_id'=>$recipientId],
     (string)($_POST['review_reason']??''));
   $ok='Order-specific personal review change #'.$changeId.' proposed; a different Finance admin must approve it in the existing Smart Pabili V3 approvals.';
  }else throw new RuntimeException('Unknown admin action.');
  $pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$err=$e instanceof RuntimeException?$e->getMessage():'Unable to save the review.';}
}
$accounts=[];$bindings=[];$sellerNote='';
try{
 if($partnerId>0){
  $partner=ayooPersonalQrPartner($pdo,$partnerId);
  $accounts=ppPersonalAccounts($pdo,$partnerId);
  $q=$pdo->prepare('SELECT id,partner_id,vendor_id,account_source,account_id,qr_fingerprint,status,proposed_by,approved_by,created_at_utc FROM ayoo_pp_personal_qr_bindings WHERE partner_id=? ORDER BY id DESC LIMIT 50');
  $q->execute([$partnerId]);$bindings=$q->fetchAll(PDO::FETCH_ASSOC);
  $sellerNote='Linked AYOO Vendor #'.(int)$partner['vendor_id'];
 }
}catch(Throwable $e){$err=$err?:'Partner not linked or QR binding migration not installed.';}
$h=static fn(mixed $s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AYOO Personal GCash QR Verification</title>
<style>body{font:16px system-ui,Arial;background:#f7f8fc;color:#242430;margin:0;padding:18px}main{max-width:850px;margin:auto}section{background:white;padding:18px;border:1px solid #ddd;border-radius:12px;margin:14px 0}h1,h2{margin-top:0}input,textarea,button,select{font:inherit;padding:10px;margin:5px 0;box-sizing:border-box}input,textarea,select{width:100%;border:1px solid #c9c9d5;border-radius:6px}textarea{height:110px}button{border:0;border-radius:8px;color:white;background:#a200b9;cursor:pointer}.row{display:flex;gap:10px;flex-wrap:wrap}.row>div{flex:1;min-width:150px}.hint{color:#5b5966}.error{color:#9f1239}.ok{color:#166534}.item{border-top:1px solid #ddd;padding:9px 0}small{font-size:12px;overflow-wrap:anywhere}label{display:block;margin-top:10px}</style></head><body><main>
<h1>AYOO Personal GCash QR Verification</h1><p class="hint">Approval only. This screen NEVER moves money. Seller registration and a QR picture are not proof of beneficiary ownership. Verify with the account holder through an independent channel.</p>
<?php if($err):?><p role="alert" class="error"><?=$h($err)?></p><?php endif;?>
<?php if($ok):?><p role="status" class="ok"><?=$h($ok)?></p><?php endif;?>
<section><form method="get"><label>Verified Pabili Partner ID <input type="number" min="1" required name="partner_id" value="<?=$partnerId?:''?>"></label><button>Load Seller</button></form></section>
<?php if($partnerId>0&&$sellerNote):?>
<section><h2>Link a personal QR to this store</h2><p><strong><?=$h($sellerNote)?></strong></p>
<p class="hint">Choose the GCash account that was already independently approved in <code>admin/pabili_partner_payment_review.php?id=<?=$partnerId?></code>. Enter the raw decoded string from the seller's QR Ph, or use the image picker below in a supporting browser.</p>
<form method="post"><input type="hidden" name="csrf" value="<?=$h(csrfToken())?>"><input type="hidden" name="partner_id" value="<?=$partnerId?>"><input type="hidden" name="action" value="propose">
<label>Approved GCash account<select name="account_choice" id="acct-choice" required><option value="">Select an account</option>
<?php foreach($accounts as $a):if($a['status']!=='approved')continue;?><option value="<?=$h($a['source'].':'.(int)$a['account_id'])?>"><?=$h($a['holder_name'])?> | <?=$h(substr((string)$a['mobile_number'],0,3).'******'.substr((string)$a['mobile_number'],-2))?> (<?=$h($a['source'])?>)</option><?php endforeach;?></select></label>
<input type="hidden" name="source" id="acct-source"><input type="hidden" name="account_id" id="acct-id">
<label>Scan a seller QR image locally (optional)<input type="file" id="qr-photo" accept="image/jpeg,image/png,image/webp"></label><p class="hint" id="qr-help">If image scanning isn't available in your browser, paste raw QR Ph text below from a trusted local QR decoder. Never paste OTPs or PayMongo secret keys.</p>
<label>Actual QR Ph raw string<textarea name="qr_string" id="qr-string" maxlength="4096" required spellcheck="false" autocomplete="off"></textarea></label>
<label>Independent verification evidence <textarea name="verification_note" maxlength="800" minlength="30" required placeholder="Describe how you independently confirmed the destination belongs to this registered GCash account. Don't enter private OTPs."></textarea></label>
<label><input type="checkbox" name="confirm_verified" style="width:auto" required> I independently verified the exact destination QR belongs to this registered account.</label>
<button type="submit">Propose personal QR binding</button></form>
</section>
<section><h2>QR binding review history</h2>
<?php if(!$bindings):?><p>No binding proposals yet.</p><?php endif;?>
<?php foreach($bindings as $b):?><div class="item"><strong>Binding #<?=(int)$b['id']?></strong> · <?=$h($b['status'])?> · Vendor #<?=(int)$b['vendor_id']?> <small>QR fingerprint <?=$h(substr($b['qr_fingerprint'],0,12))?>…</small><p>Proposed by Admin #<?=(int)$b['proposed_by']?>; Approved by <?=$b['approved_by']?'Admin #'.(int)$b['approved_by']:'none'?></p>
<?php if($b['status']==='pending'||$b['status']==='approved'):?><form method="post"><input type="hidden" name="csrf" value="<?=$h(csrfToken())?>"><input type="hidden" name="partner_id" value="<?=$partnerId?>"><input type="hidden" name="binding_id" value="<?=(int)$b['id']?>"><button name="action" value="<?=$b['status']==='pending'?'approve':'revoke'?>"><?=$b['status']==='pending'?'Approve with DIFFERENT Finance admin':'Revoke QR binding'?></button></form><?php endif;?></div><?php endforeach;?></section>
<section><h2>Order-specific personal QR review</h2><p class="hint">Separately required by the existing financial risk rules. A second Finance admin must approve the proposed change in Smart Pabili V3 before payment eligibility.</p><form method="post"><input type="hidden" name="csrf" value="<?=$h(csrfToken())?>"><input type="hidden" name="partner_id" value="<?=$partnerId?>"><input type="hidden" name="action" value="review_first_use">
<div class="row"><div><label>Assigned order ID <input type="number" min="1" name="order_id"></label></div><div><label>Approved V3 recipient ID <input type="number" min="1" name="recipient_id"></label></div></div>
<label>Review reason <textarea name="review_reason" minlength="10" maxlength="1000"></textarea></label><button>Propose one-order review</button></form></section>
<?php endif;?>
<script>
(() => {const chooser=document.getElementById('acct-choice');if(chooser)chooser.addEventListener('change',()=>{let pieces=chooser.value.split(':');document.getElementById('acct-source').value=pieces[0]||'';document.getElementById('acct-id').value=pieces[1]||''});
const file=document.getElementById('qr-photo'),out=document.getElementById('qr-string'),hint=document.getElementById('qr-help');if(file)file.addEventListener('change',async()=>{if(!file.files[0])return;try{if(!('BarcodeDetector' in window))throw Error('Your browser lacks built-in QR image decoding.');const scanner=new BarcodeDetector({formats:['qr_code']});const bitmap=await createImageBitmap(file.files[0]);const found=await scanner.detect(bitmap);bitmap.close();if(!found.length)throw Error('No QR detected in the image.');out.value=found[0].rawValue;hint.textContent='QR detected locally. Verify beneficiary with the seller before submitting.';}catch(e){hint.textContent=e.message+' You can paste the raw QR string manually.';}});})();
</script></main></body></html>
