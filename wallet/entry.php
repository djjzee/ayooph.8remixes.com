<?php
declare(strict_types=1);
require_once __DIR__.'/_web.php';
require_once dirname(__DIR__).'/api/v1/_wallet.php';
$code=(string)($_GET['code']??'');
if(!preg_match('/^[a-f0-9]{64}$/D',$code)){header('Location: ./');exit;}
$pdo=ayooDb();$pdo->beginTransaction();
try{
 $st=$pdo->prepare('SELECT * FROM ayoo_wallet_handoffs WHERE token_hash=? AND expires_at>NOW() AND used_at IS NULL FOR UPDATE');$st->execute([hash('sha256',$code)]);$handoff=$st->fetch();if(!$handoff)throw new RuntimeException('This wallet link expired. Open AYOO Pay again from your account.');
 $st=$pdo->prepare("SELECT id FROM users WHERE id=? AND status='active' AND role IN ('customer','vendor','rider')");$st->execute([(int)$handoff['user_id']]);if(!$st->fetchColumn())throw new RuntimeException('Account access changed.');
 $token=ayooIssueToken($pdo,(int)$handoff['user_id']);
 $pdo->prepare('UPDATE ayoo_wallet_handoffs SET used_at=NOW() WHERE token_hash=?')->execute([hash('sha256',$code)]);$pdo->commit();
 session_regenerate_id(true);$_SESSION['wallet_token']=$token;$_SESSION['wallet_csrf']=bin2hex(random_bytes(24));header('Location: ./');
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$_SESSION['wallet_error']=$e->getMessage();header('Location: ./');}
