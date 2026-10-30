# Registration drafts

Rider, Vendor and Customer registration automatically restore saved fields on the same browser or app installation. The draft stays until registration succeeds. Clearing browser/app data or uninstalling removes it.

Web: text and map choices use local storage; uploaded/camera files use IndexedDB. Passwords, confirmation passwords and CSRF tokens are excluded. Rider starts at Details after reopening so the user can re-enter the password; saved photos are restored. Vendor pins are rechecked against current service areas.

Android: registration values, passwords, selected map coordinates and optimized photos use app-private atomic files encrypted with Android Keystore AES-GCM. Files are excluded from backup and separated by API environment. Rider restores its registration step and map selection. Draft writes happen when a field changes, independent of activity/process saved state. A storage failure reports a message while preserving the usable form.

Browser regression: `tests/registration_draft.html` checks text, camera photo bytes, map coordinates, exclusion of passwords/CSRF, environment isolation and completion cleanup. Serve through a local development server if Apache denies direct access to tests.
