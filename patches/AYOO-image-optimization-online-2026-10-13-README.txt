AYOO ONLINE IMAGE OPTIMIZATION PATCH
Date: 2026-10-13

Upload the ZIP contents into the live AYOO website root and allow matching files
to be overwritten. Folder paths inside the ZIP already match the website.

To optimize all images that exist only on the live server, including products:
1. Sign in to AYOO Admin.
2. Open /admin/optimize_existing_images.php
3. Review the detected images.
4. Click "Back up and optimize" once.

Included behavior:
- Future 3:1 vendor and Home slider banners are saved as 1080x360 WebP.
- Future 16:9 vendor posters are saved as 960x540 WebP.
- The one-time Admin optimizer scans products, store branding, Home images,
  profiles, social posts, order-message images and private documents.
- Existing included vendor banners/posters replace their larger local copies.
- Product images remain 720x720 WebP.
- Customer/rider verification documents retain higher readable quality.

No SQL import is required for this patch.
