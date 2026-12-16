# Development quality gates

Project decision: automated CI is disabled during routine WP HogKit development. Do not add a push, pull-request, scheduled, or other automatic test workflow as part of ordinary batches. Run GitHub Actions only at the end of a major development milestone after explicit approval.

Keep the existing test fixtures, lint configurations, dependency locks, and packaging scripts. Focused local checks and code review may be used during implementation; a complete milestone verification is not required for every intermediate batch.

At an approved milestone, review and restore the appropriate workflow from repository history (the last connection-engine CI definition is in commit `5706834c8fe6ba7c1a35e754f4109252e60a9d9c`). Use a manual-only trigger for the milestone, review the matrix and dependencies, and run the applicable PHP and JS/CSS checks, security/static analysis, WordPress integration and browser checks, Plugin Check, and ZIP validation. Report failures and unexecuted tests accurately. Do not deploy or access a live website as part of ordinary CI.

This policy supersedes previous batch notes describing automatic CI. Those notes and past run results are retained as historical records. The separately authorized, read-only WordPress connection test is not a development CI workflow and must not be executed automatically.
