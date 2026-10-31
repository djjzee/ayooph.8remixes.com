<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/admin/_financial_allocation.php';

$valid=[
 'retail_cents'=>42200,'handling_cents'=>8440,'delivery_commission_cents'=>1200,
 'rider_earning_cents'=>5400,'tip_cents'=>0,'pickup_expense_cents'=>0,
 'developer_share_cents'=>1000,'platform_net_cents'=>3000
];
function expect(bool $ok,string $label):void {
    if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);}
    echo "PASS: $label\n";
}
expect(adminDecodeSettlementAllocation(json_encode($valid,JSON_THROW_ON_ERROR))===$valid,'Valid settlement is retained verbatim');
expect(adminDecodeSettlementAllocation(null)===null,'SQL NULL does not throw TypeError');
expect(adminDecodeSettlementAllocation('')===null,'Empty settlement is incomplete');
expect(adminDecodeSettlementAllocation('{broken JSON')===null,'Malformed JSON does not throw JsonException');
expect(adminDecodeSettlementAllocation('null')===null,'JSON null is incomplete');
expect(adminDecodeSettlementAllocation('[]')===null,'JSON empty list is incomplete');
$missing=$valid;unset($missing['handling_cents']);
expect(adminDecodeSettlementAllocation(json_encode($missing))===null,'Missing required revenue field is incomplete');
$bad=$valid;$bad['rider_earning_cents']='not-an-amount';
expect(adminDecodeSettlementAllocation(json_encode($bad))===null,'Non-integer cents never counted');
$optional=$valid;$optional['disbursement_fee_cents']=40;
expect(adminDecodeSettlementAllocation(json_encode($optional))===$optional,'Valid optional fee preserved');
echo "All admin settlement decoding checks passed.\n";
