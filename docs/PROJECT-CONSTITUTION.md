# WP HogKit — Product Requirements and Project Constitution

**Batch:** HK-01.1  
**Revision:** 0.1 (initial project baseline; owner review pending)  
**Date:** 2026-12-16  
**Project:** UIBMS/wp-hogkit

## 1. Purpose and identity

WP HogKit – Toolkit for PostHog is an independent, general-purpose WordPress plugin. Its purpose is to make the relevant capabilities of PostHog accessible through a reliable, coherent WordPress-native integration.

**One core. Multiple products. One seamless WordPress experience.**

PostHog is the analytics and product infrastructure. WP HogKit is the WordPress integration and control layer. WP HogKit is not a replacement analytics database, a new PostHog server, or a site-specific implementation.

| Identifier | Value |
|---|---|
| Product and brand | WP HogKit |
| Plugin title | WP HogKit – Toolkit for PostHog |
| Repository | UIBMS/wp-hogkit |
| Slug and text domain | wp-hogkit |
| PHP namespace | WPHogKit |
| Admin menu | HogKit |
| Developer | UIBMS |
| Intended license | GPL-2.0-or-later |

The product is intended to be free and open source, with no advertising, premium feature gates, mandatory UIBMS cloud service, or vendor telemetry. Third-party PostHog usage limits, fees and conditions remain separate. Name, slug and trademark clearance must be checked before public distribution.

## 2. Audience and product goals

The target audience is WordPress administrators, site owners, agencies and developers. The plugin must be useful on blogs, company sites, stores, memberships, publishers and custom WordPress applications without requiring a particular theme or third-party plugin.

- Enable an administrator to connect and diagnose PostHog using a straightforward setup.
- Let administrators enable only the PostHog products they need.
- Bring useful product-specific configuration and reporting into WordPress without duplicating the entire PostHog interface.
- Make the first functional release useful with Web Analytics; integrate further products progressively via stable core contracts.
- Support developers extending the plugin through documented, versioned interfaces and hooks.
- Preserve the integrity, availability and performance of WordPress independently of external services.

## 3. Scope and release boundaries

### Core foundation (HK-01)

Deliver a module system, centralized connection and credentials, capability discovery, SDK coordination, privacy and consent enforcement, event delivery contracts, scoped permissions, resilient API transport, bounded cache/background-work services, global settings, diagnostics and the shared administration UI. The core must work without any product module enabled.

The foundation specifies extension points before implementations that need them. Features with no current consumer should not introduce unnecessary runtime work or speculative infrastructure.

### First product (HK-02): Web Analytics

The intended initial product scope includes an opt-in frontend integration, reliable pageview/session instrumentation, privacy and exclusions, and a native report workspace for visitors, pageviews, sessions, traffic sources, content, audience/device information and performance where supported. Metric definitions and available report endpoints must be verified in HK-01.2; no unsupported report is promised.

### Subsequent product families (planned)

- Product Analytics and Marketing Analytics.
- Session Replay and Heatmaps.
- Feature Flags and Experiments.
- Surveys and Support.
- Workflows and transactional communication.
- Error Tracking, Logs, Tracing and Application Metrics.
- Data Warehouse, customer data capabilities, Destinations and Endpoints.
- AI-related capabilities, such as replay analysis, AI observability and evaluations, when relevant.
- Optional integrations for WordPress extensions and developer APIs.

The list is a planning inventory, not a guarantee of API support or entitlement. Products may be grouped, split, renamed or excluded following capability audits. Product readiness must distinguish implementation status from availability in the connected PostHog environment.

### Explicit non-goals

- Reimplement PostHog's storage, processing, full dashboards or billing infrastructure.
- Impose a particular page builder, analytics plugin, form plugin or e-commerce system.
- Automatically replace existing analytics or email integrations.
- Enable recording, identify users, export database data, change remote settings, or send messages merely by activating the plugin.
- Store unbounded event history, replay data or personal data in WordPress.
- Provide remote administrative access to WordPress as part of this product.
- Change or deploy to live demo/production websites during this planning batch.

## 4. Binding architectural principles

