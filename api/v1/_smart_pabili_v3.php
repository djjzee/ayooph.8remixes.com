<?php
declare(strict_types=1);
require_once __DIR__.'/_wallet.php';
require_once __DIR__.'/_smart_pabili_sandbox.php';
require_once __DIR__.'/_smart_pabili_test_fund.php';
require_once __DIR__.'/_smart_pabili_v2.php';
require_once __DIR__.'/_smart_pabili_qrph.php';
require_once __DIR__.'/_smart_pabili_v3_payments.php';
require_once __DIR__.'/_smart_pabili_v3_proofs.php';
require_once __DIR__.'/_smart_pabili_v3_orders.php';
require_once __DIR__.'/_smart_pabili_rider_cash.php';
function ayooSpV3Ready(PDO $pdo):bool {try{return (bool)$pdo->query('SELECT 1 FROM ayoo_sp_schema_versions WHERE schema_version=3')->fetchColumn();}catch(Throwable $e){return false;}}
function ayooSpV3FundingSourcesReady(PDO $pdo):bool {
 try{$pdo->query('SELECT funding_source FROM ayoo_sp_v3_authorizations LIMIT 0');$pdo->query('SELECT funding_source,provider_qr_id FROM ayoo_sp_v3_attempts LIMIT 0');$pdo->query('SELECT funding_source FROM ayoo_sp_v3_reservations LIMIT 0');return true;}catch(Throwable $e){return false;}
}
function ayooSpV3Settings(PDO $pdo,bool $lock=false):array {
 if(!ayooSpV3Ready($pdo))return [];
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_v3_settings WHERE livemode=?'.($lock?' FOR UPDATE':''));$q->execute([ayooFinancialLivemode()]);return $q->fetch(PDO::FETCH_ASSOC)?:[];
}
function ayooSpV3Simulator(PDO $pdo):bool {return ayooPaymentIsTest()&&ayooEnv('AYOO_MODEL2_SIMULATOR_ENABLED','0')==='1'&&str_starts_with((string)$pdo->query('SELECT DATABASE()')->fetchColumn(),'ayoo_sp_v3_test_');}
function ayooSpV3Order(PDO $pdo,int $id):bool {
 if(!ayooSpV3Ready($pdo))return false;$q=$pdo->prepare('SELECT execution_mode FROM ayoo_sp_orders WHERE order_id=?');$q->execute([$id]);return $q->fetchColumn()==='secure_v3';
}
function ayooSpV3LiveGate(PDO $pdo):void {
 if(!ayooSpV3FundingSourcesReady($pdo))throw new RuntimeException('funding_source_migration_required: Apply the rider wallet and PayMongo QR ID migration before LIVE payments.');
 $s=ayooSpV3Settings($pdo);$c=json_decode($s['provider_contract_json']??'null',true)?:[];
 if(ayooEnv('AYOO_MODEL2_OUTBOUND_KILL_SWITCH','1')!=='0'||ayooEnv('AYOO_MODEL2_OWNER_LIVE_AUTHORIZED','0')!=='1'||ayooFinancialLivemode()!==1||empty($s['qr_live_enabled']))throw new RuntimeException('outbound_disabled: Live outgoing QR payments require separate owner authorization and emergency-switch release.');
 foreach(['wallet_id','entitlement_evidence','recipient_validation_evidence','status_contract_evidence','fee_contract_evidence','sandbox_decision_evidence'] as $key)if(trim((string)($c[$key]??''))==='')throw new RuntimeException('provider_capability_unverified: Verify the funded wallet, execute entitlement, recipient identity, fees and outgoing status contract first.');
 if(empty($s['fee_verified'])||!str_starts_with((string)$c['wallet_id'],'wallet_')||!preg_match('/^[a-f0-9]{64}$/D',(string)($c['reviewed_response_schema_sha256']??'')))throw new RuntimeException('provider_contract_unverified: Reviewed provider response schema is required.');
 // A versioned adapter and a distinct Finance-approved source-wallet contract are required.
 ayooSpV3CompanyContract($pdo);
}
function ayooSpV3CanCheckout(PDO $pdo):bool {
 if(!ayooSpV3FundingSourcesReady($pdo))return false;
 $s=ayooSpV3Settings($pdo);if(empty($s['model2_enabled']))return false;
 if(ayooSpV3Simulator($pdo)||ayooSpSandboxEnabled($pdo))return true;
 try{ayooSpV3LiveGate($pdo);return true;}catch(RuntimeException $e){return false;}
}
function ayooSpV3Finance(PDO $pdo,int $actor):bool {
 $q=$pdo->prepare("SELECT u.status,p.admin_level,p.role_id FROM users u JOIN admin_profiles p ON p.user_id=u.id WHERE u.id=? AND u.role='admin'");$q->execute([$actor]);$r=$q->fetch(PDO::FETCH_ASSOC);
 if(!$r||$r['status']!=='active')return false;if(in_array($r['admin_level'],['master','ceo'],true))return true;
 $q=$pdo->prepare("SELECT 1 FROM admin_role_permissions WHERE role_id=? AND permission_key='finance.manage'");$q->execute([$r['role_id']]);return (bool)$q->fetchColumn();
}
function ayooSpV3Change(PDO $pdo,int $actor,string $kind,array $payload,string $reason):int {
 if(!ayooSpV3Finance($pdo,$actor)||!in_array($kind,['settings','store','recipient','fund','device','receiptless','incident'],true)||mb_strlen(trim($reason))<10||mb_strlen($reason)>1000)throw new RuntimeException('finance_review_required: Authorized Finance and a meaningful reason are required.');
 if($kind==='recipient'){ $decoded=ayooSpV3Qr((string)($payload['qr_string']??''));$payload['fingerprint']=$decoded['fingerprint'];$payload['qr_encrypted']=ayooSpV3Encrypt($pdo,(string)$payload['qr_string']);unset($payload['qr_string']);}
 $pdo->prepare('INSERT INTO ayoo_sp_v3_changes(livemode,kind,payload_json,reason,proposed_by) VALUES(?,?,?,?,?)')->execute([ayooFinancialLivemode(),$kind,json_encode($payload,JSON_THROW_ON_ERROR),$reason,$actor]);return (int)$pdo->lastInsertId();
}
function ayooSpV3Approve(PDO $pdo,int $id,int $actor):void {
 if(!$pdo->inTransaction()||!ayooSpV3Finance($pdo,$actor))throw new RuntimeException('finance_review_required: Finance approval requires a transaction.');
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_v3_changes WHERE id=? FOR UPDATE');$q->execute([$id]);$c=$q->fetch(PDO::FETCH_ASSOC);
 if(!$c||$c['status']!=='pending'||(int)$c['livemode']!==ayooFinancialLivemode()||(int)$c['proposed_by']===$actor||!ayooSpV3Finance($pdo,(int)$c['proposed_by']))throw new RuntimeException('independent_approval_required: Two distinct currently authorized Finance administrators must approve.');
 $p=json_decode($c['payload_json'],true,512,JSON_THROW_ON_ERROR);$kind=$c['kind'];
 if($kind==='settings'&&isset($p['company_qr_contract'])){
  if(ayooFinancialLivemode()!==1||count($p)!==1||!is_array($p['company_qr_contract']))throw new RuntimeException('LIVE company QR contract required.');
  $c=$p['company_qr_contract'];
  foreach(['entitlement_evidence','recipient_validation_evidence','status_contract_evidence','fee_contract_evidence','sandbox_decision_evidence'] as $k)if(mb_strlen(trim((string)($c[$k]??'')))<10)throw new RuntimeException('Independent evidence references are required for wallet entitlement, QR recipient controls, status, fee and controlled testing.');
  if(!preg_match('/^[a-f0-9]{64}$/D',(string)($c['source_account_sha256']??'')))throw new RuntimeException('Verified PayMongo source wallet account binding is missing.');
  if(!preg_match('/^wallet_[A-Za-z0-9_-]{6,120}$/D',(string)($c['wallet_id']??''))||!preg_match('/^(?:org|merch|merchant)_[A-Za-z0-9_-]{6,120}$/D',(string)($c['merchant_id']??'')))throw new RuntimeException('Invalid LIVE wallet or merchant ID.');
  $q=$pdo->query("SELECT 1 FROM ayoo_sp_v3_attempts WHERE livemode=1 AND status IN('queued','submitting','pending','unknown_status') LIMIT 1");
  if($q->fetchColumn())throw new RuntimeException('Reconcile unresolved live outgoing payments before changing the provider contract.');
  $c['reviewed_response_schema_sha256']=ayooSpV3CompanyAdapterVersion();$c['approved_change_id']=$id;
  $pdo->prepare("UPDATE ayoo_sp_v3_settings SET provider_contract_json=?,qr_live_enabled=1,revision=revision+1,updated_at_utc=UTC_TIMESTAMP(6) WHERE livemode=1")->execute([json_encode($c,JSON_THROW_ON_ERROR)]);
 }elseif($kind==='settings'){
  $allowed=['model2_enabled','cod_enabled','personal_enabled','personal_cap','merchant_cap','rider_day_cap','recipient_day_cap','global_day_cap','fee_reserve','fee_verified','safety_buffer','pilot_areas'];$fields=[];$values=[];
  foreach($p as $key=>$value){if(!in_array($key,$allowed,true))throw new RuntimeException('unsupported_setting: Live outgoing and cash fallback cannot be enabled by an ordinary settings change.');if($key==='pilot_areas'){if(!is_string($value)||strlen($value)>1000)throw new RuntimeException('Invalid pilot areas.');}elseif(!is_int($value)||$value<0||$value>100000000||((str_ends_with($key,'enabled')||$key==='fee_verified')&&$value>1))throw new RuntimeException('Invalid setting value.');$fields[]='`'.$key.'`=?';$values[]=$value;}
  if(!$fields)throw new RuntimeException('No settings provided.');$values[]=ayooFinancialLivemode();$pdo->prepare('UPDATE ayoo_sp_v3_settings SET '.implode(',',$fields).',revision=revision+1,updated_at_utc=UTC_TIMESTAMP(6) WHERE livemode=?')->execute($values);
 }elseif($kind==='store'){
  $v=(int)($p['vendor_id']??0);$class=(string)($p['classification']??'');$area=trim((string)($p['pilot_area']??''));if(!in_array($class,['unaffiliated_chain','verified_pabili_partner'],true)||$area===''||strlen($area)>100||($class==='verified_pabili_partner'&&mb_strlen((string)($p['consent_evidence']??''))<10))throw new RuntimeException('Verified partner participation/location evidence required.');
  $q=$pdo->prepare('SELECT id FROM vendors WHERE id=? FOR UPDATE');$q->execute([$v]);if(!$q->fetchColumn())throw new RuntimeException('Store not found.');
  $pdo->prepare('INSERT INTO ayoo_sp_v3_stores(vendor_id,classification,pilot_area,consent_evidence,enabled,frozen) VALUES(?,?,?,?,1,1) ON DUPLICATE KEY UPDATE classification=VALUES(classification),pilot_area=VALUES(pilot_area),consent_evidence=VALUES(consent_evidence),enabled=1,frozen=1,revision=revision+1')->execute([$v,$class,$area,mb_substr((string)($p['consent_evidence']??''),0,1000)]);
 }elseif($kind==='recipient'){
  $v=(int)($p['vendor_id']??0);$qr=ayooSpV3Qr(ayooSpV3Decrypt($pdo,(string)($p['qr_encrypted']??'')));$type=(string)($p['kind']??'');
  if(!ayooSpV3MerchantQrKindAllowed($type)||mb_strlen((string)($p['association_evidence']??''))<10||mb_strlen((string)($p['ownership_evidence']??''))<10||mb_strlen((string)($p['label']??''))<2)throw new RuntimeException('Independent store/account association and ownership evidence required.');
  if(($type==='personal_gcash'&&empty($qr['personal_p2p_candidate']))||($type!=='personal_gcash'&&empty($qr['merchant_p2m_candidate'])))throw new RuntimeException('QR format does not match the selected approved recipient type.');
  $q=$pdo->prepare('SELECT classification FROM ayoo_sp_v3_stores WHERE vendor_id=? FOR UPDATE');$q->execute([$v]);$class=$q->fetchColumn();if(!$class)throw new RuntimeException('Store enrollment required before QR approval.');
  if($type==='personal_gcash'&&$class!=='verified_pabili_partner')throw new RuntimeException('Personal GCash QR approval is limited to verified Pabili Partner stores.');
  // Recipient approval may be prepared while the global Personal GCash switch is off; payment stays blocked until Finance enables it.
  if($type!=='personal_gcash')$pdo->prepare("UPDATE ayoo_sp_v3_recipients SET status='revoked' WHERE vendor_id=? AND status='approved' AND kind IN('merchant_qr','business_gcash')")->execute([$v]);
  $pdo->prepare("INSERT INTO ayoo_sp_v3_recipients(vendor_id,kind,fingerprint,label,association_evidence,ownership_evidence,status,proposed_by,approved_by,verified_at_utc) VALUES(?,?,?,?,?,?,'approved',?,?,UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE kind=VALUES(kind),label=VALUES(label),association_evidence=VALUES(association_evidence),ownership_evidence=VALUES(ownership_evidence),status='approved',proposed_by=VALUES(proposed_by),approved_by=VALUES(approved_by),verified_at_utc=UTC_TIMESTAMP(6)")->execute([$v,$type,$qr['fingerprint'],mb_substr($p['label'],0,180),mb_substr($p['association_evidence'],0,1000),mb_substr($p['ownership_evidence'],0,1000),(int)$c['proposed_by'],$actor]);
  // Recipient approval must never clear an independent branch safety freeze.
 }elseif($kind==='fund'){
  foreach(['available_cents','pending_cents','restricted_cents'] as $k)if(!isset($p[$k])||!is_int($p[$k])||$p[$k]<0||$p[$k]>10000000000)throw new RuntimeException('Fund balances must be nonnegative integer centavos.');
  if(mb_strlen((string)($p['source_reference']??''))<10)throw new RuntimeException('Authentic statement/balance reference required.');
  $pdo->prepare('INSERT INTO ayoo_sp_v3_fund_snapshots(livemode,available_cents,pending_cents,restricted_cents,source_reference,approved_change_id,observed_at_utc) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP(6))')->execute([ayooFinancialLivemode(),$p['available_cents'],$p['pending_cents'],$p['restricted_cents'],mb_substr($p['source_reference'],0,180),$id]);
 }elseif($kind==='personal_first_use'){
  // This approves a one-order exception, NOT a new recipient or a payment.
  // Require independently enrolled partner, previously verified recipient,
  // distinct Finance approvers, and no outstanding transfer/cash claim.
  $orderId=(int)($p['order_id']??0);$recipientId=(int)($p['recipient_id']??0);
  if($orderId<1||$recipientId<1)throw new RuntimeException('Invalid personal QR review request.');
  $q=$pdo->prepare("SELECT o.vendor_id,o.status,o.financial_livemode,
      r.kind,r.status recipient_status,r.vendor_id recipient_vendor_id,
      s.classification,s.enabled,s.frozen
      FROM orders o JOIN ayoo_sp_v3_recipients r ON r.id=?
      JOIN ayoo_sp_v3_stores s ON s.vendor_id=o.vendor_id
      WHERE o.id=? FOR UPDATE");
  $q->execute([$recipientId,$orderId]);$matched=$q->fetch(PDO::FETCH_ASSOC);
  if(!$matched||(int)$matched['financial_livemode']!==ayooFinancialLivemode()
     ||$matched['status']!=='rider_assigned'
     ||(int)$matched['vendor_id']!==(int)$matched['recipient_vendor_id']
     ||$matched['kind']!=='personal_gcash'||$matched['recipient_status']!=='approved'
     ||$matched['classification']!=='verified_pabili_partner'
     ||!(int)$matched['enabled']||(int)$matched['frozen'])
     throw new RuntimeException('personal_review_blocked: Assigned order, verified partner and personal recipient must match.');
  $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_attempts WHERE order_id=? LIMIT 1");
  $q->execute([$orderId]);
  if($q->fetchColumn()||ayooSpCashClaimed($pdo,$orderId))
     throw new RuntimeException('personal_review_blocked: Existing payment or cash claim must be reconciled.');
 }elseif($kind==='device'){
  if(!preg_match('/^[a-f0-9]{64}$/D',(string)($p['device_hash']??'')))throw new RuntimeException('Invalid device binding.');
  $pdo->prepare("INSERT INTO ayoo_sp_v3_devices(rider_id,device_hash,status,approved_by,approved_at_utc) VALUES(?,?,'approved',?,UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE device_hash=VALUES(device_hash),status='approved',approved_by=VALUES(approved_by),approved_at_utc=UTC_TIMESTAMP(6)")->execute([(int)$p['rider_id'],$p['device_hash'],$actor]);
 }elseif($kind==='receiptless'){
  $order=(int)($p['order_id']??0);if(mb_strlen((string)($p['itemized_note']??''))<20||mb_strlen((string)($p['store_acknowledgment']??''))<10)throw new RuntimeException('Itemized actual purchase and independently checked store acknowledgment required.');
  $q=$pdo->prepare("SELECT amount_cents FROM ayoo_sp_v3_attempts WHERE order_id=? AND status='succeeded' FOR UPDATE");$q->execute([$order]);$actual=$q->fetchColumn();if($actual===false||$actual===null||(int)$actual!==(int)($p['actual_cents']??-1))throw new RuntimeException('Receiptless note must match the reconciled retail amount.');
 }elseif($kind==='incident'){
  if(!in_array($p['resolution']??'',['evidence_reviewed','recovery_pending','closed_no_money_moved'],true))throw new RuntimeException('Money adjustments require separately audited compensating journal entries; this action cannot fabricate a refund.');
  if($p['resolution']==='closed_no_money_moved'){$q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_attempts a JOIN ayoo_sp_v3_incidents i ON i.order_id=a.order_id WHERE i.id=? AND a.status NOT IN('failed','blocked')");$q->execute([(int)$p['incident_id']]);if($q->fetchColumn())throw new RuntimeException('Cannot assert no money moved while an outgoing payment is pending, unknown or succeeded.');}
  $pdo->prepare('UPDATE ayoo_sp_v3_incidents SET status=?,resolution_json=? WHERE id=?')->execute([$p['resolution']==='closed_no_money_moved'?'closed':'reviewed',json_encode(['change_id'=>$id,'resolution'=>$p['resolution']],JSON_THROW_ON_ERROR),(int)$p['incident_id']]);
 }
 $pdo->prepare("UPDATE ayoo_sp_v3_changes SET status='approved',approved_by=?,approved_at_utc=UTC_TIMESTAMP(6) WHERE id=?")->execute([$actor,$id]);
}
function ayooSpV3Key(PDO $pdo):string {
 $key=ayooEnv('AYOO_MODEL2_DATA_KEY');if(preg_match('/^[a-fA-F0-9]{64}$/D',$key))return hex2bin($key);
 if($key===''){$path=dirname(__DIR__,2).'/storage/private/model2-sandbox/data-key.php';if(is_file($path)){if(!defined('AYOO_MODEL2_KEY_INTERNAL'))define('AYOO_MODEL2_KEY_INTERNAL',true);$saved=require $path;if(is_string($saved)&&preg_match('/^[a-f0-9]{64}$/D',$saved))return hex2bin($saved);throw new RuntimeException('Unreadable private Model 2 encryption key. Restore its backup.');}}
 if(ayooSpV3Simulator($pdo))return hash('sha256','isolated-v3-fixture-key',true);
 throw new RuntimeException('encryption_key_missing: Configure a separate private Model 2 data-encryption key.');
}
function ayooSpV3Encrypt(PDO $pdo,string $value):string {$iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($value,'aes-256-gcm',ayooSpV3Key($pdo),OPENSSL_RAW_DATA,$iv,$tag,'AYOO-V3');if($cipher===false)throw new RuntimeException('Encryption unavailable.');return base64_encode($iv.$tag.$cipher);}
function ayooSpV3Decrypt(PDO $pdo,string $value):string {$raw=base64_decode($value,true);if($raw===false||strlen($raw)<29)throw new RuntimeException('Unreadable encrypted QR.');$out=openssl_decrypt(substr($raw,28),'aes-256-gcm',ayooSpV3Key($pdo),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'AYOO-V3');if($out===false)throw new RuntimeException('QR authentication failed.');return $out;}
function ayooSpV3Fund(PDO $pdo):array {
 if(ayooFinancialLivemode()===0){
  $f=ayooSpTestFundAvailable($pdo);
  return ['available_cents'=>$f['available_cents'],
   'shortfall_cents'=>$f['shortfall_cents'],'pending_cents'=>0,'restricted_cents'=>0,
   'reserved_cents'=>$f['reserved_cents'],'unreflected_outgoing_cents'=>0,
   'spent_cents'=>$f['spent_cents'],'snapshot_id'=>0,
   'fund_source_label'=>'AYOO VIRTUAL SANDBOX PURCHASE FUND — NO REAL PAYMONGO MONEY'];
 }
 $s=ayooSpV3Settings($pdo,true);$q=$pdo->prepare('SELECT *,TIMESTAMPDIFF(SECOND,observed_at_utc,UTC_TIMESTAMP(6)) age FROM ayoo_sp_v3_fund_snapshots WHERE livemode=? ORDER BY id DESC LIMIT 1');$q->execute([ayooFinancialLivemode()]);$f=$q->fetch(PDO::FETCH_ASSOC);
 if(!$f||(int)$f['age']>300||(int)$f['age']<0)throw new RuntimeException('fund_snapshot_stale: A fresh independently verified available-cash snapshot is required.');
 $q=$pdo->prepare("SELECT COALESCE(SUM(r.amount_cents+r.fee_cents),0) FROM ayoo_sp_v3_reservations r WHERE r.livemode=? AND r.state IN('held','submitted') AND NOT EXISTS(SELECT 1 FROM ayoo_sp_v3_attempts a WHERE a.order_id=r.order_id AND a.status='failed')");$q->execute([ayooFinancialLivemode()]);$reserved=(int)$q->fetchColumn();
 $q=$pdo->prepare("SELECT COALESCE(SUM(amount_cents+fee_cents),0) FROM ayoo_sp_v3_attempts WHERE livemode=? AND status='succeeded' AND updated_at_utc>=?");$q->execute([ayooFinancialLivemode(),$f['observed_at_utc']]);$outstanding=(int)$q->fetchColumn();
 $q=$pdo->prepare("SELECT COALESCE(SUM(b.amount),0) FROM (SELECT a.account_key,SUM(e.amount_cents) amount FROM ayoo_wallet_accounts a JOIN ayoo_wallet_entries e ON e.account_id=a.id JOIN ayoo_wallet_events v ON v.id=e.event_id WHERE v.livemode=? AND (a.user_id IS NOT NULL OR a.account_key='system:escrow') GROUP BY a.id HAVING amount>0) b");$q->execute([ayooFinancialLivemode()]);$liabilities=(int)$q->fetchColumn();
 $remaining=(int)$f['available_cents']-(int)$f['restricted_cents']-$liabilities-(int)$s['safety_buffer']-$reserved-$outstanding;
 return ['available_cents'=>max(0,$remaining),'shortfall_cents'=>max(0,-$remaining),'pending_cents'=>(int)$f['pending_cents'],'restricted_cents'=>(int)$f['restricted_cents']+$liabilities,'reserved_cents'=>$reserved,'unreflected_outgoing_cents'=>$outstanding,'snapshot_id'=>(int)$f['id'],'fund_source_label'=>ayooSpSandboxEnabled($pdo)?'AYOO LOGICAL TEST QA BUDGET — NOT PAYMONGO FUNDING':'Reviewed purchase-fund snapshot'];
}
function ayooSpV3WalletSourceBalances(PDO $pdo,int $riderId):array {
 $q=$pdo->prepare('SELECT user_id FROM riders WHERE id=?');$q->execute([$riderId]);$userId=(int)$q->fetchColumn();
 if($userId<1)return ['ayoo_pay_cents'=>0,'rider_earnings_cents'=>0];
 ayooWalletSync($pdo,$userId);$account='user:'.$userId;
 $q=$pdo->prepare("SELECT
  COALESCE(SUM(CASE WHEN e.amount_cents>0 AND v.event_key NOT LIKE 'sp:v3:source-release:%' THEN e.amount_cents ELSE 0 END),0) credits,
  COALESCE(SUM(CASE WHEN e.amount_cents>0 AND (
    v.event_key LIKE 'rider-earning:%' OR v.event_key LIKE 'rider-earning-reserve-release:%' OR v.event_key=?
    OR (v.event_key LIKE 'topup:%' AND EXISTS(SELECT 1 FROM ayoo_wallet_topups t WHERE CONCAT('topup:',t.reference)=v.event_key AND t.user_id=? AND t.livemode=? AND t.status='paid' AND (t.request_key LIKE 'codreserve_%' OR t.request_key LIKE 'codremit_%')))
  ) THEN e.amount_cents ELSE 0 END),0) earnings,
  COALESCE(SUM(CASE WHEN e.amount_cents>0 AND v.event_key LIKE 'topup:%'
    AND EXISTS(SELECT 1 FROM ayoo_wallet_topups t WHERE CONCAT('topup:',t.reference)=v.event_key AND t.user_id=? AND t.livemode=? AND t.status='paid' AND t.request_key NOT LIKE 'codreserve_%' AND t.request_key NOT LIKE 'codremit_%')
    THEN e.amount_cents ELSE 0 END),0) ayoo_pay_topups,
  COALESCE(SUM(CASE WHEN e.amount_cents<0 AND v.event_key NOT LIKE 'sp:v3:source-reserve:%' THEN -e.amount_cents ELSE 0 END),0) generic_debits
  FROM ayoo_wallet_accounts a JOIN ayoo_wallet_entries e ON e.account_id=a.id JOIN ayoo_wallet_events v ON v.id=e.event_id
  WHERE a.account_key=? AND v.livemode=?");
 $q->execute(['opening:'.$userId,$userId,ayooFinancialLivemode(),$userId,ayooFinancialLivemode(),$account,ayooFinancialLivemode()]);$r=$q->fetch(PDO::FETCH_ASSOC)?:[];
 $credits=(int)($r['credits']??0);$earnings=(int)($r['earnings']??0);$topups=(int)($r['ayoo_pay_topups']??0);$debits=(int)($r['generic_debits']??0);
 $other=max(0,$credits-$topups-$earnings);$payBase=max(0,$topups+$other-$debits);$earningBase=max(0,$earnings-max(0,$debits-$topups-$other));
 $q=$pdo->prepare("SELECT funding_source,COALESCE(SUM(amount_cents),0) reserved FROM ayoo_sp_v3_reservations r JOIN orders o ON o.id=r.order_id WHERE o.rider_id=? AND r.livemode=? AND r.state IN('held','submitted','spent') AND NOT EXISTS(SELECT 1 FROM ayoo_sp_v3_attempts a WHERE a.order_id=r.order_id AND a.status='failed') GROUP BY funding_source");
 $q->execute([$riderId,ayooFinancialLivemode()]);$reserved=['ayoo_pay'=>0,'rider_earnings'=>0];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $x)if(isset($reserved[$x['funding_source']]))$reserved[$x['funding_source']]=(int)$x['reserved'];
 $earningAvailable=max(0,$earningBase-$reserved['rider_earnings']);
 try{require_once __DIR__.'/_phase5_cod.php';$cod=ayooP5Summary($pdo,$riderId);if(!empty($cod['cod_restricted'])||(float)($cod['collected_cod_outstanding']??0)>0||(float)($cod['legacy_unreconciled_cod']??0)>0||(float)($cod['cod_reserve_gap']??0)>0||(float)($cod['overdue_amount']??0)>0)$earningAvailable=0;}catch(Throwable $e){$earningAvailable=0;}
 return ['ayoo_pay_cents'=>max(0,$payBase-$reserved['ayoo_pay']),'rider_earnings_cents'=>$earningAvailable,'user_id'=>$userId];
}
function ayooSpV3ReserveRiderSource(PDO $pdo,int $id,int $riderId,string $source,int $amount):void {
 if(!in_array($source,['ayoo_pay','rider_earnings'],true))return;
 $balances=ayooSpV3WalletSourceBalances($pdo,$riderId);$key=$source==='ayoo_pay'?'ayoo_pay_cents':'rider_earnings_cents';
 if((int)$balances[$key]<$amount)throw new RuntimeException('rider_funding_insufficient: Selected rider wallet source does not have enough available balance.');
 if($source==='rider_earnings'){
  require_once __DIR__.'/_phase5_cod.php';$summary=ayooP5Summary($pdo,$riderId);
  if(!empty($summary['cod_restricted'])||(float)($summary['collected_cod_outstanding']??0)>0||(float)($summary['legacy_unreconciled_cod']??0)>0||(float)($summary['cod_reserve_gap']??0)>0||(float)($summary['overdue_amount']??0)>0)
   throw new RuntimeException('rider_earnings_cod_hold: Clear COD remittance and reserve shortfall before using Rider Earnings.');
 }
 $userId=(int)$balances['user_id'];ayooWalletPost($pdo,'sp:v3:source-reserve:'.$id,['user:'.$userId=>-$amount,'system:sp_source_reserve'=>$amount],'Reserved rider-selected '.$source.' for Pabili store payment · order #'.$id);
}
function ayooSpV3ReleaseRiderSource(PDO $pdo,array $attempt):void {
 $source=(string)($attempt['funding_source']??'company_funds');if(!in_array($source,['ayoo_pay','rider_earnings'],true))return;
 $q=$pdo->prepare('SELECT user_id FROM riders WHERE id=?');$q->execute([(int)$attempt['rider_id']]);$userId=(int)$q->fetchColumn();if($userId<1)throw new RuntimeException('Unable to release rider wallet reservation.');
 $amount=(int)$attempt['amount_cents'];ayooWalletPost($pdo,'sp:v3:source-release:'.$attempt['order_id'],['user:'.$userId=>$amount,'system:sp_source_reserve'=>-$amount],'Released failed Pabili store payment reservation · order #'.$attempt['order_id']);
}
function ayooSpV3Reserve(PDO $pdo,int $id,int $amount,string $source='company_funds'):void {
 if(ayooSpCatalogTestOrder($pdo,$id)){if($source!=='company_funds')throw new RuntimeException('Test catalog cannot spend a rider wallet.');ayooSpCatalogTestReserve($pdo,$id,$amount);return;}
 if(!$pdo->inTransaction()||$amount<1||!in_array($source,['company_funds','ayoo_pay','rider_earnings'],true))throw new LogicException('Locked positive purchase reservation and supported funding source required.');
 $s=ayooSpV3Settings($pdo,true);$fee=(int)$s['fee_reserve'];$q=$pdo->prepare('SELECT rider_id FROM orders WHERE id=? FOR UPDATE');$q->execute([$id]);$riderId=(int)$q->fetchColumn();
 if($source!=='company_funds'){if($riderId<1)throw new RuntimeException('Assigned rider required for rider wallet funding.');ayooSpV3ReserveRiderSource($pdo,$id,$riderId,$source,$amount);}
 $q=$pdo->prepare('SELECT * FROM ayoo_sp_v3_reservations WHERE order_id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch(PDO::FETCH_ASSOC);
 if($old&&$old['state']!=='held')throw new RuntimeException('purchase_already_submitted: Existing outgoing payment must be reconciled.');
 $increase=$amount+$fee-($old?(int)$old['amount_cents']+(int)$old['fee_cents']:0);
 $fund=ayooSpV3Fund($pdo);if($fund['shortfall_cents']>0||$increase>$fund['available_cents'])throw new RuntimeException('purchase_fund_insufficient: Real spendable Purchase Fund cannot cover this order and fees. COD allocation is not purchase cash.');
 $pdo->prepare("INSERT INTO ayoo_sp_v3_reservations(order_id,livemode,amount_cents,fee_cents,funding_source) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE amount_cents=VALUES(amount_cents),fee_cents=VALUES(fee_cents),funding_source=VALUES(funding_source),updated_at_utc=UTC_TIMESTAMP(6)")->execute([$id,ayooFinancialLivemode(),$amount,$fee,$source]);
}
