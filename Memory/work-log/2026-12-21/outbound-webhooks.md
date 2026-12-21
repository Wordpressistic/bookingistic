# 2026-12-21 | Outbound Bookingistic webhooks

- Base: Wordpressistic/bookingistic main fae33844cf22ae48f1c9a450cd1c2b602b8bfd70 in the shared 2.8 candidate checkout.
- Scope: Site-local opt-in booking events, relay validation, async delivery and redacted diagnostics. No actual CRM or Zapier account, production traffic, published package, or hosted app changed.
- Verification: Standalone scheduled/delivery fixtures and PHP syntax. A deployment owner still needs to test their actual relay and WP-Cron.
- Standalone fixture: 25 passing checks. Disposable WordPress 6.9 + SQLite: 11 passing assertions for admin hooks, fresh default off, actual WP-Cron scheduling, intercepted HTTP dispatch, payload projection, masked settings/history rendering, and fail-closed permission/nonce behavior. No external HTTP POST or mail sent.
