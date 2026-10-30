# AYOO Smart Dispatch V1

## Local rollout order

1. Back up the target database.
2. Apply `database/053_smart_dispatch_v1.sql` once.
3. Run `database/053_smart_dispatch_verify_readonly.sql` and confirm both rider columns, all three dispatch tables, and the expected unique indexes are present.
4. Deploy the PHP/API and admin files.
5. Schedule `php cron/smart_dispatch.php` every 5 seconds (or run it through an equivalent supervised worker). Rider polling also triggers a safe tick, but the worker is what guarantees offer expiry and retry when no rider has the app open.
6. Build and release the rider, customer, and vendor Android apps only after the matching backend is live.

The migration is additive. If the dispatch tables are absent, existing endpoints keep their legacy behavior. If the tables are present but `smart_dispatch_enabled` is off, the new dispatcher remains inactive.

## Rider endpoints

- `GET /api/v1/rider/dispatch/` — tick dispatch and return the rider's current offer, queued delivery, and latest assignment id.
- `POST /api/v1/rider/dispatch/preference.php` — persist `auto_accept_enabled`.
- `POST /api/v1/rider/dispatch/accept.php` — accept a live manual offer using the server's UTC expiry time.
- `POST /api/v1/rider/dispatch/decline.php` — decline a live manual offer and allow the next ranked rider to be considered.

## Operations

The admin Settings page contains the Smart Dispatch controls and searchable dispatch logs. Scoring weights must total exactly 100%. V1 intentionally enforces at most one queued delivery per rider.

Useful local verification commands:

```text
php tests/smart_dispatch_v1.php
php tests/phase5_cod.php
php tests/phase7_regressions.php
php cron/smart_dispatch.php
```

The worker uses a per-booking database advisory lock. Assignment also revalidates and locks the rider and source booking transactionally, so concurrent app polls and worker executions cannot create two live assignments for the same booking.
