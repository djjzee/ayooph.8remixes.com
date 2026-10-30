# Customer address update — 2026-10-08

The Customer app now opens Add/Edit delivery address directly with native Compose address text, autocomplete suggestions, a Google map, label/default controls, and Save. Google map rendering uses a bundled map-only document, not the former rider/address.php website route. Registration, header address selection, Pabili and Pharmacy share these native controls.

Typing invalidates old coordinates immediately, updates suggestions and moves the map after a pause. Choosing a suggestion or dragging/tapping the map commits the address and coordinates together. A stale lookup cannot replace a newer edit. Google reverse lookup accepts Philippine addresses only. Save waits for a valid resolved tuple and displays server save errors inside the editor.

Upload `api/v1/customer/map-config.php` to the existing website, preserving its path. It reads the existing `config/google_maps.php` browser Maps key; no secrets or configuration files are included. No database migration is needed. The existing Google Maps JavaScript/Places/Geocoding configuration and website-origin restrictions apply.

Debug APK uses the configured local API (default Android emulator 10.0.2.2); a real phone needs a reachable backend. Release APK uses the configured production API and is unsigned; sign with the existing app signing key.

Validation: PHP syntax, simulated map restore/typing/pin/stale-response/Philippine-country checks and Android debug/release builds. Local ayoo.test refused connections during verification; no live Google map or physical-device test was completed.
