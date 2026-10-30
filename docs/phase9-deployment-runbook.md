# AYOO Phase 9 Deployment Runbook

This is a preparation runbook only. It does not authorize a live deployment, payment, payout, database change, or Android publication.

## Release gates

1. Resolve every blocker in `PHASE9_PRODUCTION_READINESS_REPORT.md` and rerun the evidence tests.
2. Confirm a named release owner, database owner, finance verifier, and rollback owner.
3. Freeze unrelated schema/code changes and record the exact source revision and artifact checksums.
4. Verify the target reports LIVE while all staging devices and web hosts report TEST.

## Backup and recovery

1. Put the application in a controlled maintenance/read-only window for schema work.
2. Take a full, consistent database backup with routines, triggers, and events. Encrypt it, record its checksum, and test restoration into an isolated database before proceeding.
3. Back up `.env`/server configuration through the secret-management channel, uploaded files, and the deployed source. Never place secret backups in the web root.
4. Record row counts for orders, payment records, webhook events, wallet ledgers, COD obligations, Phase 3 financial snapshots, and Phase 6 settlement/ledger tables.
5. Recovery means restoring the verified database and matching source/upload snapshots to a separate recovery target, validating them, then performing a controlled cutover. Never overwrite the only intact copy.

## Migration sequence

1. Run `database/042_phase9_pre_migration_validation.sql` read-only and retain its output.
2. Stop if the database name/host is unexpected, duplicate keys exist, or ledger events are unbalanced.
3. Apply `database/042_phase9_security_readiness.sql` with a least-privilege migration account.
4. Run `database/042_phase9_post_migration_verification.sql` and compare critical row counts to the pre-migration record.
5. The migration is additive. If application rollback is required, leave financial/history data and the new support tables in place. Removing unused support tables is a later, separately approved cleanup—not an incident rollback.

## Configuration verification

- Use distinct LOCAL/TEST/LIVE database names, credentials, storage paths, sessions/caches, OAuth clients/redirects, PayMongo keys/webhooks, notification providers, and Android API endpoints.
- Keep secrets only in server environment/secret storage. Confirm `.env*`, SQL/backup files, and config variants return 403/404 through the public server.
- Require HTTPS, secure cookies, a valid certificate chain, allowed CORS origins, and preserved Authorization headers.
- Confirm Google Maps/Routes key restrictions, enabled APIs, billing/quota alerts, and production package/SHA restrictions.
- Confirm PayMongo account capabilities with PayMongo. Payment acceptance does not prove marketplace payouts are enabled.
- Verify upload directory ownership, executable-file denial, retention, backup, and malware/content procedures.

## Controlled rollout

1. Deploy to staging; apply migrations and run smoke, security, payment-webhook, reconciliation, cancellation, reassignment, and complete order-lifecycle tests.
2. Run a small non-destructive load test against staging and review database/API error logs.
3. Build signed Android candidates only with the existing approved signing setup; conduct internal-track testing before any production rollout.
4. Deploy the web/API candidate during the approved window, migrate once, run post-checks, and initially restrict traffic to staff/canary users.
5. Expand gradually while watching failed orders/payments/webhooks, missing assignments, COD overdue, suspicious activity, duplicate attempts, settlement/payout failures, API/database errors, and notifications.
6. Communicate fee disclosures, terms/privacy changes, support contacts, and maintenance expectations to customers, vendors, and riders.

## Rollback and compensating actions

- Roll back application code to the recorded compatible revision; do not blindly reverse financial migrations or delete ledger/history rows.
- Disable new checkout/settlement activity if financial integrity is uncertain, while retaining read-only access and audit evidence.
- Correct posted financial mistakes with approved compensating ledger entries linked to the original event. Never edit or erase immutable history.
- Reconcile in-flight payments, COD obligations, wallet entries, and approved-but-unconfirmed payouts before reopening traffic.
- Preserve logs, webhook payload identifiers, operator actions, timestamps, and backup checksums for incident review without storing credentials/tokens.

## Scheduled operations

Document and monitor the exact scheduler for expired rate-limit cleanup, dispatch/rider availability, COD overdue processing, settlement eligibility, reconciliation, notifications, log rotation, backups, and certificate/credential expiry. Every job must be idempotent, single-run protected where required, and alert on repeated failure.
