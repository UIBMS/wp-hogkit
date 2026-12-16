# HK-01.6 — Development foundation 0.0.1

Scope: first installable development package, not an analytics plugin or public release. Preceding capability, design and core architecture/storage review PRs #1–#3 remain independently open. No live website deployment or PostHog mutations.

## Included

- WordPress 6.9+/PHP 8.3+ environment guard, single-site only. Multisite activation blocked at this stage.
- Minimal, non-autoload native settings, schema version, administrator capability grants; no automatic schema overwrite. Deactivation retains settings/preferences, uninstall removes only known foundation records on single-site.
- Admin-only composition root, lightweight PSR-4-compatible local loader with Composer namespace metadata. No runtime Composer dependencies.
- UI based on approved HogKit layout and design tokens, using WordPress-provided Element and i18n (no additional React runtime or remote asset). Four navigation areas, planned compact product list, local status and actual per-user saved light/dark/automatic appearance. Full page navigation in foundation; future core widgets/workspaces/settings come in HK-01.7. No fake live data or nonfunctional enable switches.
- Approved storage defaults in minimal settings, read-only view: cache 2 MB, diagnostics 1 MB, historical 50 MB; history and scheduled sync disabled; indefinite history retention and stop-on-full default; manual + optional scheduled sync mode reserved. No operational quota manager or tables yet.
- Zero intentional external calls, SDK, event emission, scheduled work, credential handling, report data, queues or custom tables.
- Deterministic allowlisted ZIP build, mock UI tests, isolated WordPress WP-CLI and HTTP smoke tests, PHP lint and WordPress Plugin Check jobs.

## Development/testing

Requirements for local static development: Node 24, Python 3, PHP 8.3+ for actual PHP syntax testing. The initial JavaScript is hand-authored against WP's runtime packages; no npm or Composer installation required to package it. When compiled assets/dependencies become necessary, introduce reviewed pinned build tooling and dependency locks.

`npm run check`  
`python3 tests/test_package.py`  
`python3 scripts/package.py`  
`find wp-hogkit.php uninstall.php src languages tests -name '*.php' -print0 | xargs -0 -n1 php -l`

The package is dist/wp-hogkit-0.0.1.zip with one outer wp-hogkit directory. Source files are distributed directly; no build secrets or CI/docs/tests bundled. Only install in isolated single-site test environments. The package is reproducible with a consistent Python/zip implementation; no release tag or public publishing is implied.

CI proposes WordPress 6.9/PHP 8.3 and WordPress 7.2/PHP 8.5 real single-site smoke, PHP lint 8.3/8.4/8.5, package and JS mock tests and Plugin Check against the extracted ZIP. The fixture blocks outbound HTTP and fails if HogKit tries one. The HTTP test checks actual WP render/mount data, non-HogKit assets absence, authentication, nonce and per-user preference handling, not browser execution. Full browser/a11y/layout checks, SDK/consent behavior, multisite and broader WP/PHP compatibility remain later release gates. No claim is made of CI passage until actual workflow results are available. Third-party CI action major tags are development choices; pin exact reviewed versions/SHAs before release.

Reference APIs: [WordPress activation hook](https://developer.wordpress.org/reference/functions/register_activation_hook/), [admin menu](https://developer.wordpress.org/reference/functions/add_menu_page/), [WP script translations](https://developer.wordpress.org/reference/functions/wp_set_script_translations/), [WP CLI core install](https://developer.wordpress.org/cli/commands/core/install/), [Plugin Check Action](https://github.com/WordPress/plugin-check-action).
