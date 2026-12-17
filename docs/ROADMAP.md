# WP HogKit — WordPress-focused roadmap

The product is an independent, modular PostHog toolkit for WordPress sites, not a clone of the PostHog platform. Keep the existing compact warm-amber interface, light/dark/automatic appearance, product selector, Product Center and per-user Dashboard widgets. Build the useful website products first.

| Batch | Scope | Exit criteria |
| --- | --- | --- |
| HK-03.0 | Core audit and cleanup | Shared transport and dashboard state, safe report parsing, privacy boundaries, consistent status, focused local checks. |
| HK-03.1 | Expanded Web Analytics (v0.0.15–0.0.17) | Optional saved Endpoint provides daily trends, acquisition/UTMs, top and entry/exit pages, outbound destinations, geography, devices, active hours and Web Vitals. Host-scoped aggregate responses only; Corrected SQL and actual saved Endpoint execution validated against live PostHog; verify WordPress setup and UI before closing the batch. |
| HK-03.2 | Live Analytics verification | Validate endpoint permissions and result shapes, test empty/filtered traffic and time zones, compare representative counts with PostHog, and confirm Web Vitals settings/consent on a staging site. |
| HK-03.3 | Analytics visualizations (v0.0.18) | Interactive visitors/pageviews/sessions trend; traffic-channel donut; entry-to-exit session-flow diagram; charted breakdowns; selectable country map and ranking; weekday/hour heatmap; status-colored Core Web Vitals. Endpoint query and normalized response remain aggregate-only. Demo deployed for manual validation. |
| HK-03.4 | Official map (v0.0.19) | Pinned PostHog web WorldMap geometry and render algorithm, WordPress aggregate adapter and license. |
| HK-04.0 | Heatmaps (v0.0.20) | Explicit collection opt-in, site page selection, official viewer and native capture-settings/toolbar deep links. v0.0.21 adds the official renderer inside WordPress admin; saved screenshots, element-anchored clickmaps and replay workflows remain native. |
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

## Heatmaps upstream contract

- Official PostHog SDK configuration: `enable_heatmaps` (explicit true/false); the existing pageleave/autocapture settings remain enabled and replay/surveys remain disabled. The SDK's `ui_host` points to the connected regional application.
- Official viewer routes are verified against the upstream [Web Analytics manifest](https://github.com/PostHog/posthog/blob/master/products/web_analytics/manifest.tsx) and [browser logic](https://github.com/PostHog/posthog/blob/master/products/web_analytics/frontend/heatmaps/components/heatmapsBrowserLogic.ts): `/heatmaps`, `/heatmaps/new?pageURL=...`, `/toolbar`, and `/settings/environment-heatmaps`. The site URL is passed only by the user's explicit navigation.
- [Official Heatmaps documentation](https://posthog.com/docs/toolbar/heatmaps): native capture URL allowlist, plan restrictions, and feature set. v0.0.20 initially used native navigation. v0.0.21 adapts the MIT-licensed HeatmapCanvas/ScrollDepthCanvas rendering logic and bundles its actual heatmap.js dependency. Server-side authenticated reads are bounded and site scoped. Full PostHog app workflows remain linked.

Official renderer source pinned in assets/admin/posthog-heatmap-license.json. No enterprise code is redistributed. The viewer requires heatmap:read and explicitly requested aggregate API access. Passive previews disable scripts, hence may differ from historical or dynamic page screenshots.

### HK-04.1 — Heatmaps and responsive navigation (v0.0.22)

- Report-only Heatmaps workspace; advanced personal defaults and external tools moved to Settings.
- Collection remains explicitly controlled in Product Center; no tracking changes on upgrade.
- Compact responsive navigation and appearance preferences in Settings.

### HK-04.2 — Automatic heatmap loading (v0.0.23)

- Load on entry and filter changes, with debouncing, superseded request cancellation, and no polling or manual load button.
