# HK-01.2 — PostHog SDK and API compatibility audit

**Audit date:** 2026-12-16  
**Status:** Documentation and connector-capability audit; implementation verification pending  
**Scope:** Universal WP HogKit integration, not any specific WordPress site.  
**Baseline:** [Project constitution](PROJECT-CONSTITUTION.md)

## 1. Executive conclusion

A shared core and independent product modules are technically appropriate. The JavaScript web SDK is the shared collection layer, the optional PHP SDK covers server instrumentation, and authenticated HTTP APIs provide reporting and management. PostHog remains the data engine.

The first release should deliver the core and opt-in Web Analytics. Do not equate browser SDK availability with full native reporting, product management, or plan entitlement. Advanced products should use the existing PostHog interface until their documented API and necessary permissions are verified.

**Critical decision:** Use documented, versioned PostHog Endpoints for recurring external reports where supported, rather than continuously sending arbitrary queries to the general analytics query API. Endpoint setup is a separate, explicit provisioning action. Collection must remain useful without reporting credentials; a missing reporting integration must not block website activity.

### Evidence levels

- **D — Documented:** Supported by PostHog SDK/API documentation or versioned integration guidance.
- **C — Connector-visible:** An operation was found in the connected PostHog MCP capability inventory (not proof of a stable public HTTP route or permission to execute it).
- **V — Verified:** A read-only operation was executed successfully against the connected environment.
- **P — Pending:** Must verify actual HTTP route, request/response contract, scopes, plan, self-host support or behavior in a dedicated project before implementation.
- Product status in this audit is not a commitment to implement every service surface or a claim that the product is installed.

## 2. Integration layers and host separation

| Layer | Mechanism | Required credential | Proposed core responsibility |
|---|---|---|---|
| Frontend collection | Official `posthog-js` | Public project token | One initialization, permission and privacy policy, module feature selection |
| Backend collection | Optional Composer package `posthog/posthog-php`; documented HTTP capture where appropriate | Public project token | Lazy event transport, allowlisted properties, bounded delivery and request context |
| Reports | Documented Endpoints and product-specific supported read APIs | Restricted server-side key or authorized OAuth grant | Report adapters, validation, cache, formatting, stale/error states |
| Configuration | Authenticated resource APIs | Project-limited read scopes; separately approved write scopes | Capability detection, explicit settings changes |
| Advanced UI | Authenticated link to official PostHog workspace | Existing user's PostHog login | Safe navigation, no proxy of entire remote UI or credential-in-URL |

| Environment | Public ingestion host | Private app/API host |
|---|---|---|
| US Cloud | https://us.i.posthog.com | https://us.posthog.com |
| EU Cloud | https://eu.i.posthog.com | https://eu.posthog.com |
| Self-hosted | Administrator-configured trusted HTTPS origin | Administrator-configured trusted HTTPS origin (may be the same) |

Use the correct region for every operation; do not retry failed authentication against another region. A configured collection proxy is not automatically a trusted management host. Never send a secret reporting key to an ingestion proxy or asset host. The JavaScript docs separately describe proxy and asset hosts; custom proxy support remains optional and may not override consent, browser privacy decisions or user expectations.

Sources: [API overview][api], [WordPress integration][wp], [JavaScript configuration][js], [PHP SDK][php].

## 3. Credentials and access model

The official API describes public POST-only ingestion/evaluation endpoints and authenticated private resource APIs. Public project tokens designate a destination for event capture and are not administrative credentials.

| Credential | Proposed use | Scope and handling |
|---|---|---|
| Project token | Browser and optional backend event capture | Public by design; user-provided configuration, not hardcoded. Do not expose confidential keys alongside it. |
| Personal API key | Initial owner-managed reporting setup | Project-restricted, least privilege. Server-side only. Revocable and user-bound. No blanket write access. |
| Project secret API key | Recurring backend reporting where available | Beta/gradual rollout; project-specific scope. Documented `endpoint:read` for executing endpoints. Optional, not a universal prerequisite. |
| Service-account key | Organization-owned installations where applicable | Separate scoped service identity. Availability and provisioning require confirmation. |
| OAuth authorization | Preferred longer-term public integration | PostHog recommends OAuth for integrations installed by other users. Verify registration, redirect URI model for independently hosted sites, grant restrictions, refresh/revocation and self-host support before promising it. No shared secret baked into distributed code. |

