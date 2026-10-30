# AYOO website and store update · 2026-10-08

## Manual upload and database patch

1. Export a backup of the existing hosting database in phpMyAdmin.
2. Select the existing AYOO database, choose Import, and import `database/PATCH_2026_10_08.sql`. Do not create a new database or import the original complete schema. This import can be repeated: it only adds missing columns/tables/indexes. It includes safe account-photo/customer-ID prerequisites, pickup/scheduling fields, vendor logo/banner fields and prior Rider address fields if the verification table exists.
3. Upload the files from the website update ZIP to the existing AYOO website root, preserving folder paths. Keep hosting `.env`, database/API-key configuration and existing `uploads` files.
4. The server must allow PHP to write into `uploads/vendor_branding`, `uploads/profiles` and `uploads/private_customer_ids`. Existing image helper directory protections are preserved. Logo, banner and customer photo uploads become real WebP files. No real user uploads are included in the update ZIP.
5. Refresh the browser. Test login, a vendor logo/banner upload, its store page, menu search, cart, scheduled time, and a pickup order using the hosting TEST environment.
6. Install updated Customer and Vendor APKs for app changes. Website ordering works in the phone browser and does not require an APK.

This is an update to an existing working AYOO installation with Vendor profiles, social feed and wallet/payment tables already migrated. PayMongo keys and hosting configuration are kept from the existing installation. No live payment was made during verification.

## Behavior

- Header: brand colors, location, Delivery/Pickup, ASAP or requested time, AYOO Mart, Shops, search, login/signup. AYOO Pay and account/photo appear after the account is verified.
- Account: shared website/app login, private ID signup, editable profile, WebP avatar and order history. Vendor-post comments load the account's latest avatar in Customer and Vendor apps.
- Store: `/store/?id=VENDOR_ID`; vendor-owned banner and logo, address, distance from the selected delivery location, PHT opening/closing hours, categories, product search and cart. Desktop/tablet have a side cart; phones have a fixed View cart button.
- Vendor Portal > Store & Location: distinct Upload logo and Upload banner controls with progress; personal profile photos remain separate.
- Pickup: no Rider assignment, delivery fee or Rider earnings. Online payment is required. Merchant advances the order to Ready for pickup, checks the customer's order number at handover, and chooses Handed to customer. Wallet settlement remains idempotent.
- Schedule: requested target time in PHT, 1 hour–7 days ahead; store opening hours are checked where configured. Database fields use UTC. Preparation starts 45 minutes before the target; future jobs and customer pickups are excluded from Rider dispatch. The requested time is a target, not a guaranteed arrival time.
- Existing orders default to ASAP Delivery. Existing COD GPS/service-area policy stays enforced for deliveries.

## Verification

`tests/customer_store_flow.php` uses disposable local TEST fixtures for actual signup/login, avatar/comments, API and portal branding uploads, portal CSRF, cart quotes, wallet pickup/merchant handover, schedule gates, Rider exclusions, payment snapshots and repeatable migrations. It reverses fixture wallet entries and removes its generated records/photos. Desktop, 390 px phone and 820 px tablet browser layouts, menu search, category selection, add/remove cart and scheduling were inspected. Customer and Vendor debug/release builds were checked; physical iPhone/Safari and real PayMongo payments were not run.

## Crop/address follow-up

See `docs/branding-crop-update.md` for the fixed banner frame, interactive square crops, current address autocomplete and matching map pins. The latest cumulative website package is `release/ayoo-header-stores-crop-update-2026-10-08.zip`.
