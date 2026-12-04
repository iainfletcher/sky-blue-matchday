# Checkpoint — 0.2.2 Alpha (branch claude/gifted-ritchie-5kctmo, from main after PR #2)

- 0.2.2: live polling now speeds up through the match (first half ~2 min, 46'–70' ~85s, 70'–FT ~45s) instead of slowing down as the budget ran out. See docs/REVIEW.md "0.2.2". Also: options preset for Sky Blues Talk (node 7, prefix 4, team 1346, season 0 = automatic July rollover); still installs disabled, so chat-only setup is just ticking Enable. Not yet merged to main.

## Main at PR #2 (0.2.1)

- PR #1 and PR #2 merged. Latest runtime: `dab988db936a1aab8761a7efed08da08934f2068`. All 89 PHP checks, both Chromium suites, lint, XML and packaging passed in the reviewed PR #2 build (Actions run 47325571000). Documentation-only cleanup follows.
- Native chat and delay, optional free-tier feed, 95 requests/day and site-wide 8-second gate, automatic fixture matching, team tabs, event markers, replay and ratings/MOTM/history report are in main. No paid dependencies. See README and docs/REVIEW.md.
- 0.2.1 corrects XenForo version IDs; earlier alpha installations need a planned migration or fresh staging installation. Back up before any uninstall, which deletes add-on data.
- Staging remains unverified: archive install/upgrade, native posting/CSRF and permission checks, actual XenBase template and PHP version, real concurrent DB behaviour, free-plan season coverage and provider display/storage rights. Do not deploy until these gates pass.
- Known non-blocking follow-ups: ratings refresh when select loses focus; preserve stopped connection status; verify provider aliases against actual fixture titles. No code changes made in cleanup.
- Branches: `task/matchday-free-first`, `task/matchday-zero-cost`, `claude/gifted-ritchie-5kctmo` are superseded by main; squash merges leave divergent history, but their delivered changes are incorporated or superseded. No open PRs at review. Branch deletion requires GitHub UI or an authenticated git client.
- Next: owner/maintainer staging pilot with no API key first, then verify optional free data and rights. Keep main free-only; any future paid edition belongs on a separate branch.
