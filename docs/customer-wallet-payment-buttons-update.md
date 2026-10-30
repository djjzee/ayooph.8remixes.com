# Customer wallet payment buttons

The Customer app now uses the supplied payment logos as large buttons instead of radio controls. GCash, Maya, GrabPay, ShopeePay, QR Ph and Visa/Mastercard open a secure PayMongo checkout inside an app payment sheet. The card number, expiry and CVC fields remain PayMongo-owned and are never sent to or stored by AYOO. E-wallet redirects can open their official app; the confirmed return is reconciled server-side and only then credits AYOO Pay. The PayMongo mobile GCash flow requires the provider app/deep link and a completed authorization.

The app return route is `wallet/app-return.php`; it opens `ayoo-customer://wallet` after payment. The webhook and status endpoint still verify the checkout session/payment before crediting the ledger. No database migration is needed.

The header is now a straight AYOO pink bar with a compact logo wordmark, hamburger, and white cart summary. Delivery address is hidden from the top bar. My Account no longer shows a duplicate Log out action; logout remains in the drawer.

Tested with debug/release Android builds and the emulator. A real provider authorization and top-up were not made.
