# AYOO live-first launch and future TEST copy

This repository currently does **not** carry the production `config/database.php` or `config/environment.php` files. They are server-specific and must never be committed to Git. Therefore a GitHub merge cannot itself switch Namecheap's live MySQL DB or change PayMongo to LIVE.

## Decision

- **Existing production website and database:** keep all real registered customers/riders, verifications, vendor accounts, products, branches and service rules.
- **TEST financial data:** remove only after verifying provider status, COD liabilities and taking a full restorable database snapshot. Do not run blanket TRUNCATE/DELETE or reset accounts.
- **LIVE balances:** must represent verified real PayMongo transactions, not the simulated purchase fund or TEST rider COD limit.
- **Later TEST copy:** separate subdomain + separate MySQL DB + separate TEST keys/webhook endpoint. Sanitize PII and auth tokens. Do not clone production API secrets.

## Safe launch sequence (manual operations only; never automatically run by deployment)

1. Take a full Namecheap database dump **and restore-test it** in a restricted local/staging environment; snapshot existing website files and private configuration. Confirm backups are encrypted and access-controlled.
2. On the production server, read-only audit: `php deployment/check-financial-mode-isolation.php`. Review outstanding TEST COD obligations, remittances, payment sessions, wallet events, active merchant payment attempts, and any real provider receipts. **Do not assume a DB row has no real value just because it is tagged TEST.**
3. Verify that the three unfinished demo orders are not real/paid obligations. If there is any doubt, retain and reconcile; do not silently flip mode or delete.
4. For a zero financial start, use a reviewed, backup-first **TEST-only** cleanup and verify its results. The existing Admin `Reset Sandbox Data` has safety checks, but it is not a substitute for the audit. Avoid reset if any live/unclassified financial record is present.
5. Verify all LIVE incoming PayMongo keys/webhook and the payment account. Switch **payment acceptance**, not database credentials, via authorized Admin flow. **Keep the Smart Pabili outbound merchant QR kill switch ON.**
6. Run a small real customer payment, ensure exactly one confirmed provider payment, matching order status and ledger posting, and verify refunds/failed payments with signed webhook replay tests.
7. Only after a successful launch and backup, configure `AYOO_PRODUCTION_LOCK=1` **on the LIVE server**. This code locks the Admin TEST payment switch and Sandbox Reset routes, but does not prevent independent server-credential changes.
8. Later create the TEST subdomain/site with its own `config/database.php`, sanitized separate database, TEST-only PayMongo credentials, separate webhook endpoint and email/push disablement. Configure `AYOO_STAGING_APP_URL=https://test.ayooph.8remixes.com` on the live server. The Admin **Switch Database** page will then show a navigation link. It never hot-swaps PDO credentials of active customer/rider requests.

## Deployment and rollout boundaries

- `Update from remote` and `Deploy HEAD Commit` only update source files according to Namecheap's deployment configuration. They do NOT automatically apply any MySQL cleanup or create a separate DB.
- Keep production checkout in maintenance until verified. Do not enable automatic outgoing QR disbursements without a documented live PayMongo API contract, ownership and fee verification, and a tested rollback plan.
- If a LIVE payment arrives during a mode change, keep webhook handlers available until reconciled; don't let an unrelated TEST switch cause a loss of real receipts.
- The Admin database navigator is deliberately **read-only**. It does not reset accounts, modify DB connections, accept arbitrary redirect URLs, or send PayMongo requests.
