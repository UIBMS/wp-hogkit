=== WP HogKit - Toolkit for PostHog ===
Contributors: uibms
Tags: analytics, posthog, dashboard
Requires at least: 6.9
Requires PHP: 8.3
Stable tag: 0.0.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Independent modular WordPress integration for PostHog. Development foundation only.

== Description ==

WP HogKit provides the foundation for a modular PostHog integration. Version 0.0.3 is an isolated development build, not a production analytics plugin. It provides a native WordPress menu, an initial overview, a server-driven planned product catalog, an internal module registry and administration lifecycle, read-only foundation status, validated schema migration and per-user appearance settings. All collection and products are inactive. No PostHog SDK, external services, APIs, analytics, credentials, background jobs, or custom database tables are active in this version.

PostHog is an independent third-party service. Future product modules will require separate administrator configuration and authorization; no external service is contacted by this version. No required UIBMS service or vendor telemetry.

== Installation ==

Install the plugin ZIP in an isolated single-site WordPress installation with WordPress 6.9+ and PHP 8.3+. Activate and open HogKit. Multisite is not supported in this initial foundation. Deactivation retains the initial local settings and appearance preference. Uninstall on a supported single site removes known foundation settings/preferences and capabilities. There is no stored analytics history.

== Changelog ==

= 0.0.3 =
* Code-quality hardening: centralized permissions and identifiers, immutable settings/status, non-destructive schema upgrade, scoped payload, defensive UI, and regression tests.

= 0.0.2 =
* Internal module registry, dependency validation, pure local intent transitions and isolated admin workspace registration. No implemented products or module state writes yet.

= 0.0.1 =
* Initial installable foundation and admin shell; all product integrations remain planned.