Start with a user-configured scoped server key for reporting, independent of the ingestion token. It is not required for frontend-only collection. Optional management operations require additional explicit authorization, preferably separate access where practical; never grant write scopes solely to probe whether a feature exists.

The documented read scopes include `endpoint:read`, `query:read`, `web_analytics:read`, `heatmap:read`, `marketing_analytics:read`, `insight:read`, `dashboard:read`, `event_definition:read` and `feature_flag:read`. Scope requirements vary by specific route. Write scopes include corresponding reads; do not request both unnecessarily. Other products' exact scope names and route-specific combinations must be resolved from the current API reference and confirmed in tests, not inferred from MCP tool names.

The data exposure associated with a scope matters as much as its name: restrict project and site, avoid visitor-level access for aggregate reports, never create public sharing links as a shortcut, and never permit arbitrary HogQL or outbound URLs from the browser.

Sources: [API overview][api], [API scopes][scopes], [Endpoints API][endpointapi], [OAuth development guide][oauth].

## 4. JavaScript collection audit

- PostHog's WordPress documentation explicitly supports installing browser instrumentation through a plugin. WP HogKit should use WordPress enqueue/lifecycle mechanisms instead of modifying themes or requiring header-injection plugins.
- Use one shared, version-controlled SDK integration. Prefer reproducible package builds where practical; compare locally bundled assets against documented dynamic extension loading, update/security needs and WordPress plugin-directory rules before choosing packaging. No silent auto-upgrade of a bundled SDK.
- Current WordPress setup guidance uses a date-based defaults preset (2026-08-30). A defaults preset is not the package version. Pin an audited package version and explicit collection switches, review changes at upgrades, and do not assume future defaults are safe.
- Local startup configuration, runtime SDK configuration and remote PostHog settings all influence feature behavior. The core must compute explicit per-product requirements and deny unintended collection, even when a remote project setting is enabled. Some features require both local and remote permission.
- Basic pageview/pageleave, optional interaction autocapture, web vitals, flags, surveys, exceptions, heatmaps and recording are related to the shared client; they are not reasons to initialize independent clients.
- Web Analytics needs one pageview per navigation. Use a single compatible mechanism for traditional and client-routed sites. Never also emit server-side pageviews for pages already captured by the browser.
- A separate privacy policy may permit certain interaction events needed for meaningful bounce-rate reporting. Mask and minimize them; explain if disabling these inputs limits metric comparability.
- Keep network/performance/replay semantics separate: turning off all performance capture could affect later replay requirements. Validate exact config keys against the locked SDK, including remote config, before implementation.
- Check for already-initialized clients, delayed/tag-manager snippets and cache/optimization interference. If another integration owns the client, default to diagnostics and avoid mutating or competing with it. An explicit adoption/migration workflow can follow.
- Never embed user-specific IDs, scopes or secrets in globally cached HTML. On consent changes apply SDK-supported opt in/out and validate that no unintended event, remote request, replay or queue flush occurs. Local product switches and visitor consent must remain distinct.
- Standard opt-out-by-default mode uses `opt_out_capturing_by_default` with the SDK's opt-in/opt-out APIs. Cookieless modes have different semantics; notably some combinations can cause events to be emitted immediately, even before a visitor choice. Do not equate cookieless with no collection. Make cookieless operation a separately documented, explicitly configured option, including the corresponding remote analytics setting. Never switch denied consent into cookieless capture automatically.
- Default to anonymous analytics without automatic user profiles, sensitive form data or admin activity. Define an optional identity adapter for future products with clear purpose, site namespace, lawful configuration, consistent distinct/session ID linking and logout/reset behavior.

Sources: [WordPress library][wp], [WordPress web setup][wpweb], [JavaScript configuration][js], [Web analytics dashboard][webdash], [Web analytics data collection][consent]; PostHog instance-provided web instrumentation guidance.

## 5. PHP SDK audit

PostHog's current PHP installation documentation specifies Composer package `posthog/posthog-php:^4.0`. It supports backend capture with a distinct ID, an internal batching queue, end-of-request flush and optional asynchronous transport. Package minor/patch selection, minimum PHP requirement, transitive licenses, vendor conflicts and exact shutdown behavior remain implementation gates.

Recommended design:

