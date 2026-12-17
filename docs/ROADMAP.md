# WP HogKit — WordPress-focused roadmap

The product is an independent, modular PostHog toolkit for WordPress sites, not a clone of the PostHog platform. Keep the existing compact warm-amber interface, light/dark/automatic appearance, product selector, Product Center and per-user Dashboard widgets. Build the useful website products first.

| Batch | Scope | Exit criteria |
| --- | --- | --- |
| HK-03.0 | Core audit and cleanup | Shared transport and dashboard state, safe report parsing, privacy boundaries, consistent status, focused local checks. |
| HK-03.1 | Existing UX verification | Initial setup, return visits, enabled/disabled products, dashboard widget visibility, saved preferences, completed-day and Today reports. |
| HK-03.2 | Web Analytics acquisition | Sources, referrals, channels and campaigns with bounded queries and clear scope. |
| HK-03.3 | Pages and outcomes | Page analytics, navigation, goals and outcome reporting using supported APIs. |
| HK-03.4 | Audiences and experience | Device, geography and web vitals where supported; clear labels, no raw personal data. |
| HK-04.0 | Heatmaps | Site page selection, collection controls and supported native PostHog visualization/deep links; validate the API and privacy contract before building an embedded viewer. |
| HK-04.1 | Session Replay | Explicit opt-in; sampling, masking and consent; use supported native recording views. |
| HK-05.0 | WordPress-aware event integrations | Optional WordPress, WooCommerce and form connectors; allowlisted aggregate events and no unnecessary identifiers. |
| HK-06.0 | Surveys | Optional explicit activation and supported survey management. |
| HK-07.0 | Smart Insights | Deterministic observations first, then optional AI analysis with read-only scope, consent, cost controls and verifiable sources. |

## Cross-cutting commitments

- Project selection, credentials and ingestion configuration remain dynamic and installation-independent. A scoped server API key must never be embedded in the browser SDK.
- PostHog remains the analytics source of truth. Aggregate cache only by default; local history is optional. Complete configurable storage controls before introducing historical storage: cache 2 MB, diagnostics 1 MB, history 50 MB, indefinite retention, stop at limit by default. Allow administrators to change limits. No background queries by default.
- Separate product enablement from remote access and tracking readiness. Respect user-selected tracking preferences and consent integrations. Dedicated products must explicitly enable additional collection; no automatic replay or survey activation.
- Defer feature flags, experimentation, infrastructure observability, data pipelines/warehouse and AI observability unless a concrete WordPress use case justifies them. Product Center lists only Web Analytics, Heatmaps, Session Replay and Surveys. Acquisition/campaign reports are part of Analytics; WordPress event connectors and Smart Insights are future HogKit capabilities, not separate PostHog product placeholders. Deferred products are excluded from the catalog until deliberately adopted.
- Keep existing settings and upgrade compatibility, avoid unnecessary dependencies and repeated requests. Focused local checks per batch; full CI/WordPress compatibility checks at major milestones only.
