# Service cities and nationwide access

Admin: `admin/index.php?section=serviceareas`.

Use the interactive Philippine map: hover to highlight a city or municipality,
then click to enable or disable it. Changes save automatically using the bundled
administrative boundary; existing configured boundaries are preserved. View map lets the admin inspect
the boundary. Configured cities support editing, refreshing, disabling and deleting.
The city names/codes use the PSA city listing retrieved 2026-10-08; province/region
labels use the PSGC catalog hierarchy with the Negros Island Region correction.
Source: https://psa.gov.ph/classification/psgc/cities

Operational rules:

| Activity | Rule |
| --- | --- |
| Open apps, sign in | Available regardless of service city |
| Rider/customer registration | Available nationwide; require an exact address pin |
| Vendor registration | Store pin must fall in an enabled vendor service city |
| Rider go online | Current GPS must be inside an enabled Rider city |
| Rider new bookings | Online with a GPS sample from the last 120 seconds, inside a Rider city |
| Rider leaves area | Idle online rider becomes offline; a busy rider can finish the booking |
| Customer delivery address | May be outside a service city; distance still determines configured fees |
| Customer COD | Current customer GPS must be inside an enabled COD city |
| Outside/missing/stale customer GPS | Online payment only |

COD does not use the customer registration address or delivery pin. The browser
and Customer app send current GPS with checkout. The server checks polygon
membership and rejects location samples older than 180 seconds. Food/Mart,
Pabili, Pharmacy and browser checkout share the same COD guard. Online payments
continue through the existing payment and wallet handlers.

The role switches in configured cities mean COD eligibility, vendor registration
and Rider jobs. They do not limit customer or rider account creation. No city is
enabled automatically by this patch. Enabling cities is an Admin configuration
choice and requires a saved boundary.

Windows PHP boundary lookup uses Windows' trusted certificate store when supported.
TLS certificate verification stays enabled. Other platforms use their configured
CA store as before.

Verification: `tests/rider_registration.ps1` covers registration outside a city,
Rider online/booking restrictions and GPS-based COD enforcement on every checkout
API. `tests/service_city_catalog.php` checks the 149-city picker, province matching
and nationwide delivery quotes. These tests use local TEST data only.

Deploy updated PHP/web files with the updated Customer and Rider apps. Older apps
that omit current GPS cannot use COD or go online under the new server rules.

The Service Cities page now includes an interactive map: hover highlights an administrative city/municipality, and a click toggles its enabled state with automatic save. New areas use the bundled high-resolution boundary; existing valid saved boundaries and per-role switches are retained. The map includes 1,634 areas and all 149 bundled PSA-listed cities. Source and license are in `database/service-map/SOURCE.md` and `LICENSE.txt`.
