<?php
declare(strict_types=1);
function adminContactAccess(PDO $db,array $actor,string $context,?int $target=null): void {
    if(!adminRbacReady($db) || !adminHasPermission('contacts.private.view',$actor)) {
        http_response_code(403);exit('Private contact access is restricted.');
    }
    // Do not log contact values. An audit failure must deny disclosure.
    try{$db->prepare('INSERT INTO ayoo_private_contact_audit(admin_id,target_id,context,created_at) VALUES(?,?,?,UTC_TIMESTAMP())')->execute([$actor['id'],$target,substr($context,0,190)]);}
    catch(Throwable $e){http_response_code(503);exit('Contact access audit is unavailable. Apply the calling migration.');}
}
