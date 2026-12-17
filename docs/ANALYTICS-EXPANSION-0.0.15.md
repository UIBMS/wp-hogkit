# HK-03.1 — Expanded Web Analytics (v0.0.15)

## Included

- Add optional Analytics sections for Overview, Content, Acquisition, Audience and Performance.
- Add daily pageview, unique visitor and session trends for yesterday or the last 7, 30 or 90 complete project-time-zone days.
- Add top pages, entry and exit paths, outbound link domains, channels, referrers, UTM source/medium/campaign, country/region/city, device type, browser and operating system.
- Add a weekday/hour pageview heatmap and per-page p75 LCP, INP, CLS and FCP.
- Keep the existing Web Analytics digest as the default. Detailed reports are explicitly enabled and use one deterministic, hostname/time-zone-bound PostHog Data Modeling Endpoint.

## Data and access

- First setup calls the PostHog Web Analytics digest to read the project timezone, then creates or reuses one fixed endpoint. Initial setup needs `endpoint:read` and `endpoint:write`; later runs need `endpoint:read`.
- The endpoint aggregates events for the WordPress site's exact hostname. It returns at most 700 rows and the WordPress transport caps the response at 1 MiB. No raw event rows are exported or written to local history.
- All four reporting ranges are included in each endpoint result. Changing the range reuses that response and only refreshes the standard digest; it does not rerun the detailed endpoint.
- HogKit caches normalized aggregate results for up to five minutes within the administrator's cache limit. PostHog endpoint freshness is 15 minutes. No scheduled requests or background polling are added.
- The data model uses event properties for page paths, acquisition, geography and devices; country/region/city results depend on PostHog GeoIP enrichment. The geography UI is a ranked list, not a map.
- Detailed aggregates may include internal and test events for the hostname. They do not report the separate test-account filter state returned by PostHog's standard digest.

## Web Vitals and privacy

- HogKit adds `capture_performance.web_vitals` to the browser SDK only while detailed reports are enabled. The existing tracking audience settings and `wphogkit_allow_tracking` filter still control eligible visitors.
- The PostHog project must also have Web Vitals autocapture enabled. Metrics are not backfilled; capture begins only after both project and HogKit settings are active.
- Disabling detailed reports removes the local binding, stops detailed endpoint reads and stops HogKit's Web Vitals SDK option. HogKit leaves the saved remote endpoint for the administrator to manage. Uninstall removes only recognized local HogKit records.
- Existing Web Analytics and Today reports remain separate and continue to work without endpoint scopes.

## Remaining verification

- No live PostHog endpoint has been provisioned from this development workspace. Test the endpoint query and permissions in a connected staging project before marking HK-03.1 complete.
- Compare the report with PostHog for empty traffic, internal/test traffic, GeoIP-off projects, absent Web Vitals, project timezone changes and large result sets.
- The batch archive was created with the deterministic package script, which checks ZIP integrity. Automated tests and CI were not run for this feature batch.

## Official references

- [PostHog Endpoints](https://posthog.com/docs/endpoints)
- [PostHog API scopes](https://posthog.com/docs/api/scopes)
- [PostHog Web Vitals](https://posthog.com/docs/web-analytics/web-vitals)
- [PostHog GeoIP transformation](https://posthog.com/docs/data-pipelines/transformations/template-geoip)
