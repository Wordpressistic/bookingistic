# Bookingistic WordPress AI & MCP setup

Open **Bookingistic → AI & MCP** in your WordPress dashboard. AI is off on a fresh install. On WordPress 6.9 or later, check **Enable Bookingistic’s read-only AI tools** and save. If the site operator defined `BOOKINGISTIC_ENABLE_AI_ABILITIES` in `wp-config.php`, the constant overrides the per-site setting and the page explains why it is locked.

The two WordPress abilities use the same services and availability data as the booking form. To connect an MCP client, separately install and activate the [official WordPress MCP Adapter](https://github.com/WordPress/mcp-adapter/releases), version 0.7.4 or later. Bookingistic automatically registers a dedicated Streamable HTTP server when enabled and supported. Use the site-local endpoint as shown in the admin page, normally `https://your-site.example/wp-json/bookingistic-mcp/v1/read-only`.

The dedicated server publishes two direct tools, `bookingistic-list-services` and `bookingistic-get-availability`, and no other tools, resources, or prompts. It does not replace the adapter's default server or another plugin's server. The shared WPistic gateway and hosted Bookingistic app remain separate; this setting does not publish a custom domain, connect an AI account, or send data to an AI provider by itself.

## Test with a scoped WordPress identity

1. On a disposable HTTPS WordPress site, create a dedicated WordPress subscriber and grant only the additional `view_bookingistic` capability. For example, with WP-CLI: `wp user add-cap bookingistic-reader view_bookingistic`. Do not use an administrator account in the MCP client.
2. Create a revocable WordPress Application Password for that user and store it in the approved client or gateway. Do not paste a password into ordinary chat, source control, or the Bookingistic settings page.
3. In a compatible client, discover the exact two tools and compare a known open slot with the regular booking form. Check that the same endpoint rejects an unauthenticated request or an authenticated user without `view_bookingistic`.
4. To disable the Bookingistic server, switch off the setting and recheck on a new request. Revoke the application password when it is no longer needed. If a constant sets the feature on, the site operator must remove it or set it to `false`.

The tools are read-only. They return active service names, IDs and durations, or available start/end times and timezone. They do not expose customer data, staff identities, existing appointments or payments, and cannot make, move, cancel or reserve a booking.
