<?php
declare(strict_types=1);

/**
 * A missing/malformed allocation is not a zero-value settlement.
 * Return null and leave the financial record unchanged until reconciled.
 */
function adminDecodeSettlementAllocation(mixed $raw): ?array
{
    if (!is_string($raw) || trim($raw) === '') return null;
    try {
        $allocation = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        return null;
    }
    if (!is_array($allocation)) return null;

    foreach ([
        'handling_cents',
        'delivery_commission_cents',
        'rider_earning_cents',
        'tip_cents',
        'pickup_expense_cents',
        'developer_share_cents',
    ] as $key) {
        // These values are emitted as integer centavos by the settlement engine.
        if (!array_key_exists($key, $allocation) || !is_int($allocation[$key])) return null;
    }
    if (isset($allocation['disbursement_fee_cents']) &&
        !is_int($allocation['disbursement_fee_cents'])) return null;
    return $allocation;
}
