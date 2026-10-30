# AYOO Phase 11 Production Activation

Preparation only. Do not activate on production until Phase 10 release blockers are closed, migration 043 is reviewed/rehearsed on a restored production backup, and the owner explicitly approves activation.

## Safe activation order

1. Back up and restore-verify the production database, release files, uploads, and configuration.
2. Confirm the application is on the compatible Phase 1–10 release and Phase 4/6 dependencies are present.
3. Apply `database/043_phase11_operations_monitoring.sql`; run `database/043_phase11_verify_readonly.sql`.
4. Review role grants. Keep `monitoring.settings` to Master/CEO, financial alerts to finance-authorized staff, and support read-only.
5. Keep email and push disabled until real providers, recipients, rate limits, credentials, and failure handling are configured. Never put provider secrets in database alert text.
6. Run the monitor manually in TEST/staging and review alerts, timestamps, links, false positives, query duration, and reconciliation.
7. Configure one scheduler entry every five minutes using the hosting PHP CLI, for example:

   `C:\wamp64\bin\php\php8.4.0\php.exe C:\wamp64\www\ayoo\cron\phase11_monitor.php`

   On Linux hosting use the provider's absolute PHP binary and release path. Do not expose this CLI script as a web endpoint.
8. Capture stdout/stderr and alert on nonzero exit. The job uses a database advisory lock, an idempotent active-incident fingerprint, and execution records, so overlapping retries are skipped safely.
9. Start with conservative thresholds and in-app notifications only. Validate load/slow queries, then adjust through the audited Monitoring & Alert Settings screen.
10. Activate production scheduling only after explicit approval. Monitor job failures, notification volume, storage growth, and stale open incidents.

## Operating rules

- An alert is evidence for review, not automatic proof of fraud.
- Delays do not automatically cancel orders.
- COD outstanding remains a rider liability/receivable and is not platform cash.
- Acknowledged or approved payouts are not paid; only the existing verified settlement workflow can confirm payment.
- Dismissal retains the alert and immutable history.
- Rider coordinates are available only to authorized Admin monitoring roles; stale coordinates are labeled last-known/stale.
- Run retention/archival only under a reviewed policy. Never delete financial/COD audit history during alert cleanup.
