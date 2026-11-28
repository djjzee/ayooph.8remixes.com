<?php
declare(strict_types=1);
$root=dirname(__DIR__).'/api/v1/';
$flow=file_get_contents($root.'_pabili_order_flow.php');
$organizer=file_get_contents($root.'_store_organizer_dispatch.php');
$dispatch=file_get_contents($root.'_smart_dispatch.php');
$maintenance=explode('function ayooPabiliFlowPayload',explode('function ayooPabiliMaintain',$flow,2)[1],2)[0];
$timeout=explode('/** Rider and customer tracking',explode('function ayooSoDispatchTimeout',$organizer,2)[1],2)[0];
foreach([
 'No elapsed-time cancellation in Pabili maintenance'=>!str_contains($maintenance,'ayooPabiliCancel(')&&str_contains($maintenance,'search-delay'),
 'No elapsed-time cancellation in organizer dispatch'=>!str_contains($timeout,'ayooSpCancelOperational(')&&!str_contains($timeout,"status='cancelled'")&&!str_contains($timeout,'DELETE FROM'),
 'API declares no automatic cancellation'=>str_contains($flow,"'auto_cancel_after_seconds'=>null"),
 'Explicit customer cancellation remains'=>str_contains($flow,'function ayooPabiliCancel('),
 'Individual expired offers still rotate'=>str_contains($dispatch,"state='expired'"),
] as $label=>$ok){if(!$ok)throw new RuntimeException($label);echo 'PASS: '.$label.PHP_EOL;}
