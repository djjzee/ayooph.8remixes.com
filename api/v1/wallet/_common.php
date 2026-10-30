<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_bootstrap.php';
require_once dirname(__DIR__) . '/_wallet_paymongo.php';
function ayooWalletUser(): array
{
    $pdo=ayooDb();$u=ayooAuthUser($pdo);
    if(!in_array($u['role'],['customer','vendor','rider'],true))ayooJson(['success'=>false,'message'=>'An AYOO Customer, Vendor or Rider account is required.'],403);
    ayooWalletAssertReady($pdo);return $u;
}
function ayooWalletRequestKey(array $in): string
{
    $key=(string)($in['request_key']??'');if(!preg_match('/^[A-Za-z0-9_-]{16,100}$/D',$key))throw new RuntimeException('A unique wallet request key is required.');return $key;
}
function ayooWalletPublicUrl(): string
{
    $configured=ayooEnv('AYOO_PUBLIC_URL');if($configured!=='')return rtrim($configured,'/');
    $path=(string)($_SERVER['SCRIPT_NAME']??'');
    foreach(['/api/v1/','/wallet/','/rider/','/vendor/','/admin/'] as $part){$pos=strpos($path,$part);if($pos!==false){$base=substr($path,0,$pos);break;}}
    $host=(string)($_SERVER['HTTP_HOST']??'');
    if($host!=='')return (!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'?'https://':'http://').$host.($base??'');
    return ayooPaymongoAppUrl();
}
function ayooWalletHandoff(PDO $pdo,int $userId): string
{
    ayooWalletAssertReady($pdo);$token=bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO ayoo_wallet_handoffs(token_hash,user_id,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 60 SECOND))')->execute([hash('sha256',$token),$userId]);
    return ayooWalletPublicUrl().'/wallet/entry.php?code='.rawurlencode($token);
}