1. Web Analytics browser MVP does not require the PHP runtime SDK to collect pageviews.
2. Add a lazy server-event interface to core. Load the PHP package only for enabled modules requiring server-side features. Package dependencies reproducibly and isolate conflicting Composer classes where needed.
3. Explicitly prevent identified events by default where anonymous collection is appropriate. The PHP SDK otherwise creates identified events by default, so test `$process_person_profile` behavior.
4. Context IDs must be consented, validated and linked to the same project/site. Do not trust browser-supplied identity headers as authentication.
5. The documented modern flags API is `evaluateFlags()`, evaluating once and using the resulting snapshot. Earlier flag convenience methods are deprecated in current guidance. Flag evaluation must not gate WordPress authentication or permissions; cached full-page HTML must not leak a personalized variant.
6. PHP exceptions and transactional email are documented SDK features. Email is explicitly not part of core or first product. Current transactional-email support starts in SDK 4.22.0, requires a suitable project secret key and dedicated email scope; 4.26.1 changes the messaging route, and older self-hosted instances may not support it. Confirm actual prerequisites, idempotency, domain/sender configuration and deliverability in the Workflows batch; never send live test email without authorization.
7. Do not assume error tracking, OpenTelemetry logs, distributed tracing, metrics and AI observability share the same PHP SDK transport. Each must verify instrumentation and protocol separately.
8. Enforce timeouts, safe retry budgets and response redaction. Avoid synchronous external requests in everyday rendering, cron overload and indefinite event queues. Respect existing PHP error handling and always preserve WordPress's behavior.

Source: [PHP SDK reference][php], including sections on flags, profile behavior, request context, errors and transactional mail.

## 6. Product compatibility matrix

**D/C indicates documentation/connector evidence, not an implemented integration.** All direct public API contracts and instance entitlements require validation before the relevant code ships. Product maturity is drawn from the dated PostHog catalog/handbook and may change. The "first surface" is a recommended native integration boundary, not a commitment to reproduce the full web application.

| Product / capability | First useful WordPress surface | Evidence | Important prerequisites / deferred validation |
|---|---|---|---|
| Web Analytics | Shared JS collection; aggregate KPIs, pages, sources, audience and vitals | D/C | Scope/report route verification; consent and site filters; Endpoints provisioning if supported |
| Product Analytics | Event schema and custom events; aggregate insights, funnel links | D/C | JS/PHP event contracts; insight/query permissions; verified metrics |
| Marketing Analytics (beta) | Campaign tags/attribution, conversions, optional report links | D/C | External ad account configuration and attribution; verified marketing read permissions |
| Customer Analytics (beta) | Optional aggregate audience/lifecycle reports | D | Customer identity/group configuration; B2B may require group analytics; no automatic CRM sync |
| Revenue analytics capabilities | Optional consented commerce events and revenue reports | D/P | Currency, refunds, deduplication, event/schema configuration and entitlement; no blanket claim |
| Session Replay | Explicit recording opt-in, settings status and authenticated playback link | D/C | Masking, URL allow/block lists, sampling, retention, access scope; do not ingest or store replay streams locally |
| Heatmaps | Enable appropriate collection and display documented URL/viewport aggregates or linked view | D/C | `heatmap:read` where required; screenshot/overlay API validation; privacy and masking |
| Feature Flags | Block/content targeting and optional backend evaluation with safe fallback | D/C | Scoped definitions, identity, exposure, shared client; no security access controls based on flags |
| Experiments / no-code testing | Gutenberg variants and exposure/conversion instrumentation | D/C | Experiment + flag contracts, stable assignment, exposure and cache safety; no automatic launch |
| Surveys | Approved frontend rendering and view/configuration of surveys | D/C | Targeting, response privacy, supported rendering and scopes; no unsolicited activation |
| Support | Optional widget and secure ticket workspace link | D/C | Support-specific SDK/widget route and identity verification; sensitive conversations remain remote |
| Workflows / transactional mail | Optional event triggers, read-only status, separately approved mail sender | D/C | Appropriate sender/secret and scope; authorization, consent and duplicate prevention; no mail replacement by default |
| Error Tracking | Optional JS/PHP exception capture and issue summaries | D/C | Redaction, stack trace privacy, deduplication; supported error API and sampling |
| Logs | Optional sanitized structured application logging | D/C | OTLP or other documented transport, authentication and sampling; no passwords/request bodies |
| Distributed tracing | Optional request spans and trace links | D/C | OpenTelemetry-compatible instrumentation and correlation; overhead tests |
| Application Metrics (alpha) | Optional aggregate request measurements | D/C | Supported metrics transport, preview entitlement, resource cost; no first-release dependency |
| Data Warehouse | Explicit allowlist of datasets, connector setup and health status | D/C | Source schema, field mapping, incremental sync, retention, credentials; never expose full WordPress database |
| CDP / Data Pipelines / Realtime Destinations | View/manage authorized data destinations or link to PostHog | D/C | Data transformation, destination permissions, plans and external recipients; no auto-forwarding |
| Batch Exports | Configuration/status link for explicit external exports | D/C | Data warehouse/export scopes and destination ownership; no mass export by default |
| Endpoints (beta) | Versioned report data provider and authorized setup | D/C/V | `endpoint:read`; explicit separately authorized endpoint creation; plan/region and freshness behavior |
| Semantic layer (beta) | Respect governed metrics and link to definitions | D/P | Metric/dimension availability and supported integration API; no duplicate metric registry at first |
| Managed Warehouse (beta/waitlist) | Status/link only until available | D/P | Separate entitlement and database contract; not needed by core |
| Replay Vision | Authorized remote UX analysis and aggregate observations | D/C | Recording dependency, AI approval, quotas/credits; no unsolicited scans or visitor-level access |
| AI Observability / LLM Analytics | Optional instrumentation for AI-enabled WP functionality | D/C | Relevant AI application only, provider spans, safe redaction of prompts/outputs, user consent |
| AI Evals | Optional evaluation result read/link | D/P | Evaluation setup, AI approvals, quotas; no automatic execution |
| Prompt management (beta) | Optional versioned configuration linkage | D/P | Confirm SDK/API, auth and lifecycle; no secrets or unreviewed prompt changes |
| MCP Analytics | Optional instrumentation of WordPress AI tool usage | D/P | Only for sites running relevant tools, no core dependency; verify documented event contract |
| PostHog AI / Self-driving inbox | Link to authorized analysis or read approved recommendations | D/C | AI processing approval; inbox access/entitlement; no treating AI suggestions as authorization to change websites |
| Business Knowledge (private beta) | Link or defer | D/P | Private-beta access, governance and source sensitivity; no automatic source replication |

