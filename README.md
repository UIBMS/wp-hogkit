# WP HogKit — Toolkit for PostHog

An independent, modular WordPress toolkit for integrating with PostHog.

## Project direction

WP HogKit will provide a shared integration core and independently enabled product modules. PostHog remains the data collection, processing and analytics platform; WP HogKit provides the native WordPress configuration, instrumentation, reporting and integration layer.

The core is developed first, followed by Web Analytics as the first product module. Functionality will expand in subsequent reviewed batches.

- WordPress slug and text domain: `wp-hogkit`
- PHP namespace: `WPHogKit`
- Administration menu: HogKit
- Developer: UIBMS
- Intended license: GPL-2.0-or-later
- Status: development foundation v0.0.1; no production PostHog integrations yet.

## Project documents

- [Product requirements and project constitution](docs/PROJECT-CONSTITUTION.md) — HK-01.1
- [PostHog SDK and API compatibility audit](docs/POSTHOG-CAPABILITY-AUDIT.md) — HK-01.2

## Development sequence

1. HK-01.1 — Product requirements and project constitution
2. HK-01.2 — PostHog SDK and API compatibility audit
3. HK-01.3 — Dashboard design system
4. HK-01.4 — Interactive dashboard prototype
5. HK-01.5 — Technical architecture and module interfaces
6. HK-01.6 — Plugin foundation and CI infrastructure
7. HK-01.7 — Core services implementation
8. HK-01.8 — Core testing and verification
9. HK-02 — Web Analytics module

The project is intended for general-purpose WordPress installations. It is not affiliated with or endorsed by PostHog. Product availability depends on the connected PostHog installation, credentials and plan.

No site-specific credentials or deployment destinations belong in this repository. Live website testing is deferred until separately authorized.

## Development foundation

See [HK-01.6 foundation, test and ZIP build details](docs/FOUNDATION-0.0.1.md). This is an isolated development build, with no tracking, credentials, reports, schedules or custom tables.
