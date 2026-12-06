<?php
declare(strict_types=1);
/**
 * AYOO PayMongo QR Ph outbound reconciliation (v2), server-only.
 * Pure validation helpers: this file NEVER sends money or writes to the DB.
 * A transfer can become STORE_PAID only after a trusted GET /v2/transfers/{id}
 * with the exact approved source/destination, reference, amount, fee and status.
 */

/** Parse a Transfer resource, including the documented v2 data.transfers array. */
function ayooQrLiveTransferResource(array $response): array {
    $body = $response['data'] ?? $response;
    if (!is_array($body)) throw new RuntimeException('qr_transfer_response_invalid');
    if (isset($body['transfers'])) {
        if (!is_array($body['transfers']) || !array_is_list($body['transfers']) || count($body['transfers']) !== 1)
            throw new RuntimeException('qr_transfer_batch_ambiguous');
        $body = $body['transfers'][0];
    }
    if (!is_array($body)) throw new RuntimeException('qr_transfer_resource_invalid');
    $attrs = $body['attributes'] ?? $body;
    if (!is_array($attrs)) throw new RuntimeException('qr_transfer_attributes_invalid');
    return ['id' => $body['id'] ?? $attrs['id'] ?? null, 'attributes' => $attrs];
}

/**
 * Accept only exact, independently reviewed live outgoing transfer values.
 * Provider's merchant/reference/account IDs must be present, NEVER inferred.
 */
function ayooQrLiveNormalize(array $response, array $attempt, array $contract): array {
    $resource = ayooQrLiveTransferResource($response);
    $id = $resource['id'];
    $a = $resource['attributes'];
    $source = $a['source_account'] ?? null;
    $dest = $a['destination_account'] ?? null;
    if (!is_string($id) || preg_match('/^tr_[A-Za-z0-9_-]{6,120}$/D', $id) !== 1
        || !is_array($source) || !is_array($dest)) {
        throw new RuntimeException('qr_transfer_identity_missing');
    }
    if (($a['livemode'] ?? null) !== true
        || ($a['currency'] ?? null) !== 'PHP'
        || ($a['merchant_id'] ?? null) !== ($contract['merchant_id'] ?? null)
        || ($a['reference_number'] ?? null) !== ($attempt['reference_number'] ?? null)
        || !is_int($a['amount'] ?? null) || $a['amount'] !== (int) $attempt['amount_cents']
        || (int) ($attempt['recipient_id'] ?? 0) !== (int) ($contract['recipient_id'] ?? -1)
        || ($source['bic'] ?? null) !== 'PAEYPHM2XXX'
        || !is_string($source['number'] ?? null)
        || !hash_equals((string) $contract['source_account_sha256'], hash('sha256', $source['number']))
        || ($dest['bic'] ?? null) !== ($contract['recipient_bic'] ?? null)
        || !is_string($dest['number'] ?? null)
        || !hash_equals((string) $contract['recipient_account_sha256'], hash('sha256', $dest['number']))) {
        throw new RuntimeException('qr_transfer_binding_mismatch_hold');
    }
    // PayMongo docs show fee as integer in JSON examples and as "string" in
    // schema reference. A decimal amount is ambiguous, so accept digits only.
    $feeRaw = $a['fee'] ?? null;
    if (is_int($feeRaw)) $fee = $feeRaw;
    elseif (is_string($feeRaw) && preg_match('/^[0-9]{1,8}$/D', $feeRaw)) $fee = (int) $feeRaw;
    else throw new RuntimeException('qr_transfer_fee_unit_unverified_hold');
    $status = $a['status'] ?? null;
    if ($fee < 0 || $fee > (int) $attempt['fee_cents']
        || !in_array($status, ['pending', 'succeeded', 'failed'], true)) {
        throw new RuntimeException('qr_transfer_fee_or_status_unverified_hold');
    }
    return [
        'provider_id' => $id,
        'reference_number' => (string) $attempt['reference_number'],
        'amount_cents' => (int) $a['amount'],
        'fee_cents' => $fee,
        'status' => (string) $status,
        'recipient_id' => (int) $attempt['recipient_id'],
        'livemode' => 1,
        'outgoing' => true,
        'simulated' => false,
        'sandbox' => false,
    ];
}

/** One authoritative retrieval, never trust POST/QR paid label as settlement. */
function ayooQrLiveGetTransfer(string $id, array $attempt, array $contract, callable $http): array {
    if (!preg_match('/^tr_[A-Za-z0-9_-]{6,120}$/D', $id))
        throw new RuntimeException('qr_transfer_id_unrecognized_hold');
    $resource = $http('GET', '/v2/transfers/' . rawurlencode($id), null, null);
    $verified = ayooQrLiveNormalize($resource, $attempt, $contract);
    if (!hash_equals($id, $verified['provider_id']))
        throw new RuntimeException('qr_transfer_id_mismatch_hold');
    return $verified;
}

