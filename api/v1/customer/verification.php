<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_bootstrap.php';
require_once dirname(__DIR__) . '/_service_policy.php';
header('Cache-Control: no-store');
$pdo=ayooDb();
$user=ayooAuthUser($pdo);
if (($user['role']??'')!=='customer') ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
if (($_SERVER['REQUEST_METHOD']??'')==='GET') {
    $status=ayooCustomerIdentityStatus($pdo,(int)$user['id']);
    ayooJson(['success'=>true,'data'=>['status'=>$status,'verified'=>$status==='approved']]);
}
// Obsolete API accepted two ID images and could bypass the current selfie/Admin review workflow.
// It must never create auto-approved records. New website uses customer/identity.php.
ayooJson(['success'=>false,'message'=>'The old two-photo verification form is no longer supported. Open Account > COD Verification and submit ID Front, ID Back and Selfie with ID.','data'=>['verification_url'=>'/customer/account.php#cod-verification']],410);
