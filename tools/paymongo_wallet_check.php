<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once dirname(__DIR__).'/api/v1/_wallet_paymongo.php';
$result=['environment'=>ayooEnvironmentMode()];
foreach(['methods'=>'/v1/merchants/capabilities/payment_methods','wallets'=>'/v2/wallets','wallets_v1'=>'/v1/wallets','institutions'=>'/v1/wallets/receiving_institutions?provider=instapay'] as $label=>$path){
 try{$json=ayooPaymongoApi('GET',$path);$data=$json['data']??$json;$result[$label]=['available'=>true,'shape'=>is_array($data)?array_keys($data):gettype($data)];
 if($label==='methods')$result[$label]['response']=$data;
 if(is_array($data)&&isset($data[0])&&is_array($data[0])){$first=$data[0];$result[$label]['first_keys']=array_keys($first);$result[$label]['attribute_keys']=array_keys($first['attributes']??[]);if($label==='institutions')$result[$label]['sample']=$first;}
 }catch(Throwable $e){$result[$label]=['available'=>false,'message'=>$e->getMessage()];}
}
echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),"\n";
