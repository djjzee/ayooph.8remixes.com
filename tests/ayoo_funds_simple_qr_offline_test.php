<?php
declare(strict_types=1);
/** Offline source and amount regression: never requires credentials or sends money. */
$base = dirname(__DIR__);
$payment = (string) file_get_contents($base . '/api/v1/_smart_pabili_v3_payments.php');
$v3 = (string) file_get_contents($base . '/api/v1/_smart_pabili_v3.php');
$admin = (string) file_get_contents($base . '/admin/smart_pabili_v3.php');
$helper = (string) file_get_contents($base . '/admin/_ayoo_funds_qr_card.php');
$bindingAdmin = (string) file_get_contents($base . '/admin/ayoo_personal_gcash_qr.php');
function checkSimple(bool $okay, string $what): void {
    if (!$okay) throw new RuntimeException('AYOO offline check failed: ' . $what);
}
checkSimple(str_contains($payment, 'ayooPersonalQrApproved($pdo'), 'exact seller QR approval');
checkSimple(!str_contains($payment, "kind='personal_first_use'"), 'no per-order first-use approval');
checkSimple(str_contains($payment, "(int)\$s['personal_cap']"), 'dynamic personal cap');
checkSimple(str_contains($payment, 'ayooSpV3CompanyRecipientMatches('), 'provider beneficiary binding');
checkSimple(str_contains($payment, "if(\$status==='succeeded')"), 'only confirmed success settles');
checkSimple(str_contains($payment, "'system:sp_disbursement_fees'=>\$fee"), 'AYOO bears recorded provider fee separately');
checkSimple(str_contains($v3, 'AYOO_MODEL2_OUTBOUND_KILL_SWITCH')
    && str_contains($v3, 'AYOO_MODEL2_OWNER_LIVE_AUTHORIZED'), 'owner/kill switches');
checkSimple(str_contains($admin, "require __DIR__.'/_ayoo_funds_qr_card.php'"), 'simple Finance UI included');
checkSimple(str_contains($admin, 'ayoo_funds_request_activation'), 'one-time activation handler');
checkSimple(str_contains($helper, 'company payout') || str_contains($helper, 'Company payout'), 'Finance summary');
checkSimple(!str_contains($bindingAdmin, 'action" value="review_first_use"')
    && !str_contains($bindingAdmin, "elseif(\$action==='review_first_use')"), 'seller QR onboarding has no order-specific Finance form');
require_once $base . '/api/v1/_smart_pabili_v3_orders.php';
checkSimple(ayooSpV3CompanyAmountAllowed(35000, 1000, 50000), 'rider-entered PHP350 plus fee within approved cap');
checkSimple(!ayooSpV3CompanyAmountAllowed(49000, 2000, 50000), 'reserved fee must fit within cap');
checkSimple(!ayooSpV3CompanyAmountAllowed(250000, 1000, 300000), 'hard company safety ceiling');
echo "PASS: one-time seller QR approval, dynamic amount, fee accounting, provider safeguards. No money sent.\n";
