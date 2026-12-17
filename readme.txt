=== WP HogKit - Toolkit for PostHog ===
Contributors: uibms
Tags: analytics, posthog, dashboard
Requires at least: 6.9
Requires PHP: 8.3
Stable tag: 0.0.14
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Independent modular WordPress integration for PostHog, with optional automatic Web Analytics tracking and on-demand reports.

== Description ==

WP HogKit provides a modular PostHog integration. Enable Web Analytics in Products, connect a PostHog project, and HogKit synchronizes the project's public tracking token and loads PostHog on public pages. It captures pageviews and PostHog autocapture events. HogKit-managed SDK configuration disables session recording and surveys until their dedicated integrations are available. The Analytics screen also provides an on-demand report of visitors, pageviews, sessions, average session duration and bounce rate, compared with the previous period, plus top pages, traffic sources and conversion goals. Disable Web Analytics to stop new collection.

== External services ==

When an administrator verifies or tests a connection, the WordPress server sends the scoped server API key in an HTTPS Authorization header to the selected PostHog EU or US Cloud API; the project ID is included in the URL. HogKit uses the authenticated project response to store only the public `phc_` project token. The private server API key is encrypted locally and never returned to the browser. When Web Analytics is enabled and a matching public token is available, the browser loads PostHog's JavaScript from the regional PostHog asset host and sends pageview and autocapture events to the regional ingestion host. These events can include page URLs, referrers, browser/device metadata and interaction data as configured by PostHog. The public token is designed for browser use and cannot read analytics data. Reports load automatically when an administrator opens the enabled, connected Analytics screen or changes the reporting period. There is no background polling. The optional Verify tracking action runs a single aggregate Query API request for pageviews, page leaves, distinct page paths and sessions with pageviews for the configured site hostname and past 24 hours, only when requested by an administrator. This requires query:read; it does not expose or store raw events. HogKit calls PostHog's read-only Web Analytics weekly digest endpoint, receives aggregate metrics and summary lists, and caches the result locally for up to five minutes within the configured cache limit. HogKit does not provide a consent banner. Settings offers visitor exclusions, storage choices and optional suppression of person profile creation; cookieless mode requires enabling the corresponding PostHog project setting. Site developers can also return false from the wphogkit_allow_tracking filter before the SDK is enqueued. Purge full-page caches after changes and ensure logged-in requests bypass public caching. The optional Today report creates a named, site-specific aggregate Endpoint only when an administrator enables it (endpoint:read and, for initial creation, endpoint:write). It reads that saved Endpoint on opening the Analytics screen, caches locally for five minutes and uses PostHog’s 15-minute result freshness. Disabling locally or uninstalling does not delete the remote Endpoint. Native completed-day reports remain separate. Configure your site's privacy notice and consent controls as required, or keep Web Analytics disabled until collection is permitted. The service is independent of UIBMS: https://posthog.com/terms and https://posthog.com/privacy. No UIBMS service or telemetry.

== Connection setup ==

Use HTTPS for WordPress administration and a dedicated PostHog personal or service-account API key limited to the intended project with project:read and web_analytics:read scopes. `project:read` verifies project access and retrieves the public tracking token; reports additionally require `web_analytics:read`. Choose the correct region and numeric project ID. Verify and save; HogKit fetches the public project token for browser tracking. If token synchronization fails, use Test & sync tracking in Settings. Enable Web Analytics in Products to start tracking on public pages; open Analytics to load the report automatically, and change the reporting period as needed. Reports use complete days ending yesterday in the PostHog project's time zone. Removing the local connection does not revoke the key in PostHog. OpenSSL AES-256-GCM and unique AUTH_KEY/AUTH_SALT in wp-config.php or a dedicated WPHOGKIT_VAULT_KEY constant (random secret at least 32 characters) are required for encrypted storage. Rotation or loss of the encryption secret requires re-entering the API key. Keep secrets and backups secure. Custom / self-hosted destinations and OAuth are not supported in this batch.

== Installation ==

Install the plugin ZIP in a single-site WordPress installation with WordPress 6.9+ and PHP 8.3+. Activate and open HogKit. Multisite is not supported in this foundation. Deactivation retains local settings, encrypted connection, product intent, aggregate cache and appearance preference. Uninstall on a supported single site removes recognized HogKit records and capabilities. Historical analytics storage is not implemented.

== Changelog ==

= 0.0.14 =
* Focus Product Center on Web Analytics, Heatmaps, Session Replay and Surveys. Remove unrelated planned product placeholders.
 
= 0.0.13 =
* Consolidate authenticated transport, module state, preferences and browser report handling.
* Validate report values and malformed responses without displaying raw errors or false zeroes.
* Reuse the verified Today report during endpoint setup; clarify storage and tracking status.
* Keep session recording and surveys off in the HogKit-managed browser SDK until dedicated opt-in integrations are available.

= 0.0.12 =
* Rename Overview to Dashboard and display module-owned, configurable product widgets.
* Default HogKit landing opens Settings until a connection and product are ready, then the last active workspace or a single active product; multiple products fall back to Dashboard.
* Move onboarding to Settings and add per-administrator landing and widget visibility preferences. Existing Overview URLs remain valid.
* Dashboard Web Analytics widget shows cached completed-day metrics when visible, with no background polling.


= 0.0.11 =
* Optional Today report: explicitly provision or reuse a site-specific PostHog Endpoint; automatic cached reads, pinned query version, UTC day, and no background jobs.
* Tracking verification now distinguishes pageviews, page leaves, page paths and sessions with pageviews.
* Configure visitor exclusions, browser persistence and person profile creation. Existing installations retain SDK defaults; an optional PHP filter can suppress tracking for consent integrations.


= 0.0.10 =
* Add Yesterday to the completed-day reports and explain when no sessions were recorded; move technical notes into expandable report information.
* Align the SDK bootstrap with PostHog’s official WordPress snippet and enqueue through one WordPress script handle.
* Distinguish tracking configuration from successful ingestion. Add explicit site-host pageview verification for the past 24 hours (optional query:read permission); no recurring Query API calls.
* Link to PostHog for today's live reporting.

= 0.0.9 =
* Use PostHog's supported Web Analytics digest API with its dedicated web_analytics:read scope instead of running recurring HogQL through the Query API.
* Report on complete days in the PostHog project time zone, with previous-period comparisons, top pages, traffic sources and conversion goals.
* Bound and normalize the digest response, and explain permission, rate-limit and malformed-response failures.
* Load Analytics reports automatically on opening the Analytics workspace or changing the reporting period.

= 0.0.8 =
* Fix empty-activity analytics reports when PostHog returns a null average session duration.
* Replace the misleading API-response warning with an actionable report error message.

= 0.0.7 =
* Synchronize the public PostHog project token after connection verification and automatically load PostHog tracking on public pages when Web Analytics is enabled.
* Show tracking readiness in Settings and Overview, and provide a manual token resynchronization action.
* Surface safe PostHog query errors and upstream HTTP status in Analytics reports.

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