Sources: [PostHog product/use-case catalog][catalog], [MCP capabilities][mcp], [Data infrastructure][datainfra], [API overview][api], [PHP SDK][php], connected read-only operation discovery. The connected app exposes operations for Web Analytics, flags, experiments, surveys, support tickets, workflows, errors, traces, logs, metrics, endpoints, warehouse, exports, Replay Vision, LLM traces and inbox. Some advertised operations are absent because the current connector lacks scopes; examples were workflow suggestions and inbox usage. Connector visibility is not the runtime access model for WP HogKit.

## 7. Web Analytics reporting contract (HK-02)

### Data definitions to preserve

| Metric / report | Required source and semantics |
|---|---|
| Visitors | PostHog visitor definition; anonymous and identified behavior verified with fixtures. Do not sum per-day uniques into a period's unique visitors. |
| Pageviews | `$pageview` events with one capture per navigation; explicit host/time/filter scope |
| Sessions | PostHog session identifier and session boundaries, not WordPress visits |
| Average session duration | Session-derived duration; report seconds and show appropriate formatting; do not infer missing pageleave data |
| Bounce rate | Default documented definition: one pageview, no autocapture and under 10 seconds; threshold configurable in PostHog. Ensure pageleave and autocapture coverage. Do not substitute percentage of single-page visits. |
| Channels/referrers/UTMs | Session-entry referrer, campaign parameters and related attribution; do not silently substitute per-event dimensions |
| Top pages/entry/exit | Distinguish page, session entry and exit paths; respect path-cleaning and host filters |
| Audience | Countries, devices, browsers/OS; missing/unknown categories and limited coverage shown honestly |
| Web Vitals | LCP, INP and CLS; FCP where supported, p75 for standard reporting. Time metrics in ms, CLS unitless; show sample count or unavailable count and low-sample caveat. |
| Comparisons | Equal, explicit periods and timezone. Avoid comparing a partial day against a full day without clear labeling. No prior-period data is not zero. |

