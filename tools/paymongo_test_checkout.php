<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/api/v1/_wallet_paymongo.php';
if(ayooEnvironmentMode()!=='test')throw new RuntimeException('Test only. No live checkout creation.');
$cfg=ayooPaymongoSettings();if($cfg['livemode'])throw new RuntimeException('Live mode prohibited.');
$methods=ayooWalletMethods();$method=in_array('gcash',$methods,true)?'gcash':$methods[0];
$ref='AYOO-WALLET-SMOKE-'.bin2hex(random_bytes(8));
$body=['data'=>['attributes'=>['line_items'=>[['name'=>'AYOO Pay integration test','amount'=>2000,'currency'=>'PHP','quantity'=>1]],'payment_method_types'=>[$method],'reference_number'=>$ref,'success_url'=>'http://localhost/ayoo/wallet/','cancel_url'=>'http://localhost/ayoo/wallet/','pass_on_fees'=>false]]];
foreach(['v2','v1'] as $version){
 try{$json=ayooPaymongoApi('POST','/'.$version.'/checkout_sessions',$body,$cfg,'ayoo-test-'.$ref.'-'.$version);$data=$json['data']??[];echo json_encode(['version'=>$version,'valid'=>!empty($data['id'])&&!empty($data['attributes']['checkout_url']),'livemode'=>$data['attributes']['livemode']??null,'keys'=>array_keys($data['attributes']??[])],JSON_UNESCAPED_SLASHES),"\n";
 if(!empty($data['id']))foreach(['v2','v1'] as $retrieve){try{$got=ayooPaymongoApi('GET','/'.$retrieve.'/checkout_sessions/'.rawurlencode($data['id']),null,$cfg);echo json_encode(['retrieve'=>$retrieve,'attributes'=>array_keys($got['data']['attributes']??[]),'reference_matches'=>($got['data']['attributes']['reference_number']??'')===$ref]),"\n";}catch(Throwable $e){echo json_encode(['retrieve'=>$retrieve,'error'=>$e->getMessage()]),"\n";}}
 }
 catch(Throwable $e){echo json_encode(['version'=>$version,'error'=>$e->getMessage()]),"\n";}
}
