# AYOO Model 2 QR Ph — live-money go/no-go checklist

**Status:** QR Ph scan-and-inspect only. LIVE OUTGOING TRANSFERS DISABLED.

Do **not** set `AYOO_MODEL2_OUTBOUND_KILL_SWITCH=0`, `AYOO_MODEL2_OWNER_LIVE_AUTHORIZED=1`, force `qr_live_enabled`, guess a provider schema SHA, bypass `ayooSpV3LiveGate`, or treat an unsupported QR image as a payable recipient.

## Currently supported

- ML Kit can read QR barcodes as text from many brands. The backend validates *interoperable QR Ph EMV TLV* (CRC, PHP currency, PH country, static/dynamic amount).
- Server `inspect_qr` returns only its independently approved recipient name, never the QR embedded display name; it does not reserve, authorize, enqueue or send money.
- AYOO Partner / vetted branch: approved, branch-bound recipient fingerprint only, independent two-person Finance enrollment/rotation.
- Other Pabili: QR Ph can be scanned; unregistered recipient is placed on Finance review hold. Do not auto-trust merchant / personal QR solely from the printed sticker.
- Personal GCash QR: existing V3 enhanced review **only** for independently enrolled verified Pabili partners, plus order-specific approval, a low cap and verified account association. This is not an open P2P payment entitlement.
- Unsupported proprietary QR code or QR Ph without independently verifiable recipient data: do not send funds. Use rider own-cash flow with receipt and reimbursement controls if permitted by that order.
- Unknown/pending payment never gets an automatic retry or cash/Float replacement. Confirm provider-side final status first.
- QR Ph is not a guarantee that the receiving bank/e-wallet or the AYOO PayMongo Wallet has permission for outgoing transfers.

## Live provider integration still required (account-specific)

1. PayMongo verifies AYOO's **activated funded Wallet** and QR Ph outbound P2M/P2P entitlement, current limits, fees and account type.
2. Obtain actual, documented outbound send API contract and **recipient identity verification**. The code's placeholder `/v3/qr/mpm/execute` is not an approved production contract; never enable it just because it is in a PHP function.
3. Verify real response ID, recipient ID/fingerprint, fee, success/pending/failed, webhook signature, replay protection, idempotency and authoritative polling with scrubbed account-specific fixtures.
4. Complete the provider response contract adapter and review the schema hash out of band with two independent Finance/security approvers. Keep the kill switch default **ON** until approval.
5. Verify server-only live secret keys and webhook signing secrets. No keys/QR payloads in Android, GitHub, logs, crash reporting or screenshots.
6. Rehearse: dynamic amount mismatch, static exact total, partner QR swap, unknown personal QR, duplicate scan, timeouts, pending/unknown, stale balances, provider declined, merchant complaint, refund/reversal, cash fallback, COD ledger, rider account compromise.
7. Use an independently verified company-controlled recipient for the initial very low-value funded test. Record the actual bank/PayMongo debit and receipt as evidence before a tightly limited pilot.
8. Monitor the first live transactions through a controlled manual Finance approval queue with emergency disable and reconciliation; do not run uncontrolled automatic outgoing payments.
9. Separate incoming customer QR Ph acceptance from outbound wallet disbursements. Incoming `payment.paid` does not prove outgoing recipient payment.
10. Signed AAB `versionCode=31` must be tested on physical rider devices with camera permission and slow/network-disconnected scenarios before any Play rollout.

References:
- https://docs.paymongo.com/docs/money-movement-disbursements
- https://docs.paymongo.com/docs/money-movement-quick-start
- https://docs.paymongo.com/docs/payment-acceptance-qr-ph

**Release decision:** QR scan-and-review can be tested/deployed while outbound transfers remain OFF. Production QR sending is **NO-GO** until all provider and reconciliation controls above are proven, not assumed.
