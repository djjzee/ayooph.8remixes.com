# AYOO Automatic Delivery & Transaction Monitor — V1 design contract

Status: **Design only**. Not implemented or approved for production deployment.

## Product goal

For each AYOO Smart Pabili order, move continuously through **Order Placed → Finding Rider → Assigned Rider → Rider at Store / Shopping → Store Paid → En Route → Delivered**. Every validated state change, item change, payment, amount, GPS measurement and camera upload writes evidence automatically to the backend. The Admin sees **one searchable transaction table with a single order-detail screen**, not manual approval forms for every delivery.

Photos are not independently authenticated just because upload succeeded. Normal camera captures are accepted as **recorded evidence** without a routine Admin click; financial completion still requires confirmed payment and other applicable safeguards.

### Capture timing (important)

- Receipt and purchased-items photos: **at the store**, after purchase/before leaving, not at final delivery.
- Drop-off package photo: **at the customer drop-off**, with fresh eligible GPS.
- Customer receipt/rating: asynchronous optional customer-side interaction after delivery; the absence of a rating must not be treated as a COD debt. Disputes remain actionable.

## User-facing workflow

| Stage | Automatic records | Guard |
|---|---|---|
| Order Placed | Immutable order ID, customer ID, store/branch ID, item snapshot, requested quantities, estimated prices, address, server timestamp | Idempotent checkout |
| Finding Rider | Dispatch start, offer timestamps, candidates/declines (internal), assignment timestamp, rider ID | Authorization and rider eligibility |
| Rider Shopping | Store arrival, shopping start/end, item availability, substituted/removed items, customer consent when needed, item actuals | Actual item price and customer-approved constraints |
| Rider Pay | Exact cashier total, method, provider transaction/reference, source of funds, successful payment timestamp, receipt image | Provider-confirmed or ledger-backed payment; no QR scan=paid shortcut |
| Pickup Proof | Purchased-items and receipt camera captures, immutable proof IDs, encrypted paths, camera challenge/device/order binding, hash, capture timestamp | Reject invalid/duplicate/cross-order evidence; ordinary valid upload does not wait for Admin approval |
| En Route | Road-route estimate, rider route start, sampled real GPS track during **active delivery only**, route duration, actual traveled kilometers with accuracy labels | GPS stale/accuracy checks; customer privacy |
| Delivered | Drop-off timestamp, rider confirmation, drop-off proof, COD amount collected if applicable, customer notification | Assigned rider, valid drop-off/location and matching COD evidence |
| Finance | Customer amount, company funding/float, actual purchase, customer COD due/collected, remittance balance, rider earning, platform fee, refund/variance | Post only independently verified funds and idempotent ledger entries |

## Single Admin transaction table (not one physical SQL table)

One row per `order_id`: order number, created time, customer, rider, store, order status, purchase cost, source of funds, rider actual cash outlay, customer total, COD collected/remitted, shortfall, route kilometers, delivery duration, proof count, payment/reconciliation status.

Click order row to open a comprehensive detail:
1. Timeline with server timestamps, actors and status changes
2. Item-level shopping list and price adjustments
3. Verified payment/QR/float/advance and external references
4. Customer receipt confirmation and dispute status
5. GPS route summary (planned vs actually sampled) and start/stop timestamps
6. Three protected evidence photos, plus incident links
7. Finance calculation, COD capacity/exposure/remittance, wallet posting and audit IDs

Underlying data must remain normalized. Use existing tables as sources of truth:
- `orders`, `order_items`, `order_status_history`
- `ayoo_dispatch_offers`, `ayoo_dispatch_assignments`
- `ayoo_sp_orders`, `ayoo_sp_items`, `ayoo_sp_purchase_funding`
- `ayoo_sp_v3_attempts`, `ayoo_sp_purchase_float_transactions`, `ayoo_sp_fund_transfers`, `ayoo_sp_v3_proofs`
- `ayoo_phase5_cod_obligations`, `ayoo_phase5_cod_audit`, remittances and wallet ledger
- `ayoo_order_receipts`, `ayoo_sp_v3_incidents` and relevant payment callbacks

Create an **order-centric read-only aggregation API**, paginated Admin table and detail endpoint. Do not copy money balances into a mutable master record, or use UI status as financial proof.

## Missing capabilities that must be built (do not claim existing support)

