# Customer app — compact login, address and AYOO Pay

## Install

Upload the cumulative website patch preserving its folder paths. This update adds no database migration; it uses the existing AYOO wallet schema. Rebuild/install the Customer app. Debug uses the configured local backend; release uses production and must be signed with the existing signing key.

## Customer changes

- Compact screen-sized login with AYOO dog cutout above the card, email/password visible immediately, and password visibility button. Logo and old headline removed. Artwork shrinks on shorter screens; with the keyboard open the form takes priority.
- Drawer contains Home, For you, Search, AYOO Pay and My account, with icons. Removed requested drawer shortcuts and partner/wallet promo blocks. Cart header shows quantity and item subtotal.
- Native AYOO Pay balance, ledger activity, available provider methods, top-up amount, pending checkout continuation, and refresh on return. The remembered preference is a payment method, not a linked financial account. Provider authorization opens securely in the browser/provider app and returns to AYOO. Only verified provider payment credits the balance.
- Permanent e-wallet/bank account linking is not implemented: the existing PayMongo integration authorizes individual payments and does not provide a general customer bank/e-wallet linking flow. No account numbers, PINs, or invented linking status are collected. See [PayMongo e-wallet authorization](https://docs.paymongo.com/docs/payment-acceptance-e-wallets).
- Address editing contains address search, Google Map and Save/Cancel. Removed Home label/default toggle and extra map action buttons. Google raster rendering fixes the blank map on the tested emulator. Native edit revisions prevent delayed JavaScript callbacks from replacing newer input. The Save button fits above system navigation.

## Refund behavior

Approved customer refunds are AYOO Pay credits, including originally external GCash/bank payments. Admin must select the customer's paid transaction. Unpaid/already-refunded transactions and cumulative excess refunds are rejected. Multiple partial refunds mark the transaction refunded when their total reaches the paid amount. Wallet cancellation subtracts previous approved refunds to avoid crediting the full total again. No automatic external provider refund is sent. Customers can use AYOO Pay at the existing wallet checkout.

## Verification

Android debug/release builds; native emulator login/menu/wallet and live Google map forward lookup; map synchronization/stale-result/PH-country regression checks; customer refund-limit tests; existing local TEST signup/checkout/wallet regression suite. No real top-up, financial refund or charge was made. Physical-phone/provider authorization still requires end-to-end testing.

Website files specific to this update: `api/v1/_wallet.php`, `api/v1/wallet/topup.php`, `api/v1/wallet/status.php`, `wallet/app-return.php`, `admin/actions.php`, `admin/index.php`; includes the preceding `api/v1/customer/map-config.php` endpoint.