| ID | Requirement |
|---|---|
| ARC-01 | Every product module has a unique ID, declared capabilities/dependencies, lifecycle and isolated responsibilities. A disabled module must register no unnecessary runtime hooks, scripts, schedules or remote calls. |
| ARC-02 | Shared services are owned by the core. Modules depend on documented contracts, not on other modules' private implementation details. Dependencies are validated and incompatible changes are rejected or explained. |
| ARC-03 | The core coordinates SDK initialization and module requirements. Avoid duplicate SDK instances and duplicate event capture, including detection of existing integrations where feasible. |
| ARC-04 | Configuration, secrets, transport, permission checks, privacy, caching, diagnostics and error handling are centralized; modules cannot bypass these policies. |
| ARC-05 | PostHog performs the main analytics processing and storage. Local persistence is limited to necessary settings, bounded caches, and explicitly needed, bounded queues or metadata. |
| ARC-06 | Product availability must be evaluated using supported APIs, connected environment and permissions. Unsupported, restricted or unverified features are represented honestly. |
| ARC-07 | The plugin has no required UIBMS-operated service. Cloud EU, Cloud US and compatible self-hosted environments are target connection types, subject to verified differences. |
| ARC-08 | WordPress errors, external failures and individual module failures must be isolated where possible. Site rendering and ordinary WordPress operation continue if PostHog is unavailable. |
| ARC-09 | Use WordPress conventions for hooks, permissions, localization, lifecycle, settings and HTTP requests where suitable. All third-party libraries require compatibility, licensing and maintenance review. |
| ARC-10 | Public extension points must have explicit contracts and versioning. Introduce abstraction for concrete requirements, not speculative alternative analytics providers. |

## 5. Security, privacy and data handling

| ID | Requirement |
|---|---|
| SEC-01 | No network calls, tracking or remote changes before meaningful administrator configuration and authorization. New product collection and side effects are opt-in. |
| SEC-02 | Distinguish public ingestion tokens from confidential read/management credentials. Secrets remain server-side, are masked in the UI and excluded from logs, support exports, frontend and Git. Support externally configured credentials where appropriate. |
| SEC-03 | Apply least privilege, capability checks, nonce/CSRF protection for state changes, validated/sanitized inputs, escaped output and authenticated REST endpoints. |
| SEC-04 | Validate self-hosted destinations, enforce safe TLS and defend against SSRF, unsafe redirects and unrestricted internal-network access. Do not retry authentication failures indefinitely. |
| SEC-05 | A central privacy policy governs browser/server collection, consent transitions, exclusions, sensitive data minimization and masking. Do not collect passwords, tokens, payment details, form contents or private admin data by default. |
| SEC-06 | Exclude administrative and test traffic by default where feasible; make exceptions explicit. Support existing consent mechanisms without overriding visitor choices. |
| SEC-07 | Session replay, user identification, data synchronization, communication workflows and other higher-impact functions require explicit product-specific configuration and clear disclosure. |
| SEC-08 | Remote writes and other consequential operations must be distinguishable from read-only actions, guarded by permissions and explicit intent, and recorded in sanitized diagnostics where appropriate. |
| SEC-09 | Document external services, transmitted data and consent behavior. Provide practical retention/deletion controls for local data; do not imply remote deletion without a verified API operation. |
| SEC-10 | No real credentials, production visitor data or production endpoints in fixtures, screenshots, repository history or automated testing. Use synthetic data and mocked credentials. |

## 6. Reliability and performance

| ID | Requirement |
|---|---|
| PERF-01 | Avoid frontend assets, tracking and remote requests when collection is disabled or not configured. Load only relevant admin assets on HogKit screens. |
| PERF-02 | Keep report fetching out of ordinary frontend rendering. Use asynchronous report retrieval, bounded caching, explicit timeouts and retry/backoff with limits. |
| PERF-03 | Avoid duplicate capture and redundant requests. Expose relevant collection controls and cost-related information when available; do not promise authoritative billing estimates without a verified source. |
| PERF-04 | Bound scheduled/background work, retries, queue size, retention and processing time. Deactivation cancels owned scheduled work according to the lifecycle contract. |
| PERF-05 | Establish measurable performance budgets, compatibility versions and baseline benchmarks before core release. Measure enabled/disabled states and external outage behavior. |
| PERF-06 | Test activation, deactivation, reactivation, upgrade, failure recovery and uninstall. Preserve settings on ordinary deactivation; destructive cleanup on uninstall must be documented and deliberate. |

## 7. Dashboard and user experience

The dashboard design precedes core implementation and is a shared contract for all modules.

