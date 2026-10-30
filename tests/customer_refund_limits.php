<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/api/v1/_wallet.php';
if(ayooWalletRefundTotal('paid',10000,4000,6000)!==10000)throw new RuntimeException('Cumulative full refund incorrect');
if(ayooWalletRefundTotal('paid',10000,0,1)!==1)throw new RuntimeException('Centavo refund incorrect');
foreach([['pending',10000,0,100],['refunded',10000,0,100],['failed',10000,0,100],['paid',10000,9900,101],['paid',10000,0,0],['paid',10000,10000,1]] as $case){
    try{ayooWalletRefundTotal(...$case);}catch(RuntimeException $e){continue;}
    throw new RuntimeException('Unsafe refund accepted: '.json_encode($case));
}
echo "PASS: cumulative partial refunds, centavo precision, unpaid/duplicate/excess refund rejection.\n";