- A compact append-only `ayoo_order_activity_events` table for missing granular timestamps (dispatch start, store arrival, shopping start/end, payment verified, pickup departure, delivery complete) with event-idempotency keys, actors, actor roles, UTC timestamps and typed metadata. Reuse existing event sources where they already exist to avoid duplicate facts.
- A private order-bound `ayoo_order_route_points` table for accurately **recorded** GPS samples (only during active delivery) with accuracy, timestamp and rider/order authorization. Existing `_live_route.php` calculates a Google **suggested** route, not the path the rider actually traveled.
- Route distance based on filtered actual GPS segment distances; flag missing or low-confidence tracks. Never present Google route estimates as actual road-traveled distance. Limit sample rate, collection duration, access, retention and precision.
- Reliable order history/receipt access for the owning customer. The existing history API uses joins to the store; diagnose missing or mismatched account links before claiming the record is deleted.
- A clear distinction between **delivery completed** and **funds settled**; no indefinite general dispatch ban merely because a customer has not tapped the receipt/rating button. A time-limited, risk-based documented exception/escalation process can handle missing confirmation while preserving actual COD exposure, disputes and financial holds.
- Automatic event recording on server-side state changes and payment webhooks, not only client UI clicks; retries must be idempotent.

## Amount definitions — never conflate them

- **Cashier purchase amount**: actual merchant spend as evidenced by receipt and confirmed payment.
- **Company-funded purchase**: proven outgoing Purchase Fund/QR/float, distinct from rider earnings or COD limit.
- **Rider abono (own-money advance)**: **zero by default under Secure V3**; only record a true rider cash advance when a separately authorized, evidenced workflow exists. Do not invent an advance because the cashier price exceeds an estimate.
- **Purchase funding shortfall**: positive difference between approved/verified available purchase funding and verified purchase cost; is **not** automatically a customer debt or rider liability.
- **Customer amount still due**: verified final order total minus verified prepaid/collected amount, subject to approval limits and refunds.
- **COD collected**: physical cash obtained from customer; separate from **COD remitted to AYOO** and from rider's **available COD capacity**.
- **Rider earnings** and platform fee: calculate from the approved contract and post once to existing wallet ledger; do not infer from `collected_cents - actual_cents` alone.

## Routine automation vs exceptions

**No per-photo Admin approval:** Successful order-bound camera proof with integrity, format, duplicate and applicable location checks has status `uploaded` and can satisfy the *evidence-present* settlement prerequisite. Retain immutable proof, camera/device/GPS metadata, and an audit trail.

**Manual review only for exceptions:** rejected/suspicious/corrupted evidence, mismatch between item and cashier totals, provider payment unknown/failed, unauthorized cost increase, active incident, refund/recovery, fraud/dispute, or genuine unresolved COD/advance.

Do not silently:
- mark a QR scan as successful payment,
- mark customer receipt as confirmed,
- backdate `settled_at_utc`,
- credit rider earnings or increase COD capacity without verified cash/ledger events,
- hide or permanently delete unsettled financial records,
- turn off payment or COD exposure safeguards to get bookings working.

## Known Order #131 regression test

On current database: `order_id=131`, customer #14, rider #3, delivered, `financial_livemode=0` (TEST), `execution_mode=secure_v3`, receipt waiting, three uploaded photos, `financial_state=awaiting_clearance`, `settled_at_utc=NULL`, actual purchase 42,200 centavos and collected 56,744 centavos.

1. **Do not** auto-confirm receipt, auto-settle, overwrite payment values or fabricate proofs.
2. Check why Order #131 is hidden in customer history even though it exists and its account is active; verify the correct customer login and whether the store/customer joins or filters are excluding it.
3. Investigate why customer receipt is waiting and whether payment/final-total/collected totals match the record and verified provider/cash evidence.
4. The previous draft PR #2 removes routine photo-review as a settlement prerequisite but **alone cannot reconcile #131**.
5. The previous draft PR #1 isolates TEST-vs-LIVE holds, but when the current mode is TEST, #131 remains blocked until legitimate resolution.

## Acceptance tests

- Order → assignment → shopping → payment → delivered creates a complete timeline with no duplicated event after retries.
- Valid receipt/item/drop-off captures appear in Admin without required Accept Evidence clicks; rejected/missing proof still forces exception.
- All read-only summary amounts trace to their underlying payment/COD/float/ledger IDs, with exact peso/centavo conversion.
- Verified payment and collected COD survive app loss/crashes and must not double post.
- Route shows actual tracked km separately from estimated road-route km, with no invented results if GPS samples missing.
- Customer can find their delivered order and provide authentic confirmation; no coercive forced 5-star rating.
- Unconfirmed customer receipt never triggers fake money settlement; normal next-job eligibility is separated from genuine COD capacity/risk limits.
- Historical TEST order cannot block LIVE route, and same-mode financial disputes remain reviewable; transitions tested both directions.
- No deletion of current financial ledger rows, secrets, customer data or photos during deployment.

## Rollout

Draft PRs only until validation. Implement incrementally:
1. Admin read-only view using current sources of truth and safe paginated APIs.
2. Append-only activity and GPS tables via **reviewed additive migration**, with feature flags and private storage.
3. Wire server events, route sampling, photo capture and user-visible status updates.
4. Test on isolated TEST DB and physical phones, compare amounts against baseline, then owner-approved staged deployment with rollback.

Source of truth: GitHub website backend; not live DB access. Verify schema names/types in phpMyAdmin before migrations.
