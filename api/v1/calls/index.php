<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_bootstrap.php';
require_once __DIR__.'/_calls.php';
header('Cache-Control: no-store');
$db=ayooDb();
try {
    $actor=ayooAuthUser($db); // Token role is always read from users, never from client input.
    if($actor['role']==='admin') callFail('Use the authorized Command Center session.');
    $in=$_SERVER['REQUEST_METHOD']==='POST'?ayooInput():$_GET;
    $out=callAction($db,$actor,$in,$_SERVER['REQUEST_METHOD']);
    if(($in['action']??'')==='create') {try{$out['push_accepted']=callPush($db,$out['call']['id']);}catch(Throwable $e){$out['push_accepted']=false;}}
    ayooJson(['success'=>true]+$out);
} catch(Throwable $e) {
    if($db->inTransaction())$db->rollBack();
    ayooJson(['success'=>false,'message'=>$e instanceof DomainException?$e->getMessage():'Calling is temporarily unavailable. Check server setup.'],$e instanceof DomainException?max(400,min(599,$e->getCode())):503);
}
