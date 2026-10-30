<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_bootstrap.php';

function ayooRiderIdentityKey(): string
{
    $secret=trim(ayooEnv('AYOO_BIOMETRIC_KEY'));
    if(strlen($secret)<32){
        $keyPath=dirname(__DIR__,3).'/storage/runtime/rider-biometric.key';
        $stored=is_file($keyPath)&&is_readable($keyPath)?trim((string)@file_get_contents($keyPath)):'';
        if(preg_match('/^[a-f0-9]{64}$/D',$stored)){
            $secret=$stored;
        }else{
            $directory=dirname($keyPath);
            if(!is_dir($directory)&&!@mkdir($directory,0750,true)&&!is_dir($directory)){
                throw new RuntimeException('Unable to prepare secure rider identity storage. Check storage/runtime folder permissions.');
            }
            $generated=bin2hex(random_bytes(32));
            $handle=@fopen($keyPath,'x');
            if(is_resource($handle)){
                try{
                    if(!flock($handle,LOCK_EX)||fwrite($handle,$generated."\n")===false)throw new RuntimeException('Unable to save the secure rider identity key.');
                    fflush($handle);
                    $secret=$generated;
                }finally{
                    @flock($handle,LOCK_UN);
                    fclose($handle);
                    @chmod($keyPath,0600);
                }
            }else{
                clearstatcache(true,$keyPath);
                $stored=is_file($keyPath)&&is_readable($keyPath)?trim((string)@file_get_contents($keyPath)):'';
                if(preg_match('/^[a-f0-9]{64}$/D',$stored))$secret=$stored;
            }
        }
    }
    if(strlen($secret)<32)throw new RuntimeException('Unable to create the secure rider identity key. Check storage/runtime write permission.');
    return hash('sha256',$secret,true);
}

function ayooRiderIdentityEncrypt(array $template): string
{
    $iv=random_bytes(12);$tag='';
    $plain=json_encode($template,JSON_THROW_ON_ERROR);
    $cipher=openssl_encrypt($plain,'aes-256-gcm',ayooRiderIdentityKey(),OPENSSL_RAW_DATA,$iv,$tag,'AYOO-RIDER-FACE-V1');
    if($cipher===false)throw new RuntimeException('Unable to protect the rider face template.');
    return base64_encode($iv.$tag.$cipher);
}

function ayooRiderIdentityDecrypt(string $encoded): array
{
    $raw=base64_decode($encoded,true);
    if($raw===false||strlen($raw)<29)throw new RuntimeException('Stored rider face template is invalid.');
    $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',ayooRiderIdentityKey(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'AYOO-RIDER-FACE-V1');
    if($plain===false)throw new RuntimeException('Unable to read the rider face template.');
    $value=json_decode($plain,true,512,JSON_THROW_ON_ERROR);
    if(!is_array($value))throw new RuntimeException('Stored rider face template is invalid.');
    return $value;
}

function ayooRiderIdentityEmbedding(mixed $raw): array
{
    if(!is_array($raw)||count($raw)!==192)throw new RuntimeException('Unable to create a secure face identity embedding. Repeat the scan in bright, even lighting.');
    $result=[];
    $sum=0.0;
    foreach($raw as $value){
        if(!is_numeric($value)||!is_finite((float)$value))throw new RuntimeException('Invalid face identity scan.');
        $number=(float)$value;
        if($number < -1.25 || $number > 1.25)throw new RuntimeException('Invalid face identity embedding.');
        $result[]=$number;$sum+=$number*$number;
    }
    $norm=sqrt($sum);
    if(!is_finite($norm)||$norm<0.90||$norm>1.10)throw new RuntimeException('Face identity scan was not normalized correctly. Repeat the scan.');
    return array_map(static fn(float $value):float=>round($value/$norm,7),$result);
}

function ayooRiderIdentitySimilarity(array $stored,array $candidate): float
{
    if(count($stored)!==192||count($candidate)!==192)return -1.0;
    $dot=0.0;$storedNorm=0.0;$candidateNorm=0.0;
    foreach($stored as $i=>$value){$a=(float)$value;$b=(float)$candidate[$i];$dot+=$a*$b;$storedNorm+=$a*$a;$candidateNorm+=$b*$b;}
    if($storedNorm<1e-12||$candidateNorm<1e-12)return -1.0;
    return $dot/(sqrt($storedNorm)*sqrt($candidateNorm));
}

require_once dirname(__DIR__).'/_rider_identity_state.php';

function ayooRiderRequireDailyIdentity(PDO $pdo,int $riderId): void
{
    if(!ayooRiderIdentityEnabled($pdo))return;
    $state=ayooRiderIdentityState($pdo,$riderId);
    if(!$state['verified_today'])ayooJson(['success'=>false,'message'=>$state['enrolled']?'Complete today’s driver selfie and liveness check before going Online.':'Register your face with the driver selfie and liveness scan before going Online.','code'=>'RIDER_IDENTITY_REQUIRED','data'=>['identity'=>$state]],428);
}

function ayooRiderConsumeOnlineIdentityGrant(PDO $pdo,int $riderId): void
{
    if(!ayooRiderIdentityEnabled($pdo))return;
    $stmt=$pdo->prepare("UPDATE rider_identity_challenges SET online_grant_consumed_at=UTC_TIMESTAMP(6) WHERE rider_id=? AND used_at IS NOT NULL AND online_grant_consumed_at IS NULL AND used_at>=UTC_TIMESTAMP(6)-INTERVAL 5 MINUTE ORDER BY used_at DESC LIMIT 1");
    $stmt->execute([$riderId]);
    if($stmt->rowCount()<1)ayooJson(['success'=>false,'message'=>'Complete a new driver selfie and liveness check before every Online session.','code'=>'RIDER_IDENTITY_REQUIRED'],428);
}

function ayooRiderEnforceDailyOffline(PDO $pdo,array &$rider): array
{
    $state=ayooRiderIdentityState($pdo,(int)$rider['rider_id']);
    if(!$state['enabled'])return $state;
    if(!$state['verified_today'] && (string)($rider['online_status']??'offline')==='online'){
        $pdo->prepare("UPDATE riders SET online_status='offline' WHERE id=? AND online_status='online'")->execute([(int)$rider['rider_id']]);
        try{$pdo->prepare('DELETE FROM rider_presence WHERE rider_id=?')->execute([(int)$rider['rider_id']]);}catch(Throwable $ignored){}
        $rider['online_status']='offline';
    }
    return $state;
}
