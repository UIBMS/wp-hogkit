# HK-02.1 — Analytics Foundation (v0.0.5)

## Delivered

- Web Analytics is the first installed product; it remains disabled until an administrator enables it in Products.
- The Analytics workspace loads a report only after the administrator presses **Load report**. Supported windows are 7, 30 and 90 days.
- The report contains aggregate visitors, pageviews, sessions, average session duration, bounce rate and daily pageviews. Empty days are shown as zero.
- Requests use the existing encrypted PostHog connection and a fixed EU or US Cloud host. The server sends a bundled HogQL query to the project Query API; no browser input becomes SQL.
- The authenticated AJAX endpoint checks the HogKit capability, POST method and nonce. The API response is limited to 64 KiB and at most 92 seven-column rows.
- The aggregate response is cached in one non-autoloaded option for five minutes and kept within the configured cache-byte limit. Lowering the limit clears an oversized known cache on its next access. Cache overflow skips saving.

## Data and scope

- The API key still needs `project:read` for connection verification. Analytics queries additionally need PostHog's `query:read` scope.
- No visitor collection, SDK, background jobs, historical analytics table, or remote mutation is introduced. Analytics values are not stored as history; only the short-lived aggregate cache is retained.
- Disabling Web Analytics prevents new report requests and preserves local connection settings. Uninstall removes only recognized HogKit options.

## Follow-up

- Before public release, validate the report against a dedicated PostHog test project with the required scopes and representative empty/non-empty session data.
- Continue Analytics as the first PostHog product before implementing Product Analytics or other catalog entries.
- CI remains reserved for an explicitly selected major milestone; it was not run for this batch.
