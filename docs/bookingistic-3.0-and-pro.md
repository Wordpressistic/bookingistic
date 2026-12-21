# Bookingistic 3.0 and Pro release plan

This is a release plan. The 3.0 release candidate implements calendar rescheduling and reviewed, inactive-only Bookingistic CSV import; distribution and the later Pro/hosted items described below are not implied by the candidate. The self-hosted plugin and hosted Bookingistic workspace have separate pricing, code, and entitlements. The hosted AppSumo deal does not include or imply a WordPress Pro license.

## Reusable workflows found in the G2A comparison

| Workflow | Bookingistic now | Next implementation |
|---|---|---|
| Service migration | Five manual vendor guides and service-only CSV validation; 3.0 candidate adds selected, inactive-only import | Preview a versioned Amelia catalog fixture first. Verify a supported Bookly service source before claiming an importer; appointment history is not a catalog. Consider FluentBooking's calendar/event export as a second file-based source. The portable path requires selection and skips duplicates. Staff, bookings, vendor payloads and automatic undo remain outside this candidate. |
| Front-desk calendar | Month, week, day and list views plus staff, service and status filters | 3.0 candidate: keyboard-accessible dialog for an upcoming confirmed or rescheduled appointment, same staff and service, in the business timezone. The server rechecks current availability and rejects stale or conflicting moves. |
| Multiple reminders | One existing reminder workflow | Independently tracked offsets, deduplication and reschedule protection. Keep the existing reminder free. |
| Membership offers | No verified plan-discount bridge in 2.8 | Optional Memberistic rules, with tested permissions, eligibility, exception handling and refunds. |
| AI operations | Optional read-only service and availability tools | Private review-only proposals, then explicit operator approval for limited moves or messaging. |

Rebuild only the generic workflows against Bookingistic's own models. Keep private client code, data, branding and client-specific workflows out of the public product.

## WordPress.org Free and separate Pro

**Free 3.0:** preserve current forms, templates, calendar, staff scheduling, existing reminders, supported payments, signed customer self-service and free email footer removal. Keep verified basic migration, relay and optional read-only MCP. Do not claim hosted app parity or direct CRM connectivity until tested.

**Pro add-on:** ship one clear Team Operations offer first: resource scheduling, waitlists, multi-location staff views and additional reminder steps. Next add advanced reporting and webhook replay with safe operator controls. Build direct CRM/Sheets, membership rules and reviewed AI actions only after isolated provider and permission testing. No disabled paid modules or license gates inside Free. Removing or expiring Pro must not lock people out of bookings or data. No proposed tier or price is published.

## Lead with one workflow

Start with independent salons and barbershops with two to five staff. Show one 30-second journey: customer chooses a service, moves the appointment without calling, and the front desk sees the new appointment and the freed slot. Give viewers one setup guide and one install CTA. Measure first published booking forms and real inquiries independently of views. Market Pro only after the team workflow is verifiable, and keep the WordPress plugin and hosted offer separate.

## Release gates

Run Plugin Check on the exact ZIP. Verify fresh install and upgrade from current public Free; the declared minimum WordPress and PHP versions; latest claimed WordPress version; public booking and self-service; Elementor draft creation; roles, nonces and redacted diagnostics; and no-charge WooCommerce lifecycle. A webhook 2xx alone is not a downstream connector test. Publish the vetted artifact to the existing WordPress.org slug through SVN, confirm release if enabled, and verify the public version and download. See [plugin guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/) and [SVN release workflow](https://developer.wordpress.org/plugins/wordpress-org/how-to-use-subversion/).
