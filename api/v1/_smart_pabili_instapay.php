<?php
declare(strict_types=1);
/**
 * AYOO InstaPay bridge, stage 1 (TEST only). No LIVE API POST in this module.
 * The Rider App supplies the scanned QR. AYOO verifies its exact registered
 * fingerprint, then resolves a separately approved GCash name/number from the
 * seller registry. A raw QR string, phone typed by a rider or QR display label
 * is NEVER used directly as a payout destination.
 *
 * PayMongo transfer schema: POST /v2/batch_transfers, GET /v2/transfers/{id}.
 * One transfer per request; only `succeeded` verified via an independent GET
 * can be presented as successful. Never send real money from this TEST bridge.
 */

/** Strict independently approved beneficiary read. NO user-supplied payout number. */
function ayooIpVerifiedSeller(PDO $pdo, int $vendorId, string $fingerprint): array {
    if ($vendorId < 1 || !preg_match('/^[a-f0-9]{64}$/D', $fingerprint))
        throw new RuntimeException('instapay_seller_qr_invalid');
    if (!function_exists('ayooPersonalQrApproved') || !ayooPersonalQrApproved($pdo, $vendorId, $fingerprint))
        throw new RuntimeException('instapay_seller_qr_not_independently_approved');
    $q = $pdo->prepare("SELECT partner_id, account_source, account_id, original_review_id, identity_hash
        FROM ayoo_pp_personal_qr_bindings
        WHERE vendor_id=? AND qr_fingerprint COLLATE utf8mb4_bin=?
          AND status='approved' AND approved_by IS NOT NULL AND approved_by<>proposed_by
        LIMIT 1");
    $q->execute([$vendorId, $fingerprint]);
    $b = $q->fetch(PDO::FETCH_ASSOC);
    if (!$b) throw new RuntimeException('instapay_seller_account_binding_missing');
    // Both functions assert original GCash ownership review is still current.
    $partner = ayooPersonalQrPartner($pdo, (int)$b['partner_id']);
    $account = ayooPersonalQrAccount($pdo, (int)$b['partner_id'],
        (string)$b['account_source'], (int)$b['account_id']);
    if ((int)$partner['vendor_id'] !== $vendorId
        || (int)$account['review_id'] !== (int)$b['original_review_id']
        || !hash_equals((string)$b['identity_hash'], ppPersonalIdentity($account)))
        throw new RuntimeException('instapay_seller_identity_changed');
    $name = trim((string)$account['holder_name']);
    $number = trim((string)$account['mobile_number']);
    if (mb_strlen($name) < 2 || mb_strlen($name) > 180 || !preg_match('/^09[0-9]{9}$/D', $number))
        throw new RuntimeException('instapay_seller_gcash_details_invalid');
    // This exact BIC is checked against receiving institutions in PayMongo
    // before LIVE authorization. Never guess a different institution from QR.
    return [
        'name' => $name, 'number' => $number, 'bic' => 'GXCHPHM2XXX',
        'vendor_id' => $vendorId, 'fingerprint' => $fingerprint,
    ];
}

/** Find an activated TEST wallet; fail on ambiguous/incomplete data. */
function ayooIpTestWallet(array $response, ?string $requiredId = null): array {
    $raw = $response['data'] ?? null;
    if (!is_array($raw)) throw new RuntimeException('instapay_wallet_response_unknown');
    if (!array_is_list($raw)) $raw = [$raw];
    $matched = [];
    $seenTest = 0;
    $deactivated = 0;
    $incomplete = 0;
    foreach ($raw as $wallet) {
        if (!is_array($wallet)) continue;
        $a = is_array($wallet['attributes'] ?? null) ? $wallet['attributes'] : $wallet;
        $id = (string)($wallet['id'] ?? $a['id'] ?? '');
        $mode = $a['livemode'] ?? $wallet['livemode'] ?? null;
        $status = $a['status'] ?? $wallet['status'] ?? null;
        if (!preg_match('/^wallet_[A-Za-z0-9_-]{6,120}$/D', $id) || $mode !== false) continue;
        if ($requiredId !== null && $requiredId !== $id) continue;
        ++$seenTest;
        if ($status !== 'activated') { ++$deactivated; continue; }
        // PayMongo's documented wallet resource uses flat attributes.account_number
        // and attributes.available_balance; some expanded responses also carry
        // nested account/source_account and balance objects. Accept both, but
        // NEVER guess an account holder name or fabricate a wallet balance.
        $account = $wallet['account'] ?? $a['account'] ?? $a['source_account'] ?? [];
        if (!is_array($account)) $account = [];
        $number = (string)($account['account_number'] ?? $account['number']
            ?? $a['account_number'] ?? $wallet['account_number'] ?? '');
        $name = trim((string)($account['account_name'] ?? $account['name']
            ?? $a['account_name'] ?? $wallet['account_name'] ?? ''));
        $balance = $wallet['balance']['available'] ?? $a['balance']['available']
            ?? $a['available_balance'] ?? $wallet['available_balance'] ?? null;
        if (!preg_match('/^[0-9A-Za-z]{4,64}$/D', $number)
            || $name === '' || !is_int($balance) || $balance < 0) {
            ++$incomplete;
            continue;
        }
        $matched[] = [
            'id' => $id, 'number' => $number, 'name' => $name,
            'bic' => 'PAEYPHM2XXX', 'available_cents' => $balance,
        ];
    }
    if (count($matched) > 1) throw new RuntimeException('instapay_multiple_test_wallets_select_one');
    if (count($matched) === 0) {
        if ($incomplete > 0) throw new RuntimeException('instapay_test_wallet_fields_incomplete');
        if ($deactivated > 0) throw new RuntimeException('instapay_test_wallet_inactive');
        if ($requiredId !== null) throw new RuntimeException('instapay_requested_test_wallet_not_found');
        throw new RuntimeException('instapay_test_wallet_missing');
    }
    return $matched[0];
}

/** Create ONE synthetic TEST transfer. Exact rider amount is passed in cents. */
function ayooIpBuildTestTransfer(array $wallet, int $amountCents, string $reference, string $fixture): array {
    if (!in_array($fixture, ['999999990001', '999999990002'], true))
        throw new RuntimeException('instapay_only_published_test_fixtures_allowed');
    if ($amountCents < 100 || $amountCents > 30000)
        throw new RuntimeException('instapay_test_amount_out_of_bounds');
    if (!preg_match('/^AYIT[A-Z0-9]{12,32}$/D', $reference))
        throw new RuntimeException('instapay_test_reference_invalid');
    $number = (string)($wallet['number'] ?? '');
    $name = (string)($wallet['name'] ?? '');
    if (!preg_match('/^[0-9A-Za-z]{4,64}$/D', $number) || trim($name) === '')
        throw new RuntimeException('instapay_test_source_missing');
    $reserve = 1000; // Conservative TEST fee reserve, in centavos.
    if ((int)($wallet['available_cents'] ?? -1) < $amountCents + $reserve)
        throw new RuntimeException('instapay_test_wallet_insufficient_for_amount_and_fee');
    return ['transfers' => [[
        'provider' => 'instapay',
        'purpose' => 'Disbursement',
        'description' => 'AYOO InstaPay sandbox integration check',
        'reference_number' => $reference,
        'amount' => $amountCents,
        'currency' => 'PHP',
        'source_account' => [
            'number' => $number, 'name' => $name, 'bic' => 'PAEYPHM2XXX',
        ],
        'destination_account' => [
            'number' => $fixture, 'name' => 'AYOO TEST RECIPIENT',
            'bic' => 'GXCHPHM2XXX',
        ],
    ]]];
}

/** A POST acknowledgment is NOT proof of transfer success. */
function ayooIpBatchTransferId(array $response, string $reference): string {
    $root = $response['data'] ?? null;
    if (!is_array($root)) throw new RuntimeException('instapay_batch_response_unknown');
    $transfers = $root['transfers'] ?? null;
    if (!is_array($transfers) || !array_is_list($transfers) || count($transfers) !== 1)
        throw new RuntimeException('instapay_batch_count_invalid');
    $t = $transfers[0];
    if (!is_array($t)) throw new RuntimeException('instapay_batch_transfer_missing');
    $a = is_array($t['attributes'] ?? null) ? $t['attributes'] : $t;
    $id = (string)($t['id'] ?? $a['id'] ?? '');
    if (!preg_match('/^tr_[A-Za-z0-9_-]{6,120}$/D', $id)
        || ($a['reference_number'] ?? null) !== $reference)
        throw new RuntimeException('instapay_transfer_reference_mismatch');
    return $id;
}

/** Only a separately fetched transfer can establish success/failure. */
function ayooIpNormalizeTestTransfer(array $response, array $expected): array {
    $root = $response['data'] ?? null;
    if (!is_array($root)) throw new RuntimeException('instapay_get_response_unknown');
    $a = is_array($root['attributes'] ?? null) ? $root['attributes'] : $root;
    $id = (string)($root['id'] ?? $a['id'] ?? '');
    if (!preg_match('/^tr_[A-Za-z0-9_-]{6,120}$/D', $id)
        || $id !== ($expected['id'] ?? null)
        || ($a['livemode'] ?? null) !== false
        || ($a['provider'] ?? null) !== 'instapay'
        || ($a['currency'] ?? null) !== 'PHP'
        || ($a['reference_number'] ?? null) !== $expected['reference_number']
        || !is_int($a['amount'] ?? null) || $a['amount'] !== $expected['amount'])
        throw new RuntimeException('instapay_get_transfer_identity_mismatch');
    $source = $a['source_account'] ?? null;
    $dest = $a['destination_account'] ?? null;
    if (!is_array($source) || !is_array($dest)
        || ($source['bic'] ?? null) !== 'PAEYPHM2XXX'
        || !hash_equals((string)$expected['source_number'], (string)($source['number'] ?? ''))
        || ($dest['bic'] ?? null) !== 'GXCHPHM2XXX'
        || !hash_equals((string)$expected['destination_number'], (string)($dest['number'] ?? '')))
        throw new RuntimeException('instapay_get_transfer_beneficiary_mismatch');
    $fee = $a['fee'] ?? null;
    if (is_string($fee) && preg_match('/^[0-9]{1,8}$/D', $fee)) $fee = (int)$fee;
    if (!is_int($fee) || $fee < 0 || $fee > (int)$expected['fee_reserve_cents'])
        throw new RuntimeException('instapay_get_transfer_fee_unverified');
    $status = $a['status'] ?? null;
    if (!in_array($status, ['pending', 'succeeded', 'failed'], true))
        throw new RuntimeException('instapay_get_transfer_status_unknown');
    return [
        'id' => $id, 'status' => $status, 'amount_cents' => $a['amount'],
        'fee_cents' => $fee, 'reference_number' => $expected['reference_number'],
        'test_only' => true, 'money_sent' => false,
    ];
}
