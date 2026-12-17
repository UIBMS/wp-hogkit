=== WP HogKit - Toolkit for PostHog ===
Contributors: uibms
Tags: analytics, posthog, dashboard
Requires at least: 6.9
Requires PHP: 8.3
Stable tag: 0.0.23
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Independent modular WordPress integration for PostHog, with automatic tracking and configurable Web Analytics reports with interactive charts and a world map.

== Description ==

WP HogKit provides a modular PostHog integration. Enable Web Analytics in Products, connect a PostHog project, and HogKit synchronizes the project's public tracking token and loads PostHog on public pages. It captures pageviews and autocapture events. HogKit-managed SDK configuration keeps session recording and surveys off until dedicated integrations are available. The standard Analytics report includes visitors, pageviews, sessions, average session duration, bounce rate, previous-period comparisons, top pages, traffic sources and conversion goals. Optional detailed reports add selectable daily trend charts, channel share, interactive country activity map, page and acquisition breakdown charts, entry-to-exit session flows, outbound destinations, country/region/city and device/browser/OS breakdowns, active-hour heatmap and Core Web Vitals status charts. Disable Web Analytics to stop new collection. Enable Heatmaps separately in Product Center to opt into official PostHog heatmap capture. The Heatmaps workspace displays the official heatmap renderer over a public page preview inside WordPress, with the native PostHog editor, saved heatmaps, toolbar and capture settings available separately.

== External services ==

When an administrator verifies or tests a connection, the WordPress server sends the scoped server API key in an HTTPS Authorization header to the selected PostHog EU or US Cloud API; the project ID is included in the URL. HogKit uses the authenticated project response to store only the public `phc_` project token. The private server API key is encrypted locally and never returned to the browser. When Web Analytics is enabled and a matching public token is available, the browser loads PostHog's JavaScript from the regional PostHog asset host and sends pageview and autocapture events to the regional ingestion host. These events can include page URLs, referrers, browser/device metadata and interaction data as configured by PostHog. Reports load on demand when an administrator opens Analytics or changes the period; there is no background polling. HogKit calls PostHog's read-only Web Analytics digest endpoint for standard reports and caches aggregate results locally for up to five minutes within the configured cache limit. The optional Verify tracking action sends one aggregate Query API request for the configured hostname and past 24 hours only when requested; it needs `query:read` and does not expose or store raw events.

Detailed reports are separately enabled in Analytics. On first setup, HogKit creates or reuses one fixed, host-scoped PostHog Data Modeling Endpoint with bounded aggregate queries for 1, 7, 30 and 90 complete days. Setup requires `endpoint:read` and `endpoint:write`; later report reads require `endpoint:read`. The endpoint returns aggregates only, with no raw event export. It is run when detailed reports are enabled and when the Analytics screen is opened; its response includes all four ranges, so changing the reporting period does not trigger another Endpoint run. Results use the configured local cache limit and five-minute cache alongside PostHog's 15-minute endpoint freshness. Detailed reports include daily traffic, pages, entry/exit paths, outbound clicks, channels, referrers, UTMs, geography, device/browser/OS and activity by weekday/hour. Geography depends on PostHog's GeoIP enrichment. Enabling detailed reports configures Web Vitals capture (LCP, INP, CLS and FCP) for eligible public visits; also enable Web Vitals autocapture in the PostHog project settings. Data starts after both settings are active and is not backfilled. HogKit's existing visitor and consent controls still apply. Detailed aggregates may include internal and test visits recorded for this hostname. Disabling detailed reports stops endpoint reads and Web Vitals capture, but leaves the saved endpoint in PostHog for the administrator to manage. Uninstalling does not delete remote endpoints.

Heatmap capture sends interaction coordinates, scroll and associated metadata to PostHog through its official JavaScript SDK only when both products are enabled and the site tracking eligibility rules permit it. PostHog enforces project capture URL and plan limits. The local viewer reads aggregate coordinates automatically on opening Heatmaps or changing report filters (without background polling) through the PostHog Heatmaps API with heatmap:read and uses the original MIT heatmap.js renderer and adapted PostHog visualization algorithms. A passive same-site iframe previews the current page; scripts are disabled in this preview. No screenshots, raw events or session recordings are stored locally. The full native PostHog app remains available for saved screenshots and session replay. See https://posthog.com/docs/toolbar/heatmaps.

== Connection setup ==

