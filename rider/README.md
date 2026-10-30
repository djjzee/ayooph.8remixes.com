# AYOO Rider Portal

Open `/rider/` to sign in, or `/rider/?view=register` to apply.

The portal shares the existing Rider Android account, database, API handlers,
verification-document storage and admin approval queue. It requires the same
database migrations as the Rider app; it adds no tables or separate accounts.

Registration uses four steps shared with the Android Rider app:
1. Firstname, Lastname, optional Middlename, email, +63 mobile number, password strength indicator, up to six uppercase plate characters and an address selected with Google autocomplete or a movable map pin.
2. Verification: personal picture, Official Receipt (OR), Certificate of Registration (CR).
3. License front, license back and selfie holding the license.
4. Motorcycle front, back and side.

Every photo supports upload or camera capture. Photos are compressed to WebP before
sending and converted/validated again by the server. Submission shows actual upload
progress followed by server processing. The chosen address and coordinates are saved
with the private verification photos for admin review. Rider registration is available nationwide. Going online requires a current GPS pin inside an enabled Rider service city, checked by the shared backend. Next confirms the address without discarding it during a background city check. A typed address can be resolved with Google when Next is pressed.

Import `database/030_rider_registration_address.sql` after migration 015 when deploying.
For local databases, `tools/migrate_rider_registration.php` applies the added columns
idempotently. `rider/address.php` is shared by the browser and Android map picker and
uses the same `config/google_maps.php` key as the landing page. Deploy it alongside
the updated API before releasing the updated app.

`api.php` permits only listed Rider routes, checks CSRF on writes, and forwards
the browser's private session token to the existing API handlers. The token is
never sent to browser JavaScript. TEST and LIVE use distinct browser sessions.
Signing out revokes only the portal's token, leaving Android sessions intact.

Available jobs and delivery actions cover Food/Mart, Pharmacy and Pabili. The
portal also supports order inbox messages and photos, Pabili receipts, earnings,
cashout requests, COD remittances, profile/GCash details and location sharing.
Browser location sharing works while the page remains open; it does not replace
the Android app's background location service.

Run `tests/rider_portal.ps1` against the local website for read-only HTTP checks.
It never creates accounts, accepts deliveries, or submits financial requests.
Real-account delivery, financial and admin approval checks require a test rider
and test jobs. Do not test these actions against real live deliveries.

`tests/rider_registration.ps1` exercises submission in the local TEST database with a temporary city fixture and synthetic account, verifies nine actual WebP files and address coordinates, and cleans up its fixtures.
