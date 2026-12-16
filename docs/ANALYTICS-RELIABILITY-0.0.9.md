# HK-02.2 — Analytics reliability (v0.0.9)

## Report source

The Analytics workspace reads `GET /api/projects/:project_id/web_analytics/weekly_digest/` from the selected PostHog Cloud region. It sends `days` (7, 30, or 90) and `compare=true`, using the encrypted server API key. The key must include `web_analytics:read`; connection verification remains a separate `project:read` check.

This replaces a recurring custom HogQL query against `/query`. PostHog documents `/query` for one-off and exploratory work and recommends Endpoints for recurring customer-facing queries. The built-in Web Analytics digest is a better fit for this report because it already returns visitors, pageviews, sessions, average session duration, bounce rate, previous-period comparisons, top pages, top traffic sources, goals, period dates, and timezone.

The API uses the last N complete days ending yesterday in the PostHog project's timezone. The screen presents that date range and timezone. The digest does not include daily series, so v0.0.9 replaces the daily pageviews chart with period comparisons and the summary lists. A future daily-series report must use a supported PostHog Endpoint or another documented API.

## Reliability and limits

- Reports load automatically when an authorized administrator opens the enabled, connected Analytics workspace or changes the reporting period. There is no background polling. The selector is temporarily disabled while a request is pending, and outstanding browser requests are cancelled when leaving the workspace.
- Requests use the fixed EU/US PostHog host allowlist, HTTPS certificate validation, no redirects or cookies, a 20-second timeout, and a 64 KiB response limit.
- Responses are checked for a JSON content type and normalized to bounded numeric/text fields before returning to the admin UI. Credentials and raw upstream response bodies are never sent to the browser.
- Aggregate reports remain in the configured cache option for up to five minutes and within the approved cache-size limit. The cache key is versioned to avoid serving the previous HogQL report shape.
- Permission denials, rate limiting, remote errors, and malformed/intermediary responses are mapped to safe, actionable UI messages.
- No report endpoint is created or modified in PostHog.

## Official PostHog references

- [Web Analytics API](https://posthog.com/docs/web-analytics/surfaces/api)
- [Web Analytics API reference](https://posthog.com/docs/api/web-analytics-3)
- [API queries and Endpoints guidance](https://posthog.com/docs/api/queries)
- [Call Endpoints from your app](https://posthog.com/docs/endpoints/surfaces/api)
