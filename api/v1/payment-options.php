<?php
declare(strict_types=1);
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_service_policy.php';
header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();
// Guests may inspect payment options; a valid customer session is required to unlock COD.
$userId=null;
if (ayooBearerToken()!==null) {
    $user=ayooAuthUser($pdo);
    if (($user['role']??'')==='customer') $userId=(int)$user['id'];
}
ayooJson(['success'=>true,'data'=>ayooCustomerPaymentPolicy($pdo,ayooInput(),$userId)]);
