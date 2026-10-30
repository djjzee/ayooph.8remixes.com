<?php
declare(strict_types=1);
/** Read-only identity policy shared by online activation and dispatch. */
function ayooRiderIdentityState(PDO $pdo,int $riderId): array
{
    $profile=$pdo->prepare('SELECT enrolled_at FROM rider_face_profiles WHERE rider_id=? AND template_version=3 LIMIT 1');$profile->execute([$riderId]);
    $enrolled=$profile->fetchColumn();
    $daily=$pdo->prepare("SELECT verified_at FROM rider_daily_identity_checks WHERE rider_id=? AND verified_date=DATE(CONVERT_TZ(UTC_TIMESTAMP(),'+00:00','+08:00')) LIMIT 1");$daily->execute([$riderId]);
    $verified=$daily->fetchColumn();
    $enabled=ayooRiderIdentityEnabled($pdo);
    return ['enabled'=>$enabled,'required'=>$enabled,'enrolled'=>$enrolled!==false,'enrolled_at'=>$enrolled!==false?(string)$enrolled:null,'verified_today'=>$enabled?($verified!==false):true,'verified_at'=>$verified!==false?(string)$verified:null];
}

function ayooRiderIdentityEnabled(PDO $pdo): bool
{
    try{
        $stmt=$pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key='rider_face_recognition_enabled' LIMIT 1");
        $stmt->execute();
        $value=$stmt->fetchColumn();
        return $value===false||!in_array(strtolower(trim((string)$value)),['0','false','off','disabled'],true);
    }catch(Throwable $ignored){
        return true;
    }
}

