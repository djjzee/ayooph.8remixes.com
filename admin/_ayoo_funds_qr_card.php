<?php
declare(strict_types=1);
/**
 * Authenticated Finance screen only. Read-only summary of one-time AYOO Funds
 * authorization and seller QR enrollments. This view NEVER moves money.
 */
if (!isset($pdo, $settings, $changes, $mode)) {
    throw new LogicException('AYOO Finance context required.');
}
$ayooQrEnabled = false;
$ayooQrGate = 'Not yet configured';
try {
    if ((int) $mode !== 1) {
        $ayooQrGate = 'LIVE mode required';
    } else {
        ayooSpV3LiveGate($pdo);
        $ayooQrEnabled = true;
        $ayooQrGate = 'Live provider authorization verified by server-side checks';
    }
} catch (Throwable $qrFailure) {
    // Do not print provider exceptions, API keys, account numbers or balances.
    $raw = (string) $qrFailure->getMessage();
    $reason = explode(':', $raw, 2)[0];
    $known = ['outbound_disabled', 'provider_capability_unverified',
        'provider_contract_unverified', 'outgoing_provider_adapter_unverified',
        'company_qr_contract_invalid'];
    $ayooQrGate = in_array($reason, $known, true)
        ? str_replace('_', ' ', $reason)
        : 'Provider readiness requires Finance review';
}
$ayooQrPendingContract = null;
$ayooQrPendingSwitch = null;
foreach ($changes as $entry) {
    if (($entry['status'] ?? '') !== 'pending' || ($entry['kind'] ?? '') !== 'settings') continue;
    $request = json_decode((string) ($entry['payload_json'] ?? ''), true);
    if (!is_array($request)) continue;
    if (isset($request['company_qr_contract']) && $ayooQrPendingContract === null) {
        $ayooQrPendingContract = (int) $entry['id'];
    }
    if (($request['model2_enabled'] ?? null) === 1
        && ($request['personal_enabled'] ?? null) === 1
        && $ayooQrPendingSwitch === null) {
        $ayooQrPendingSwitch = (int) $entry['id'];
    }
}
$ayooQrContract = json_decode((string) ($settings['provider_contract_json'] ?? ''), true);
$ayooQrContract = is_array($ayooQrContract) ? $ayooQrContract : [];
$ayooQrContractApproved = (int) ($ayooQrContract['approved_change_id'] ?? 0) > 0;
$ayooQrLive = $ayooQrEnabled && !empty($settings['model2_enabled'])
    && !empty($settings['personal_enabled']);
$ayooQrSellerCount = null;
try {
    // Counts independently approved registrations, not automatic provider entitlements.
    $sellerCount = $pdo->query("SELECT COUNT(DISTINCT b.vendor_id)
        FROM ayoo_pp_personal_qr_bindings b
        JOIN ayoo_sp_v3_recipients r ON r.vendor_id=b.vendor_id
          AND r.fingerprint COLLATE utf8mb4_bin=b.qr_fingerprint COLLATE utf8mb4_bin
          AND r.kind='personal_gcash' AND r.status='approved'
        WHERE b.status='approved' AND b.approved_by IS NOT NULL
          AND b.approved_by<>b.proposed_by");
    $ayooQrSellerCount = (int) $sellerCount->fetchColumn();
} catch (Throwable $ignored) {
    // Seller listing is optional and must not break Finance controls.
}
$ayooQrCap = (int) ($settings['personal_cap'] ?? 0);
$ayooQrFeeReserve = (int) ($settings['fee_reserve'] ?? 0);
?>
<section class="panel" id="ayoo-funds-activation" aria-label="AYOO Funds QR payments">
  <h2>AYOO Funds · QR Payments</h2>
  <p>One-time setup only. Once the verified company payout route and each seller QR are approved, the rider enters the actual store total, scans the registered QR, and confirms. No Finance form per order.</p>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px;margin:16px 0">
    <div style="border:1px solid #e4e0e9;padding:12px;border-radius:8px">
      <strong>Company payout</strong><p style="margin:6px 0 0"><?=e($ayooQrLive ? 'Enabled (subject to per-order checks)' : ($ayooQrPendingContract !== null ? 'Finance request #'.$ayooQrPendingContract.' pending' : ($ayooQrContractApproved ? 'Contract approved; activation checks pending' : 'Not activated')))?></p>
    </div>
    <div style="border:1px solid #e4e0e9;padding:12px;border-radius:8px">
      <strong>Approved personal GCash QR registrations</strong><p style="margin:6px 0 0"><?= $ayooQrSellerCount === null ? 'Unavailable' : (int) $ayooQrSellerCount ?> seller(s)</p>
    </div>
    <div style="border:1px solid #e4e0e9;padding:12px;border-radius:8px">
      <strong>PayMongo transaction fees</strong><p style="margin:6px 0 0">Paid by AYOO, not deducted from seller payout. Reserved fee: ₱<?=e(number_format($ayooQrFeeReserve / 100, 2))?>.</p>
    </div>
  </div>
  <p><strong>Payment amount:</strong> Rider-entered approved store total (not fixed at ₱15). Personal GCash cap: ₱<?=e(number_format($ayooQrCap / 100, 2))?> including reserved fee; company and daily limits also apply.</p>
  <p><strong>Provider check:</strong> <?=e($ayooQrGate)?>. QR approval does not by itself prove PayMongo outgoing API entitlement.</p>
  <?php if ($ayooQrPendingContract !== null): ?>
    <p><strong>Next:</strong> Request #<?= $ayooQrPendingContract ?> is already in the Finance queue. Do not submit the long contract form again. Have an independent reviewer verify the provider evidence before approving.</p>
  <?php elseif ($ayooQrPendingSwitch !== null): ?>
    <p><strong>Next:</strong> One-time activation request #<?= $ayooQrPendingSwitch ?> is awaiting another Finance reviewer. No payment is initiated by this request.</p>
  <?php elseif (!$ayooQrEnabled): ?>
    <p><strong>Next:</strong> Complete verified provider authorization and owner controls once, using the Advanced setup below. This page cannot bypass the emergency payment switch.</p>
  <?php elseif (!$ayooQrLive): ?>
    <form method="post" style="margin:10px 0">
      <input type="hidden" name="csrf" value="<?=e(csrfToken())?>">
      <input type="hidden" name="action" value="ayoo_funds_request_activation">
      <p>Provider checks passed. Submit one request for the two Finance settings; a second Finance admin must still approve.</p>
      <button class="btn primary" type="submit">Request one-time AYOO Funds activation</button>
    </form>
  <?php endif; ?>
  <p><a href="ayoo_instapay_test.php"><strong>Open InstaPay TEST Lab (no real money)</strong></a></p>
  <p><small>InstaPay TEST mode uses synthetic destination accounts. Your Rider App scanner remains the same; its approved seller QR maps to independently verified GCash account records. This TEST patch never authorizes real-money payouts.</small></p>
  <p><a href="smart_pabili_v3.php?view=finance&amp;section=approvals">Finance Approvals</a> · <a href="pabili_partners.php">Seller onboarding and QR verification</a> · <a href="smart_pabili_v3.php?view=finance&amp;section=rider-devices">Rider devices</a></p>
  <p><small>Important: The current provider contract is explicitly bound to one approved beneficiary. Other approved seller QRs can be recognized, but automatic live payout for additional sellers needs their own independently verified provider beneficiary binding. Unknown or unverified payments remain on HOLD; only PayMongo-confirmed success becomes STORE_PAID.</small></p>
</section>
