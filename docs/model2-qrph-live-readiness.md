# AYOO Model 2 QR Ph — live-money go/no-go checklist

**Status:** QR Ph scan-and-inspect only. LIVE OUTGOING TRANSFERS DISABLED.

## ₱5 single-store live COD pilot — prepared but NOT activated

The secured V3 order flow has a separate, fail-closed allowlist for the scenario
"AYOO pays store through QR Ph; rider collects full customer COD." It remains
INOPERABLE until the approved PayMongo outgoing QR adapter and account entitlement
have been independently verified. Do not bypass the adapter guard.

- `AYOO_V3_LIVE_COD_PILOT_ENABLED` — defaults to 0 (OFF).
- `AYOO_V3_LIVE_COD_PILOT_VENDOR_ID` — absent/0 blocks all stores.
- `AYOO_V3_LIVE_COD_PILOT_RIDER_ID` — absent/0 blocks all riders. Assigned riders must match.
- `AYOO_V3_LIVE_COD_PILOT_MAX_CENTS` — defaults to 500 (₱5); hard maximum is also 500.
- Even after configured, checkout requires `ayooSpV3CanCheckout` and its independently approved
  PayMongo contract, existing audited enrollment, verified device, near-store GPS, exact
  cashier total, rider COD credit and daily risk limits.

**Actual ₱5 settlement example:** goods cost ₱5, AYOO service+delivery share ₱30,
rider earning ₱20. Customer hands rider ₱55; rider keeps ₱20 and must remit
**₱35** to AYOO (₱5 advanced goods + ₱30 commissions). Starting COD capacity
₱2,000 becomes ₱1,965 until verified remittance. Outbound PayMongo
transaction fees are separate company expenses and require an actual provider fee quote.

**Guarded transaction sequence:**
1. APPROVED PayMongo outgoing transfer actually succeeds to verified seller
   (not a payment screenshot, stale QR, queued response or fabricated status).
2. Pickup evidence shows exact ₱5 receipt and purchased items.
3. Customer COD ₱55 is confirmed by rider, then dropoff photo taken and delivered.
4. Rider physically returns verified ₱35 to AYOO using Phase 5 remittance.
5. Finance/gateway confirms and allocates the **NET** receipt to this order.
6. Only then does the V3 ledger recognize AYOO recovery/platform share and
   mark rider ₱20 as **cash already retained**, not a new withdrawable wallet earning.
7. Pending, failed, cancelled, unknown or disputed payments remain on hold.

**Never** use the normal QR-funded COD credit model for rider-own-cash purchases:
when the rider spent their own ₱5 and received COD ₱55, AYOO receives
commissions only (₱30), not the store reimbursement twice.

The old guessed `/v3/qr/mpm/execute` endpoint has been removed from live
execution. Current public PayMongo guidance documents Wallet/Transfers and
QR sending generally, but does not sufficiently verify the account-specific
raw-QR send request, identity fields, response/fee/status contract for AYOO.
Do not substitute Payment Acceptance's `/v3/qr/mpm/generate`: it GENERATES
a receiver QR, not a transfer to the seller.

**Independent test available today:** with an Enabled PayMongo Wallet, use
the PayMongo Dashboard's authorized `Money Movement → Wallets → Send Funds →
Scan QRPh Code` for a **manual** ₱5 test to an independently verified account
you control, reviewing the fee first. This does not test the AYOO Rider
app, COD system or automated wallet transfer. Save bank/PayMongo receipt for
comparison. If the dashboard has no Send Funds QR option, verify Wallet
capability with PayMongo rather than trying a guessed API.

Provider docs:
- https://docs.paymongo.com/docs/money-movement-disbursements
- https://docs.paymongo.com/docs/money-movement-quick-start
- https://docs.paymongo.com/docs/money-movement-moving-money-with-api
- https://docs.paymongo.com/docs/money-movement-go-live-checklist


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
