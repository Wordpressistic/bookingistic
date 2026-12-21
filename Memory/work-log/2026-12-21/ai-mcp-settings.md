# AI & MCP configuration in the WordPress plugin

- Starting revision: `fae33844cf22ae48f1c9a450cd1c2b602b8bfd70`; Bookingistic 2.8 candidate.
- Scope: Admin opt-in with config override, a conditional site-local endpoint backed by the independently installed WordPress MCP Adapter, and two read-only abilities using the existing booking engine. No hosted app, DNS, payment, or release changes.
- Environment: Dedicated local WordPress fixture and standalone tests. No user or customer records used.
- Gates: WordPress permissions, nonce-protected saving, confirmation that the official adapter discovers exactly two tools and cannot be used without the view capability, and verify that disabling the setting removes the route. Production gateway onboarding remains a separate step.
