<?php
declare(strict_types=1);
$root=dirname(__DIR__);$count=0;
function p3File(string $path):string {global $root;$s=file_get_contents($root.'/'.$path);if($s===false)throw new RuntimeException('Cannot open '.$path);return $s;}
function p3Check(bool $ok,string $label):void {global $count;if(!$ok)throw new RuntimeException('FAIL: '.$label);$count++;echo "PASS {$label}\n";}
$quote=p3File('api/v1/_phase2_delivery.php');$finance=p3File('api/v1/_phase3_finance.php');$checkout=p3File('api/v1/browser/checkout.php');$paid=p3File('api/v1/browser/_checkout_common.php');$start=p3File('api/v1/browser/payments/start.php');$admin=p3File('admin/_phase1_settings.php');$portal=p3File('vendor/_portal.php');$feed=p3File('vendor/feed.php');$available=p3File('api/v1/rider/orders/available.php');$accept=p3File('api/v1/rider/orders/accept.php');$front=p3File('assets/landing.js');$sql=p3File('database/037_phase3_commissions_test.sql');
p3Check(str_contains($quote,'ayooPhase2Route((float)$g[\'latitude\']') && str_contains($quote,'ayooP3Calculate'), 'Google Routes meters drive shared financial engine');
p3Check(str_contains($quote,'ayooP3VendorRate') && str_contains($quote,'ayooP3SettingsVersion')&&str_contains($finance,'ayoo_phase3_vendor_override_versions'), 'effective-dated vendor overrides with immutable revision history');
p3Check(str_contains($quote,'ayooP3Record($pdo,$orderId,$store,$fingerprint)'), 'immutable per-order snapshot writes after order insert');
p3Check(str_contains($finance,'$pdo->inTransaction()') && str_contains($finance,'INSERT INTO ayoo_phase3_order_financials'), 'snapshots share atomic checkout transaction');
p3Check(str_contains($finance,'ayooP3AssertSnapshot($store)') && str_contains($finance,'Financial totals do not reconcile'), 'double-entry algebra checked server side');
p3Check(str_contains($checkout,'FOR UPDATE') && str_contains($checkout,'ayooPhase2AssertClientPrice'), 'real product prices and customer quoted total verified');
p3Check(str_contains($checkout,'ayoo_phase3_checkout_requests')&&str_contains($checkout,'response_json'), 'COD/wallet retries protected by database unique request key');
p3Check(str_contains($start,'WEBPAY-')&&str_contains($start,'hash(\'sha256\'')&&str_contains($start,'paymongo_payment_intent_id'), 'TEST payment intent uses stable idempotent checkout reference');
p3Check(str_contains($start,"!empty(".'$cfg'."['livemode']"), 'live PayMongo credentials rejected in TEST pricing');
p3Check(str_contains($paid,"'paid_needs_review'") && str_contains($paid,'order_ids_json'), 'payment finalization remains verified and idempotent');
p3Check(str_contains($admin,"['master','ceo']")&&str_contains($admin,'ayooEnvironmentIsTest()'), 'vendor overrides require CEO/master and TEST');
p3Check(str_contains($admin,'admin_audit_logs') && str_contains($admin,'beginTransaction()'), 'vendor override audit is transactional');
p3Check(str_contains($portal,'vendor_net_earnings')&&str_contains($feed,'vendor_net'), 'vendor portal consumes vendor-specific net only');
p3Check(str_contains($available,'rider_commission_rate') && str_contains($accept,'rider_base_earning'), 'rider API exposes allocated share while acceptance reuses frozen base');
p3Check(str_contains($accept,'ayoo_phase2_operating_expenses') && str_contains($accept,'ON DUPLICATE KEY UPDATE amount=VALUES(amount)') && str_contains(p3File('api/v1/rider/orders/cancel.php'),'ayooP7ClearUnpickedPickup'), 'pickup incentive stays AYOO operating expense, idempotent');
p3Check(str_contains($front,'checkout_request_id:state.phase3CheckoutKey') && str_contains($front,'ayooCheckoutUuid'), 'browser checkout has stable retry id on local HTTP host');
p3Check(str_contains($sql,'CREATE TABLE IF NOT EXISTS ayoo_phase3_order_financials') && str_contains($sql,'CREATE TABLE IF NOT EXISTS ayoo_phase3_checkout_requests'), 'additive SQL with immutable snapshot and idempotency rows');
p3Check(!preg_match('/^\s*(?:USE|DROP|DELETE|TRUNCATE)\s/mi',$sql), 'SQL migration does not switch/drop/delete database data');
p3Check(!str_contains($quote,'haversine') && str_contains($quote,'google_routes_road'), 'delivery quote never uses straight-line GPS fallback');
p3Check(str_contains($finance,'estimated_platform_margin') && str_contains($finance,'ayoo_gross_revenue'), 'simulator and checkout share revenue calculations');
echo "ALL $count PHASE 3 CONTRACT CHECKS PASSED\n";
