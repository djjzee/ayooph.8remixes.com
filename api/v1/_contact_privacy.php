<?php
declare(strict_types=1);
/** Defense at the API serialization boundary; counterpart contacts never reach non-admin clients. */
function ayooPrivateContactPayload(array $value, bool $ownProfile = false): array {
    foreach($value as $key=>$item) {
        if(is_string($key) && preg_match('/(?:^|_)(?:phone|mobile|contact_number)(?:$|_)/i',$key)) {
            if(!$ownProfile || $key!=='phone') unset($value[$key]);
        } elseif(is_array($item)) $value[$key]=ayooPrivateContactPayload($item,$ownProfile && in_array((string)$key,['user','rider','customer','vendor','data'],true));
    }
    return $value;
}
function ayooSerializePrivateContacts(array $payload): array {
    $route=str_replace('\\','/',(string)($_SERVER['SCRIPT_FILENAME']??''));
    // These endpoints return the authenticated owner's profile. Other nested booking data is scrubbed.
    $own=(bool)preg_match('#/api/v1/(?:auth/(?:login|register|google/(?:exchange|android))|browser/(?:register|session)|rider/auth/(?:login|register)|vendor/auth/(?:login|register)|customer/(?:profile|dashboard)|profile/photo|me|rider/(?:dashboard|profile))\.php$#',$route);
    return ayooPrivateContactPayload($payload,$own);
}
