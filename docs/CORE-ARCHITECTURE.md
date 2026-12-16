# HK-01.5 — Technical architecture and module contracts

**Date:** 2026-12-16  
**Status:** Proposed implementation baseline; owner review and runtime verification pending  
**Prerequisites:** [Project constitution](PROJECT-CONSTITUTION.md) (HK-01.1), PostHog capability audit (HK-01.2, PR #1), dashboard design system and prototype (HK-01.3–01.4, PR #2). Review those PRs before integrating this baseline.  
**Storage refinement:** [Storage architecture and data management](STORAGE-ARCHITECTURE.md) records the approved hybrid storage policy, configurable limits, and separate proposed table schemas. It supersedes the earlier option-backed cache design.  
**Scope:** Architecture only. No plugin runtime, third-party SDK installation, external provisioning, live credentials, tracking, deployment or site-specific configuration.

## 1. Architecture decisions

| ID | Proposed decision | Rationale / boundary |
|---|---|---|
| ADR-01 | A single WordPress plugin with a shared PHP core and independent internal product modules. | No separate plugin installations, no required UIBMS service, no PostHog clone. |
| ADR-02 | WordPress 6.9+ and PHP 8.3+ as initial compatibility targets. | Use modern supported PHP; WordPress 7.2 is current on the audit date. Compatibility with older WP versions is not a security recommendation. CI must demonstrate compatibility; adjust target after review. |
| ADR-03 | Namespaced PHP, Composer PSR-4 autoloading, explicit dependency injection at the composition root. | Avoid globals, service locator and cross-module private dependencies; runtime release ZIP includes required autoloader/assets, never asks users to install Composer or Node. |
| ADR-04 | PHP renders a minimal admin mount; build admin UI using WordPress-provided `@wordpress/element`, `@wordpress/api-fetch`, `@wordpress/i18n` and dependency extraction with pinned dev tooling; own scoped CSS and reusable HogKit UI components. | Reuse WordPress's runtime instead of shipping competing React; preserve approved UI. Chart adapter/library only when first verified report needs it; review licenses/size. |
| ADR-05 | One connection per site initially; EU and US Cloud first; public HTTPS self-hosted capability conditional on additional transport verification. | Dedicated PostHog project per WP site recommended; no network-wide or shared-project aggregate reports in MVP. Site-scoped data and credentials. |
| ADR-06 | Collection token and private reporting access independently configured. | Collection-only mode is useful; no blanket reporting/write scopes. Future OAuth adapter is an extension point, not a required broker. |
| ADR-07 | Endpoints-first recurring reports (and verified purpose-built APIs), not arbitrary dashboard HogQL. | Stable allowlisted adapters and bounded queries; administrator-approved provisioning separately from activation. |
| ADR-08 | Privacy-first: no tracking or remote traffic after install/activation; explicit site collection authorization AND valid visitor consent; default deny. | No automatic recordings, identification, form capture, exports, email, cookieless fallback or SDK loading before consent. |
| ADR-09 | Owner-approved hybrid storage: native Options/User Meta for settings/preferences; bounded, site-scoped dedicated tables for cache and diagnostics; optional protected historical aggregate snapshots; category limits/retention configurable. | PostHog owns raw analytics. Default cache 2 MB, diagnostics 1 MB, history 50 MB when enabled, indefinite history retention and stop-on-full. Create operational tables only with consumers, no speculative tables or durable event queues in HK-01.6. See [storage addendum](STORAGE-ARCHITECTURE.md). |
| ADR-10 | Internal versioned contracts first; external developer API only after stability review. | Avoid committing to speculative provider abstractions. |
| ADR-11 | No normal front-end PHP HTTP requests, no recurring jobs in foundation, disabled modules hook-free. | Keep site independent of external failures; lazy request-context-specific boot. |

Compatibility rationale: [WordPress requirements][wp-requirements] recommend PHP 8.3 or higher; [PHP supported versions][php-support] lists security support for 8.3 through 2027, while 8.2 reaches end of security support at the end of 2026. [WordPress release archive][wp-releases] shows current 7.2; support/testing targets are project decisions, not statements that any particular version is secure. Test PHP 8.3–8.5 and 8.6 where the selected WP/test dependencies support it; require current stable and minimum-version jobs, plus intermediate supported combinations in HK-01.6. Use explicit verified PHP × WP combinations, not a misleading all-pairs claim. Document actual tested versions, reevaluate before first release.

## 2. Component and directory boundaries

```text
wp-hogkit/
  wp-hogkit.php               # plugin metadata, environment guard, boot only
  uninstall.php               # guarded, explicit local cleanup policy
  readme.txt                  # WP directory metadata + external service disclosures
  composer.json
  composer.lock
  package.json
  package-lock.json
  src/
    Bootstrap/                # composition root, context-specific boot
    Core/
      Contracts/              # typed internal interfaces and immutable DTOs
      Module/                 # descriptors, registry, state, lifecycle
      Connection/             # config, credential provider, capabilities
      Transport/              # WP HTTP adapter, fixed operations, destination policy
      Privacy/                # consent, exclusions, SDK config policy
      SDK/                    # shared browser controller; optional server capture port
      Reporting/              # report registry, adapters, schema validation
      Cache/                  # bounded report storage and locks
      Permissions/            # WP capabilities and access policy
      Diagnostics/            # redacted health and error codes
      Storage/                # scoped WP stores, schema migrations
    Admin/                    # menu, authenticated REST controllers, asset mount
    Modules/                  # enabled product implementations, one per folder
      WebAnalytics/           # HK-02; absent from first core runtime
  assets/
    src/
      admin/                  # shell, design tokens, shared components, widgets
      frontend/              # local consent bridge, lazy shared SDK entry
      modules/               # product workspaces, loaded on demand
    build/                   # distributable locked assets + WP dependency metadata
  languages/
  tests/
    unit/                     # fake transport, providers and clocks
    integration/              # isolated WP installs, multisite and lifecycle
    browser/                  # UI, accessibility, consent, cache and SDK requests
  docs/
```

This is the intended target layout, not a mandate to create empty classes/folders. HK-01.6 introduces only what is needed for a functioning foundation; subsequent batches add services with real consumers. Third-party PHP runtime dependencies (including PostHog PHP SDK) wait until a module needs them and package conflict, GPL compatibility, locked versions and licensing have been reviewed. The browser SDK will be locally built from an audited, pinned official package before HK-02; test dynamic extensions and remote configuration, and allow only documented service-related requests after consent.

The admin frontend inherits the approved hybrid navigation, amber palette, compact grouped Product Center, modular widgets and 3 themes. WordPress core supplies React via its [Element package][wp-element]; do not import a second React runtime. Keep assets scoped to HogKit screens, with JS entry points split by workspace only where justified. No global WordPress CSS resets or remote fonts/images. Use translation functions and script translations.

## 3. Module contract (internal v1 proposal)

Modules declare metadata with no side effects. Stable IDs use lowercase kebab-case; IDs are never repurposed. Registry rejects duplicates, invalid IDs, unknown core contract versions and dependency cycles. Hard dependencies must be available and explicitly enabled: no implicit activation. Products consume core ports; a module cannot start its own PostHog client, own credential loader, generic transport, or report cache.

Illustrative PHP signatures (not implementation; verify PHP syntax and exact DTO types when scaffolding):

```php
namespace WPHogKit\Core\Contracts;

interface ModuleInterface
{
    public function descriptor(): ModuleDescriptor;
    public function registerAdmin(ModuleAdminRegistry $registry): void;
    public function collectionRequirements(CollectionContext $context): CollectionRequirements;
    public function bootRuntime(ModuleRuntimeContext $context): void;
    public function onEnable(ModuleLifecycleContext $context): void;
    public function onDisable(ModuleLifecycleContext $context): void;
}
```

- `ModuleDescriptor`: ID, translated label/description keys, product group, module version, compatible contract version, dependency IDs, required capability/operation IDs, collection categories and available workspace IDs. Catalog keeps metadata only for planned products, no runtime class or switch.
- `registerAdmin` registers permitted workspace/report/widget descriptions and settings schema; only called for enabled, compatible modules in appropriate admin context. No network or SDK side effects.
- `collectionRequirements` is a pure declaration evaluated by core for enabled modules; it cannot grant consent. Core intersects requirements with local category authorization, visitor choice and runtime exclusions.
- `bootRuntime` idempotently registers permitted hooks in the relevant request context only. Module factories are lazy and local. No operational hooks for unconfigured, blocked or disabled modules. Defer expensive work until the hook actually needs it.
- `onEnable`/`onDisable` are local, idempotent and bounded; no remote reads/writes, event sends, queue flush, or automatic remote provisioning. Local configuration remains when disabled. Module-owned jobs are canceled and its cache invalidated on disable.
- Module startup exception boundary records a sanitized code and skips the failing module. Guard callbacks where controlled; do not promise recovery from arbitrary PHP fatal errors or corrupted dependencies.
- Internal contracts provide scoped context (site, module, approved operations, readonly settings, policy decisions, clocks). No raw secret getters for module/REST/UI code.

Keep state dimensions independent rather than using a misleading single `enabled` flag:

| Dimension | Representative values |
|---|---|
| Implementation | planned / installed / incompatible |
| User intent | disabled / enabled |
| Configuration | incomplete / configured |
| Remote evidence | unknown / supported / unsupported / restricted / unavailable |
| Collection | off / locally authorized / consent denied / permitted |
| Reporting | unconfigured / available / stale / error |
| Runtime | inactive / active / blocked / faulted |

Runtime activation is computed per context and feature from these dimensions, never from a remote project setting alone. Collection can work with an unavailable reporting capability. Setup workspace may be accessible when an enabled module has incomplete configuration, while its instrumentation and report execution remain blocked. Product Center shows reasons and only offers actions that can actually succeed. Module enablement is NOT consent to capture events. Disable request must check dependent module states and refuse unsafe dependency removal (no silent cascade); re-enabling preserves configuration but requires valid authorization and current visitor consent.

## 4. Core service ports and ownership

| Port | Consumers | Contract |
|---|---|---|
| `ModuleRegistry` / `ModuleManager` | Bootstrap, admin | Resolve declared modules, validate dependencies/versions, compute effective capabilities and local transitions. |
| `SiteSettingsStore` / `UserPreferencesStore` | Core, admin | Schema-validated scoped read/write; no secrets through generic settings responses. |
| `ConnectionManager` | Core controllers, transport | Immutable site context: environment, approved origins, project ID, credential references, generation and authorization flags. |
| `CredentialProvider` | Transport only | Purpose-scoped access to public ingestion or private read key; credential source precedence and operational availability. Redacted status elsewhere. |
| `CapabilityResolver` | Connection, Product Center | Read-only, on-demand evidence for specific known operation, scope/project and expiry; unknown != unavailable or supported. |
| `OperationClient` | Report/capability adapters | Execute registered typed operation ID against fixed path/method and authorized origin; no raw URL/path/headers from modules or UI. |
| `ConsentPolicy` | SDK and capture gateway | Default deny; evaluate category, site authorization, visitor consent, exclusions, existing client and private request context; reason codes. |
| `SdkCoordinator` / `EventCaptureGateway` | Collection modules | Merge permitted SDK requirements into one browser client; future server capture interface enforces policy and schema before delivery. No server SDK initially. |
| `ReportRegistry` / `ReportService` | Widget/workspace REST | Resolve registered report ID, normalize allowed input, verify permission/policy, acquire validated bounded data, return typed status. |
| `ReportCache` / `RequestBudget` | ReportService, capability checks | Site-scoped bounded storage, generation invalidation, atomic coordination, remote concurrency/rate limits. |
| `StorageManager` | Approved cache/diagnostic services, future snapshot/job adapters | Central typed storage, quota/retention, schema migration, per-site accounting and cleanup; no module-owned arbitrary SQL. Historical adapter is future and separately reviewed. |
| `PermissionPolicy` | All REST/controller operations | Check current WP capability, current site, module state, remote project and operation/data sensitivity; nonce is not authorization. |
| `DiagnosticSink` / `HealthService` | All core services | Redacted error code, context, remedy, time; explicitly initiated safe probes only. |

Use injected interfaces for I/O (WP adapter, clock, transport, cache, lock, credential provider) to support independent deterministic tests without actual services. DTOs carry safe structured values rather than raw upstream payloads. Runtime modules are trusted local PHP code, not sandboxed plugins: enforce boundaries by design, review and tests; do not claim protection against arbitrary privileged PHP execution. No public arbitrary third-party module loading until versioning, permissions and trust model are reviewed.

## 5. Connection and credential contract

Separate the following capabilities per connection:
- **Disconnected:** no authorized requests, no tracking.
- **Collection-only:** administrator configures a public project token and explicitly authorizes collection with disclosed categories. The browser may initialize only after consent and exclusions. No secret required; collection status is not proof of received events.
- **Reporting:** administrator separately authorizes read-only calls, supplies project ID, binds supported endpoints/adapters and a least-privilege site/project-restricted API key. May be used with collection disabled. HK-02 validates real reports and required scopes.
- **Management:** separate future capability and explicit action permission, not an MVP feature. Read credentials must not be used by a generic mutation operation; never probe by creating entities.

| Environment | Collection origin | Private API origin |
|---|---|---|
| EU Cloud | `https://eu.i.posthog.com` | `https://eu.posthog.com` |
| US Cloud | `https://us.i.posthog.com` | `https://us.posthog.com` |
| Self-hosted | Explicit validated HTTPS origin | Separately validated HTTPS origin |

For cloud, use exact fixed configuration from the selected region. Never fail over to another region on auth failure. For initial self-hosting support, require approved public HTTPS origin(s) and prove destination enforcement; private/LAN or arbitrary ports are not supported in MVP. Do not silently relax the WordPress HTTP safety policy. A custom browser proxy is a later separately reviewed feature, never a trusted private API destination. User-provided or remote metadata URLs cannot define a private operation's destination. Safe external links use approved app origin + validated path; never keys in query URLs.

Public project token is intentionally available to the browser only when needed. Private API credential is server-only, never returned as a value by a REST route, localized script config, diagnostics, log, HTML or support dump. Only an authorized settings submission may receive a new key from the admin's browser over HTTPS; no readback. Show configured/not configured plus source (external/encrypted); use explicit replace/remove, never save a mask as a key. Avoid logging even the public token, full URLs, headers, raw response/error body or personal data.

**Credential storage proposal:**
1. Preferred external configuration: site-scoped constant/environment provider (proposed `WPHOGKIT_CONNECTIONS`, keyed by network/site ID; no example values or secrets in Git). External credentials are read-only from UI, take precedence per field, and are validated against the exact configured project/origin; never mix a secret from one connection with another origin/project.
2. Admin-managed reporting keys: authenticated encryption using PHP Sodium XChaCha20-Poly1305 ([PHP manual][sodium]); random nonce per encryption, versioned envelope, stable key derivation (HKDF-SHA-256 from dedicated 32-byte deployment master key with context separation; proposed `WPHOGKIT_CREDENTIAL_KEY` supplied out of DB by host). Bind AAD to envelope format, network/site, credential purpose, project and API origin. Non-autoload storage.
3. For ease of single-site setup, allow reviewed fallback derivation from strong, explicitly defined, non-placeholder, independent WP configuration secret constants, not any DB-generated salt or public value. Document this fallback, require validation and test rotation/portability; if strength/source cannot be established or Sodium missing, disable UI secret storage and require external configuration. No plaintext database fallback; no encryption key persisted alongside ciphertext. Do not assume `wp_salt()` alone is outside the database ([WP salt docs][wp-salt]).
4. Encryption protects against DB-only exposure, not a compromised WordPress/PHP host or backups containing both config and DB. Rotation without an old key requires re-entering/revoking affected read credential. Connection/origin/project/auth changes bump generation, clear cached data and evidence, reject in-flight prior generation results and require collection reauthorization if destination changed. Secret remove locally does not revoke remote credentials; explain revocation separately.
5. External key/origin/project changes are detected on explicit configuration operations and before report cache lookup, credential use or capability evidence reuse; compute a non-reversible keyed fingerprint or compare version without logging/storing raw material. If current external config cannot be validated, block cached results and private requests. Do not copy external credentials into DB. Remote permission revocations detected on a fresh request; local cached data bounded to previously verified access, never served after observed auth failures.

No external API calls on installing, activating, saving an unapproved connection, opening the admin shell, or discovering the catalog. Only a deliberately initiated connection test or an authorized report acquisition may call the private API. Once reporting is explicitly authorized, visible report widgets/workspaces may request on-demand results automatically (subject to budgets); hidden widgets, shell bootstrap, Product Center and diagnostics never trigger remote probes. An authorized "Test connection" action can make a documented, bounded, safe read using the appropriate credential (not a test event). A successful read verifies only that operation; not every product/plan. Collection token alone may be unverified until separately authorized capture and controlled tests; report read success does not prove token/project match.

## 6. Security and HTTP transport

- Use fixed operation descriptors: ID, method, relative route template, credential purpose, path/parameter schema, max request/response sizes, endpoint versions and expected response schema. No browser-supplied HogQL, arbitrary hosts, paths, query strings, bearer headers or generic proxy endpoint.
- WordPress HTTP API through `wp_safe_remote_request` ([safe HTTP docs][wp-http]) with TLS certificate verification, **zero redirects** for private calls, exact host match and hardened destination policy. Require HTTPS, no userinfo, fragments, IP literals or noncanonical hostnames, no unrestricted custom ports; resolve all A/AAAA addresses and reject loopback, private, reserved, link-local, multicast, metadata endpoints, mapped/bypass variants and ambiguous resolution. Recheck at connection time; validation-only DNS checks are not a complete DNS-rebinding defense. Enable configurable self-hosted credentials only after the actual WP transport proves equivalent destination pinning/rebinding resistance; otherwise clearly unsupported. Do not alter global HTTP filters to allow unsafe URLs. Test redirect/host/IPv4/IPv6/DNS/port cases. Cloud known exact host restrictions remain enforced.
- Never send private credentials to ingestion hosts, SDK assets, a proxy, remote URL returned by a response, or browser. Do not expose headers or raw remote errors. Honor site-host outbound policies and failures.
- Initial budgets (tunable after measurements): connect/total request ceiling 5 s where transport supports it, 512 KiB response ceiling enforced before parsing, max 16 KiB normalized request payload, no automatic synchronous retry, at most 1 concurrent remote reporting/probe call per site and 12 remote calls per 5-minute rolling window per site, including failed attempts. Respect `Retry-After` on 429 within bounded cooldown; persist cooldown for site/project/operation, no loops. Any allowed future background retry uses idempotency, capped exponential backoff+jitter and absolute deadline; no replay of non-idempotent actions.
- 400/schema/invalid parameter -> configuration or incompatible contract; 401 -> invalid auth; 403 -> restricted; 404 -> unknown/missing resource (not proof of entitlement); 429 -> rate limited; 5xx/transport -> transient failure; malformed/oversize -> protocol error. Distinguish stale permitted data from invalid auth (purge and fail closed). Never retry auth errors automatically. Safe diagnostic codes and actions only; no raw payload dumps.
- Authenticate each private WordPress REST route with logged-in cookie session, REST nonce and explicit `permission_callback`; capability checks for the exact operation, site and enabled module. Never use a publicly reachable callback returning true for protected routes. Validate/normalize input lengths/enums/types, scope project server-side, output encode using WordPress standards, enforce CSRF for state changes, `Cache-Control: private, no-store` on all private responses, do not persist secrets in client-side storage. See [REST cookie/nonce docs][wp-rest-auth].
- Default deny application passwords/external REST clients in MVP unless a later explicit API design adds them. Local frontend consent bridge does not receive administrative data. Use no public API route to authorize consent or accept arbitrary event payloads in the core.

## 7. Privacy, collection and SDK coordination

Default: plugin active, all product collection disabled, no consent assumed, no external browser asset/network requests, no server tracking. Respect [WordPress plugin-directory rules on external services and consent][wp-guidelines]; document service data handling and administrator authorization. This technical default is not legal compliance certification.

Collection policy models purpose-specific permissions (analytics, interaction, recording, surveys, personalization, errors, communication, etc.). Required categories for each module come from capability audit; purpose expansion is explicit. Evaluate before any SDK request **including bootstrap, dynamic asset loading, remote flags/settings and automatic event flush**, not just before capture:
1. Is module enabled, configured and locally allowed to collect this category?
2. Has administrator explicitly connected and authorized this destination and data policy?
3. Is visitor consent for this category affirmatively known from a trusted consent adapter?
4. Is context allowed? Exclude admins, previews, authenticated/admin-sensitive pages, test traffic, logged-in users by default until cache-safe exclusions are proven/configured; no cookies, IDs or form data in shared cached HTML.
5. Is there another SDK integration? If detected, default to not initializing, do not manipulate its client; show diagnostics/adoption path. Race/delayed Tag Manager detection is a test gate, not a guarantee of universal detection.

Use a local consent bridge and core-owned, documented adapter contract; unknown, absent, malformed or revoked consent is denied. Settings disclose that a compatible consent mechanism is required; until adapters or a reviewed explicit first-party consent mechanism exist, collection stays off. No banner that overrides existing CMP or bypasses privacy choices. Honor GPC/DNT as restrictive signals where supported/defined by policy; allowing them to override consent is not a feature. Persist visitor choices only through the consent mechanism; browser cache cannot be assumed to vary by authenticated user. Server user/role exclusion must be verified with page cache/CDN; if site cannot prove safe personalization boundary, leave tracking inactive on affected routes. No use of arbitrary client identity as authentication.

Only the coordinator initializes one HogKit PostHog JS client after allowed consent. Locked SDK with reviewed explicit config overrides remote defaults: anonymous/no automatic identify/person profiles, no autocapture, recording, heatmap, surveys, flags evaluation or other feature unless corresponding requirement and local/visitor permission exist. URL/referrer allowlist/sanitizing removes sensitive queries/fragments; no passwords, form contents, payment details, WP admin/private data. Exact SDK behavior, option names, remote overrides, network destinations, pageview/pageleave, route navigation and revocation tests gate HK-02. SDK-off may affect bounce-rate coverage; don't invent a metric.

Consent revoked: immediately gate future collection, stop applicable features, opt out/reset via validated SDK methods, clear owned persistence/queued unsent events as supported, never flush events for denied consent. Existing remotely received events are not automatically deleted; document withdrawal vs remote erasure. If SDK cannot prevent subsequent network side effects for a feature, it is not released. No fallback to anonymous/cookieless capture on denial. A future server capture port uses the same policy with authoritative context and a bounded delivery mechanism; PHP SDK not a core dependency and no event queues before need.

Configuration changes must invalidate authorized policy snapshots. Frontend bootstrap is local, minimal and fail-closed when stale/untrusted; avoid long-lived globally cached tokens/policy or user-specific state. A design for safe short-lived local policy and cache purge/bypass, consent transitions, and frontend asset gating will be validated with a cache plugin and realistic browser sessions before any production collection. Deactivation/disable cannot instantly revoke already loaded browser code; design bounded configuration revalidation and clear instructions to purge host caches. No guarantee until tested.

## 8. Reporting, cache and diagnostics

Report path: admin opens workspace -> authenticated on-demand request for registered report -> permission, site/project, module and input validation -> cache/budget -> authorized server-only operation -> response schema/size validation -> typed safe normalized report -> UI. Browser never calls private PostHog API directly.

`ReportDescriptor`: stable report ID, module ID, version, required capability + operation, supported filters, output schema, unit/definition, allowable window and access policy. `ReportInput`: explicit UTC interval [start, end), configured report timezone, host/site predicate if supported, validated bounded dimensions; current WP site not user-supplied ID. Date-only inputs are converted in report timezone, handling DST; default 7 days, max 90 days and bounded buckets/top rows (max 100 per table); no arbitrary expressions. Require explicit compatible endpoint version and schema, not automatic creation or update. Purpose-built API alternatives must be separately identified and verified. The [PostHog Endpoints API][posthog-endpoints] documents version selection and read-scoped project-secret or personal keys; Endpoints and project-secret availability are still conditional. Use `endpoint:read` for confirmed endpoint operations and validate exact execution route, variables, result schemas, entitlement and costs before HK-02. No materialization or refresh assumption.

`ReportResult`: state (available / empty / stale / unavailable / error), definition version, data (aggregates only), unit, interval, timezone, query scope, upstream freshness when known, fetchedAt, cache age, safe actionable error code, no raw remote body. Empty != zero != unavailable. UI loading is transient client state. No fabricated numbers. Do not use sum of distinct day counts as period unique visitors or mislabel comparisons. Collection-only mode presents honest setup/diagnostics and official workspace links.

Cache design (HK-01.7 proposal, to be measured and tested; [storage addendum](STORAGE-ARCHITECTURE.md) is authoritative for storage schema and defaults):
- Use dedicated bounded site-local `{prefix}hogkit_cache` with indexed canonical cache key, timestamps, aggregate payload and byte accounting; optional object cache only as an optimization, not authority. No visitor-level or replay data. Storage read only in relevant admin/report contexts. Owner-approved default per site 2 MB (adjustable; proposed decimal byte unit); proposed max 128 KiB per normalized entry. Expire then deterministically evict disposable records within atomic quota admission. Oversize entries not cached; reject response over report schema cap. No unbounded transients or persistent event queue. If using transients later, they can expire before their nominal TTL ([WP Transients API][wp-transients]).
- Cache identity = site/network, connection generation, project, operation/report ID+version, normalized interval/timezone/filters, access policy tier, credential/authorization generation. Do not share across users where permissions or scoped inputs differ. Check live local WP access on every read. Cache lookup cannot grant permission. Known upstream 401/403 or connection change invalidates affected entries/bypasses stale values. Entry generation must still match current generation after any remote request.
- Default local freshness 15 min or longer if upstream cadence/cost needs; invalidate only when relevant, manually refresh under identical budget (no unrestricted force-refresh). Maximum stale age 24 h only on transient failures after verified auth, clearly labeled with age; no stale after disabled/unknown entitlement/auth failure. A fresh request/revalidation is required when credentials changed or authority is uncertain; possible upstream revocation within TTL is residual risk explicitly disclosed, tighten sensitive reports/no cache as necessary.
- Atomic site-scoped lease/budget contract with owner token, expiry, compare-and-release and generation fencing; do not assume normal get/set option operations or nonpersistent object cache are atomic across requests. Implement/test robust shared locking under core integration batch; if lock unavailable, serve safe cache or report busy, no burst. Worst-case contention test verifies cap and cleanup. Expired lock reclamation cannot steal current live lease or overwrite newer config. No global DB lock held during external HTTP request.
- Storage Manager enforces bounded byte budgets, indexed expiry/invalidation, row/entry limits, transaction-tested quota admission and independently scoped purge operations. Explicit cache purge from Settings; purge/invalidate cache on deactivate/uninstall/connection or entitlement change and module disable as appropriate. Prune in bounded operations; no recurring cron required to enforce logical expiry. Cache purge never deletes historical snapshots. Optional archive is a separate later feature with explicit enablement and authorization; no raw event history.

Diagnostics UI sections: configuration state, last authorized probe time/outcome, supported operations/unknown/restricted, policy state, SDK detection observations where verified, cache state and error reasons. Read-only diagnostics page does not trigger probe implicitly. Maintain only bounded per-site sanitized records in `{prefix}hogkit_diagnostics` (owner-approved adjustable 1 MB default, proposed 7-day retention, bounded record sizes), severity, code, UTC timestamp, module ID, operation ID and sanitized remediation; no raw URLs, sensitive request content, tokens, visitor IDs or stack dumps. Support summary opt-in and previewed; no automatic sending/upload. Separate diagnostic local clear action.

## 9. WordPress persistence, user permissions and API routing

Use Options API (non-autoload for all substantial or sensitive records, small disabled-state check only), per-site namespaced keys (illustrative):
- `wphogkit_schema_version`: local schema version, sequential idempotent migrations.
- `wphogkit_settings`: connection metadata, consent/category policy, approved authorization, site/generation identifiers, bounded module flags/config references. Separate explicit schema and version for module settings.
- `wphogkit_secret_envelope`: encrypted server-side reporting credential only when admin storage is supported. Excluded from public/general settings APIs.
- `wphogkit_request_budget` and approved coordination/atomic lease records: private, not frontend loaded. Cache and diagnostics data are in dedicated site-scoped tables, not serialized option envelopes. Storage defaults/enablement are bounded configuration; proposed operational quota ledger holds enforced limits for initialized categories.
- WordPress User Meta `wphogkit_preferences_{network}_{site}`: stable widget IDs, order/visibility, appearance (auto/light/dark), permitted per-user preferences. Validate order uniqueness, known IDs, maxima; store separate per site even for WP network users. Widgets register only for available enabled modules; intersect saved order with current permitted registry. Newly introduced widget defaults documented; reset only current user's preferences.

No dedicated tables in the minimal HK-01.6 activation baseline. HK-01.7 creates cache/diagnostics and proposed quota/accounting store only once needed and tested. Future optional historical snapshots use separate `{prefix}hogkit_snapshots`; default 50 MB, indefinite retention, stop saving at capacity with admin notice. History is protected from temporary-data purge and not enabled by default; synchronization/correction and deliberate disconnection/uninstall archive policy still require review. Create a jobs table only after explicit background consumer approval. See [storage addendum](STORAGE-ARCHITECTURE.md) for proposed schemas, byte-accounting semantics and UI behavior. Never place secrets in generic site options, client preferences, or object cache shared across sites. Backups may contain encrypted configuration and aggregate data—document.

Capabilities (names proposed; administrator-only initially):
- `wphogkit_view_dashboard`: access HogKit shell, eligible modules, aggregate report read. Use separate report access policy for sensitive reports later.
- `wphogkit_manage_settings`: manage connection, privacy policy, module configuration/enablement, clear cache, test connection, change credentials; must also be authorized for administrative security boundary. Do not automatically grant editors or future third-party roles.
- `wphogkit_view_diagnostics`: safe diagnostic status and approved redacted records, default admin only.
- Settings/connection operations require the custom capability AND `manage_options` for the current site; changing destination/credential or collection authorization additionally requires explicit change confirmation. Network administrators cannot silently change site settings from a generic network route.
- Future `wphogkit_manage_remote` is NOT granted/implemented in MVP; explicit per-action approval, additional remote credential and authority if/when meaningful.
- Own preference updates require dashboard access and affect only authenticated user. No client-supplied user/site/project overrides. Every REST route and action repeats permission check, not just menu visibility.

REST namespace `wp-hogkit/v1` (illustrative local routes, NOT remote PostHog API):
| Route | Semantics | Permission |
|---|---|---|
| GET /bootstrap | Safe config/status, current permissions, enabled product/workspace and widget descriptors | view_dashboard |
| GET /products | Catalog + separate implementation/local/remote/collection/report states | view_dashboard |
| POST /products/{id}/state | Explicit local enable/disable, validated dependencies, no remote mutation | manage_settings |
| GET /settings | Mask-free redacted settings with configured/source status | manage_settings |
| POST /settings | Validate/commit local changes; explicit data category/destination authorization | manage_settings |
| POST /connection/credential | Set/remove private key (explicit action, no echo) | manage_settings |
| POST /connection/test | Explicit safe bounded read, no test event or remote change | manage_settings |
| GET /preferences | Current user's site-scoped allowed preferences | view_dashboard |
| POST /preferences | Validate/save current user's preferences | view_dashboard |
| POST /reports/{id}/run | Allowlisted aggregate read, cache and budgets (POST locally carries normalized filters; no remote entity mutation) | view_dashboard + report policy |
| GET /diagnostics | Safe local status, no implicit probe | view_diagnostics |
| POST /cache/clear | Invalidate local cache (never historical snapshots) | manage_settings |
| GET /storage | Read per-category accounted usage, limits and retention; safe local status | manage_settings |
| POST /storage/limits | Validate and update quota/retention with explicit policy and scope | manage_settings |
| POST /diagnostics/clear | Clear only bounded local diagnosis data | manage_settings |

Exact route and error schema to implement after interface review; no routes advertised before handlers work. Use typed REST schema, strict enums/length bounds, validated slug and operation ID, documented stable safe error codes, HTTP status, server-side scope checks and request-id not linked to visitors. No secret values in JS settings responses; no raw query runner. Methods that alter local state use nonce and permissions with no GET mutation. WordPress-admin UI tests include invalid nonce, anonymous, wrong role, disabled module and cross-site context.

## 10. Lifecycle, multisite, upgrades and reliability

- Activation: environment/version requirement gate before loading modern PHP implementation. Initialize minimal defaults/schema, admin capabilities and inactive product states; no network, frontend capture or schedules. Use compatible bootstrap syntax so unsupported PHP cannot fatal while showing helpful WP notice. Test upgrade on minimum and current WP.
- Deactivation: cancel only owned local jobs (none initially), invalidate report data/evidence, stop instrumentation and operational hooks; preserve settings/encrypted or externally configured references/preferences and approved historical snapshots. Do not flush event queues or mutate remote state. Re-examine stale capability/authorization on reactivation; collection cannot silently start when destination or policy changed. Explain host cache implications explicitly.
- Upgrade: monotonic schema versions, per-site lock, bounded idempotent migrations; failures block affected module/collection and report safe diagnostic, not crash site. Do not overwrite credentials or broaden consent automatically. Unknown newer schema fails safe; avoid destructive downgrade. Fixture upgrade and rollback tests.
- Uninstall: default remove plugin-owned local settings, encrypted secrets, cache, diagnostics, capabilities, schedules, user prefs; provide explicitly opted-in retain-settings option (default off) with clear consequences. Historical archive removal/retention workflow is an independent unresolved policy and must be reviewed before snapshot feature ships; no snapshots in initial core. No remote deletion or revocation; external config remains administrator-owned. Avoid aggressive global deletion. Guard with `WP_UNINSTALL_PLUGIN`; remove only namespaced verified data. Local cleanup tests include prefixed multisite users/site deletion and bounded batches.
- WordPress multisite: design site-scoped from first line: contexts include network/site, credentials, capabilities, locks, caches, data generation, preferences. Never assume network admin selects arbitrary site. Multisite activation (whether individual-site or network-wide) is a release gate rather than a claimed initial feature; fail clearly without side effects until corresponding isolation and uninstall checks pass. Network-wide activation additionally requires bounded per-site activation/deactivation/uninstall and site creation/deletion. Test `switch_to_blog` restoration, scoped permission and storage operations. Network activation is explicitly unsupported in the initial foundation. Reject network activation safely until then. Shared PostHog project across different sites is not part of MVP; prevent known duplicate links in network when possible; show dedicated-project requirement and avoid data leakage. Never claim perfect detection of external project sharing. Single-site report owner must use a dedicated project and validated site/host filter when the schema supports it. If project/site boundaries cannot be guaranteed or reports would leak another site's data, do not execute reports. No cross-network reporting, credential reuse or centralized actions.
- Frontend performance baseline: disabled/unconfigured state has zero HogKit external requests, zero browser SDK/analytics assets, no additional scheduled work; target at most one small settings-read per ordinary request, no report/cache loading. Measure overhead (isolated baseline vs active core, median/p95 target no more than 5 ms incremental PHP p95 and 0 SQL writes per ordinary frontend request) under defined environment before claiming. Consent bridge loaded only when configured and collection authorized; SDK loaded only when approved by policy. Admin shell loads only on HogKit pages, reports lazy; unrelated admin screen no HogKit asset/network. Avoid blanket REST/frontend hooks and eager dependencies. Measure rather than assert performance.
- Background work: no scheduled polling, queue, email or endpoint maintenance in HK-01. Future scheduler service only after consumer requires it; explicit job registry, strict time/size/retry/reschedule bounds, site scoping, disable/deactivation cancellation, concurrency and idempotency. Configure scheduled jobs only with explicit need/action.

## 11. Implementation sequence and test gates

| Batch | Deliverable | Acceptance evidence |
|---|---|---|
| HK-01.6 | Installable minimal plugin, PHP bootstrap/environment gate, scoped shell, base schema, test harness, CI and reproducible ZIP | Fresh isolated activation/deactivation; no network/SDK; minimum/current WP with PHP target matrix; coding standards; declared version/license, build reproducibility; no deployment. |
| HK-01.7A | Module registry/manager, catalog/state, capability checks, site/user stores, lifecycle and test module | Dependency rejection, independent enable/disable, disabled hooks absent, role and site isolation, migration/uninstall, error boundary. Test module fixture never shipped in release. |
| HK-01.7B | Connection, credential storage, destination and operation policy, HTTP transport, bounded diagnostic storage via shared Storage Manager | Secret isolation/rotation/tamper/decryption failure; allowed vs denied host/redirects/IPs, TLS, unauthorized, timeout, auth, rate budget and response limits with mocked HTTP. Self-host feature gate until rebinding defense verified. |
| HK-01.7C | Consent policy, SDK coordinator contract, event gateway contract (no real browser SDK until HK-02) | Truth-table deny/allow/exclusions, no SDK/network when unknown/disabled, requirement merge and existing integration blocker; tested mocked client. Real SDK/policy verification deferred HK-02. |
| HK-01.7D | Report registry, normalized DTO/validation, dedicated bounded cache/lock/budget, Storage Manager quota and migration tests, widget registry and fixtures | Mock end-to-end report, no credential in REST, role/site/generation isolation, concurrency, stale auth invalidation, cap eviction, error handling; no fixture stats in release. |
| HK-01.7E | Shared admin shell components, Products/Settings/Diagnostics, Data & Storage controls, preferences and accessibility | Design parity with reviewed reference, keyboard/zoom/theme/responsive checks in actual browser; no placeholders as functioning modules. |
| HK-01.8 | Integrated core verification | Constitution acceptance gates + package/Plugin Check, WordPress matrix, frontend budget, no-network disabled state, reproducible artifact; no live deployment. |
| HK-02 | Web Analytics as first production module | Locked JS SDK, verified consent & cache/plugin/theme behavior, actual endpoint contracts/scopes and authorized synthetic data in separately approved test project; no automatic endpoint creation, site deployment or visitor tracking. |
| Later reviewed batch | Optional historical snapshot capture/archive and any approved scheduler | Protect history from cache purge and quota eviction, preserve exact provenance and interval semantics, bounds/concurrency, explicitly agreed acquisition/access/retention/disconnection/uninstall workflow, verified API and data minimization. |

CI proposal: PHPUnit unit/integration using WordPress test harness, WordPress Coding Standards/PHPCompatibility and static analysis at a practical strictness level, dependency review and reproducible JS/PHP builds, JS unit tests and browser interaction tests (Playwright), WP Plugin Check and packaged ZIP smoke install. Required workflow jobs must truly run; no claiming pass from documentation. CI tests never use production data, live PostHog credentials, or demo websites. Fail closed if only mocks available for runtime behavior. Test unsupported/minimum PHP guard, WP version gate, current and prior target WP combinations, ordinary/multisite lifecycle and malicious input. Dependency/SDK version pinning, actual tool-chain versions, exact matrix and CI runner availability are HK-01.6 setup.

### Architecture review checklist

- [x] Consistent with ARC/SEC/PERF constitution and approved UI direction.
- [x] Defines module ownership, typed interfaces, independent state categories, secret and transport boundaries, local data model, permissions/routes, lifecycle and module rollout.
- [x] Defines explicit failure and performance budgets as proposals, not measured data.
- [x] Preserves capability-audit independent collection/report modes, versioned reporting, privacy and optional lazy PHP SDK.
- [x] Owner-approved hybrid storage, optional history and configurable storage defaults, indefinite historical retention and stop-on-quota policy documented in storage addendum.
- [ ] Owner review of compatibility minimum, secure credential storage tradeoffs, multisite release boundary, remaining budgets and admin UI decisions; history sync/correction/disconnection/uninstall workflows require separate decisions before implementation.
- [ ] Runtime tests and support verification in HK-01.6–01.8 / HK-02.
- [ ] Design prototype real-browser review, previously blocked; no visual acceptance claimed.

## 12. Sources

Existing capability and design audit references remain the primary PostHog inputs; product-specific API details must be revalidated when implemented. WordPress/PHP references checked 2026-12-16. These are framework/documentation foundations, not proof of HogKit behavior.

[wp-requirements]: https://wordpress.org/about/requirements/
[wp-releases]: https://wordpress.org/download/releases/
[php-support]: https://www.php.net/supported-versions.php
[wp-element]: https://developer.wordpress.org/block-editor/reference-guides/packages/packages-element/
[wp-http]: https://developer.wordpress.org/reference/functions/wp_safe_remote_request/
[wp-rest-auth]: https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/
[wp-guidelines]: https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/
[wp-salt]: https://developer.wordpress.org/reference/functions/wp_salt/
[sodium]: https://www.php.net/manual/en/function.sodium-crypto-aead-xchacha20poly1305-ietf-encrypt.php
[wp-transients]: https://developer.wordpress.org/apis/transients/
[posthog-endpoints]: https://posthog.com/docs/endpoints/surfaces/api