/** Read-only fallback if the POST acknowledgement has no usable transfer ID. */
function ayooQrLiveLookup(array $attempt, array $contract, callable $http, ?string $hintId = null): array {
    $ref = (string) ($attempt['reference_number'] ?? '');
    if (!preg_match('/^AYM2[A-F0-9]{20}$/D', $ref))
        throw new RuntimeException('qr_transfer_reference_invalid');
    $knownId = (string) ($attempt['provider_id'] ?? '');
    if (preg_match('/^tr_[A-Za-z0-9_-]{6,120}$/D', $knownId)) {
        return ayooQrLiveGetTransfer($knownId, $attempt, $contract, $http);
    }
    if ($hintId !== null && preg_match('/^tr_[A-Za-z0-9_-]{6,120}$/D', $hintId)) {
        return ayooQrLiveGetTransfer($hintId, $attempt, $contract, $http);
    }
    $response = $http('GET', '/v2/transfers?limit=20&reference_number=' . rawurlencode($ref), null, null);
    $data = $response['data'] ?? $response;
    $list = is_array($data) ? ($data['transfers'] ?? $data) : null;
    if (!is_array($list) || !array_is_list($list))
        throw new RuntimeException('qr_transfer_list_unrecognized_hold');
    $matches = [];
    foreach ($list as $entry) {
        if (!is_array($entry)) continue;
        $attrs = $entry['attributes'] ?? $entry;
        if (is_array($attrs) && ($attrs['reference_number'] ?? null) === $ref) $matches[] = $entry;
    }
    if (count($matches) !== 1) throw new RuntimeException('qr_transfer_lookup_ambiguous_hold_no_resend');
    $id = $matches[0]['id'] ?? ($matches[0]['attributes']['id'] ?? null);
    if (!is_string($id)) throw new RuntimeException('qr_transfer_list_id_missing_hold');
    return ayooQrLiveGetTransfer($id, $attempt, $contract, $http);
}

/** Extract an ID hint only. The ID is verified through a separate GET. */
function ayooQrLivePostTransferHint(array $post): ?string {
    $data = $post['data'] ?? $post;
    if (!is_array($data)) return null;
    $attrs = $data['attributes'] ?? $data;
    $meta = is_array($attrs) ? ($attrs['metadata'] ?? null) : null;
    $possibilities = [
        $data['transfer_id'] ?? null, $attrs['transfer_id'] ?? null,
        is_array($meta) ? ($meta['transfer_id'] ?? null) : null,
    ];
    if (!empty($data['transfers']) && is_array($data['transfers']) && count($data['transfers']) === 1)
        $possibilities[] = $data['transfers'][0]['id'] ?? null;
    $possibilities[] = $data['id'] ?? null;
    foreach ($possibilities as $item) {
        if (is_string($item) && preg_match('/^tr_[A-Za-z0-9_-]{6,120}$/D', $item)) return $item;
    }
    return null;
}

function ayooQrLiveReconcileCreate(array $post, array $attempt, array $contract, callable $http): array {
    if (isset($post['errors']) && count((array) $post['errors']) > 0)
        throw new RuntimeException('qr_provider_creation_rejected_hold');
    return ayooQrLiveLookup($attempt, $contract, $http, ayooQrLivePostTransferHint($post));
}

/** Validate the intended company wallet in PayMongo's own GET response. */
function ayooQrLiveAvailableBalance(array $response, array $contract): ?int {
    $data = $response['data'] ?? $response;
    $rows = is_array($data) ? ($data['wallets'] ?? $data) : null;
    if (!is_array($rows)) return null;
    // PayMongo may return a single wallet resource rather than a collection.
    if (!array_is_list($rows)) {
        if (!is_string($rows['id'] ?? null)) return null;
        $rows = [$rows];
    }
    foreach ($rows as $entry) {
        if (!is_array($entry)) continue;
        $a = $entry['attributes'] ?? $entry;
        if (!is_array($a)) continue;
        if (($entry['id'] ?? ($a['id'] ?? null)) !== ($contract['wallet_id'] ?? null)
            || ($a['merchant_id'] ?? null) !== ($contract['merchant_id'] ?? null)
            || ($a['livemode'] ?? null) !== true || ($a['status'] ?? null) !== 'activated'
            || (isset($a['is_default']) && $a['is_default'] !== true)) continue;
        $balance = $a['balance'] ?? null;
        if (!is_array($balance)) return null;
        $available = $balance['available'] ?? ($a['available_balance'] ?? null);
        if (is_int($available)) return $available >= 0 ? $available : null;
        if (is_string($available) && preg_match('/^[0-9]{1,12}$/D', $available)) return (int) $available;
        return null;
    }
    return null;
}
