# Phase 10 File Deployment Manifest

## Proposed versioned release content

Deploy the application as one versioned release from the reviewed local source, including PHP application/API code, admin/vendor/rider/customer web assets, and the database migration package. Phase 8/9 compatibility and security files that must be included are:

- `.htaccess`
- `api/v1/_bootstrap.php`
- `api/v1/_phase2_delivery.php`
- `api/v1/_phase3_finance.php`
- `api/v1/_phase4_handover.php`
- `api/v1/_phase5_cod.php`
- `api/v1/_phase6_settlement.php`
- `api/v1/vendor/orders.php`
- `api/v1/rider/orders.php`
- `api/v1/rider/finance.php`
- `database/027_ayoo_wallet.sql`
- `database/035_phase1_admin_financial_settings.sql` through `database/040_phase6_settlements_test.sql`
- `database/042_phase9_pre_migration_validation.sql`
- `database/042_phase9_security_readiness.sql`
- `database/042_phase9_post_migration_verification.sql`
- `database/phase10/*`

Android projects are built/distributed independently and are not uploaded into the website release. Their Phase 8 API client/model/UI changes must be included in later approved signed Android releases.

## Preserve; never overwrite from localhost

- `.env`, `.env.*`, `config/config.php`, hosting control files, production secret stores
- `uploads/`, persistent media, customer/vendor/rider documents and images
- `storage/runtime/`, sessions, caches, queues, production logs, generated backups
- production database content, exports, SSL private keys, PayMongo/Google credentials
- provider verification files and host-specific scheduler configuration

## Requires production configuration

- `APP_URL`, LIVE/TEST database settings, Google OAuth IDs/secrets/redirects
- Google browser/server/Android keys and restrictions
- PayMongo LIVE/TEST keys and webhook secrets/URLs
- CORS allowed origins, trusted proxy handling, cookies/session storage, notification provider
- cron/scheduled jobs, upload permissions, log destinations, alert recipients

## Comparison limitation

No authenticated production filesystem or version manifest was available. Public HTTP proves the deployed API is older (wildcard CORS and TEST header), but it cannot identify every differing remote file. Therefore an exact new/modified/unchanged per-file remote diff is blocked. Before approval, obtain a read-only production file listing/checksum manifest and compare it to the release archive; do not use a blind recursive overwrite.
