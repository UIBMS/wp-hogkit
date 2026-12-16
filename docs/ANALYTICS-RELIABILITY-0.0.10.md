# HK-02.3 — Tracking reliability and diagnostics (v0.0.10)

- Native WordPress script registry deduplicates the SDK handle. The browser guard avoids initializing an existing PostHog instance; an independently installed later snippet cannot be controlled by HogKit. The bootstrap includes the official stub identity methods and captures each pageview once through the SDK.
- The automatic report continues using the official Web Analytics digest. Yesterday is `days=1`; current-day reports are not supported by this digest. Open PostHog to view today. Recurring custom reporting requires a saved Endpoint.
- A separate, user-initiated Verify tracking action checks the number of `$pageview` events for the configured site hostname over the past rolling 24 hours. It is an ad-hoc aggregate query, requires optional `query:read`, and returns only the count, hostname and check time. It does not send synthetic events, poll or export raw events. A nonzero count confirms receipt for the host, not that HogKit is the only sender. A zero count is inconclusive (new site, ingestion delay, blockers or consent).
- Configured tracking is distinguished from confirmed ingestion; reports with no sessions are explained in plain language and technical notes are collapsible. Undefined bounce rate displays a dash when the API returns null and there are no sessions.

Official references: https://posthog.com/docs/web-analytics/installation/wordpress ; https://posthog.com/docs/api/web-analytics-3 ; https://posthog.com/docs/api/queries ; https://posthog.com/docs/endpoints
