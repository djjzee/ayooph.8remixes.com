# AYOO Pay integration

AYOO Pay is the account ledger for Customers, Vendors and Riders. PayMongo
holds and moves actual merchant funds; the application maintains each user's
centavo balance, transaction history and withdrawal holds. TEST and LIVE have
separate databases, credentials, source-account settings and wallet cookies.

## Setup

1. Import `database/027_ayoo_wallet.sql` after migrations 001–026 in each environment.
   TEST was installed and checked during this patch. LIVE is not installed here.
2. In PayMongo, enable an external-transfer-capable wallet under Money Movement.
   Existing checkout credentials alone do not provision a transfer source account.
3. In AYOO Admin → AYOO Pay, save the PayMongo-provisioned account number,
   account name and BIC for the current environment. An unambiguous source wallet
   can alternatively be discovered via PayMongo's Wallet API. If multiple wallets
   exist, set `PAYMONGO_TEST_WALLET_ID` or `PAYMONGO_LIVE_WALLET_ID` in environment
   settings. Never put API keys in the source-account form.
4. Register `/api/v1/wallet/webhook.php` for `checkout_session.payment.paid`, with
   the matching environment webhook secret. The wallet return page also verifies
   paid top-ups server-side. Transfer callbacks are generated per withdrawal and
   verify status using PayMongo's transfer API.
5. Use a public HTTPS `AYOO_PUBLIC_URL` on hosting when it cannot be inferred from
   the request. Callback/webhook URLs must be reachable by PayMongo.

## Money flows

- Top-ups use PayMongo Checkout v2 creation and v1 session retrieval, verified
  against the actual TEST API, and only merchant-activated funding methods.
  Pass-on fees are disabled. A verified paid amount credits the full requested
  amount. The actual provider fee is recorded against AYOO, not the user.
- Wallet checkout atomically debits the customer into escrow. Food/Mart orders
  support wallet payments in both browser checkout and Customer app checkout.
  Pharmacy charges the final quote when the customer accepts it. Pabili reserves
  the estimated amount and returns any difference for a cheaper actual purchase.
  A rider cannot silently exceed a wallet customer's authorized Pabili budget.
- Completed, paid digital orders credit the vendor's net sale after the existing
  AYOO commission; rider earnings are credited separately. Digital Pabili also
  reimburses the rider's actual purchase cost. Future COD vendor sales are not
  credited again as digital funds because cash has already been collected.
- Cancelled wallet payments are returned exactly once. Order edits adjust escrow
  and customer balance together. Settled completed orders require reviewed
  financial adjustments instead of automatic cancellation refunds.
- Pre-migration earnings are carried into opening balances using a snapshot of
  legacy deliveries. Previously paid and reserved legacy payouts are deducted.
  Legacy history remains readable. Historical cash earnings may need operational
  reconciliation/funding before they can be paid from the PayMongo merchant wallet.
- New withdrawals go through AYOO Pay, use PayMongo's receiving-institution
  lists and require the account's password. Vendor minimum payout settings remain
  in effect. The requested amount is reserved and an authorized admin approves
  the transfer. Recipient amount equals requested amount; AYOO pays the rail fee.
- Pending and ambiguous transfers are never automatically resent. Confirmed
  success settles the hold; confirmed failure/rejection releases it. If an API
  timeout leaves no transfer ID, use the matching PayMongo transfer ID in the
  Admin reconciliation field. Never retry an unresolved dispatch manually.
- Existing mobile GCash order options still represent the existing pending-payment
  workflow. PayMongo-backed wallet funding plus Wallet checkout is the newly
  connected mobile digital payment path; an unconfirmed GCash order earns no
  spendable wallet credit.

## Access and apps

Vendor web registration is `/vendor/register.php`, linked as “Become an AYOO
Partner.” The same backend account and approval process is used by Vendor Android.

Each Android account screen opens the shared wallet via a one-use 60-second
handoff. Bearer tokens stay in API headers. Customer also has Wallet payment
options in Food/Mart, Pharmacy and Pabili. Install the newly built debug APKs to
test these changes; source patches do not update installed apps automatically.

The local Android browser bridge uses WAMP's `/ayoo` path for the default emulator
API host. Validate this against the device/emulator networking configuration.

## Validation

- `tests/wallet_ledger.php`: exact centavos, replay protection, insufficient funds,
  order settlement, order edits/refunds, reservation and AYOO-paid fees.
- `tests/wallet_paymongo.php`: provider-response fixtures for pending/paid top-ups,
  amount mismatch, transfer success/failure, fee absorption, signatures and mode.
  Fixtures do not move external money.
- `tests/wallet_pages.ps1`: Vendor fields, CSRF, public pages, API authentication,
  callbacks and private-storage access restrictions.
- All three Android debug builds passed. PayMongo TEST Checkout v2 creation passed.
  Actual paid top-up simulation, actual transfers, live deployment and rendered
  browser/device QA remain unverified. The browser automation runtime was unavailable.

CLI tools are protected from web access; snapshots/backups are in private storage.
