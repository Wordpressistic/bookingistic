# Bookingistic 3.0 candidate, December 21, 2026

- Scope: Free self-hosted calendar workflow only, separate from the 2.8 and 2.9 distribution steps.
- Checkout: feature/bookingistic-3.0, starting from merged 2.9.0 commit `f49bef9a1f0028236d92c59192418fc9d19657fb`.
- Environments: disposable local WordPress/MariaDB, Browser automation, standalone PHP tests. No production access, payment, notifications or vendor connections are necessary.
- Release gates: verify the candidate artifact, wait for the sequential release decision and use the existing WordPress.org slug and normal confirmation workflow. The candidate is not published.
- Out of scope: hosted Bookingistic, direct CRM claims, vendor-private migration formats, paid workflow features, live AI writes, customer or production data.
