<?php
declare(strict_types=1);
require_once __DIR__.'/_stage2.php';
require_once __DIR__.'/_private_contacts.php';
require_once dirname(__DIR__).'/api/v1/_operator_portal.php';
$admin=requireAdmin();
if(!in_array($admin['admin_level']??'',['master','ceo'],true)){http_response_code(403);exit('Operator portal access is restricted to AYOO management.');}
opPortalHeaders();$pdo=adminDb();$ready=opPortalReady($pdo);$actor=(int)$admin['id'];$oid=max(0,(int)($_GET['operator']??0));$error='';
$operator=$ready&&$oid?opPortalOperator($pdo,$oid):null;
if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
 verifyCsrf();
 try{
  $action=$_POST['action']??'';
  if($action==='install'){opPortalInstall($pdo);adminAudit($pdo,$actor,'operator.portal_schema_installed','system_settings',null,[]);flash('success','Operator Portal tables installed.');header('Location: operator_portal.php',true,303);exit;}
  if(!$ready||!$operator||$operator['status']!=='active')throw new RuntimeException('Select an active approved operator.');
  $pdo->beginTransaction();
  $q=$pdo->prepare("SELECT id FROM ayoo_operators WHERE id=? AND status='active' FOR UPDATE");$q->execute([$oid]);if(!$q->fetchColumn())throw new RuntimeException('Operator is no longer active.');
  if($action==='provision'){
    $password=is_string($_POST['temporary_password']??null)?$_POST['temporary_password']:'';
    opPortalPassword($password);
    if(($_POST['confirm']??'')!=='1')throw new RuntimeException('Confirm temporary password reset and secure delivery.');
    $pdo->prepare('INSERT INTO ayoo_operator_portal_accounts(operator_id,password_hash,enabled,must_change) VALUES(?,?,1,1) ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash),enabled=1,must_change=1,auth_version=auth_version+1')->execute([$oid,password_hash($password,PASSWORD_DEFAULT)]);
    $pdo->prepare('DELETE FROM ayoo_operator_login_throttle WHERE bucket=?')->execute([hash('sha256','account:'.strtolower(trim($operator['email'])).'|'.strtoupper(trim($operator['referral_code'])))]);
    opPortalAudit($pdo,$oid,null,'admin',$actor,'account_provisioned');flash('success','Portal access enabled. Share the temporary password privately. The operator must change it on first login.');
  }elseif($action==='disable'){
    $pdo->prepare('UPDATE ayoo_operator_portal_accounts SET enabled=0,auth_version=auth_version+1 WHERE operator_id=?')->execute([$oid]);opPortalAudit($pdo,$oid,null,'admin',$actor,'account_disabled');flash('success','Portal login disabled. Rider affiliation and referral code are unchanged.');
  }elseif(in_array($action,['contact_grant','contact_revoke','documents_grant','documents_revoke'],true)){
    $rid=filter_var($_POST['rider_id']??null,FILTER_VALIDATE_INT);if(!$rid||!opPortalRider($pdo,$oid,$rid))throw new RuntimeException('Rider not found in this fleet.');
    $documents=str_starts_with($action,'documents_');$grant=str_ends_with($action,'_grant')?1:0;$note=ayooOperatorText($_POST,'grant_note',500,(bool)$grant);
    if($grant&&($_POST['authorization']??'')!=='1')throw new RuntimeException('Confirm documented rider permission or other approved legal basis.');
    $flag=$documents?'documents_granted':'contact_granted';$noteColumn=$documents?'documents_grant_note':'grant_note';
    $pdo->prepare("INSERT INTO ayoo_operator_portal_riders(operator_id,rider_id,$flag,$noteColumn) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE $flag=VALUES($flag),$noteColumn=VALUES($noteColumn)")->execute([$oid,$rid,$grant,$note]);
    opPortalAudit($pdo,$oid,$rid,'admin',$actor,$action);adminAudit($pdo,$actor,'operator.'.$action,'rider',$rid,['operator_id'=>$oid,'basis'=>$note]);flash('success','Rider contact permission updated.');
  }else throw new RuntimeException('Unknown action.');
  $pdo->commit();header('Location: operator_portal.php?operator='.$oid.'&manage=1'.(isset($rid)?'&rider='.$rid:''),true,303);exit;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof RuntimeException&&!$e instanceof PDOException?$e->getMessage():'Unable to update portal access.';}
}
$csrf=csrfToken();$flash=takeFlash();
if($ready&&$operator&&($_GET['manage']??'')!=='1'&&$error===''){
 $isAdmin=true;$base='/admin/operator_portal.php?operator='.$oid;
 if(($_GET['contact']??'')==='1'){if(!adminHasPermission('riders.view',$admin)){http_response_code(403);exit('Rider access required.');}adminContactAccess($pdo,$admin,'operator_portal_contact',(int)($_GET['rider']??0));}
 opPortalAudit($pdo,$oid,null,'admin',$actor,'dashboard_view');
 require dirname(__DIR__).'/operator/_dashboard.php';exit;
}
if($oid&&$ready&&!$operator){http_response_code(404);exit('Operator not found.');}
$all=$ready?opPortalRows($pdo,"SELECT o.id,o.display_name,o.city,o.referral_code,o.status,p.enabled FROM ayoo_operators o LEFT JOIN ayoo_operator_portal_accounts p ON p.operator_id=o.id ORDER BY o.city,o.display_name"):[];
$rid=max(0,(int)($_GET['rider']??0));$rider=$ready&&$operator&&$rid?opPortalRider($pdo,$oid,$rid):null;
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Operator Portal Management · AYOO Admin</title><link rel="stylesheet" href="/operator/portal.css"></head><body><main class="manage"><a href="operators.php">← Operators Management</a><h1>Operator Portal Management</h1><p class="muted">AYOO management only · separate accounts · read-only dashboard preview</p><?php if($error):?><p class="error"><?=e($error)?></p><?php endif;?><?php if($flash):?><p class="notice"><?=e($flash['message'])?></p><?php endif;?>
<?php if(!$ready):?><section class="panel"><h2>One-time portal setup</h2><p>Creates six new portal tables only. No existing users, orders, settlements or payment records are altered.</p><form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><button class="primary" name="action" value="install">Install Operator Portal Tables</button></form></section>
<?php elseif(!$operator):?><section class="panel"><h2>Approved operators</h2><div class="table-wrap"><table><thead><tr><th>Name</th><th>City</th><th>Code</th><th>Portal login</th><th>Actions</th></tr></thead><tbody><?php foreach($all as $o):?><tr><td><?=e($o['display_name'])?></td><td><?=e($o['city'])?></td><td><?=e($o['referral_code'])?></td><td><?=$o['enabled']===null?'Not provisioned':((int)$o['enabled']?'Enabled':'Disabled')?></td><td><a href="operator_portal.php?operator=<?=$o['id']?>">View Dashboard</a> · <a href="operator_portal.php?operator=<?=$o['id']?>&amp;manage=1">Manage Login</a></td></tr><?php endforeach;?></tbody></table></div></section>
<?php else:?><section class="panel"><h2><?=e($operator['display_name'])?></h2><p><?=e($operator['city'])?> · <?=e($operator['referral_code'])?></p><p>Login email: <?=e($operator['email'])?></p><p>Portal login: <?=$operator['enabled']===null?'Not provisioned':((int)$operator['enabled']?'Enabled':'Disabled')?></p><a class="button" href="operator_portal.php?operator=<?=$oid?>">View Operator Dashboard</a><a class="button" href="operator_portal.php">All operators</a></section>
<?php if($operator['status']==='active'):?><section class="panel"><h3>Activate or reset operator login</h3><form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><label>Temporary password<input type="password" name="temporary_password" minlength="12" maxlength="72" autocomplete="new-password" required></label><p>At least 12 characters, including a letter and a number. Send it privately to the approved operator; password change is required on first login. Resetting invalidates existing operator sessions.</p><label class="check"><input type="checkbox" name="confirm" value="1" required> Confirm enabling or resetting this operator's login.</label><button class="primary" name="action" value="provision">Activate / Reset Login</button></form><?php if((int)$operator['enabled']===1):?><form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><button name="action" value="disable">Disable Portal Login</button></form><?php endif;?></section>
<?php if($rider):?><section class="panel"><h3>Contact authorization · <?=e($rider['name'])?></h3><p>Current permission: <?=$rider['contact_granted']?'Granted':'Restricted'?>. This applies to the rider's phone, email and registered address only. OR/CR images require separate authorization below. Driver’s licenses, ID images, and selfies remain admin-only.</p><form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="rider_id" value="<?=$rid?>"><label>Documented authorization reference / purpose<textarea name="grant_note" maxlength="500"></textarea></label><label class="check"><input type="checkbox" name="authorization" value="1"> I have verified and documented authorization to share these necessary contact details with this operator.</label><button class="primary" name="action" value="contact_grant">Grant Contact Access</button><button name="action" value="contact_revoke">Revoke Contact Access</button></form><h3>Motorcycle OR/CR access</h3><p>Current permission: <?=$rider['documents_granted']?'Granted':'Restricted'?>. Only approved motorcycle riders’ OR and CR images are eligible. Each view is logged.</p><form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="rider_id" value="<?=$rid?>"><label>Documented OR/CR authorization and purpose<textarea name="grant_note" maxlength="500"></textarea></label><label class="check"><input type="checkbox" name="authorization" value="1"> I have verified documented authorization to share the required OR/CR images.</label><button class="primary" name="action" value="documents_grant">Grant OR/CR Access</button><button name="action" value="documents_revoke">Revoke OR/CR Access</button></form></section><?php endif;?><?php endif;?><?php endif;?></main></body></html>