Connected MCP schemas for overview, breakdowns and vitals were inspected, not executed on visitor data. They describe the above report families; not all schema fields are guaranteed available through a public external API. A documented native weekly digest endpoint returns precomputed overview and top-source/page reports; investigate its exact contract as a potential supplementary report.

### Proposed external reporting strategy

1. **Connection mode A — collection:** public token and region only. Show setup and collection diagnostics, and open the relevant authorized PostHog workspace. No invented KPIs or simulated data in production UI.
2. **Connection mode B — reporting:** valid project-scoped read credential plus explicitly configured supported reporting endpoints. Read and validate endpoint name, version and variables; bind each to a report adapter.
3. Provisioning report endpoints is an administrator-approved action, or users can create them in PostHog and provide selected identifiers. Do not auto-create, update, replace or delete remote entities when enabling the module. For this audit no endpoint has been provisioned.
4. Use named, versioned endpoints with fixed result schemas and allowlisted date/host/filter inputs. Documented execution route: `POST /api/projects/{project_id}/endpoints/{name}/run?version=N`. Use server-side Bearer authentication with `endpoint:read`; no key in browser code. Review per-endpoint OpenAPI spec; validate types by column name, not positional assumptions, and bound result size.
5. Respect endpoint freshness—current guidance describes a minimum configured interval of 15 minutes—and materialization constraints. Materialization may be inappropriate for arbitrary date ranges or too-high-cardinality filters. No promise of live data or fixed costs: report acquisition and cache times and honor project-specific limits. User must approve costs/provisioning.
6. The general query API is documented and useful for development or one-off model validation (`POST /api/projects/{project_id}/query/`); do not use it as the recurring production dashboard backend. Stable external reporting uses Endpoints or other expressly supported purpose-built report APIs. If compatible endpoints cannot be provided, show an unavailable/linked report state, not an unsupported polling workaround.
7. Cache by site, project, report definition/version, date range, remote timezone, filters, and permission boundary. Invalidate configuration-sensitive cache on token/project changes. Do not globally share private results. Use on-demand loading, single-flight requests, small bounded tables, and stale-if-error with explicit age.
8. Site isolation: one project per site is the simple default recommendation. Explicitly shared projects require enforced server-side host/site predicates on every report and namespaced identity; a browser-supplied site filter cannot authorize data access. Support multisite only after cross-site isolation tests.
9. Handle 400 for unsupported parameters/schema, 401 invalid credentials, 403 forbidden/missing scope, 404 unsupported or absent resource, 429 throttling with retry/backoff, and 5xx/timeout with bounded retries and clear diagnostics. Do not infer entitlement from a 404 alone.

Sources: [Web Analytics API][webapi], [Web Analytics dashboard][webdash], [Endpoints API][endpointapi], [Endpoints in PostHog][endpointui], [Product Analytics API][productapi], [API scopes][scopes], PostHog versioned endpoint guidance.

## 8. Capability detection and module gating (architecture input)

The core must distinguish, separately:

- Implementation status (not implemented / implemented / incompatible local dependency).
- Configuration status (not configured / configured / explicitly disabled).
- Remote capability (unknown / supported / unsupported / permission restricted / temporarily unavailable).
- Collection policy (not authorized / permitted / opted out).
- Reporting availability (not configured / available / stale / error).
- State-changing authority (no write grant / separately authorized operation).

Do not treat successful project authentication as a guarantee of feature access. Do not treat a visible capability as an enabled module. Capability discovery should use safe documented reads and cached evidence, not mutation probes, test events, recordings or email sends. Probe only needed modules/credentials. Preserve local disabled state across remote configuration changes. Do not repeatedly probe unknown/forbidden routes. No credential-returning project lookup is required for basic capability status; prefer non-secret project metadata where available.

Cloud EU and US are first compatibility targets. Self-hosted is a target with graceful degradation, not a guarantee of current API parity. Official self-host support disclaimers describe deployment and product limits, including several analytics, replay, experiment and data-pipeline capabilities. Test a representative deployment and exclude unsupported features; do not claim a version matrix until validated. Beta/alpha offerings should be visually marked as such after actual capability confirmation.

Sources: [Self-host disclaimer][selfhost], [Self-host docs][selfhost2], [API overview][api].

## 9. Live read-only verification and limitations

