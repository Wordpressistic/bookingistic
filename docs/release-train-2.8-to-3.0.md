# Bookingistic release train

The self-hosted WordPress plugin and hosted Bookingistic workspace are separate products. Test a plugin build locally before offering it to buyers. Keep public pricing, AppSumo entitlements, payment routes, and the existing WPistic/Bridgistic MCP routes unchanged throughout this train.

## Competitive inputs (December 21, 2026)

- [Amelia 9.12 changelog](https://wpamelia.com/documentation/changelog/): a visible AI & MCP setting, AI-assisted availability and booking operations, and interactive client views. [Its connection guide](https://wpamelia.com/documentation/connect-ai-assistant-mcp/) ties tool access to the connecting WordPress user's permissions.
- [Bookly 29.2 changelog](https://www.booking-wp-plugin.com/change-log/): selection of appointment statuses for Zapier and clearer assistant errors. The [AI admin guide](https://www.booking-wp-plugin.com/docs/configuring-bookly/bookly-cloud/ai-admin-assistant/) distinguishes proposed changes from changes confirmed by the operator. Its [conversational booking form](https://www.booking-wp-plugin.com/docs/configuring-bookly/bookly-cloud/ai-assistant-booking-form/) is a separate customer workflow.
- These are product capabilities as reported by the vendors, not proof of usage or demand. Match the valuable workflows, not the full surface area in one update.

## 2.8.0: Connections and migration preparation

- WordPress admin exposes AI & MCP settings, off by default. An optional compatible official MCP Adapter can expose only the read-only service and availability abilities. No automatic account connection, customer data access, or AI booking writes.
- One-way webhook delivery covers selected confirmed, rescheduled and cancelled events. Zapier Catch Hook or an explicitly approved HTTPS relay can send projected, customer-contact-free events to actions such as append a Google Sheets row or update a record with an existing external key. This does not sync contacts or add direct Zoho/Sheets OAuth.
- Migration screen lists Amelia, Bookly, LatePoint, Simply Schedule Appointments, and FluentBooking. The service CSV preview is a read-only validation step. It does not import vendor exports, customers, appointment history, calendars, or payment data.
- Candidate gates: install/upgrade/disable, authenticated and denied MCP discovery, actual guest slot parity, synthetic webhook queue/transmission with controlled receiver, real upload/invalid nonce, existing booking form and administration, mobile UI review, and documented noncoverage. Do not tag or submit WordPress.org until checked.

## 2.9.0: Guided moves and hands-on workflow

- Specify source version and supported exported fields before promising each native importer. Prioritize Amelia and Bookly first; add LatePoint, Simply Schedule Appointments, and FluentBooking only after fixture-backed audit. Normalize services and staff, timezones, status, and disambiguation; preview record/relationship counts. Commit only selected non-conflicting rows once, with dry-run summary, duplicate detection, import audit, and rollback scope. Do not import payment credentials, renewals, or historical notifications.
- Add a direct Zoho or Google integration only after real disposable provider authorization and permission tests. Build rotation/revocation, no silent broad scopes, explicit field mapping, redacted errors and retry idempotency. For webhook recipes, verify actual provider actions using synthetic events and destination IDs.
- Add opt-in owner/admin AI proposal previews for specific requests (e.g., find and suggest an alternative time). Show before/after, who requested it, and what will change. No write without explicit, short-lived approval, a fresh slot check and protected site authorization.

## 3.0.0: Plugin and hosted app interoperability

- Expose the verified plugin and hosted workspace through separate adapters or connections behind the shared gateway; keep product source and workspace explicit in each tool result. Prefer a confirmed-unused pilot domain. Do not repoint existing Bridgistic or WPistic production MCP domains.
- Verify tenant and authorization boundaries, independent revoke paths and failure recovery. Reserve public merchant workflows, ledgers, refunds and email actions for their own acceptance suites. Migrate existing booking operations only with a rehearsed backup, rollback and a tested end-to-end booking, reschedule and cancel.
- Add richer client experiences after the underlying actions work: an availability picker, an approvals queue and redacted operational summaries. Test compatible target clients individually; do not assume identical interactive support.
