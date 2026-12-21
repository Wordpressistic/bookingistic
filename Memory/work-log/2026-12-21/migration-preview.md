# 2026-12-21 | Bookingistic migration preview

- Scope: Bookingistic 2.8 candidate migration screen, five verified source guides, and a service-only CSV dry run.
- Base: Wordpressistic/bookingistic at fae33844cf22ae48f1c9a450cd1c2b602b8bfd70.
- Verification: PHP syntax, standalone parser cases, and isolated WordPress admin upload. No deployment, CRM traffic, customer exports, or production data writes.
- Passed the standalone suite (34 timezone/ability + 57 general assertions, including 10 migration assertions).
- Passed an isolated WordPress 6.9/PHP 8.4 admin HTTP smoke using a synthetic plugin copy and submenu wiring: five vendor guides, valid/invalid rows in a real multipart upload, 403 on invalid nonce and a subscriber, and unchanged service records.
- Native vendor import and production deployment were not exercised because neither is part of this preview.
