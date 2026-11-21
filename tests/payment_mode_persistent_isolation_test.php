<?php
declare(strict_types=1);
// Isolated unit tests: no PayMongo keys, no database connection, no transfers.
$GLOBALS['mode_for_test']=0;
function ayooFinancialLivemode():int{return (int)$GLOBALS['mode_for_test'];}
require_once dirname(__DIR__).'/admin/_trash.php';
function pmAssert(bool $ok,string $name):void{if(!$ok)throw new RuntimeException('Mode isolation: '.$name);}
foreach(['order'=>'o','pabili'=>'p','pharmacy'=>'pr'] as $type=>$alias){
    $test=adminTrashNotDeleted($type,$alias);
    pmAssert(str_contains($test,$alias.'.financial_livemode=0'),'TEST '. $type.' visibility mode');
    pmAssert(str_contains($test,'NOT EXISTS'),'deleted-data filter preserved');
    $GLOBALS['mode_for_test']=1;
    $live=adminTrashNotDeleted($type,$alias);
    pmAssert(str_contains($live,$alias.'.financial_livemode=1'),'LIVE '.$type.' visibility mode');
    pmAssert($test!==$live,'switch changes query visibility, no data mutation');
    $GLOBALS['mode_for_test']=0;
}
pmAssert(!str_contains(adminTrashNotDeleted('vendor','v'),'financial_livemode'),
         'shared store accounts persist between modes');
try{adminTrashNotDeleted('order','o;DROP');throw new RuntimeException('Invalid SQL alias allowed');}
catch(InvalidArgumentException $expected){}
$root=dirname(__DIR__);
$mode=file_get_contents($root.'/admin/transaction_control_api.php');
$admin=file_get_contents($root.'/admin/index.php');
$record=file_get_contents($root.'/api/v1/_record_visibility.php');
$dispatch=file_get_contents($root.'/api/v1/_smart_dispatch.php');
$frontend=file_get_contents($root.'/admin/transaction_control.php');
pmAssert(str_contains($mode,'if($current===1 && $requested===0)'),
         'Active TEST orders no longer block switching to LIVE');
pmAssert(str_contains($mode,'tcLiveCodPreflight($pdo)'), 'No LIVE activation with ambiguous old COD exposure');
pmAssert(str_contains($mode,'Unresolved COD incidents')&&str_contains($mode,'unresolved TEST/shared COD obligations'),
         'COD safety must protect legacy TEST cash liabilities without cancelling orders');
$integrations=file_get_contents($root.'/admin/integrations.php');
pmAssert(str_contains($integrations,'This integration page cannot bypass payment-mode safety checks'),
         'Legacy integration mode writes disabled');
$diagnostic=file_get_contents($root.'/deployment/check-financial-mode-isolation.php');
pmAssert(str_contains($diagnostic,"PHP_SAPI!=='cli'"),'Read-only mode diagnostic not exposed over HTTP');
pmAssert(str_contains($diagnostic,"'safe_to_auto_enable'=>false"),'Diagnostics must not automatically enable money movement');

pmAssert(!str_contains($mode,'Finish or cancel $active active transaction(s) before switching mode.'),
         'old destructive-feeling unconditional active guard removed');
pmAssert(str_contains($mode,"'records_deleted'=>false"),'Audit states preservation');
pmAssert(str_contains($mode,"['browser_payment_sessions'")&&str_contains($mode,"['ayoo_wallet_withdrawals'"),
         'Switch away from LIVE still protects unsettled real payment intents');
pmAssert(str_contains($record,"['order','pabili','pharmacy']")&&str_contains($record,'financial_livemode='),
         'API read visibility is scoped, including with no trash table');
pmAssert(str_contains($dispatch,'$financialMode=ayooFinancialLivemode()'),
         'Direct dispatch booking cannot cross modes');
pmAssert(str_contains($dispatch,'AND o.financial_livemode={$mode}') &&
         str_contains($dispatch,'a.state=\'queued\''),
         'Queued rider jobs cannot block riders in other mode');
pmAssert(str_contains($admin,'adminModeScopedPredicate($pdo,\'financial_adjustments\',\'fa\')'),
         'Admin finance list scoped');
pmAssert(str_contains($admin,'adminModeScopedPredicate($pdo,\'vendor_payout_requests\',\'vp\')'),
         'Admin vendor payout list scoped');
pmAssert(str_contains($admin,'adminModeScopedPredicate($pdo,\'rider_payout_requests\',\'rp\')'),
         'Admin rider payout list scoped');
pmAssert(str_contains($frontend,'Switching changes which payment environment is active'),
         'Explicit non-destructive mode switch information');
echo "TEST and LIVE transaction query isolation, non-destructive mode switch, and real-money holds verified.\n";
