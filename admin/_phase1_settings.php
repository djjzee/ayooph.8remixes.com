<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/api/v1/_phase1_financial.php';

function ayooPhase1Ready(PDO $pdo): bool
{
    return adminTableExists($pdo, 'ayoo_phase1_financial_settings')
        && adminTableExists($pdo, 'ayoo_phase1_financial_versions');
}

function ayooPhase1CanEdit(array $admin): bool
{
    return in_array((string)($admin['admin_level']??''),['master','ceo'],true)
        && adminHasPermission('settings.view',$admin);
}

function ayooPhase1Save(PDO $pdo, array $admin, string $tab, array $input, string $localEffective): int
{
    if (!ayooPhase1CanEdit($admin)) throw new RuntimeException('Only authorized Master/CEO Admin accounts can change financial settings.');
    $definition=ayooPhase1Definition();
    if (!isset($definition[$tab])) throw new InvalidArgumentException('Unknown financial settings tab.');
    if (!ayooPhase1Ready($pdo)) throw new RuntimeException('Import database/035_phase1_admin_financial_settings.sql first.');
    $effective = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    if ($localEffective !== '') {
        if (!preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d$/D', $localEffective)) throw new InvalidArgumentException('Invalid effective date/time.');
        $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $localEffective, new DateTimeZone('Asia/Manila'));
        if (!$d || $d->format('Y-m-d\TH:i') !== $localEffective) throw new InvalidArgumentException('Invalid effective date/time.');
        $effective=$d->setTimezone(new DateTimeZone('UTC'));
        if ($effective < new DateTimeImmutable('now -2 minutes', new DateTimeZone('UTC'))) throw new InvalidArgumentException('Effective time cannot be in the past.');
    }
    $utc=$effective->format('Y-m-d H:i:s.u');
    $batch=bin2hex(random_bytes(16));
    $changes=[];
    $pdo->beginTransaction();
    try {
        // Lock the current setting records to prevent concurrent admin saves interleaving.
        $keys=array_keys($definition[$tab]['fields']);
        $placeholders=implode(',',array_fill(0,count($keys),'?'));
        $lock=$pdo->prepare("SELECT setting_key FROM ayoo_phase1_financial_settings WHERE setting_key IN ($placeholders) ORDER BY setting_key FOR UPDATE");
        $lock->execute($keys);
        if (count($lock->fetchAll(PDO::FETCH_COLUMN)) !== count($keys)) throw new RuntimeException('Missing migration setting definitions. Re-run Phase 1 SQL migration.');
        $existing=ayooPhase1Settings($pdo,$utc);
        $candidate=$existing;
        $insert=$pdo->prepare('INSERT INTO ayoo_phase1_financial_versions (setting_key,setting_value,old_value,effective_at_utc,changed_by,ip_address,batch_id,changed_at_utc) VALUES (?,?,?,?,?,?,?,?)');
        foreach ($keys as $key) {
            if (!array_key_exists($key,$input)) throw new InvalidArgumentException('Missing setting: '.$key);
            $new=ayooPhase1Validate($key,$input[$key]);
            $candidate[$key]=$new;
            $old=(string)($existing[$key]??'');
            // Avoid duplicate history for an unchanged value. The migration remains idempotent.
            if ($new === ayooPhase1Validate($key,$old)) continue;
            $insert->execute([$key,$new,$old,$utc,(int)$admin['id'],substr((string)($_SERVER['REMOTE_ADDR']??''),0,64),$batch,(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u')]);
            $changes[$key]=['old'=>$old,'new'=>$new];
        }
        if ((float)($candidate['customer_platform_fee_max']??0)>0 && (float)$candidate['customer_platform_fee_min']>(float)$candidate['customer_platform_fee_max']) throw new InvalidArgumentException('Platform fee minimum must not exceed a non-zero cap.');
        if ((float)$candidate['included_delivery_km'] > (float)$candidate['max_delivery_distance_km']) throw new InvalidArgumentException('Included delivery distance cannot exceed maximum delivery distance.');
        if(isset($candidate['rider_search_max_radius_km'])&&(float)$candidate['rider_search_radius_km']>(float)$candidate['rider_search_max_radius_km'])throw new InvalidArgumentException('Maximum rider search radius must not be smaller than initial search radius.');
        if ($changes) {
            // Fail closed if the audit insert cannot be recorded. Existing adminAudit() intentionally
            // swallows DB errors, so Phase 1 inserts this critical audit entry explicitly.
            $audit=$pdo->prepare('INSERT INTO admin_audit_logs (admin_user_id,action,entity_type,details_json,ip_address) VALUES (?,?,?,?,?)');
            $details=json_encode(['system_mode'=>ayooSystemMode(),'payment_mode'=>ayooPaymentMode(),'batch_id'=>$batch,'effective_at_utc'=>$utc,'changes'=>$changes],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
            $audit->execute([(int)$admin['id'],'phase1.financial_settings.saved','ayoo_phase1_financial_settings',$details,substr((string)($_SERVER['REMOTE_ADDR']??''),0,64)]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return count($changes);
}

/** Only Master/CEO can write vendor commission overrides. */
function ayooP3SaveVendorOverride(PDO $pdo,array $admin,int $vendorId,string $pct,bool $enabled,string $effective):void {
    if(!ayooPhase1CanEdit($admin))throw new RuntimeException('Vendor commission overrides are editable only by an authorized Master/CEO account.');
    if($vendorId<=0)throw new InvalidArgumentException('Choose a valid vendor.');
    $pct=ayooPhase1Validate('vendor_commission_pct',$pct);
    $now=new DateTimeImmutable('now',new DateTimeZone('UTC'));
    if($effective!==''){
        if(!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D',$effective))throw new InvalidArgumentException('Invalid effective time.');
        $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$effective,new DateTimeZone('Asia/Manila'));
        if(!$d||$d->format('Y-m-d\TH:i')!==$effective)throw new InvalidArgumentException('Invalid effective time.');
        $now=$d->setTimezone(new DateTimeZone('UTC'));
        if($now<new DateTimeImmutable('now -2 minutes',new DateTimeZone('UTC')))throw new InvalidArgumentException('Cannot backdate override.');
    }
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT id FROM vendors WHERE id=? FOR UPDATE');$q->execute([$vendorId]);if(!$q->fetchColumn())throw new RuntimeException('Vendor does not exist.');
        $q=$pdo->prepare('SELECT enabled,commission_pct,effective_at_utc FROM ayoo_phase3_vendor_commission_overrides WHERE vendor_id=? FOR UPDATE');$q->execute([$vendorId]);$old=$q->fetch(PDO::FETCH_ASSOC);
        $utc=$now->format('Y-m-d H:i:s.u');
        $new=['enabled'=>$enabled?1:0,'commission_pct'=>$pct,'effective_at_utc'=>$utc];
        $pdo->prepare('INSERT INTO ayoo_phase3_vendor_commission_overrides(vendor_id,enabled,commission_pct,effective_at_utc,changed_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),commission_pct=VALUES(commission_pct),effective_at_utc=VALUES(effective_at_utc),changed_by=VALUES(changed_by)')
            ->execute([$vendorId,$new['enabled'],$pct,$utc,(int)$admin['id']]);
        $pdo->prepare('INSERT INTO ayoo_phase3_vendor_override_versions(vendor_id,enabled,commission_pct,effective_at_utc,changed_by) VALUES(?,?,?,?,?)')->execute([$vendorId,$new['enabled'],$pct,$utc,(int)$admin['id']]);
        $details=json_encode(['system_mode'=>ayooSystemMode(),'payment_mode'=>ayooPaymentMode(),'vendor_id'=>$vendorId,'before'=>$old?:null,'after'=>$new],JSON_THROW_ON_ERROR);
        $pdo->prepare('INSERT INTO admin_audit_logs(admin_user_id,action,entity_type,entity_id,details_json,ip_address) VALUES(?,?,?,?,?,?)')
            ->execute([(int)$admin['id'],'phase3.vendor_commission_override','vendor',$vendorId,$details,substr((string)($_SERVER['REMOTE_ADDR']??''),0,64)]);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
