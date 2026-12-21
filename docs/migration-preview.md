# Bookingistic 2.8: migration preview

Open **Bookingistic → Migration**. This is a planning and format-validation screen, not an import wizard. It neither reads the source plugin's storage nor writes to Bookingistic. The screen guides users coming from Amelia, Bookly, LatePoint, Simply Schedule Appointments and FluentBooking. It does not count those as five native integrations.

Create a new UTF-8 Bookingistic services CSV. Do not upload an original vendor export, booking-history CSV, or backup:

```csv
name,duration_minutes,price
Consultation,30,0.00
"Installation, follow-up",45,49.00
```

- Use one service per line, comma delimiters, and the exact three headers in order. Quoted commas and doubled quotes are supported; multiline cells and non-UTF-8 files are not.
- At most 100 non-blank service rows and 64 KiB. Durations are 1–1,440 whole minutes. Enter non-negative prices with a decimal point and up to two decimal places, in the destination site's currency.
- Only service names, durations and prices belong in the file. Do not upload customer records, appointment exports, full backups or payment data.
- Invalid rows show the line and reason, not the rejected input. Valid rows are displayed in the admin page only. The app does not move the PHP upload or save the preview.
- Preview does not resolve duplicate or existing services, staff, schedules, time zones, capacity, bookings, customers, payment links or historical receipts.

## Vendor references

| Source | Reference | Mapping scope |
| --- | --- | --- |
| Amelia | [Services](https://wpamelia.com/documentation/services/) · [Export format](https://wpamelia.com/documentation/general-settings/#how-do-i-export-amelias-data) | Transcribe base service fields. Do not upload a `.AMELIAFILE`; it can include bookings, customer records and financial data. |
| Bookly | [Plugin documentation and listing](https://wordpress.org/plugins/bookly-responsive-appointment-booking-tool/) | Base service fields, manually transcribed. Do not upload appointment exports. |
| LatePoint | [Service concepts](https://latepoint.com/resources/what-is-latepoint/) | Base service fields, without agent overrides, bundles or extras. |
| Simply Schedule Appointments | [Appointment Types](https://simplyscheduleappointments.com/guides/appointment-type-settings/) · [Export options](https://simplyscheduleappointments.com/guides/migrate-using-import-and-export/) | Map base fields from named types; do not upload the export code. Shared availability is not carried over. |
| FluentBooking | [Calendar and event export](https://docs.fluentbooking.com/import-export-and-clone-events) | Use calendar/event definition JSON as a reference, not as an upload. Booking-history CSV is a different export and is unsupported. |

For a future source-specific preview, verify a synthetic Amelia catalog fixture first. Keep Bookly a priority if a supported read-only source for service definitions is confirmed; do not reconstruct a catalog from historical appointments. FluentBooking’s event definitions are a candidate for the second file-based preview. Require explicit skipped reasons for rules the target cannot preserve.

For a future write-capable importer, implement versioned source-specific mapping with synthetic fixtures; require explicit preview approval and a collision policy; create only agreed records; use stable source identifiers and idempotent writes; keep a rollback/reconciliation manifest. Stage a test booking and inventory independently before suggesting a public form switch.