- One HogKit WordPress administration entry.
- Proposed permanent sections: Overview, Products, Settings and Diagnostics.
- Product Center lists implemented products with clear enabled, disabled, unavailable, restricted and error states. Future products may be indicated but must not present nonfunctional activation switches.
- Enabled products expose a dedicated workspace with consistent context, navigation, controls and configuration.
- Overview uses a widget registry so active modules can contribute relevant metrics. An unconfigured installation has a clean setup state rather than invented statistics.
- Core-owned components and design tokens cover typography, spacing, colors, surfaces, responsive layout, charts, report tables, date ranges, settings, loading states, alerts, accessibility and errors.
- Report displays identify date range, timezone, filters, metric definition, data freshness and missing/error states when relevant. Cached or stale values must not masquerade as real-time results.
- Mobile and tablet layouts, keyboard navigation, focus visibility, semantic controls and WCAG 2.2 AA are design targets. Light/dark/automatic appearance is proposed, subject to the design prototype.
- The sidebar/header, palette, typography, chart library and precise navigation are not finalized until HK-01.3/01.4 review. No visual replication of PostHog's proprietary interface.

## 8. Acceptance gates

### Core gate (before HK-02)

- [ ] Plugin installs and activates in the agreed isolated WordPress test matrix without any external credentials.
- [ ] Unconfigured or disabled products produce no unintended frontend tracking or remote changes.
- [ ] A test module can be registered, enabled, disabled and removed using documented lifecycle and dependency contracts.
- [ ] Shared services can be tested independently with mock transport and fake project configuration.
- [ ] Connection diagnostics distinguish unconfigured, authenticated, unauthorized, unreachable and unsupported states.
- [ ] Credentials remain absent from browser responses, logs, screenshots and repository history.
- [ ] Remote outages and module errors are handled without breaking WordPress.
- [ ] Core UI matches the approved design reference, including loading, empty and error states.
- [ ] Activation/deactivation, upgrade, uninstall and scheduled work have tested behavior.
- [ ] CI, coding standards, compatibility tests and security checks pass according to the agreed matrix.

### Web Analytics gate

- [ ] Module can be enabled/disabled independently without changing unrelated products.
- [ ] Documented, consent-compatible instrumentation avoids duplicate collection.
- [ ] Authorized synthetic test events and reporting agree with supported PostHog definitions in a dedicated test project.
- [ ] Reports use verified metrics, date range/timezone, clear units, error and empty states, and a bounded cache.
- [ ] Disabled/unconfigured state and remote outage preserve ordinary WordPress operation.
- [ ] Real site deployment and actual visitor tracking occur only after explicit approval and privacy review.

### Public release gate

- [ ] Verify branding, plugin-directory slug, license and dependency compliance.
- [ ] Verify applicable WordPress.org service, disclosure, consent and code requirements.
- [ ] Run WordPress Plugin Check and resolve release-blocking findings.
- [ ] Provide installable ZIP, source, reproducible build instructions, readme, changelog, privacy documentation and screenshots.
- [ ] Publish only after explicit approval; no unverified compatibility or product claims.

## 9. Development roadmap and review workflow

| Batch | Deliverable |
|---|---|
| HK-01.1 | Product requirements and project constitution |
| HK-01.2 | Evidence-backed SDK/API/product capability matrix, prerequisites and limitations |
| HK-01.3 | UI design system and visual identity |
| HK-01.4 | Interactive dashboard and Product Center prototype |
| HK-01.5 | Technical architecture, module/service contracts, lifecycle and data model |
| HK-01.6 | Plugin foundation, local test harness and CI |
| HK-01.7 | Core services implementation, subdivided into independently reviewable work |
| HK-01.8 | Core verification and readiness review |
| HK-02 | Web Analytics implementation and verification |

Each implementation batch has defined scope, tests, documentation and a reviewed change set. Pull requests are the normal review mechanism once the repository has a baseline. No release, live deployment, live event collection or remote configuration mutation is implicit in an implementation batch.

## 10. Decision register

| Decision | Status |
|---|---|
| Independent universal WordPress toolkit named WP HogKit | Agreed |
| Shared modular core first; independently activated products | Agreed |
| Web Analytics is the first functional product | Agreed |
| Design dashboard before implementing core functionality | Agreed |
| Start with isolated development; defer live demo-site integration | Agreed |
| Exact UI design and component technology | Pending HK-01.3–01.4 |
| Minimum PHP/WordPress versions, multisite implementation boundaries, dependency versions, packaging and CI matrix | Pending HK-01.2, HK-01.5–01.6 |
| Supported API routes, required scopes, plan/region compatibility and any saved endpoint provisioning | Pending HK-01.2 |
| Precise consent adapters, default collection settings, caching/queue budgets, capability names and credential storage implementation | Pending architecture and security review |
| Trademark/slug availability and public release readiness | Pending release review |

This constitution records the approved direction and initial implementation safeguards. It is not a claim that the plugin, module catalog or integrations have been implemented or verified. New product or architectural decisions should update this baseline transparently.
