AYOO Customer Home, News, Profile and Wallet Source Patch
Date: 2026-10-29

ANDROID CUSTOMER APP SOURCE

Copy android-customer-source into the Android Studio customer app project and
preserve all included paths.

Changes:
- Home Search keeps the magnifying-glass icon.
- Home and active Search use the same magnifying-glass icon.
- While the live catalog request is running, Search shows “Searching…” with a
  progress indicator and never flashes a false “No results found” message.
- Search defaults to available Products and updates on every typed character.
- Search requests every matching available product from the nearby live
  catalog, instead of being limited to the twelve Home preview products.
- Product matching ignores capitalization, punctuation and accents.
- Removed the Shop categories heading.
- Removed the duplicate Search item from the main side navigation.
- News & Promotions now uses a clean hamburger drawer containing All Updates,
  AYOO News, AYOO Promotions, Food Vendor Deals, Notifications and Settings.
- News posters use the full available screen width.
- Full Name is read-only in Edit Profile.
- AYOO Pay has a compact balance card with a silhouette wallet at top-right.
- Recent wallet activities are collapsed and grouped by date.

WEBSITE FILES TO UPLOAD

Upload website/api/v1/customer/profile.php to:
api/v1/customer/profile.php

Upload website/api/v1/home.php to:
api/v1/home.php

profile.php locks the registered Full Name on the server. Email and phone
remain editable. home.php supplies the complete live product-search matches.

DATABASE

No SQL patch is required.

VALIDATION

- Android Kotlin source compilation: BUILD SUCCESSFUL
- PHP syntax validation: passed
- No APK was generated.
