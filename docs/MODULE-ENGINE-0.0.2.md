# HK-01.7A — Internal module engine (0.0.2)

Stacked on HK-01.6, PR #4. The design and technical architecture PRs remain independently reviewable. This development build is not suitable for production tracking.

## Implemented

- One server-side catalog (21 planned entries in six groups), stable lowercase kebab-case IDs, translated labels/descriptions, module versions, contract version, dependencies, operation/category/workspace metadata. No runtime factory for planned products.
- Internal validated registry: duplicate IDs and workspace IDs, malformed metadata, unknown contracts, unknown dependencies, dependency cycles and invalid or missing factories are rejected. Registration is explicit through trusted bundled PHP, never arbitrary third-party PHP discovery or a public extension API.
- Local intent transition planner: explicit enable/disable, idempotent and deterministic; an installed module may be enabled before setup, but all hard dependencies must already be explicitly enabled. Disabling an enabled prerequisite is refused until dependents are disabled. The planner returns a new intent map, does not mutate the current request or call the module.
- Request-local admin startup on the authorized HogKit screen only, using an immutable validated intent snapshot and an independently determined configuration snapshot. Disabled and incomplete modules are not instantiated. Dependencies start first; dependent modules block if a prerequisite cannot start. Multiple calls in one request are idempotent.
- Workspace registration stages each module's declared descriptors separately and publishes them only after the method successfully returns and all declared IDs are registered. Failure produces a fixed safe reason, drops staged workspace descriptors and lets unrelated modules continue. This is isolation of registration results, not PHP sandboxing or arbitrary side-effect rollback. Bundled implementations must obey the pure registration contract.
- Product Center and enabled count now come from the server manager; UI distinguishes planned, disabled, setup required, dependency unavailable, startup failed and admin-ready. Admin readiness does not indicate remote authorization, reporting availability or consent. Separate state dimensions are carried in the safely rendered admin config. Remote remains unknown, reporting unconfigured and collection off; no fake activation controls.
- Existing schema v1 and approved storage defaults remain intact: no new table, option, storage limit, background job, schema migration or external service. Settings still accept only the original schema-v1 empty intent; even manually altered flags are rejected. All planned products have no factory and can't be enabled. Existing appearance preferences remain intact on update.

## Explicitly deferred until supporting services/products exist

There is no installed product yet. The pure transition planner can be exercised with test-only fixtures, but production does not expose a mutation route or persist nonempty intent. When the first product arrives, add a versioned validated settings migration plus atomic compare-and-commit and a capability/CSRF-protected write controller; enforce dependency checks on the latest committed snapshot, and retain module configuration when disabling. Do not use a naive read/modify/write of a shared option. Product-specific local lifecycle cleanup, cache invalidation, setup workspaces for enabled-but-unconfigured modules, frontend runtime, widget/report/SDK registration and actual operational authorization will be implemented with their respective services. No module invokes a transport, registers WordPress hooks, reads secrets, or collects data via the current interface. No claim is made that arbitrary module PHP is sandboxed.

## Verification

- Local: nine JavaScript mock render tests and syntax check; deterministic ZIP/integrity and allowlist test.
- Added standalone PHP contract test `php tests/module-engine.php` in CI on PHP 8.3–8.5. Uses test-only fixtures (excluded from ZIP), checks metadata, dependency graph, local transition rules, idempotence, lazy configured boot, independent states, staged workspace isolation and safe failure handling.
- Expanded isolated WordPress CLI and HTTP smoke assertions for real catalog payload and inactive states; retained existing frontend/admin scoping, role and nonce checks. Corrected an existing invalid namespaced PHP class reference in the preference-retention CI step.
- No local PHP runtime, WordPress server or actual browser test available; PHP contract, WordPress smoke and Plugin Check require a successful CI run. Existing foundation CI failed before step execution. Do not treat queued or failed jobs as validated runtime. No deployment.

## Next

HK-01.7B: Connection, credential, transport and safe diagnostics core. No live credentials or remote writes. Follow with privacy/SDK coordinator design and report/cache/storage service before Web Analytics integration.
