# Checkpoint — 0.2.1 Alpha (branch claude/gifted-ritchie-5kctmo, based on main after PR #1)

- 0.2.1 fixes a showstopper found by checking the live forum: XF 2.3 rejects JSON requests without `_xfToken` (HTTP 400), so 0.2.0's feed would never have loaded. Also fixes hot-row writes, raw BBCode in chat, 404 for anyone ignoring the match-thread starter, endless polling, ratings dropdown churn, version id scheme, post-FT recheck, and adds opponent aliases. Details and evidence: `docs/REVIEW.md`.
- Forum facts (live): XF 2.3, node 7 / prefix 4 for match threads (started by "Nick"). See README "Sky Blues Talk facts".
- All checks pass locally: 25 + 48 + 14 + 2 PHP checks, package checks, `test_browser.py`, `test_feed_client.py`, `package.py` builds `SkyBlueMatchday-0.2.1-alpha.zip`.
- Still unverified: archive install, reply POST, XenBase `thread_view` template mod, PHP version, free-plan season/display rights. Do not deploy to production before a staging install.
- `task/matchday-free-first` and `task/matchday-zero-cost` are merged/superseded and can be deleted.
