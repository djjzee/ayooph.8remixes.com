<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_operator_portal.php';
opPortalHeaders();opPortalSessionStart();
$pdo=require dirname(__DIR__).'/config/database.php';
function opH(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$ready=opPortalReady($pdo);$error='';$op=$ready?opPortalCurrent($pdo):null;
if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
 opPortalVerifyCsrf();$action=$_POST['action']??'';
 try{
    if(!$ready)throw new RuntimeException('Operator Portal is not open yet.');
    if($action==='login'){
      $email=is_string($_POST['email']??null)?$_POST['email']:'';$code=is_string($_POST['code']??null)?$_POST['code']:'';$pass=is_string($_POST['password']??null)?$_POST['password']:'';
      $auth=opPortalAuthenticate($pdo,$email,$code,$pass);
      if(!$auth)throw new RuntimeException('Invalid login or temporarily limited. Contact AYOO if you need help.');
      session_regenerate_id(true);$_SESSION=['op_id'=>(int)$auth['id'],'op_version'=>(int)$auth['auth_version'],'op_started'=>time(),'op_seen'=>time(),'op_csrf'=>bin2hex(random_bytes(32))];
      header('Location: /operator/',true,303);exit;
    }
    if($action==='logout'){$_SESSION=[];session_destroy();setcookie(session_name(),'',time()-3600,'/operator/','',true,true);header('Location: /operator/',true,303);exit;}
    if(!$op)throw new RuntimeException('Please sign in again.');
    if($action==='password'){
      $new=is_string($_POST['new_password']??null)?$_POST['new_password']:'';$confirm=$_POST['confirm_password']??null;
      opPortalPassword($new);if($new!==$confirm)throw new RuntimeException('Passwords do not match.');
      $old=is_string($_POST['current_password']??null)?$_POST['current_password']:'';
      if(strlen($old)>72||!opPortalThrottle($pdo,'change:'.$op['id'],8))throw new RuntimeException('Unable to verify your current password.');
      $pdo->beginTransaction();$q=$pdo->prepare('SELECT password_hash,auth_version FROM ayoo_operator_portal_accounts WHERE operator_id=? AND enabled=1 FOR UPDATE');$q->execute([$op['id']]);$account=$q->fetch(PDO::FETCH_ASSOC);
      if(!$account||(int)$account['auth_version']!==(int)$_SESSION['op_version']||!password_verify($old,$account['password_hash'])||password_verify($new,$account['password_hash']))throw new RuntimeException('Current password is incorrect or new password must be different.');
      $pdo->prepare('UPDATE ayoo_operator_portal_accounts SET password_hash=?,must_change=0,auth_version=auth_version+1 WHERE operator_id=?')->execute([password_hash($new,PASSWORD_DEFAULT),$op['id']]);
      opPortalAudit($pdo,(int)$op['id'],null,'operator',(int)$op['id'],'password_changed');$pdo->commit();session_regenerate_id(true);$_SESSION['op_version']=(int)$account['auth_version']+1;
      header('Location: /operator/',true,303);exit;
    }
    if((int)$op['must_change']===1)throw new RuntimeException('Set your new password first.');
    if($action==='equipment'){
      $rid=filter_var($_POST['rider_id']??null,FILTER_VALIDATE_INT);$bags=filter_var($_POST['bags']??null,FILTER_VALIDATE_INT);$uniforms=filter_var($_POST['uniforms']??null,FILTER_VALIDATE_INT);
      if(!$rid||$bags===false||$uniforms===false)throw new RuntimeException('Invalid equipment values.');
      $pdo->beginTransaction();opPortalEquipment($pdo,(int)$op['id'],$rid,$bags,$uniforms);$pdo->commit();
      header('Location: /operator/?view=rider&rider='.$rid,true,303);exit;
    }
    throw new RuntimeException('Invalid action.');
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof RuntimeException&&!$e instanceof PDOException?$e->getMessage():'Unable to process the request. Please try again.';}
}
$op=$ready?opPortalCurrent($pdo):null;$csrf=opPortalCsrf();
if($op&&(int)$op['must_change']===0&&($_GET['view']??'')!=='account'){
 $operator=$op;$isAdmin=false;$actor=(int)$op['id'];$base='/operator/';require __DIR__.'/_dashboard.php';exit;
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AYOO Operator Portal</title><link rel="stylesheet" href="/operator/portal.css"></head><body><main class="login-shell"><div class="login-card"><a href="/partners/"><img class="brand-logo" src="/admin/assets/ayoo-logo-full.webp" alt="AYOO"></a><p class="eyebrow">FLEET PARTNERSHIP</p><h1>Operator Portal</h1><?php if($error):?><p class="error" role="alert"><?=opH($error)?></p><?php endif;?>
<?php if(!$ready):?><p>Portal setup is pending. Contact AYOO management.</p><?php elseif(!$op):?><p>Sign in with your approved operator account.</p><form method="post"><input type="hidden" name="csrf" value="<?=opH($csrf)?>"><label>Registered email<input type="email" name="email" autocomplete="username" maxlength="190" required></label><label>Operator code<input name="code" maxlength="20" placeholder="AYO123ABC" required></label><label>Password<input type="password" name="password" autocomplete="current-password" maxlength="72" required></label><button class="primary" name="action" value="login">Sign in</button></form><p class="muted">Forgot your password? Contact AYOO management for a reset. Your referral code alone cannot sign you in.</p><a href="/partners/operator.php">Apply as an operator</a>
<?php else:?><p><?=opH($op['display_name'])?> · <?=opH($op['city'])?></p><h2><?=(int)$op['must_change']===1?'Set your own password':'Change password'?></h2><form method="post"><input type="hidden" name="csrf" value="<?=opH($csrf)?>"><label>Current / temporary password<input type="password" name="current_password" autocomplete="current-password" required maxlength="72"></label><label>New password<input type="password" name="new_password" autocomplete="new-password" minlength="12" maxlength="72" required></label><label>Confirm new password<input type="password" name="confirm_password" autocomplete="new-password" minlength="12" maxlength="72" required></label><p class="muted">At least 12 characters, including a letter and a number.</p><button class="primary" name="action" value="password">Save password</button></form><?php if(!(int)$op['must_change']):?><a href="/operator/">Back to dashboard</a><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=opH($csrf)?>"><button name="action" value="logout">Sign out</button></form><?php endif;?></div></main></body></html>
