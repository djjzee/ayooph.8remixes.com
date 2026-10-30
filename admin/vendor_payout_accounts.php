<?php
declare(strict_types=1);
require_once __DIR__.'/_stage2.php';
require_once dirname(__DIR__).'/api/v1/_wallet_paymongo.php';

// The payment provider helper loads the JSON API bootstrap; restore HTML response
// semantics before this administration page renders its document.
header('Content-Type: text/html; charset=utf-8');
header_remove('Content-Security-Policy');

$admin=requireAdminPermission('finance.manage');$pdo=adminDb();$message='';$error='';
if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
 verifyCsrf();try{
  $id=(int)($_POST['account_id']??0);$decision=(string)($_POST['decision']??'');$reason=trim((string)($_POST['reason']??''));
  $pdo->beginTransaction();$q=$pdo->prepare('SELECT * FROM ayoo_vendor_payout_accounts WHERE id=? FOR UPDATE');$q->execute([$id]);$a=$q->fetch(PDO::FETCH_ASSOC);if(!$a)throw new RuntimeException('Payout account not found.');
  if($decision==='verify'){
   $valid=false;foreach(ayooWalletInstitutions((string)$a['provider']) as $row)if(hash_equals((string)$row['code'],(string)$a['institution_code'])){$valid=true;break;}if(!$valid)throw new RuntimeException('Institution is not active in payment provider.');
   $pdo->prepare("UPDATE ayoo_vendor_payout_accounts SET status='verified',verified_by=?,verified_at_utc=UTC_TIMESTAMP(6),rejection_reason=NULL WHERE id=?")->execute([(int)$admin['id'],$id]);$message='Vendor payout account verified.';
  }elseif($decision==='reject'){
   if(strlen($reason)<8)throw new RuntimeException('Enter a clear rejection reason.');$pdo->prepare("UPDATE ayoo_vendor_payout_accounts SET status='rejected',verified_by=?,verified_at_utc=UTC_TIMESTAMP(6),rejection_reason=? WHERE id=?")->execute([(int)$admin['id'],mb_substr($reason,0,500),$id]);$message='Vendor payout account rejected.';
  }else throw new RuntimeException('Invalid decision.');
  adminAudit($pdo,(int)$admin['id'],'vendor.payout_account.'.$decision,'vendor_payout_account',$id,['vendor_id'=>(int)$a['vendor_id'],'institution_code'=>$a['institution_code'],'account_last4'=>substr((string)$a['account_number'],-4)]);$pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e->getMessage();}
}
$rows=$pdo->query("SELECT a.*,v.business_name,u.email FROM ayoo_vendor_payout_accounts a JOIN vendors v ON v.id=a.vendor_id JOIN users u ON u.id=v.user_id ORDER BY FIELD(a.status,'pending_verification','rejected','verified','disabled'),a.updated_at_utc DESC")->fetchAll(PDO::FETCH_ASSOC);
function payoutBadge(string $s):string{return $s==='verified'?'success':($s==='rejected'?'danger':'warning');}
?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Vendor payout accounts · AYOO</title><link rel="stylesheet" href="assets/admin.css?v=9"></head><body><main class="main" style="max-width:1200px;margin:auto;padding:28px"><div class="panel-head"><div><span class="eyebrow">FINANCE CONTROL</span><h1>Vendor payout accounts</h1><p>Verify the legal account owner before enabling automatic payouts.</p></div><a class="btn ghost" href="wallet.php">Back to AYOO Pay</a></div><?php if($message):?><p class="notice"><?=e($message)?></p><?php endif;?><?php if($error):?><p class="notice danger"><?=e($error)?></p><?php endif;?><section class="panel table-panel"><div class="table-wrap"><table><thead><tr><th>Vendor</th><th>Destination</th><th>Status</th><th>Action</th></tr></thead><tbody><?php foreach($rows as $a):?><tr><td><b><?=e($a['business_name'])?></b><small><?=e($a['email'])?></small></td><td><?=e($a['institution_name'].' · '.$a['provider'])?><small><?=e($a['account_name'])?> · ••••<?=e(substr((string)$a['account_number'],-4))?></small></td><td><span class="badge <?=e(payoutBadge((string)$a['status']))?>"><?=e($a['status'])?></span><small><?=e((string)$a['rejection_reason'])?></small></td><td><?php if($a['status']==='pending_verification'):?><form method="post" class="inline-form"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="account_id" value="<?=(int)$a['id']?>"><button class="btn primary" name="decision" value="verify">Verify</button><input name="reason" placeholder="Reason if rejecting"><button class="btn ghost" name="decision" value="reject">Reject</button></form><?php else:?>—<?php endif;?></td></tr><?php endforeach;?></tbody></table></div></section></main></body></html>
