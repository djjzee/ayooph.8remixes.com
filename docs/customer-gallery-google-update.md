# Customer app gallery, side menu and Google sign-in — 2026-10-08

Customer app changes:
- The bottom navigation is removed. A hamburger menu opens Home, For you, Search, Cart, Orders, MyFind, Pharmacy, Pabili, Nearby stores, Favorites, Saved addresses, Account and partner links. AYOO Pay appears for signed-in customers.
- The supplied AYOO splash artwork is shown without cutting the logo. The login page uses AYOO pink/purple colors, a rounded white sign-in panel, email/phone and Google methods, and the supplied delivery dog below the form.
- Home shows a live product gallery with square images, prices and working Add buttons; phone grids use two columns, tablets use three. Search uses a compact hamburger/search row, shop/product grids, category/open-store filters and removable real recent searches.
- Vendor Post/Menu tabs remain connected to live vendor data. Post tiles use the portrait grid from the reference; menu products remain square thumbnails. Store follow/favorites and social Following now stay in sync when toggled.
- Location permission is explained first and can be declined. Choosing an address/map pin remains available.
- Signup uses separate First name/Last name, +63 Phone, Email, inline address autocomplete/map and password fields, followed by the existing age/ID verification step. Address suggestions and dragged pins update the same address/coordinates. Registration drafts remain encrypted and saved.
- A header-selected delivery pin is also a checkout choice; refreshing saved addresses does not substitute an old pin. Logout clears account-specific runtime data.

## Website/backend upload

Upload `release/ayoo-customer-gallery-google-update-2026-10-08.zip` into the existing AYOO website root, preserving paths and hosting configuration. It includes the prior header/store/crop update plus Google endpoints, split-name web signup and recent-search removal. Existing uploaded images and hosting credentials are excluded.

Back up the hosting database, then import `database/033_customer_google_auth.sql` if the previous patches are already applied. It adds only Google identity/temporary login-flow tables and is repeatable. The cumulative `database/PATCH_2026_10_08.sql` also includes this schema. Local TEST and LIVE schema copies were migrated; existing accounts, orders and balances were preserved.

## Activate Google

Google OAuth credentials are not configured yet. The app and website show Google sign-in as Coming soon; email/phone login continues to work.

1. In your Google Cloud project, open Google Auth Platform. Set up Branding/Audience and the basic OpenID email/profile scopes. Add your test accounts while the OAuth application is in Testing.
2. Create an OAuth client with application type **Web application**. This flow authenticates through the AYOO server and returns a one-use code to Android, so its confidential client secret stays on the server.
3. Register the exact authorized redirect URI for your deployed backend. With the current default release API URL, it is:

   `https://ayooph.8remixes.com/api/v1/auth/google/callback.php`

   If your website/API domain or subdirectory differs, use that actual backend's `/api/v1/auth/google/callback.php` instead. It must exactly match the configured URI.
4. Add these values to the hosting's existing private `.env`:

   ```dotenv
   GOOGLE_OAUTH_CLIENT_ID=your-web-client-id.apps.googleusercontent.com
   GOOGLE_OAUTH_CLIENT_SECRET=your-client-secret
   GOOGLE_OAUTH_REDIRECT_URI=https://your-ayoo-host/api/v1/auth/google/callback.php
   ```

   Keep the secret out of APKs and chat messages. Optional `_TEST` and `_LIVE` suffixes override these values for the active AYOO environment.
5. Enable PHP cURL/OpenSSL with normal HTTPS certificate validation. Reopen login in the app or refresh the website; `/api/v1/auth/google/status.php` will advertise availability once configuration is complete.
6. Test an existing Gmail Customer account and a new Google signup. New Google users still complete phone/address and the existing age/ID verification; Google does not bypass that step.

For emulator Google tests, use a reachable HTTPS TEST backend and configure `AYOO_LOCAL_API_BASE_URL` to that same API. Its callback must point to the same backend/database. The native client now applies `Host: ayoo.test` only for PC-local/private-network API addresses, so a public HTTPS TEST backend also works. The default debug build uses the PC emulator URL `10.0.2.2`.

Implementation follows Google's [web server OAuth guide](https://developers.google.com/identity/protocols/oauth2/web-server) and [OpenID Connect validation guide](https://developers.google.com/identity/openid-connect/openid-connect). Google tokens are signature/audience/issuer/nonce/expiry checked. Native return codes are one-use and PKCE bound. Existing non-Gmail accounts without an authoritative Google-hosted domain use password login instead of being silently linked.

## Builds and verification

The Customer debug and unsigned release APKs are built from the updated source. Debug is for local/emulator testing. Production release must use your existing signing process; no replacement signing key was created.

`tests/customer_google_flow.php` checks signed/tampered/expired Google identity fixtures, issuer/audience/nonce, PKCE, one-use handoff, customer-role protection, verified-email onboarding, split signup names, owned search removal and unconfigured status. It uses disposable local TEST records and removes their generated images. Google-issued live tokens were not tested because OAuth credentials are still absent. `tests/customer_store_flow.php` passed the existing signup/avatar/store/checkout/pickup/scheduling regressions. Physical Android UI testing was not run.
