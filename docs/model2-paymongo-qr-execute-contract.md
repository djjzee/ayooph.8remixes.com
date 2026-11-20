# AYOO QR Ph live-money pilot — verified create endpoint, UNVERIFIED settlement

## Verified official reference as of 2026-11-20
PayMongo documents:
- POST https://api.paymongo.com/v3/qr/mpm/execute
- Body: qr_string (required), amount (integer centavos, required even for dynamic QR), reference_number (optional, AYOO requires durable unique value).
- Idempotency-Key request header supported.
- Official API reference: https://docs.paymongo.com/reference/execute-mpm-qr
- Official test QR fixtures: https://docs.paymongo.com/docs/transfer-test-cases

WARNING: PayMongo's separate Wallet QR guide currently gives a conflicting example using POST /v2/qr/transfer, a transaction_reference_number and decimal peso amounts. Do not blend the two schemas; seek written confirmation of the correct account-specific version, supported QR modes, fee response and final status mapping. The V3 endpoint above is listed in the specific endpoint reference and is NOT proven to be entitled for AYOO's live Wallet.

The helper api/v1/_smart_pabili_paymongo_qr_contract.php prepares and validates the V3 request fully OFFLINE, with a hard 500-centavo purchase limit and approved recipient fingerprint matching. It has no API call, no live switch, no payment-result mutation. It is not used by the live rider payment flow.

## Required evidence before any live Rider POST
1. Confirm which PayMongo business profile/wallet funds AYOO, particularly if the Dashboard displays PlayMySong. A transfer from another business Wallet should not be assumed to be AYOO funding.
2. Verify wallet activated status, available balance AND quoted fee, daily outward limits and QR execution API entitlement using approved account credentials and provider support.
3. Independently vet the P2M merchant recipient account, approved store, fingerprint and permitted QR mode. Dashboard camera visibility alone does not prove server API entitlement.
4. With a non-production recipient and official test QR, run end-to-end status/reconciliation cases where permitted. Do not treat the POST response as confirmed credit.
5. Obtain real, scrubbed account-specific create response and final authoritative status/transfer evidence for success, pending, failure, timeout, duplicate reference, idempotent repeat and merchant receipt. Map provider identity to the scanned recipient.
6. Verify outgoing QR webhook signature, event scope, or authenticated GET provider transaction retrieval; never use incoming customer payment.paid to confirm outgoing merchant payment.
7. Add a real PayMongo execute adapter, durable provider ID, no-auto-retry unknown status and reconciliation worker. Review Finance logs and ledger including PayMongo outbound fee, customer COD and company recovered advance.
8. Only after reviewed integration may two approvers unlock the live kill switch for exactly one allowlisted merchant, rider and maximum ₱5 purchase.

## COD example — customer COD ₱55
- Goods paid by AYOO: ₱5.
- Rider cash earning (kept by rider): ₱20.
- AYOO and relevant developer platform shares: ₱30.
- Rider collects ₱55 cash, AYOO net remittance obligation is ₱35 (retail ₱5 recovered + fees/share ₱30).
- Starting rider COD capacity ₱2,000 → available ₱1,965 until verified remittance. A ₱35 remittance replenishes the capacity.
- Rider job history shows ₱20 cash-retained, but rider wallet withdrawable earning is zero for this COD job.
- Provider fee is a separate company cost and must not be fabricated or automatically deducted from rider capacity.

## Commands and deployment
- php tests/smart_pabili_paymongo_qr_contract_test.php (offline, no keys or money).
- QR scan/review may remain deployed.
- DO NOT enable AYOO_MODEL2_OUTBOUND_KILL_SWITCH=0 or AYOO_MODEL2_OWNER_LIVE_AUTHORIZED=1 merely due to a visible Dashboard Scan QR screen, wallet balance, or this new helper.
- Manual Dashboard transfer to a verified recipient may test Wallet outgoing permission, but cannot validate AYOO Rider automated payment or COD accounting.
