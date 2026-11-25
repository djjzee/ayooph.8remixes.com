# Pabili Partner portal (registration and catalog intake)

Apply database/migrations/20261125_pabili_partner_portal.sql to the target AYOO database before opening the signup page. PHP requires GD with JPEG/PNG/WebP support, mbstring, PDO MySQL, and HTTPS. The portal uses a separate session and account tables; it does not create a normal Vendor login, change financial data, or bypass checkout safeguards.

Entry: /partners/ → Become a Pabili Partner → /pabili/partner/.
Admin: Command Center → Pabili Partners, or click a seller's store pin. Registered stores appear on the map regardless of public store visibility, marked as pending and unavailable for ordering. No private seller contact data is included in the map feed. Admin listing requires vendors.manage.

Scope limitation: this is registration and seller-managed catalog intake only. Products are not yet connected to the canonical Store Organizer/Smart Pabili checkout. An approved bridge, operating hours, verification, order snapshots and dispatch integration must be completed before exposing seller products to customers or using pins for actual rider jobs. Do not deploy as a complete ordering feature.

Acceptance checklist on a staging database:
- Apply migration twice; existing data survives.
- Register with a logo, drag pin to exact entrance, auto-login; invalid pin, duplicate email, password mismatch and invalid image rejected.
- Create a category and product; portrait/landscape images become 800×800 JPEG, edit price/photo/availability.
- Login again after logout; verify two seller accounts cannot access each other's categories/products.
- Confirm store pin appears on Command Center after refresh; popup links to protected partner catalog; moving pin updates location.
- Confirm existing vendor and Smart Pabili checkout/payment paths unchanged.

## Receiving payment account intake
Apply database/migrations/20261125_pabili_partner_payment_accounts.sql after the first migration. Merchant / business QR and cash require no advance recipient enrollment. Personal GCash requires holder name, normalized mobile number; a private receiving QR screenshot is optional supporting evidence. All personal submissions stay pending; no approval or execution is implied. A vendor/branch-specific verified recipient bridge and confirmed provider P2P identity/transfer contract are still required. Existing merchant-only scanner behavior and provider kill switches are untouched. Review screen requires both vendors.manage and audited private contact permission. Never publish submitted QR screenshots. Run php tests/pabili_partner_payment_input_test.php and the staging acceptance checklist before merge/deployment.

## Phase 1 Organizer bridge
Apply the third additive migration, database/migrations/20261125_pabili_partner_catalog_bridge.sql. In Admin > Pabili Partners select a reviewed account, enter city/province and an active Food or Mart store type, confirm the review and import. Creates a stable, inactive Smart Pabili branch with all days closed and reviewed products assigned to it. It does not create a payout account or authorize payments. Use existing Store Organizer to verify the pickup and configure actual hours, activate the branch and test customer checkout and cash/rider fulfillment. Personal QR remains blocked. Seller edits are intake only until explicitly re-imported by Admin; for re-import, the linked branch must be inactive, with no active orders. Address changes require Admin reconciliation. Existing brands are not overwritten. Staging integration testing is required before live activation.

Personal GCash QR upload is optional. When absent the existing nullable qr_mime and qr_image fields store NULL. New QR images must not be used as payment identity; a future provider-confirmed account binding and direct transfer path are required. Existing merchant QR and personal QR rejection policies are unchanged. No SQL changes required.
