# AYOO Phase 10 Production Procedure

Do not execute this procedure until every BLOCKED item in the readiness report is closed and the owner gives explicit approval for the named release, database, window, and operators.

## Pre-window

1. Assign release, database, finance/reconciliation, monitoring, and rollback owners. Record the approved source archive checksum.
2. Obtain authenticated production filesystem checksums and compare them with `phase10-file-deployment-manifest.md`. Resolve unexpected server-only customizations.
3. Export the production database consistently with routines/triggers/events, production uploads/media, environment/hosting configuration, and current website release. Encrypt and checksum each backup.
4. Restore every backup into an isolated target. Verify row counts, authentication-safe smoke tests, uploads, and reconciliation. A backup is not accepted until this succeeds.
5. Rehearse the exact four Phase 10 SQL files against that restored data and retain pre/post output.
6. Verify LIVE Google Routes/Places, OAuth redirects, Android package/SHA restrictions, PayMongo webhook/capabilities, HTTPS, CORS, trusted proxy/IP handling, scheduler, permissions, alerts, and automatic payout disabled.
7. Select a maintenance/low-traffic window and prepare user/vendor/rider communication and support escalation.

## Approved release window

1. Announce maintenance and prevent new checkout, COD assignment, remittance, and payout mutation while preserving read-only access where safe.
2. Reconfirm the exact LIVE database identity. Run `PRE_DEPLOYMENT_CHECK.sql`; stop on any unexpected host/database, duplicate, orphan, negative amount, missing prerequisite, or changed row count.
3. Take and verify the final incremental backup/checksum. Record current in-flight payments, COD obligations, payout requests, and webhook queue.
4. Apply `PRODUCTION_MIGRATION.sql` once using the reviewed client from `database/phase10`. Preserve its complete log. Stop on the first error.
5. Run `POST_DEPLOYMENT_VERIFY.sql` and `DATA_RECONCILIATION.sql`. Every integrity issue must be zero or explicitly explained and approved.
6. Upload the versioned code release to a new server directory. Inject/preserve production configuration and persistent directory links; never copy local `.env`, runtime state, uploads, logs, sessions, or test records.
7. Switch the web root/current-release link atomically where hosting supports it. Otherwise use a reviewed ordered upload with maintenance mode retained.
8. Confirm LIVE mode, separate LIVE database/storage/cache, HTTPS, secure cookies, exact CORS origins, health endpoint, scheduler, webhook URL/signature secret, and automatic payouts disabled.
9. Perform nonfinancial smoke tests: homepage, customer/vendor/admin login, read-only order views, API authentication/authorization, uploads by existing safe fixtures, map display, and Android API login/read paths. Do not create a charge or transfer money without separate authorization.
10. Re-run reconciliation and compare users/orders/items/payment/webhook/wallet/COD/settlement counts with the pre-deployment record.
11. Open traffic gradually and monitor API/database errors, failed orders/payments/webhooks, rider assignment, COD overdue, duplicate attempts, notifications, settlements, payout requests, CPU/memory/disk, and database slow queries.

## Abort, rollback, and recovery

- Before any new financial transaction: switch the application pointer back to the prior release if smoke tests fail. New additive tables may remain; do not drop them during an incident.
- After financial activity begins: prefer a forward fix. Pause affected mutation endpoints, preserve evidence, and reconcile every in-flight order/payment/COD/wallet/settlement event.
- Never delete or rewrite financial history to reverse a migration. Use approved compensating ledger entries linked to originals.
- Restore a database only from the verified backup and only under the database/reconciliation owners' plan; account for events occurring after the backup before cutover.
- Retain release/migration logs, backup checksums, reconciliation results, webhook identifiers, and operator audit records without credentials or tokens.

## Post-deployment safe verification

Verify customer website, vendor portal, admin command center, and the three Android API paths. Check order-number pickup, map route failure behavior, fee/commission snapshots, COD reservation/remittance, settlement eligibility, rider wallet, reports, RBAC, webhook replay handling, and notifications. Use read-only checks or zero-money/internal fixtures unless a separate written approval authorizes a TEST/provider transaction.

