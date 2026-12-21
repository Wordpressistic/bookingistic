# 2026-12-21 | Bookingistic read-only abilities

- Scope: WordPress plugin first; optional services and availability abilities. Hosted app, publication, booking writes, customer records, and pricing are out of scope.
- Repository: Wordpressistic/bookingistic; feature/read-only-booking-abilities, based on da0a096a9c4e0479ca8f224bcf3db8e303c31acb.
- Environment: isolated source checkout and synthetic fixtures only. No public tunnel or server created.
- Verification: PHP lint and standalone suite, including authorization, output allowlists and parity with the existing availability engine. Before release, use a disposable WordPress install and validate official MCP discovery and authorization. No change to the advertised compatibility or release version in this session.

- Local verification: 121 PHP files linted; 33 timezone/ability assertions and 47 standalone assertions passed on PHP 8.4. The feature also no-ops when the Abilities API is absent. No WordPress or remote MCP test was claimed.
- Real WordPress 6.9 smoke test (disposable SQLite): verified default opt-out, core registration with opt-in, denied guest and ungranted subscriber, permitted capability, valid no-argument service list, strict schema, and slot parity with the ordinary booking engine. The smoke test exposed the missing top-level default for no-argument PHP calls; the follow-up adds it. No remote client, production or hosted app test.
- GitHub's PHP 8.0–8.3 jobs did not start due to the organization billing lock. Local PHP 8.4 tests cover 34 timezone/ability and 47 standalone assertions.
