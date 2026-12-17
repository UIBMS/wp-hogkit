# HK-03.0 — Core cleanup (0.0.13)

Review baseline: merged 0.0.12. This batch does not add a new product or change schema, stored setting names, API destinations or dashboard routes.

| Finding | Resolution |
| --- | --- |
| Three separately implemented authenticated HTTP request paths | Shared request policy and response validation; retain fixed API paths, HTTPS, no redirects, response limits, 10s connection / 20s analytics timeout, safe status mapping. |
| Query verification could accept associative rows with no numeric positions | Require positional four-count array. |
| Dashboard repeated module construction and vault opening | Share module-state factory and route mapping; reuse one local connection summary per render. |
| Preference writes inconsistently verified | One field-level verified update path; compare previous record with bounded retry, reject malformed widget identifiers. |
| Four browser analytics requests with different error handling | Shared same-origin AJAX function, safe error messages, upstream HTTP status when valid, strict digest shape and metric validation. Zero is distinct from unavailable. |
| Metric count conversion could overflow the interoperable integer range; invalid bounce rate could be treated as missing | Keep counts within JavaScript safe integer range; only a genuinely null ratio can represent missing data. |
| Enabling Today report fetched data then immediately reran endpoint | Cache already-validated setup result using the configured limit. No additional polling. |
| SDK could start project-enabled replay or surveys even though HogKit has not implemented those opt-in modules | Explicitly disable session recording and surveys in HogKit's own SDK initialization. Existing independently installed SDKs are not changed. See https://posthog.com/docs/libraries/js/1.x.x. |
| Misleading admin SDK, storage, and no-JavaScript descriptions | Clarify page-scoped collection, working cache and unimplemented controls. |
| Stale test assertions after automatic landing and token synchronization changes | Update fixtures to current contracts; cover malformed digest/metric values, safe AJAX errors, and independent preference fields. |

Production runtime search found no demo hostname/project ID literals. Supported regional hosts, API routes, reporting ranges, default settings, module identifiers and versioned endpoint definitions are intentional constants, not site-specific configuration.

Validation: JavaScript syntax, ESLint, Stylelint, 21 local JavaScript tests; standalone PHP 8.3 WASM contract checks for module engine, settings/lifecycle and connection engine. No GitHub CI activated. These are isolated checks, not a real WordPress/browser integration test. Live tracking, preference persistence and actual report rendering remain HK-03.1. Editable storage quotas and historical storage are still pending. No new database migrations or remote endpoint changes are performed by this upgrade.
