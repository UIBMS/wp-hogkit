# HK-01.5 addendum — Storage architecture and data management

**Date:** 2026-12-16  
**Status:** Product-owner storage direction and defaults approved; detailed schema, historical workflow and implementation verification pending.  
**Parent:** [Core architecture](CORE-ARCHITECTURE.md).

## 1. Decision register

| Decision | Owner-approved policy |
|---|---|
| Storage architecture | Hybrid: native WordPress settings/preferences; dedicated site-scoped tables for operational data that needs indexes, bounded retention or concurrency. |
| Historical analytics | Optional aggregate snapshots, distinct from cache. No raw visitor/event history or replay streams. |
| Storage controls | Automatic management with administrator-configurable limits and retention, per category. |
| Report cache budget | Default 2 MB. |
| Diagnostic budget | Default 1 MB. |
| Historical budget | Default 50 MB when historical storage is enabled. |
| Historical retention | Indefinite by default; administrator may choose a finite retention period. |
| Historical quota reached | Default stop saving new snapshots and notify the administrator; never silently evict protected historical records. |
| Historical synchronization | Both configurable scheduled synchronization and manual synchronization (Option C); automatic synchronization disabled by default until separately configured and explicitly enabled. |

The approved Data & Storage settings design provides a soft warning at 80% of the individual configured capacity, hard admission limits, independently adjustable quotas, historical protection when a limit is reduced, and separate usage by product. The administrator owns capacity decisions; the plugin manages disposable data automatically.

Implementation proposal: use **decimal MB (1,000,000 bytes)** consistently for the UI and default quotas, giving 2,000,000 + 1,000,000 + 50,000,000 = 53,000,000 accounted bytes, not preallocated or guaranteed physical database size. The earlier 2 MiB/32-entry serialized cache envelope and 32 KiB diagnostics proposal in HK-01.5 are superseded. Temporary cache freshness 15 minutes (or longer, respecting upstream cadence) and maximum stale age 24 hours, diagnostics retention 7 days, archive disabled by default, hard row/record size safety caps and finite-retention options are proposed initial design details, not a measured runtime configuration. Settings may adjust capacity/retention inside tested safe bounds; no unlimited byte quota or unsafe values. Indefinite retention is not infinite capacity, a backup, or immunity from explicit deletion.

Option C (manual + configurable scheduled synchronization, scheduled disabled by default) is approved. Scheduling cadence/backfill, deliberate disconnection behavior (preserve with explicit archive authorization or purge), uninstall/archive preservation, and exact snapshot privacy/permission policy remain owner-review items. No scheduled jobs, remote data acquisition or historical copying are authorized merely by approving storage capacity.

## 2. Storage manager and physical layout

| Store | Data | Creation / availability |
|---|---|---|
| WordPress Options | Small site-scoped core/module configuration, schema versions, storage enablement/defaults before category exists; separate protected credential envelope | Foundation, minimal non-autoload settings |
| WordPress User Meta | Per-user, site-scoped dashboard widget order/visibility and theme | On saving validated own preferences |
| {prefix}hogkit_cache | Temporary normalized reports | Reporting cache service ready and configured |
| {prefix}hogkit_diagnostics | Bounded sanitized operational records | Core diagnostics service ready |
| {prefix}hogkit_snapshots | Authorized historical aggregate snapshots | History explicitly enabled and schema/workflow tested |
| {prefix}hogkit_jobs | Future bounded jobs | Only after a verified scheduled/background consumer is approved |
| {prefix}hogkit_storage_usage | Proposed small shared quota/usage ledger, one row per created category | Lazy with first operational store; implementation choice pending transaction tests |

Table prefix is the current site's WordPress database prefix (e.g. wp_); use the actual prefix, not hardcoded wp_. The Storage Manager owns names, migrations, access policy, serialization, quota, indexes, lifecycle and cleanup. All products use typed cache/diagnostic/snapshot ports; a module cannot create arbitrary SQL stores or bypass quota/privacy policy. Product-specific tables require separate review and explicit need. No tables for planned products, no one-table-per-module, no generic visitor database. Avoid creating tables on ordinary frontend requests.