Use HTTPS for WordPress administration and a dedicated PostHog personal or service-account API key limited to the intended project with `project:read` and `web_analytics:read` scopes. These support connection verification, public tracking-token retrieval and standard reports. Optional detailed reports need `endpoint:read` and `endpoint:write` for initial setup; after setup, `endpoint:read` is sufficient. Choose the correct region and numeric project ID, then verify and save. Enable Web Analytics in Products to start tracking on public pages; standard reports load automatically in Analytics. Enable detailed reports there to create or reuse the saved aggregate Endpoint and configure Web Vitals capture. Also enable Web Vitals autocapture in the PostHog project settings to receive vitals. Reports use complete days ending yesterday in the PostHog project's time zone. Removing the local connection does not revoke the key or delete remote endpoints. OpenSSL AES-256-GCM and unique AUTH_KEY/AUTH_SALT in wp-config.php or a dedicated WPHOGKIT_VAULT_KEY constant (random secret at least 32 characters) are required for encrypted storage. Rotation or loss of the encryption secret requires re-entering the API key. Keep secrets and backups secure. Custom / self-hosted destinations and OAuth are not supported in this batch.

== Installation ==

Install the plugin ZIP in a single-site WordPress installation with WordPress 6.9+ and PHP 8.3+. Activate and open HogKit. Multisite is not supported in this foundation. Deactivation retains local settings, encrypted connection, product intent, aggregate cache and appearance preference. Uninstall on a supported single site removes recognized HogKit records and capabilities. Historical analytics storage is not implemented.

== Changelog ==

= 0.0.23 =
* Load Heatmaps automatically on opening the report or changing filters; remove the manual load button.
* Debounce custom URLs and cancel superseded reads; no background polling.

= 0.0.22 =
* Simplify Heatmaps to page, map type, viewport, date range and load.
* Persist advanced heatmap preferences per administrator; group external PostHog tools in Settings.
* Collapse HogKit navigation on narrow screens and move appearance to Settings.

= 0.0.21 =
* Embed official PostHog heatmap.js rendering, coordinate and scroll-depth algorithms adapted to WordPress Element.
* Add site page preview, device width, date, aggregation, accuracy and palette controls. Requires a scoped heatmap:read API key.
* Preserve native PostHog links for saved screenshots, element-anchored clickmaps and replay workflows.

= 0.0.20 =
* Added opt-in PostHog Heatmaps capture and the native PostHog viewer, saved heatmaps, capture URL settings and toolbar links.
* No independent heatmap renderer or local behavioral-data storage.

= 0.0.19 =
* Integrate the official PostHog web WorldMap vectors and rendering algorithm, adapted to the WordPress Element runtime.
* Preserve the native Robinson projection, with aggregate-only country selection, accessible keyboard interaction and a locally bundled map.

= 0.0.18 =
* Add an interactive daily trend chart with selectable visitors, pageviews and sessions.
* Add channel-share and entry-to-exit session-flow charts, plus horizontal charts for breakdowns.
* Add a selectable, keyboard-accessible country activity map with a country ranking and metric selector.
* Add an active-hour heatmap and status-colored Core Web Vitals charts.
* Keep map geometry local to the plugin; no map tiles or external map service are requested.

= 0.0.17 =
* Fix Endpoint setup response truncation by allowing bounded larger definition responses, including query and version metadata.
* Distinguish oversized responses, invalid Endpoint responses and unsupported report data.
* Preserve the previously created corrected Endpoint; no remote query changes are needed.

= 0.0.16 =
* Correct the detailed-report HogQL UNION and numeric type conversions; validate the full aggregate query against PostHog.
* Surface safe Endpoint lookup, creation and execution errors; accept supported response shapes and sort daily trends.
* Re-enable detailed reports once to use the corrected Endpoint contract; existing remote Endpoints are not overwritten or deleted.
* Avoid presenting sums of daily unique visitors or sessions as period totals.

= 0.0.15 =
* Add optional detailed Web Analytics reports for daily trends, acquisition, page paths, geography, devices, active hours and Core Web Vitals.
* Provision a bounded, host-scoped PostHog Data Modeling Endpoint only after explicit admin opt-in; cache aggregate results and keep Web Vitals capture disabled otherwise.
* Add Analytics sections for Overview, Content, Acquisition, Audience and Performance; document endpoint scopes and GeoIP requirements.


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
