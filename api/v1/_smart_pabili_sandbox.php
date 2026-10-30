<?php
declare(strict_types=1);
require_once __DIR__.'/_smart_pabili_catalog_test.php';
/** Provider sandbox for published PayMongo QR fixtures. Never accepts LIVE keys or real recipient QRs. */
function ayooSpSandboxReady(PDO $pdo):bool {try{return (bool)$pdo->query('SELECT 1 FROM ayoo_sp_schema_versions WHERE schema_version=4')->fetchColumn();}catch(Throwable $e){return false;}}
function ayooSpSandboxConfig(PDO $pdo,bool $lock=false):array {if(!ayooSpSandboxReady($pdo))return [];$q=$pdo->query('SELECT * FROM ayoo_sp_v3_online_test WHERE id=1'.($lock?' FOR UPDATE':''));return $q->fetch(PDO::FETCH_ASSOC)?:[];}
function ayooSpSandboxKey():string {$key=ayooEnv('PAYMONGO_TEST_SECRET_KEY');if(!str_starts_with($key,'sk_test_'))throw new RuntimeException('PayMongo TEST secret key required. LIVE keys cannot be used for sandbox execution.');return $key;}
function ayooSpSandboxEnsureDataKey():void {
 $configured=ayooEnv('AYOO_MODEL2_DATA_KEY');if($configured!==''){if(!preg_match('/^[a-fA-F0-9]{64}$/D',$configured))throw new RuntimeException('Existing Model 2 encryption key is invalid; it was not replaced.');return;}
 $dir=dirname(__DIR__,2).'/storage/private/model2-sandbox';if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('Private Model 2 storage is unavailable.');if(file_put_contents($dir.'/.htaccess',"Require all denied\n",LOCK_EX)===false)throw new RuntimeException('Unable to protect Model 2 storage.');$path=$dir.'/data-key.php';if(is_file($path))return;
 $handle=@fopen($path,'x');if(!$handle)throw new RuntimeException('Cannot create private Model 2 encryption key.');try{@chmod($path,0600);$payload="<?php\nif(!defined('AYOO_MODEL2_KEY_INTERNAL')){http_response_code(404);exit;}\nreturn ".var_export(bin2hex(random_bytes(32)),true).";\n";if(fwrite($handle,$payload)!==strlen($payload))throw new RuntimeException('Cannot save the private encryption key.');fflush($handle);}finally{fclose($handle);}
}
function ayooSpSandboxEnabled(PDO $pdo):bool {
 if(!ayooPaymentIsTest())return false;$s=ayooSpSandboxConfig($pdo);if(empty($s['enabled'])||!$s['wallet_id']||!$s['probe_at_utc'])return false;
 try{return hash_equals((string)$s['test_key_sha256'],hash('sha256',ayooSpSandboxKey()))&&strtotime($s['probe_at_utc'].' UTC')>=time()-86400;}catch(RuntimeException $e){return false;}
}
/** COD is permitted only for the isolated PayMongo TEST store. Live Model 2 remains prepaid-only. */
function ayooSpSandboxCodCheckout(PDO $pdo,int $vendorId):bool {
 if(ayooSpCatalogTestCheckout($pdo,$vendorId))return true;
 if(!ayooSpSandboxEnabled($pdo)||ayooFinancialLivemode()!==0)return false;
 $s=ayooSpSandboxConfig($pdo);return (int)($s['vendor_id']??0)===$vendorId;
}
function ayooSpSandboxCodOrder(PDO $pdo,int $orderId):bool {
 if(ayooSpCatalogTestOrder($pdo,$orderId)){$q=$pdo->prepare('SELECT payment_method FROM orders WHERE id=?');$q->execute([$orderId]);return $q->fetchColumn()==='cod';}
 if(!ayooSpSandboxOrder($pdo,$orderId))return false;
 $q=$pdo->prepare("SELECT payment_method,financial_livemode FROM orders WHERE id=?");$q->execute([$orderId]);$o=$q->fetch(PDO::FETCH_ASSOC);
 return $o&&$o['payment_method']==='cod'&&(int)$o['financial_livemode']===0&&ayooSpSandboxEnabled($pdo);
}
function ayooSpSandboxOrder(PDO $pdo,int $id):bool {if(!ayooSpSandboxReady($pdo))return false;$q=$pdo->prepare('SELECT sandbox FROM ayoo_sp_orders WHERE order_id=?');$q->execute([$id]);return (int)$q->fetchColumn()===1;}
function ayooSpSandboxScope(PDO $pdo,array $order,?int $rider=null):void {
 $s=ayooSpSandboxConfig($pdo);$ids=json_decode($s['customer_ids_json']??'[]',true);
 if(!ayooSpSandboxEnabled($pdo)||(int)($order['financial_livemode']??0)!==0||(int)$order['vendor_id']!==(int)$s['vendor_id']||!in_array((int)$order['customer_id'],is_array($ids)?$ids:[],true)||($rider!==null&&$rider!==(int)$s['rider_id']))throw new RuntimeException('sandbox_access_required: Only the configured TEST store, customer accounts and rider may use online sandbox shopping.');
}
function ayooSpSandboxFixtures():array {
 return [
  1=>'00020101021227590012com.p2pqrpay0111PAEYPHM2XXX0208999644030412999999990001520460165303608540525.005802PH5913TEST MERCHANT6006Manila6304A210',
  2=>'00020101021227590012com.p2pqrpay0111PAEYPHM2XXX0208999644030412999999990002520460165303608540525.005802PH5913TEST MERCHANT6006Manila63042E74',
  3=>'00020101021227590012com.p2pqrpay0111PAEYPHM2XXX0208999644030412999999990003520460165303608540525.005802PH5913TEST MERCHANT6006Manila630455A8',
  4=>'00020101021227590012com.p2pqrpay0111PAEYPHM2XXX0208999644030412999999990004520460165303608540525.005802PH5913TEST MERCHANT6006Manila6304269D',
  5=>'00020101021227590012com.p2pqrpay0111PAEYPHM2XXX0208999644030412999999990005520460165303608540525.005802PH5913TEST MERCHANT6006Manila63045D41',
  6=>'00020101021227590012com.p2pqrpay0111PAEYPHM2XXX0208999644030412999999990006520460165303608540525.005802PH5913TEST MERCHANT6006Manila6304D125'];
}
function ayooSpSandboxFixture(string $qr):int {$index=array_search($qr,ayooSpSandboxFixtures(),true);if($index===false)throw new RuntimeException('published_test_qr_required: Use the published PayMongo TEST MERCHANT fixture from Online Model 2 Test. Real store/personal QRs are prohibited in sandbox.');return (int)$index;}
function ayooSpSandboxHttp(string $method,string $path,?array $body=null,?string $reference=null,?callable $transport=null):array {
 $key=ayooSpSandboxKey();$allowed=$method==='GET'&&preg_match('~^/v2/wallets(?:/wallet_[A-Za-z0-9_-]+)?$|^/v2/transfers/tr_[A-Za-z0-9_-]+$|^/v3/qr/qr_[A-Za-z0-9_-]+$~D',$path);
 if($method==='POST'&&$path==='/v3/qr/mpm/dry/decode'){ayooSpSandboxFixture((string)($body['qr_string']??''));$allowed=($body['nation']??'')==='ph';}
 if($method==='POST'&&$path==='/v3/qr/mpm/execute'){ayooSpSandboxFixture((string)($body['qr_string']??''));$allowed=($body['amount']??null)===2500&&is_string($reference)&&preg_match('/^AYM2[A-F0-9]{20}$/D',$reference)&&($body['reference_number']??'')===$reference;}
 if(!$allowed)throw new RuntimeException('Sandbox transport rejected the endpoint, QR, amount or reference.');
 require_once __DIR__.'/browser/payments/_paymongo.php';$cfg=ayooPaymongoSettings(false);$cfg['secret_key']=$key;if($cfg['livemode'])throw new RuntimeException('Sandbox LIVE mode rejected.');return ($transport??'ayooPaymongoApi')($method,$path,$body,$cfg,$reference);
}
function ayooSpSandboxWallets(array $response):array {
 $rows=$response['data']??null;if(!is_array($rows)||!array_is_list($rows))throw new RuntimeException('Unexpected TEST wallet-list response. No capability was approved.');$out=[];
 foreach($rows as $resource){$a=$resource['attributes']??$resource;if(!is_array($a)||!array_key_exists('livemode',$a)||$a['livemode']!==false)continue;$id=$resource['id']??$a['id']??'';if(preg_match('/^wallet_[A-Za-z0-9_-]{6,120}$/D',(string)$id)&&($a['status']??'')==='activated')$out[]=['id'=>$id,'livemode'=>false,'status'=>'activated'];}return $out;
}
function ayooSpSandboxNormalize(array $response,array $attempt,string $wallet):array {
 $r=$response['data']??$response;$a=$r['attributes']??null;$id=(string)($r['id']??'');$fixture=(int)($attempt['fixture_code']??1);$receiver='99999999000'.$fixture;
 if(!is_array($a)||!preg_match('/^tr_[A-Za-z0-9_-]+$/D',$id)||!array_key_exists('livemode',$a)||$a['livemode']!==false||($a['currency']??'')!=='PHP'||!is_int($a['amount']??null)||$a['amount']!==(int)$attempt['amount_cents']||($a['reference_number']??'')!==$attempt['reference_number']||($a['wallet_id']??'')!==$wallet||($a['receiver']['bank_account_number']??$a['destination_account']['number']??'')!==$receiver)throw new RuntimeException('sandbox_outgoing_unverified: Provider amount, TEST mode, wallet, reference or published recipient did not match. Do not resend payment.');
 if(!in_array($a['status']??'',['pending','succeeded','failed'],true)||!is_int($a['fee']??null)||$a['fee']<0)throw new RuntimeException('sandbox_status_contract_unknown: Provider status/fee requires review.');
 return ['reference_number'=>$attempt['reference_number'],'amount_cents'=>$a['amount'],'fee_cents'=>$a['fee'],'provider_id'=>$id,'status'=>$a['status'],'recipient_id'=>(int)$attempt['recipient_id'],'outgoing'=>true,'simulated'=>false,'livemode'=>0,'sandbox'=>true];
}
function ayooSpSandboxIdentifiers(array $response):array {
 $r=$response['data']??$response;$a=$r['attributes']??$r;$id=(string)($r['id']??'');$transfer=(string)($a['metadata']['transfer_id']??$a['transfer_id']??'');if(str_starts_with($id,'tr_'))$transfer=$id;
 return ['qr'=>preg_match('/^qr_[A-Za-z0-9_-]+$/D',$id)?$id:null,'transfer'=>preg_match('/^tr_[A-Za-z0-9_-]+$/D',$transfer)?$transfer:null];
}
function ayooSpSandboxExecute(PDO $pdo,array $attempt,string $qr,?callable $transport=null):array {
 $check=$pdo->prepare("SELECT status FROM ayoo_sp_v3_attempts WHERE id=? AND sandbox=1 AND livemode=0");$check->execute([(int)$attempt['id']]);if($check->fetchColumn()!=='submitting')throw new RuntimeException('Only the durably claimed TEST attempt may submit. Never retry an unknown or completed POST.');
 if(!ayooSpSandboxEnabled($pdo)||(int)$attempt['livemode']!==0||empty($attempt['sandbox'])||!empty($attempt['simulated']))throw new RuntimeException('Online sandbox is paused or attempt mode is invalid.');$code=ayooSpSandboxFixture($qr);$response=ayooSpSandboxHttp('POST','/v3/qr/mpm/execute',['qr_string'=>$qr,'amount'=>2500,'reference_number'=>$attempt['reference_number']],$attempt['reference_number'],$transport);$ids=ayooSpSandboxIdentifiers($response);
 $pdo->prepare('UPDATE ayoo_sp_v3_attempts SET sandbox_qr_id=?,provider_transfer_id=?,provider_status=? WHERE id=?')->execute([$ids['qr'],$ids['transfer'],'test_submission_received',(int)$attempt['id']]);$attempt['sandbox_qr_id']=$ids['qr'];$attempt['provider_transfer_id']=$ids['transfer'];$attempt['fixture_code']=$code;return ayooSpSandboxPoll($pdo,$attempt,$transport);
}
function ayooSpSandboxPoll(PDO $pdo,array $attempt,?callable $transport=null):array {
 $s=ayooSpSandboxConfig($pdo);if(!ayooPaymentIsTest()||(int)$attempt['livemode']!==0||empty($attempt['sandbox'])||!hash_equals((string)$s['test_key_sha256'],hash('sha256',ayooSpSandboxKey())))throw new RuntimeException('Matching TEST account and TEST mode required for sandbox polling.');
 $transfer=$attempt['provider_transfer_id']??null;if(!$transfer&&!empty($attempt['sandbox_qr_id'])){$qr=ayooSpSandboxHttp('GET','/v3/qr/'.$attempt['sandbox_qr_id'],null,null,$transport);$ids=ayooSpSandboxIdentifiers($qr);$transfer=$ids['transfer'];if($transfer)$pdo->prepare('UPDATE ayoo_sp_v3_attempts SET provider_transfer_id=? WHERE id=?')->execute([$transfer,(int)$attempt['id']]);}
 if(!$transfer)throw new RuntimeException('sandbox_transfer_id_missing: Provider response has no authoritative transfer ID. Hold and investigate; do not execute again.');
 $q=$pdo->prepare('SELECT qr_encrypted FROM ayoo_sp_v3_authorizations WHERE id=?');$q->execute([$attempt['authorization_id']]);$attempt['fixture_code']=ayooSpSandboxFixture(ayooSpV3Decrypt($pdo,(string)$q->fetchColumn()));$response=ayooSpSandboxHttp('GET','/v2/transfers/'.$transfer,null,null,$transport);return ayooSpSandboxNormalize($response,$attempt,(string)$s['wallet_id']);
}
