<?php
declare(strict_types=1);
/** AYOO Pabili Partner personal GCash QR binding, never a payment authorization. */
require_once __DIR__.'/_smart_pabili_qrph.php';
require_once dirname(__DIR__,2).'/pabili/partner/_settings.php';

/** A partner must actually be linked to the selected AYOO vendor branch. */
function ayooPersonalQrPartner(PDO $pdo,int $partnerId):array {
 if($partnerId<1)throw new RuntimeException('partner_id_required');
 $q=$pdo->prepare('SELECT a.status, b.vendor_id
  FROM ayoo_pp_accounts a
  JOIN ayoo_pp_catalog_links l ON l.partner_id=a.id
  JOIN ayoo_so_branches b ON b.branch_key COLLATE utf8mb4_bin=l.branch_key COLLATE utf8mb4_bin
  WHERE a.id=? LIMIT 1');
 $q->execute([$partnerId]);$r=$q->fetch(PDO::FETCH_ASSOC)?:[];
 if(($r['status']??'')!=='verified'||(int)($r['vendor_id']??0)<1)
  throw new RuntimeException('partner_store_not_verified_or_linked');
 return $r;
}
/** Latest account-holder review must still be approved, not revoked. */
function ayooPersonalQrAccount(PDO $pdo,int $partnerId,string $source,int $accountId):array {
 if(!in_array($source,['registration','additional'],true)
  ||($source==='registration'&&$accountId!==0)||($source==='additional'&&$accountId<1))
  throw new RuntimeException('personal_account_identifier_invalid');
 foreach(ppPersonalAccounts($pdo,$partnerId) as $r){
  if($r['source']===$source&&(int)$r['account_id']===$accountId){
   if(($r['status']??'')!=='approved'||(int)($r['review_id']??0)<1)
    throw new RuntimeException('personal_gcash_account_review_not_approved');
   return $r;
  }
 }
 throw new RuntimeException('personal_gcash_account_not_registered');
}
/** Called only inside a locked Admin finance transaction. No transfer occurs. */
function ayooPersonalQrPropose(PDO $pdo,int $admin,int $partnerId,string $source,int $accountId,string $qr,string $note):int {
 if(!$pdo->inTransaction())throw new LogicException('Finance transaction required.');
 if(!ayooSpV3Finance($pdo,$admin))throw new RuntimeException('finance_review_required');
 $note=trim($note);
 if(mb_strlen($note)<30||mb_strlen($note)>800)throw new RuntimeException('Provide a detailed independent account/QR verification note (30-800 chars).');
 $partner=ayooPersonalQrPartner($pdo,$partnerId);
 $account=ayooPersonalQrAccount($pdo,$partnerId,$source,$accountId);
 $decoded=ayooSpV3Qr($qr);
 if(empty($decoded['personal_p2p_candidate'])||!empty($decoded['merchant_p2m_candidate']))
  throw new RuntimeException('personal_gcash_qrph_p2p_required');
 // Display name is untrusted. Do not match seller by name embedded in QR.
 $q=$pdo->prepare('INSERT INTO ayoo_pp_personal_qr_bindings
  (partner_id,vendor_id,account_source,account_id,original_review_id,identity_hash,qr_fingerprint,verification_note,proposed_by)
  VALUES(?,?,?,?,?,?,?,?,?)');
 try{$q->execute([$partnerId,(int)$partner['vendor_id'],$source,$accountId,(int)$account['review_id'],ppPersonalIdentity($account),$decoded['fingerprint'],$note,$admin]);}
 catch(PDOException $e){if((string)$e->getCode()==='23000')throw new RuntimeException('qr_already_has_binding_or_previous_revocation');throw $e;}
 return (int)$pdo->lastInsertId();
}
/** A different authorized Finance admin approves the binding and V3 recipient. */
function ayooPersonalQrApprove(PDO $pdo,int $admin,int $bindingId):void {
 if(!$pdo->inTransaction())throw new LogicException('Finance transaction required.');
 if(!ayooSpV3Finance($pdo,$admin))throw new RuntimeException('finance_review_required');
 $q=$pdo->prepare('SELECT * FROM ayoo_pp_personal_qr_bindings WHERE id=? FOR UPDATE');
 $q->execute([$bindingId]);$b=$q->fetch(PDO::FETCH_ASSOC)?:null;
 if(!$b||$b['status']!=='pending'||(int)$b['proposed_by']===$admin)
  throw new RuntimeException('independent_binding_approval_required');
 $partner=ayooPersonalQrPartner($pdo,(int)$b['partner_id']);
 $account=ayooPersonalQrAccount($pdo,(int)$b['partner_id'],(string)$b['account_source'],(int)$b['account_id']);
 if((int)$partner['vendor_id']!==(int)$b['vendor_id']
  ||(int)$account['review_id']!==(int)$b['original_review_id']
  ||!hash_equals((string)$b['identity_hash'],ppPersonalIdentity($account)))
  throw new RuntimeException('seller_account_or_branch_changed_since_proposal');
 $q=$pdo->prepare('SELECT id,status,kind FROM ayoo_sp_v3_recipients WHERE vendor_id=? AND fingerprint=? FOR UPDATE');
 $q->execute([(int)$b['vendor_id'],$b['qr_fingerprint']]);$recipient=$q->fetch(PDO::FETCH_ASSOC)?:null;
 if($recipient)throw new RuntimeException('recipient_already_exists_manual_finance_resolution_required');
 $q=$pdo->prepare('SELECT id FROM ayoo_sp_v3_recipients WHERE vendor_id=? AND kind=? AND status=? FOR UPDATE');
 $q->execute([(int)$b['vendor_id'],'personal_gcash','approved']);
 if($q->fetchColumn())throw new RuntimeException('existing_personal_recipient_must_be_reviewed_before_rotation');
 $label=trim((string)$account['holder_name']);
 $pdo->prepare("INSERT INTO ayoo_sp_v3_recipients
  (vendor_id,kind,fingerprint,label,association_evidence,ownership_evidence,status,proposed_by,approved_by,verified_at_utc)
  VALUES(?,'personal_gcash',?,?,?,?, 'approved',?,?,UTC_TIMESTAMP(6))")
  ->execute([(int)$b['vendor_id'],$b['qr_fingerprint'],mb_substr($label,0,180),
      'Verified seller partner #'.(int)$b['partner_id'].' linked to vendor #'.(int)$b['vendor_id'].' (QR binding #'.$bindingId.')',
      'Original account ownership review #'.(int)$b['original_review_id'].'; separate QR/account verification note held in binding #'.$bindingId,
      (int)$b['proposed_by'],$admin]);
 $pdo->prepare("UPDATE ayoo_pp_personal_qr_bindings
  SET status='approved',approved_by=?,approved_at_utc=UTC_TIMESTAMP(6) WHERE id=? AND status='pending'")
  ->execute([$admin,$bindingId]);
}
/** READ-ONLY runtime match. Revocation of the original identity review fails closed. */
function ayooPersonalQrApproved(PDO $pdo,int $vendorId,string $fingerprint):bool {
 if($vendorId<1||!preg_match('/^[a-f0-9]{64}$/D',$fingerprint))return false;
 try{
  $q=$pdo->prepare("SELECT b.* FROM ayoo_pp_personal_qr_bindings b
   JOIN ayoo_sp_v3_recipients r ON r.vendor_id=b.vendor_id
       AND r.fingerprint COLLATE utf8mb4_bin = b.qr_fingerprint COLLATE utf8mb4_bin AND r.kind='personal_gcash'
       AND r.status='approved' AND r.approved_by IS NOT NULL
   WHERE b.vendor_id=? AND b.qr_fingerprint=? AND b.status='approved'
       AND b.approved_by IS NOT NULL AND b.approved_by<>b.proposed_by LIMIT 1");
  $q->execute([$vendorId,$fingerprint]);$b=$q->fetch(PDO::FETCH_ASSOC);
  if(!$b)return false;
  $partner=ayooPersonalQrPartner($pdo,(int)$b['partner_id']);
  if((int)$partner['vendor_id']!==$vendorId)return false;
  $account=ayooPersonalQrAccount($pdo,(int)$b['partner_id'],(string)$b['account_source'],(int)$b['account_id']);
  return (int)$account['review_id']===(int)$b['original_review_id']
   &&hash_equals((string)$b['identity_hash'],ppPersonalIdentity($account));
 }catch(Throwable $e){return false;}
}
/** Immediately freeze the QR on revocation, even if live sends are enabled. */
function ayooPersonalQrRevoke(PDO $pdo,int $admin,int $bindingId):void {
 if(!$pdo->inTransaction()||!ayooSpV3Finance($pdo,$admin))throw new RuntimeException('finance_review_required');
 $q=$pdo->prepare('SELECT * FROM ayoo_pp_personal_qr_bindings WHERE id=? FOR UPDATE');$q->execute([$bindingId]);$b=$q->fetch(PDO::FETCH_ASSOC)?:null;
 if(!$b||$b['status']!=='approved')throw new RuntimeException('qr_binding_not_approved');
 $pdo->prepare("UPDATE ayoo_pp_personal_qr_bindings SET status='revoked' WHERE id=?")->execute([$bindingId]);
 $pdo->prepare("UPDATE ayoo_sp_v3_recipients SET status='revoked' WHERE vendor_id=? AND fingerprint=? AND kind='personal_gcash'")->execute([(int)$b['vendor_id'],$b['qr_fingerprint']]);
}
