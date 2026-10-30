<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_bootstrap.php';
// Replace the JSON API CSP with a browser-page policy. Wallet pages serve
// local CSS/JS and data-URL branding, while remaining same-origin only.
header_remove('Content-Security-Policy');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self'; form-action 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'none'");
header('Content-Type: text/html; charset=utf-8');
session_name('ayoo_wallet_'.ayooEnvironmentMode());
session_start(['cookie_httponly'=>true,'cookie_secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','cookie_samesite'=>'Lax','use_strict_mode'=>true]);
header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');
if(empty($_SESSION['wallet_csrf']))$_SESSION['wallet_csrf']=bin2hex(random_bytes(24));
function walletH(string $s): string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function walletWebUser(): ?array
{
 if(empty($_SESSION['wallet_token']))return null;
 $st=ayooDb()->prepare("SELECT u.id,u.name,u.role FROM api_tokens t JOIN users u ON u.id=t.user_id WHERE t.token_hash=? AND t.expires_at>NOW() AND u.status='active' AND u.role IN ('customer','vendor','rider')");$st->execute([hash('sha256',(string)$_SESSION['wallet_token'])]);$u=$st->fetch();return $u?:null;
}