Use WordPress Options/User Meta for bounded configuration, with non-autoload for substantial/private/admin-only options. For dedicated stores, proposed portable MySQL/MariaDB InnoDB tables using WordPress-compatible charset/collation and prepared queries. Use tested schema migrations, not runtime auto-repair at every request. Use opaque, ASCII stable identifiers and indexed hashes where needed; keep normalized JSON payloads in LONGTEXT with application schema and byte validation rather than relying on database-vendor-specific JSON functions. No arbitrary serialized PHP objects. Actual table type and engine, migration SQL, identifier widths and compatibility are implementation gates; refer to WordPress [Creating Tables with Plugins](https://developer.wordpress.org/plugins/creating-tables-with-plugins/) and [prepared queries](https://developer.wordpress.org/reference/classes/wpdb/prepare/).

## 3. Report cache schema (proposal)

| Field | Type / semantics |
|---|---|
| id | BIGINT UNSIGNED primary key, auto-increment |
| source_id | CHAR(36), opaque local source ID bound to site and approved PostHog origin/project |
| generation | BIGINT UNSIGNED, connection and authorization generation |
| module_id | VARCHAR(64), registry ID |
| report_id | VARCHAR(96), registered report ID |
| report_version | VARCHAR(32), validated contract version |
| cache_key | CHAR(64), canonical SHA-256 identity; unique |
| payload | LONGTEXT, validated normalized aggregate report DTO, including reporting interval, timezone, normalized allowed filter scope, units, definition/freshness |
| size_bytes | BIGINT UNSIGNED, canonical accounted byte size computed by service, not client |
| fetched_at | UTC DATETIME, successful retrieval |
| expires_at | UTC DATETIME, ordinary freshness expiry |
| stale_until | UTC DATETIME, hard discard boundary |
| last_used_at | UTC DATETIME, optional throttled recency updates |

Indexes: primary id, unique cache_key, stale_until for expiry, last_used_at/id for eviction if recency tracked, source_id/generation/module_id for scoped invalidation. Do not autoload records. Identity includes current site/network context (even with physically site-specific tables), source/project, authorization generation, report/operation/definition version, normalized time interval/timezone, server-authorized filters and access scope. Never key by user-supplied project or raw bearer key. Check current access and configuration before lookup; cache is not authority.

Default 2 MB accounted bytes, optional max 128 KiB per normalized record (must also fit current quota; bounded report schema and transport still apply). Cache freshness and invalidation as specified in core. Evict expired rows and then least-recently-used or oldest deterministic rows under quota; recency tracking may be sampled to avoid a SQL write on every cache hit. If entry cannot be admitted, deliver authorized validated result uncached or return a bounded error; never bypass cap. Lowering a quota may prune disposable cache, and clear cache invalidates only cache. No cache use after observed invalid authorization, source/entitlement changes, or disable/uninstall. No visitor IDs/raw API bodies. No general-purpose report database.

## 4. Diagnostics schema (proposal)

| Field | Type / semantics |
|---|---|
| id | BIGINT UNSIGNED primary key, auto-increment |
| module_id | VARCHAR(64), registered ID or core |
| severity | VARCHAR(12), allowlisted |
| code | VARCHAR(64), stable safe diagnostic code |
| operation_id | VARCHAR(96), allowlisted operation or local action |
| details | TEXT, short allowlisted/redacted metadata such as remedy/count |
| size_bytes | BIGINT UNSIGNED, accounted bytes |
| occurred_at | UTC DATETIME |
| expires_at | UTC DATETIME |

Indexes: expiry/id and module_id/occurred_at/id for queries; no high-cardinality personal data. Default 1 MB; recommended 7-day retention, configurable. Evict expired then oldest; severity does not permit exceeding limit. Deduplicate/count repeated operational failures where feasible, bound single record length, and avoid generating repeated storage-full diagnostics. Status view must not cause repeated network checks. Never store credentials, raw remote responses, request bodies, full URLs, visitor IDs, form data, IP addresses, or stack dumps; sanitize before storage, not merely on display. A diagnostics purge has no effect on cache or snapshots.

## 5. Historical snapshots schema (proposal, later batch)

| Field | Type / semantics |
|---|---|
| id | BIGINT UNSIGNED primary key |
| source_id | CHAR(36), stable opaque identifier for original approved project/site association |
| module_id | VARCHAR(64) |
| report_id | VARCHAR(96) |
| report_version | VARCHAR(32), metric/result definition version |
| period_start / period_end | UTC DATETIME, explicit half-open reporting interval |
| timezone | VARCHAR(64), validated reporting zone |
| scope_hash | CHAR(64), canonical approved filter/scope identity |
| snapshot_key | CHAR(64), unique normalized source+report+version+period+zone+scope identity for deduplication |
| payload | LONGTEXT, validated report aggregate, canonical source/scope provenance, units, exact definition, coverage, upstream freshness when known |
| size_bytes | BIGINT UNSIGNED, accounted bytes |
| captured_at | UTC DATETIME, capture time, not report period |
| revision | INT UNSIGNED, revision metadata if explicit refresh/replacement semantics adopted |

Indexes: unique snapshot_key, source_id/module_id/report_id/period_start, captured_at/id for paginated historical listing; add other indexes only after measurements. Source metadata contains only safe provenance (no tokens, visitor IDs, credentials or sensitive filters). Source identity is generated/bound to site+verified project/API origin; never reuse an old source automatically for a different connection. Different project, site, definition version, timezone, scope or period is a different series. Source identity provenance remains meaningful after a project switch; historical rows are never merged with another project silently.

History is opt-in. Only authorized, explicitly approved aggregate reports of suitable sensitivity may be captured. No unfiltered person/recording data, raw URLs with personal data, unbounded dimensional breakdowns, or duplicate local PostHog. Review small-cohort/rare dimension disclosure and suppress unsafe detail. Prefer safe aggregate counts and fixed period/dimension sets. Historical records are not a substitute for remote deletion or privacy controls. Reauthorization and access policy govern ingestion and display. Disconnection/revocation must immediately stop new acquisitions; recorded archives cannot remain visible via stale remote authorization by default. Deliberate archive access/retention and deletion are separate owner-review choices, not a way to bypass observed 401/403. No silent purge or exposure of protected history on connection change before policy finalized.

Date windows preserve timezone and boundaries (including DST), definition version, source, filters, coverage and capture time. Candidate periods: day, week, month, saved custom windows. Obtain exact unique visitors, ratios, conversion rates, averages and percentiles for the desired interval; do not sum daily unique counts, average daily percentages or infer missing data. Only explicitly verified additive counts may be rolled up, preserving consistent scope and no overlaps. Empty vs unavailable vs 0 must stay distinct. Late events/definition updates can make snapshots differ from live reports: display as-of, version and correction status, do not overwrite historical values silently. Support both manual capture and optional scheduled synchronization; scheduling is disabled by default. Finalize cadence, backfill, revision/correction behavior and period list in the later snapshot batch before implementing snapshot capture. No automatic remote refresh or reconstruction from cache solely because historical capacity exists.

Default history quota 50 MB; no time-based deletion by default. On new write that would exceed configured quota, reject/pause new snapshot saves, preserve existing data, update local quota status and surface an admin notice. Exact boundary included; if a new entry cannot fit remaining quota, stop without partial save or an unbounded retry loop. Reducing the quota below current usage enters over-limit/read-only state until raised, or administrator explicitly removes selected history. A finite retention policy or optional oldest-first deletion must be intentional, clearly explain consequences, show affected data estimate and require explicit confirmation before applying to existing history. Default never delete existing snapshots simply because space runs out. Date retention "forever" means until user-approved cleanup or separately reviewed lifecycle; not a backup or resiliency guarantee. No automatic network email notification.

## 6. Quota, accounting and retention engine

Settings show per-category usage, limits, retention, warning/full/paused status, per-product breakdown and last reconciliation. Show logical accounted bytes separately from approximate database allocation when a reliable, permitted measurement exists. SQL engines allocate pages/indexes/free space, so physical disk can exceed accounted quota and may not immediately shrink after deletion. Do not promise actual database size equals 53 MB; do not run OPTIMIZE TABLE automatically. Show unsupported/unavailable measurement honestly. Settings authorize only bounded integer byte limits with tested min/max; proposed 0 for disposable category means do not persist data, history has separate enablement toggle. Upper practical bounds remain validation/test choices; no unbounded setting.

Storage admission must be atomic across concurrent PHP requests. Proposed shared `hogkit_storage_usage` row per category (category PK, limit_bytes, used_bytes, row_count, schema_version, warning_state, updated_at/reconciled_at); category quota is authoritative in ledger for initialized tables, avoiding stale duplicated options. Use appropriate transactional engine and row-level serialization, lock category in deterministic order, calculate INSERT/UPDATE/delete/eviction byte delta and usage in one transaction, account for row metadata using deterministic UTF-8 byte lengths; reserve/commit only when valid. Expose byte-count semantics; do not treat stored byte estimates as exact physical allocation. Verify all participating tables transactional and test rollback, concurrency, cap reduction, crash reconciliation, missing tables/privileges, counter overflow and count consistency. If guarantees cannot be met, disable that operational persistence safely; normal WordPress operation continues. If another implementation achieves the same tested atomicity without extra ledger table, review it first. No remote call within a DB transaction.

80% warning and full/paused statuses are per category; avoid repeated warnings and storage recursion by using a bounded state transition flag, not appending a new diag on every rejected write. At quota crossing, expired/cache/diagnostic eviction occurs transactionally within bounded work; for protected history stop. Changing quota is administrator-only, validated and synchronized with writes; lowering disposable-data capacity may require a bounded purge and reject new writes until under limit. Purge in bounded chunks (proposed max 100 rows per step); deny expired cache on read even if physical cleanup is deferred. Relevant admin/report writes or explicit maintenance use bounded work, no heavy site-wide frontend SQL, no continuous scheduler for maintenance on activation. Later maintenance/snapshot schedules require explicit purpose, authorization, idempotency, job budget and approval. Track per-module bytes with bounded indexed aggregate query or quota metadata; no arbitrary full-table scan on normal frontend requests and no table maintenance at every request.

## 7. Data & Storage UI and lifecycle

Under HogKit > Settings > Data & Storage, follow design tokens/appearance. Display usage vs independent adjustable limits, freshness/retention, storage status, product breakdown, and physical measurement if available. Each capacity and retention setting has help and explicit validation. Use explicit save; warn before reducing quota or finite retention that could dispose data, preview affected data where safe. Access through admin capability + manage_options, REST nonce and current site; no arbitrary table name/SQL entered by UI. Report users without storage-management permission cannot modify limits or purge data.

Controls are independently scoped: Clear cache (only temporary reports), Clear diagnostics (only logs), Historical archive (protected; explicit selected/all removal, confirmation and permissions), later export if approved. Cache or diagnostics purge never modifies historical storage, settings or remote data. Deactivation pauses acquisitions/cancels owned jobs, invalidates cache, retains settings and history. Uninstall/archive policy and intentional disconnect archive behavior are unresolved decisions: no historical feature is shipped until reviewed, with explicit notices and independent controlled retain/purge treatment. Existing architecture's ordinary uninstall default removes plugin-owned nonhistorical data unless opted in to retention; revisit historical lifecycle separately before enabling history. No remote PostHog deletion, credentials transfer, email or backup action is implied.

Use site-scoped tables via current site prefix, separate authorization and preferences, no access across sites; multisite release gate still pending. Test isolation, schema migrations, site removal/uninstall, storage caps, transactional quota admission, redaction, exact scope/metric identity, cache invalidation, independently scoped clear actions, historical quota reductions, correction semantics and scheduled consent/authorization before corresponding features ship. Backup/restore, source verification and row/accounting reconciliation are explicit administrative design gates. No live database, demo website, real data or PostHog mutation occurred in this planning addendum.

## 8. Implementation scope

HK-01.6 remains a minimal installable foundation; no empty report/snapshot/job tables, tracking or live schedules. HK-01.7B/D add shared diagnostic/cache and storage/quota service plus tests; the Data & Storage UI follows HK-01.7E. Add actual report/snapshot schema only as its consumer becomes available (history in a separately reviewed later batch after Web Analytics report validation). The architecture enables optional snapshots but supports the approved manual and optional scheduled modes without activating or committing to a particular synchronization/cleanup schedule, default disconnection action or historical deletion workflow. Runtime behavior, sizes, safe maximum limits, SQL migration compatibility and performance remain unverified; architecture only.
