# Bookingistic read-only AI preview (2.7 prototype)

For the 2.8 release candidate, use [Bookingistic → AI & MCP](ai-mcp-setup.md) for the current setup instructions.

This is the WordPress plugin's first piece of the shared WordPressistic AI architecture. Bookingistic owns service rules and availability. The official WordPress MCP Adapter is an optional transport; the plugin does not set up a server, connect an AI account, or send site data to an AI provider by itself. Bridgistic support requires independent discovery and invocation testing.

## Opt in only on a disposable site first

1. Use WordPress 6.9 or newer, the branch plugin, and synthetic services. The base plugin minimum remains WordPress 6.4 / PHP 8.0.
2. In the disposable site's existing configuration, add `define( 'BOOKINGISTIC_ENABLE_AI_ABILITIES', true );` before WordPress loads. Remove the constant or set it to false to disable these abilities.
3. Invoke with a logged-in WordPress identity that has `view_bookingistic` (already granted to administrators on plugin activation). Use a dedicated least-privilege identity for connector testing. The plugin does not grant any new capabilities and leaves the core Abilities REST exposure off.
4. If the official MCP Adapter is installed and enabled, inspect its discovered tools and confirm this read-only pair appears. Check that a caller without the capability cannot execute them. Keep the test private; do not publish a tunnel for the demo.

| Ability | Input | Result |
| --- | --- | --- |
| `bookingistic/list-services` | Optional offset and limit (default 20, max 50) | Active service IDs, names, durations, business timezone and pagination indicator |
| `bookingistic/get-availability` | Service ID and a YYYY-MM-DD business-local date | Available start/end times with UTC offsets, plus date and timezone |

The preview does not list appointments, identify staff or customers, or make, hold, reschedule, cancel or charge a booking. Existing forms, REST endpoints, licenses and prices are unchanged. A returned slot is only a point-in-time answer, not a reservation.

For release QA, compare a synthetic 30-minute service's first opening after 2 p.m. to the ordinary booking form, then repeat with a busy slot and a closed day. Only after the private end-to-end test should an MCP client demo be recorded. A shared gateway can later provide its own audit logs and approvals; booking mutations are a separate design that needs consent and a fresh availability check.
