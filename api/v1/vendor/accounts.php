<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_bootstrap.php';
require_once dirname(__DIR__,3).'/vendor/_accounts.php';

$pdo=ayooDb();
$user=ayooAuthUser($pdo);
if (($user['role']??'')!=='vendor') ayooJson(['success'=>false,'message'=>'Vendor account required.'],403);
$account=vendorAccount($pdo,(int)$user['id']);
if (!$account || $account['status']!=='active') ayooJson(['success'=>false,'message'=>'Vendor account is unavailable.'],403);
$account['token_id']=$user['token_id'];
$input=($_SERVER['REQUEST_METHOD']??'')==='POST' ? ayooInput() : $_GET;
$action=(string)($input['action']??'profile');
if (($_SERVER['REQUEST_METHOD']??'')!=='POST' && !in_array($action,['profile','list'],true)) ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
if ((int)$account['must_change_password']===1 && !in_array($action,['profile','change_password'],true)) ayooJson(['success'=>false,'message'=>'Change your temporary password first.'],403);
try {
    $result=vendorAccountAction($pdo,$account,$action,$input);
    ayooJson(['success'=>true,'data'=>$result,'message'=>$result['message']??'OK']);
} catch (DomainException $e) {
    ayooJson(['success'=>false,'message'=>$e->getMessage()],422);
} catch (Throwable $e) {
    error_log('Vendor account action failed: '.$e->getMessage());
    ayooJson(['success'=>false,'message'=>'Unable to update account.'],500);
}
