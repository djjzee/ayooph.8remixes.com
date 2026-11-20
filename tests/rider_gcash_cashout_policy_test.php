<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/wallet/_rider_gcash_policy.php';
function gcCheck(bool $v,string $msg):void {if(!$v)throw new RuntimeException('GCash policy: '.$msg);}
$all=[
 ['provider'=>'instapay','code'=>'GXI_PROVIDER','name'=>'G-Xchange, Inc.'],
 ['provider'=>'instapay','code'=>'GC_PROVIDER','name'=>'GCash'],
 ['provider'=>'instapay','code'=>'BANK_PROVIDER','name'=>'Other Bank'],
 ['provider'=>'pesonet','code'=>'GC_PS','name'=>'GCash'],
 ['provider'=>'instapay','code'=>'','name'=>'GCash']
];
gcCheck(count(ayooRiderGcashInstitutions($all))===2,'Only actual supported instapay GCash institutions are advertised');
gcCheck(ayooRiderGcashMatchesProfile('09171234567','+63 917 123 4567'),'Phone normalization');
gcCheck(!ayooRiderGcashMatchesProfile('09171234567','09171234568'),'No arbitrary GCash destination');
gcCheck(!ayooRiderGcashMatchesProfile('','09171234567'),'Saved rider account mandatory');
gcCheck(!ayooRiderGcashWithdrawalAllowed('pesonet',$all[3],'09171234567','09171234567'),'No PESONet rider');
gcCheck(!ayooRiderGcashWithdrawalAllowed('instapay',$all[2],'09171234567','09171234567'),'No bank cashout rider');
gcCheck(ayooRiderGcashWithdrawalAllowed('instapay',$all[0],'09171234567','09171234567'),'Verified provider wallet + own GCash');
$withdraw=file_get_contents(dirname(__DIR__).'/api/v1/wallet/withdraw.php');
$methods=file_get_contents(dirname(__DIR__).'/api/v1/wallet/methods.php');
$paymongo=file_get_contents(dirname(__DIR__).'/api/v1/_wallet_paymongo.php');
gcCheck(str_contains($withdraw,'ayooRiderGcashWithdrawalAllowed'),'Withdrawal endpoint blocks other destinations');
gcCheck(str_contains($methods,'ayooRiderGcashInstitutions'),'Rider sees only GCash options');
gcCheck(str_contains($paymongo,"'withdrawal-fee:'"),'Provider fees are expensed, not charged to rider');
gcCheck(str_contains($withdraw,"'user_transaction_fee_cents'=>0"),'No rider fee charged');
echo "Rider GCash-only + AYOO-pays-fee guards passed (offline).\n";
