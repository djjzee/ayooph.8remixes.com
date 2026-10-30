# Vendor crop and address update — 2026-10-08

The banner frame is 3:1 everywhere: vendor preview, homepage, store page and Customer app. New uploads produce a 1800 × 600 WebP. Legacy banners display their full image within that frame; re-upload and crop them to fill the entire frame. Existing user files are preserved.

Vendor web uploads open a crop dialog first. Owners can drag the image, zoom, cancel or confirm. Banner and product controls accept file selection or drag and drop. A missing vendor banner shows “Upload or drag image banner here”. Product uploads produce a 720 × 720 WebP; product thumbnails remain square throughout customer web/app and Vendor web/app views. The Vendor app has an interactive crop dialog and distinct store logo/banner upload controls.

Vendor Full store address uses the current Google Places search. Selecting a suggestion or finishing typing updates the pin; clicking or dragging the pin reverse-geocodes the address. Pending or failed lookups cannot save old coordinates against new text. Vendor registration invalidates both its active pin and saved draft pin when the address changes. Vendor app registration/store settings show the shared Google address/map section. Customer app registration, saved-address editing, Pabili pickup/delivery and Pharmacy delivery pickers also return the address and coordinates together. Manual edits invalidate the old pin. Customer web and Rider address selection continue to use the shared bidirectional picker.

## Upload

Use `release/ayoo-header-stores-crop-update-2026-10-08.zip` for the website. Preserve folder paths, hosting configuration and existing uploads. This includes the previous header/store update and the new crop/address files. No new database migration is needed for this follow-up; an installation that has not applied the previous branding/customer changes still needs the included `database/PATCH_2026_10_08.sql`.

Google Maps JavaScript, Geocoding and Places (New) must remain enabled for the configured key and website domains. The autocomplete implementation follows the current [Google documentation](https://developers.google.com/maps/documentation/javascript/place-autocomplete-data). The store edit map uses Google Maps with Google Places results.

Build/install updated Customer and Vendor apps for native changes. Release outputs are unsigned and need the existing app signing process; debug outputs are available for local testing.

## Verified

- Browser crop before actual Vendor banner upload; confirmed 1800 × 600 WebP.
- Square crop output 720 × 720 WebP; dragging changes the selected portion; cancel preserves the prior image.
- Disposable local TEST vendor: empty-banner placeholder, real upload, current Places suggestions, address-to-pin and pin-to-address updates.
- Phone 390 px and tablet 820 px: square product frames, 3:1 banners and no horizontal overflow.
- `tests/customer_store_flow.php`: actual branding uploads and fixed dimensions, account/avatar, checkout, pickup/schedule/payment-policy regression checks; disposable fixture cleanup.
- Customer and Vendor debug/release builds passed. Physical Android/iPhone interaction was not tested.
