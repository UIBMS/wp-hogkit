=== WP HogKit - Toolkit for PostHog ===
Contributors: uibms
Tags: analytics, posthog, dashboard
Requires at least: 6.9
Requires PHP: 8.3
Stable tag: 0.0.6
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Independent modular WordPress integration for PostHog, with on-demand read-only Web Analytics.

== Description ==

WP HogKit provides a modular PostHog integration. This development build includes an optional, on-demand Web Analytics report. It reads aggregate visitors, pageviews, sessions, average session duration, bounce rate and daily pageviews from a connected PostHog project. Visitor collection, SDK, schedules, historical analytics storage and custom tables remain inactive.

== External services ==

Only after an administrator explicitly verifies or tests a connection, or presses Load report, the WordPress server sends the scoped API key in an HTTPS Authorization header to the selected PostHog EU or US Cloud API; the project ID is included in the URL. Analytics queries are read-only and return aggregate session metrics for a selected period. Responses are cached locally for up to five minutes within the configured cache limit. No visitor-level records, capture events or remote mutations are used. The API key is encrypted locally and never returned to the browser. The service is independent of UIBMS: https://posthog.com/terms and https://posthog.com/privacy. No UIBMS service or telemetry.

== Connection setup ==

Use HTTPS for WordPress administration and a dedicated PostHog personal or service-account API key limited to the intended project with project:read. Web Analytics additionally requires query:read. The public ingestion token is not a read credential. Choose the correct region and numeric project ID. Verify and save, manually retest or remove the local connection. Enable Web Analytics in Products, then select a range and explicitly load a report. Removal does not revoke the key in PostHog. OpenSSL AES-256-GCM and unique AUTH_KEY/AUTH_SALT in wp-config.php or a dedicated WPHOGKIT_VAULT_KEY constant (random secret at least 32 characters) are required for encrypted storage. Rotation or loss of the encryption secret requires re-entering the API key. Keep secrets and backups secure. Custom / self-hosted destinations and OAuth are not supported in this batch.

== Installation ==

Install the plugin ZIP in a single-site WordPress installation with WordPress 6.9+ and PHP 8.3+. Activate and open HogKit. Multisite is not supported in this foundation. Deactivation retains local settings, encrypted connection, product intent, aggregate cache and appearance preference. Uninstall on a supported single site removes recognized HogKit records and capabilities. Historical analytics storage is not implemented.

== Changelog ==

= 0.0.6 =
* Fix Web Analytics query to use PostHog's session distinct_id column when counting visitors.

= 0.0.5 =
* First modular product implementation: on-demand read-only Web Analytics, aggregate-only bounded cache, explicit product enablement and analytics workspace.

= 0.0.4 =
* Explicit PostHog Cloud connection with encrypted credential storage, scoped read-only verification, safe feedback, transport limits and tests.

= 0.0.3 =
* Code-quality hardening: centralized permissions and identifiers, immutable settings/status, non-destructive schema upgrade, scoped payload, defensive UI, and regression tests.

= 0.0.2 =
* Internal module registry, dependency validation, pure local intent transitions and isolated admin workspace registration. No implemented products or module state writes yet.

= 0.0.1 =
* Initial installable foundation and admin shell; all product integrations remain planned.
