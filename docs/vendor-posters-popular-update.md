# Vendor posters and Popular products

Vendor Portal → Store & Location now has three independent uploads:

- Store logo: square, 720 × 720.
- Store-page banner: 3:1, 1800 × 600. Appears only inside the store page.
- Front-page poster: 16:9, 1600 × 900. Appears on home-page vendor cards. Clicking the card opens the store page without showing the poster again.

Each upload includes cropping and saves as WebP. Uploading one does not replace the others. Existing store banners stay in place; vendors can upload their separate front-page posters. A store logo is used when a poster has not been uploaded.

Vendor Portal → Products → Add/Edit product has a **Popular** checkbox. The vendor Android app has the same switch in its product editor and a separate poster upload under Store & Account.

Products marked Popular appear first as cards with square photos. They also remain in their original category, where the menu uses rectangular cards with the photo on the right. Unmarking Popular removes only the extra Popular card. Search, categories, prices, availability and add-to-cart still apply. The customer app uses these same settings.

## Deployment

1. Back up the existing database and updated files.
2. Select the AYOO database and import `database/033_vendor_posters_popular.sql` before deploying the PHP files. Import into both TEST and LIVE databases when the server uses both. The migration is safe to repeat and does not copy or overwrite existing banners or products.
3. Upload the website update files, preserving their folders. No credentials or existing uploads are included in the update archive.
4. Build and distribute the updated vendor and customer Android apps through the normal release process. The debug APKs generated locally use the local TEST API; they are for local testing.

The migration has already been applied to the two configured databases on this computer. Remote hosting has not been changed.

## Verification

- PHP and JavaScript syntax checks passed.
- Local integration test passed for independent logo/banner/poster uploads, exact WebP dimensions, authenticated uploads, CSRF, Popular on/off in app API and web portal, and migration reruns. Existing cart and fulfillment checks also passed.
- Browser checked desktop and mobile menu grids, search, Popular filtering, one store banner, and absence of the front-page poster inside the store page.
- Vendor and customer debug APK builds passed. Device installation and on-device visual checks were not performed.
