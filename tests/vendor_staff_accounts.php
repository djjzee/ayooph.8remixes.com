<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require_once dirname(__DIR__).'/vendor/_accounts.php';
$config=require dirname(__DIR__).'/config/config.php';
require_once dirname(__DIR__).'/config/environment.php';
$pdo=ayooEnvironmentPdo($config['db']);
$ownerId=(int)$pdo->query('SELECT user_id FROM vendors LIMIT 1')->fetchColumn();
if (!$ownerId) throw new RuntimeException('No test vendor found.');
$ceo=vendorAccount($pdo,$ownerId);
if (!$ceo || $ceo['account_role']!=='ceo') throw new RuntimeException('Existing vendor must be CEO.');
$ids=[]; $suffix=bin2hex(random_bytes(4)); $phoneSuffix=(string)random_int(10000000,99999999);
try {
    $manager=vendorAccountAction($pdo,$ceo,'create',['role'=>'manager','first_name'=>'Test','last_name'=>'Manager','email'=>"manager-$suffix@example.invalid",'phone'=>"0999$phoneSuffix",'password'=>'TempPassword123!']);
    $ids[]=(int)$manager['user_id'];
    $managerAccount=vendorAccount($pdo,$ids[0]);
    if ($managerAccount['account_role']!=='manager' || !(bool)$managerAccount['must_change_password']) throw new RuntimeException('Manager role or first-login state failed.');
    try { vendorAccountAction($pdo,$managerAccount,'create',['role'=>'manager']); throw new RuntimeException('Manager created another manager.'); }
    catch (DomainException $e) {}
    vendorAccountAction($pdo,$managerAccount,'change_password',['current_password'=>'TempPassword123!','new_password'=>'ManagerOwnPass456!']);
    $managerAccount=vendorAccount($pdo,$ids[0]);
    $moderator=vendorAccountAction($pdo,$managerAccount,'create',['role'=>'moderator','first_name'=>'Test','last_name'=>'Moderator','email'=>"moderator-$suffix@example.invalid",'phone'=>"0888$phoneSuffix",'password'=>'TempPassword123!']);
    $ids[]=(int)$moderator['user_id'];
    try { vendorAccountAction($pdo,$managerAccount,'reset_password',['user_id'=>$ids[1],'password'=>'AnotherTemp123!']); throw new RuntimeException('Manager reset password.'); }
    catch (DomainException $e) {}
    vendorAccountAction($pdo,$ceo,'reset_password',['user_id'=>$ids[1],'password'=>'AnotherTemp123!']);
    $moderatorAccount=vendorAccount($pdo,$ids[1]);
    if (!password_verify('AnotherTemp123!',$moderatorAccount['password_hash']) || !(bool)$moderatorAccount['must_change_password']) throw new RuntimeException('CEO reset failed.');
    vendorAccountAction($pdo,$moderatorAccount,'change_password',['current_password'=>'AnotherTemp123!','new_password'=>'MyPrivatePass456!']);
    $moderatorAccount=vendorAccount($pdo,$ids[1]);
    if (!password_verify('MyPrivatePass456!',$moderatorAccount['password_hash']) || (bool)$moderatorAccount['must_change_password']) throw new RuntimeException('First-login password change failed.');
    echo "vendor staff account flow passed\n";
} finally {
    foreach (array_reverse($ids) as $id) $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
}