During this audit, the connected PostHog service successfully listed saved reporting endpoints using a read-only operation. The result was an empty inventory (zero endpoints). This confirms that the connector offers endpoint listing; it does not prove that our plugin's future credentials or every product's HTTP interface will have the same access.

The prior conversation successfully verified the EU Cloud development connection. This batch did not re-read project details because that operation also returns the ingestion token, which is unnecessary for this audit. No project credential values, private analytics, visitor events, account IDs, or site-specific configuration are stored in the repository. No visitor-level or aggregate analytics queries were run. No project settings, flags, surveys, endpoints, recordings, email, exports, WordPress sites, or data were created or changed.

The connected MCP tooling is used for discovery only during development. WP HogKit must work independently using its own SDKs and documented HTTP contracts.

## 10. Decision and blocker register

| ID | Recommendation / next action | Gate |
|---|---|---|
| CAP-01 | Single browser SDK manager, explicit per-capability configuration and consent gate | Architecture; tests before HK-02 |
| CAP-02 | Separate ingestion and management hosts/credentials; scoped read key first, optional OAuth later | Architecture; OAuth registration check |
| CAP-03 | Use versioned, supported Endpoints for recurring reports, native purpose-built report APIs where verified; preserve collection-only mode | Endpoint availability and controlled synthetic report tests |
| CAP-04 | PHP SDK optional and lazy, with dependency isolation and bounded delivery | Verify package metadata, versions, min PHP, licensing and transport |
| CAP-05 | Product Center states must represent entitlement, credential scope, configuration and module readiness independently | UI design + architecture |
| CAP-06 | Exact endpoint scopes and schemas for every later product | Per-product audit and mock/live verification; no speculative implementation |
| CAP-07 | Test cloud region differences and representative self-hosted environment | Compatibility and release gates |
| CAP-08 | Privacy defaults, masking, consent adapters, caching plugin behavior and existing SDK conflict detection | Dedicated browser tests before public collection |
| CAP-09 | Verify web dashboard semantics against synthetic fixtures; choose supported endpoint query shapes with authorized project provisioning | HK-02 |
| CAP-10 | No live changes, no demo site deployment, no visitor data until explicitly authorized | All batches |

### Acceptance checklist for this planning batch

- [x] Documented browser SDK, PHP SDK and API responsibilities.
- [x] Separated public token, server-side scoped reporting access and higher-risk management.
- [x] Identified product-family candidates, documented product maturity and open prerequisites.
- [x] Proposed supported recurring-report delivery strategy and collection-only fallback.
- [x] Documented Web Analytics metrics, privacy, error handling and platform implications.
- [x] Checked connector capability visibility and endpoint-list availability without data mutation.
- [ ] **Deferred to implementation gates:** test exact public HTTP contracts/scopes and entitlement, validate SDK builds/runtime behavior, provision and verify reports using synthetic events in an approved test project. This is not a completed runtime compatibility certification.

## 11. Sources and traceability

All linked PostHog references and instance-provided guidance were consulted on the audit date; revalidate before implementing a product because APIs and availability evolve. Product and architectural recommendations in this document are WP HogKit proposals.

[api]: https://posthog.com/docs/api
[scopes]: https://posthog.com/docs/api/scopes
[wp]: https://posthog.com/docs/libraries/wordpress
[wpweb]: https://posthog.com/docs/web-analytics/installation/wordpress
[js]: https://posthog.com/docs/libraries/js/config
[php]: https://posthog.com/docs/libraries/php
[consent]: https://posthog.com/docs/web-analytics/data-collection
[webdash]: https://posthog.com/docs/web-analytics/dashboard
[webapi]: https://posthog.com/docs/web-analytics/surfaces/api
[productapi]: https://posthog.com/docs/product-analytics/surfaces/api
[endpointapi]: https://posthog.com/docs/endpoints/surfaces/api
[endpointui]: https://posthog.com/docs/endpoints/surfaces/web-app
[catalog]: https://posthog.com/handbook/growth/use-case-selling/use-case-selling
[datainfra]: https://posthog.com/handbook/growth/use-case-selling/data-infrastructure
[mcp]: https://posthog.com/docs/model-context-protocol/faq
[oauth]: https://posthog.com/handbook/engineering/oauth-development-guide
[selfhost]: https://posthog.com/docs/self-host/open-source/disclaimer
[selfhost2]: https://posthog.com/docs/self-host
