# AYOO production-only cutover (November 21, 2026)
This repository's Admin no longer offers payment environment switching, sandbox funds,
database switching, online Model 2 tests, or financial reset operations. Legacy
URLs fail closed or redirect to a READ-ONLY LIVE production status page.

## Important
This code is NOT itself a command to activate live PayMongo or change databases.
It MUST NOT silently switch existing customers to real-money charging.
The production MySQL credentials, `config/environment.php`, PayMongo secrets,
merchant QR entitlement and live webhooks are SERVER-SPECIFIC and are not in Git.

## Required operational order
1. Export the current live DB via phpMyAdmin, restrict backup access, and restore-test.
   Preserve all customer/rider/vendor logins, KYC, profiles, catalogs and branches.
2. Before deploying this UI retirement, inspect and reconcile ALL pending orders,
   unsettled COD, wallet balances, topups and PayMongo receipts. Only remove verified
   fake/demo ledger data via the EXISTING authenticated TEST-only reset, if its
   preflight passes. Do not discard REAL or unknown transactions to get a zero.
3. Confirm official live PayMongo public/secret and webhook signing credentials
   are configured in the server-side private configuration; verify callback endpoint
   and paid/failed/expired flows. Do not turn on outgoing merchant QR transfers yet.
4. Use the EXISTING Master Admin mode activation process while the old controls
   are still deployed, once there are no active affected transactions and the
   gateway has passed its checks. Confirm the Admin shows LIVE mode.
5. On the LIVE SERVER, turn on `AYOO_PRODUCTION_LOCK=1` in the private server
   environment configuration. The production-only Admin routes are also
   disabled in source, providing a separate defensive layer.
6. Only after 1-5 and source-code backup: **Update from Remote** then
   **Deploy HEAD Commit**. The cPanel script compares allowed live SHA baselines,
   lints PHP, and rolls back if any staged copy fails. Deploy does not write SQL.
   Do not keep retrying if a baseline differs; inspect the deploy log.
7. Verify `/admin/transaction_control.php` reports LIVE ENABLED,
   CONFIGURED, and production lock ON; check Admin 200/302 and customer/rider
   API health. Test a low-value real transaction and reconciliation with a
   documented rollback plan before public rollout.

## Preserved live functionality
- Real order histories, live wallet/COD ledgers, payouts, real provider receipts,
  accounts, rider identity verification and app APIs are NOT automatically reset
  or migrated by this change.
- Payment-mode markers in finance code remain for historical accounting and
  safety checks. Do not remove them or convert historic TEST rows to LIVE.
- Development testing belongs on a separately provisioned subdomain, sanitized
  separate MySQL DB, separate test merchant keys, and isolated webhooks.
- Outgoing merchant QR transfer restrictions must remain enabled until an
  separately audited provider integration is approved.

## Troubleshooting
If Production Status says ACTIVATION REQUIRED or NOT ENABLED, do not claim
the site is processing real money. Inspect private environment configuration.
If Namecheap PHP CLI gets MySQL Error 1045, use the working website context
for non-destructive readiness checks; never expose config credentials in chat.
The GitHub repository does not have access to Namecheap cPanel, PayMongo,
or production MySQL accounts and cannot switch their secrets or balances.
