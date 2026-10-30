<?php
declare(strict_types=1);
require_once __DIR__.'/_common.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
try{$u=ayooWalletUser();$topup=[];$institutions=[];$warnings=[];
try{$topup=ayooWalletMethods();}catch(Throwable $e){$warnings[]=$e->getMessage();}
if(in_array($u['role'],['rider','vendor'],true))foreach(['instapay','pesonet'] as $provider){try{$institutions=array_merge($institutions,ayooWalletInstitutions($provider));}catch(Throwable $e){$warnings[]=$provider.': '.$e->getMessage();}}
ayooJson(['success'=>true,'data'=>['topup_methods'=>$topup,'withdrawal_institutions'=>$institutions,'warnings'=>$warnings,'user_transaction_fee_cents'=>0,'fee_payer'=>'AYOO']]);
}catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}
