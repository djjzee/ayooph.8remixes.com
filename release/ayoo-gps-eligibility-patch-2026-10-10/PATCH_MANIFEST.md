# AYOO GPS / service-area eligibility patch

Date: 2026-10-10

This patch contains source files and one additive SQL migration. It does not
contain credentials, database exports, generated build directories, or user data.

## Root mapping

- `Website/` -> AYOO website/backend project root
- `CustomerApp/` -> AYOO Customer Android project root
- `RiderApp/` -> AYOO Rider Android project root

## Website/backend files

- `api/v1/_rider_eligibility.php` (new)
- `api/v1/rider/_rider.php`
- `api/v1/rider/location/update.php`
- `api/v1/rider/presence/heartbeat.php` (new)
- `api/v1/rider/status/toggle.php`
- `api/v1/rider/orders/accept.php`
- `api/v1/orders/tracking.php`
- `api/v1/pabili/tracking.php`
- `api/v1/pharmacy/tracking.php`
- `api/v1/location/update.php` (new)
- `api/v1/vendor/_vendor.php`
- `vendor/_portal.php`
- `admin/master_map_api.php`
- `admin/master_map.php`
- `admin/assets/master-map.js`
- `admin/assets/master-map.css`
- `database/PATCH_2026_10_10_USER_LIVE_LOCATIONS.sql` (new)

## Customer Android files

- `app/src/main/java/com/jcdevstudio/ayoocustomerapp/core/network/AyooApiClient.kt`
- `app/src/main/java/com/jcdevstudio/ayoocustomerapp/ui/AyooCustomerApp.kt`
- `app/src/main/java/com/jcdevstudio/ayoocustomerapp/ui/CustomerCodGps.kt`

## Rider Android files

- `app/src/main/AndroidManifest.xml`
- `app/src/main/java/com/jcdevstudio/ayooriderapp/core/location/RiderLocationService.kt` (new)
- `app/src/main/java/com/jcdevstudio/ayooriderapp/core/location/RiderLocationSync.kt`
- `app/src/main/java/com/jcdevstudio/ayooriderapp/core/network/RiderApiClient.kt`
- `app/src/main/java/com/jcdevstudio/ayooriderapp/ui/AyooRiderApp.kt`
- `app/src/main/java/com/jcdevstudio/ayooriderapp/ui/RiderMapHome.kt`

## Database

Apply `database/PATCH_2026_10_10_USER_LIVE_LOCATIONS.sql`. It creates
`user_live_locations` for Customer phone GPS and `vendor_presence` for Vendor
app/web heartbeats, plus `rider_presence` for foreground Rider-app heartbeats.
The migration is additive and idempotent. It was applied to the local TEST
database (`ayoodb`) only.
