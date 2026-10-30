# AYOO final money flow — TEST rollout state

This patch does not authorize or perform live-money disbursements.

## Applied in source

- Food delivery and rider COD cash receipt are separate actions. Customer receipt is another independent confirmation. Repeated COD receipt clicks do not create a second collection.
- Phase 6 accrual requires delivered, paid, customer-received orders; COD also requires the rider collection event. COD payout eligibility still requires confirmed remittance and zero outstanding liability.
- A handover creates an immutable TEST pending-vendor snapshot if migration 043 is present. Failed accounting display writes never block physical handover.
- `cron/vendor_daily_payout_test.php` prepares one consolidated TEST batch per vendor per Manila calendar day at/after the configured hour (default 11). The previous-day cutoff and settlement hold are enforced by the Phase 6 eligibility time. Batches remain only TEST requests, not transfers.
- Rider cashout rejects outstanding collected COD, delivered-but-unconfirmed COD, unreconciled legacy COD, restrictions, and COD allocation shortfalls. Missing reserve balances no longer count as funded money.

## Required before TEST activation

1. Take and verify a backup of `ayoodb`. The inspected local TEST database has Phase 1, 3, 5 and wallet tables, but is missing Phase 4 and 6 tables.
2. Apply the existing Phase 4 and 6 migrations in their documented order, then `database/043_vendor_daily_pending_test.sql`. Do not apply TEST migrations to LIVE.
3. Check any Admin version of `vendor_payout_cutoff_hour`: an explicit Admin value overrides the new 11 AM default.
4. Enable `AYOO_PHASE6_ENABLED=1` only after schema and finance reconciliation checks. CLI and localhost TEST requests are allowed; an isolated online TEST server also needs explicit `AYOO_PHASE6_REMOTE_TEST_ENABLED=1`. Both flags remain inert in LIVE mode.
5. Schedule the CLI test job at/after 11:00 Asia/Manila and monitor failures. It is not automatically registered as an OS job by this source patch.

## Not yet implemented or authorized

- Verified saved vendor payout account enrollment, PayMongo vendor transfer dispatch, webhook/reconciliation state, failed-transfer retry, and actual `Paid` status.
- Cash-backed automatic rider-earnings offset against COD liability and automatic allocation replenishment in Phase 6. Existing wallet logic has a reserve-first split, but Phase 6 intentionally does not manufacture funded wallet cash. Netting COD without a separate funded-source ledger would misstate vendor cash availability.
- Phase 6 rider earnings are displayed as accounting-only and the Phase 6 cashout endpoint rejects requests until the funded-wallet/offset bridge is implemented. Existing genuinely funded wallet withdrawals retain their independent COD guard.
- Production/LIVE switch-over, migration of historical records, and provider confirmation of the intended disbursement arrangement.

No payout should be represented to users as paid merely because a TEST batch was requested or approved.
