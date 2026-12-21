# Bookingistic outbound webhooks

Bookingistic can asynchronously POST booking confirmations, reschedules, and cancellations to one explicitly enabled receiver. It does not send data outbound by default. This integration has no dependency on AI, Bridgistic, or the hosted Bookingistic app.

## Set up a receiver

1. In your automation platform, create a webhook trigger. For Zapier, use [Webhooks by Zapier: Catch Hook](https://help.zapier.com/hc/en-us/articles/8496288690317-Trigger-Classic-Zaps-from-webhooks) and copy its unique URL. Treat that URL as a secret.
2. In WordPress, open **Bookingistic → Webhooks**. Enable the destination and choose the events. A previously saved destination is masked. Leave the field blank to keep it; use Remove to clear it and disable delivery.
3. Choose **Queue synthetic test event** and wait for the scheduled task. Check both Bookingistic's delivery history and the receiver's test run. Give the automation explicit mapping and deduplication before connecting it to Zoho CRM, Google Sheets or another destination. Filter out events whose `test` is true from live automations.
4. For a private company-managed relay with a public HTTPS endpoint, the site operator must explicitly allow its exact hostname, for example:

   ```php
   define( 'BOOKINGISTIC_WEBHOOK_ALLOWED_HOSTS', 'hooks.example.com,events.example.org' );
   ```

   Only the standard Zapier Catch Hook path is approved out of the box. Approve only hostnames you administer or trust and that point to a supported receiver. No wildcard, private network receiver, alternate port, query string, embedded credentials, redirects, or TLS verification bypass. Bookingistic never makes a network request just to save a URL.

## Relay recipes

- **Google Sheets:** Create a sheet with columns for event ID, event, booking ID, service ID, start UTC, and end UTC. Add a step in your automation platform to look up the event ID before inserting a row. Keep a sheet for events rather than assuming chronological order reflects the current booking.
- **Zoho CRM:** Use a booking/activity record or your own custom module, not Contacts. Map the Bookingistic booking ID to your external reference field and use an idempotent update when available. This version does not send the identity fields needed to create contacts.
- **Other receivers:** Accept POST JSON, use the UUID to identify retries, return a 2xx only after your durable queue accepts an event, and subscribe only to the event types your workflow handles.

## Release-candidate coverage

Keep WooCommerce-paid flows disconnected from production automations until tested. A payment callback can run at both Processing and Completed and produce separate confirmation IDs for one booking. The receiver's UUID deduplication covers delivery retries, not these separate callbacks. A WooCommerce refund or order cancellation is not itself a booking cancellation.

Use a disposable, no-charge environment for verification:

- Check the actual destination row and automation run history. A webhook acknowledgment does not prove either a Google Sheets insert or a Zoho write. In a combined event sheet, label each site at the relay; booking IDs are local to a site. Keep synthetic test events separate and don't treat the sheet as the latest booking state.
- Verify a free booking's confirm, reschedule and cancel sequence. Simulate a transient receiver failure and verify the retry keeps its original event ID.
- Verify that WooCommerce Processing → Completed produces only one logical confirmation for a pending booking, with and without auto-complete. An already-cancelled booking must not produce a new confirmation event. Verify that order refunds or cancellations alone don't produce booking-cancellation events.

## Payload and operation

The JSON schema consists of `schema_version` (1), UUID `event_id`, `event`, ISO UTC `occurred_at`, boolean `test`, and a `booking` object containing `id`, `service_id`, `start_utc`, and `end_utc` (slot fields may be null). Event types are `booking.confirmed`, `booking.rescheduled`, `booking.cancelled`, and the separate `booking.test` with synthetic IDs and times. The event UUID is also sent as `X-Bookingistic-Event-Id`; the event name is sent as `X-Bookingistic-Event`.

No customer names, email, phone, notes, staff IDs, payments, or copies of other provider records are sent. Using booking IDs and times can still reveal business activity to your receiver. This is not direct Zoho/Google OAuth or a customer/contact sync. Restrict who can access the receiver and any downstream spreadsheet. Treat any credential-bearing endpoint URL as secret in WordPress backups and hosting logs.

WordPress Cron dispatches each event; a real cron runner is recommended for reliable scheduling. Send once initially and retry network errors, 429, and 5xx up to twice, after roughly 60 seconds and 5 minutes. Jobs over 24 hours old are dropped. If you save materially different settings, pending jobs for the old settings are stopped before dispatch; an in-flight HTTP request cannot be recalled. There is no guarantee of exactly-once delivery or event ordering: deduplicate on `event_id` on the receiving side, and tolerate out-of-order events. A 2xx response only proves the receiver acknowledged the request. The latest status for up to 25 recent events is retained without URLs, request/response bodies, or headers. They are diagnostic, not a complete audit trail. Never publish a production automation until its synthetic test is filtered or routed into a disposable destination.
