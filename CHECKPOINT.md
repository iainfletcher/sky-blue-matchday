# Checkpoint: Matchday 0.4.0 Alpha + Player Ratings 0.1.0 Alpha (branch `claude/ratings-thread-integration`, open as PR #7)

- **Now two add-ons in this repo** (owner's decision, 4 Dec 2026). Sky Blue Player Ratings (`upload/src/addons/Sbt/Ratings`, `upload/js/sbt/ratings`) has a panel in each Player Ratings thread (prefix 14), reading ballots from the posts and posting members' ballots as ordinary replies in the bot's layout, plus the season report. Sky Blue Matchday no longer rates; after full-time it links to the ratings thread, and it offers kept provider stats to the ratings add-on through `Service/RatingsBridge.php`. `python3 package.py` builds both installers. Read `docs/RATINGS_PLAN.md` sections 9–10 and docs/REVIEW.md "0.4.0 / Ratings 0.1.0".
- All PHP tests (8 files, two on SQLite), four Chromium suites, static checks and packaging pass locally. Nothing has run on MySQL or a real XenForo yet.
- PR #7 reviewed (architecture approved). All five requested fixes made: `docs/RATINGS_PLAN.md` section 11.
- **Next:** re-review and merge of PR #7. Then port PR #6 (0.3.1) onto it, as the reviewer recommends. Staging checks are in README "Staging acceptance".

- 0.3.0 (branch `claude/gifted-ritchie-5kctmo`, merged to main via PR #5 at ab4e456): Players tab (per-player provider stats, sortable), stat context in the Ratings tab (provider rating held back until you rate), and Stats rating / Forum − stats / G / A in the report via new table `xf_sbt_match_player_stat`. See docs/REVIEW.md "0.3.0". Ratings are Coventry-only (owner's decision, B15 closed); the live Players tab shows both teams. PR #5 review fixes: the report fails closed without a team, unknown values show — (never 0), and provider-stat storage is opt-in (`sbtMatchStatDays`, default 0) with cron cleanup.

- 0.2.3 (branch `claude/gifted-ritchie-5kctmo`): readable stat names and order on the Stats tab, null-handling, and a full demo stat set. See docs/REVIEW.md "0.2.3" for the free data still unused (per-player stats and the half-time score, both in the existing call).

## Earlier: 0.2.2 Alpha, canonical free-only main

- 0.2.2: live polling now speeds up through the match (first half ~2 min, 46'–70' ~85s, 70'–FT ~45s) instead of slowing down as the budget ran out. See docs/REVIEW.md "0.2.2". Also: options preset for Sky Blues Talk (node 7, prefix 4, team 1346, season 0 = automatic July rollover); still installs disabled, so chat-only setup is just ticking Enable. PR #3 merged and verified on main at `8cecf0607a899643dcde7406622f4b5a8cbc4c88`. All 96 PHP checks, both browser suites, static checks and packaging passed (Actions run 47327396715; installer artifact 15838390090). Team ID 1346 independently corroborated; authenticated lookup and current-season access still unverified. Extra-time reserves are soft allowances; simulated timings are approximate. Existing installations retain their saved option values.

- PR #4 (merged): demo and browser test use this season's Coventry City 2-0 Ipswich Town (1 Dec 2026). The real XIs, Coventry shirt numbers and goals are used; the sub, chat, stats and ratings are invented. No runtime change. Screenshots for sharing are produced from `demo.html` (crop to `.sbt-md` / `.sbt-layout`).

## Main at PR #2 (0.2.1)

- PR #1 and PR #2 merged. Latest runtime: `dab988db936a1aab8761a7efed08da08934f2068`. All 89 PHP checks, both Chromium suites, lint, XML and packaging passed in the reviewed PR #2 build (Actions run 47325571000). Documentation-only cleanup follows.
- Native chat and delay, optional free-tier feed, 95 requests/day and site-wide 8-second gate, automatic fixture matching, team tabs, event markers, replay and ratings/MOTM/history report are in main. No paid dependencies. See README and docs/REVIEW.md.
- 0.2.1 corrects XenForo version IDs; earlier alpha installations need a planned migration or fresh staging installation. Back up before any uninstall, which deletes add-on data.
- Staging remains unverified: archive install/upgrade, native posting/CSRF and permission checks, actual XenBase template and PHP version, real concurrent DB behaviour, free-plan season coverage and provider display/storage rights. Do not deploy until these gates pass.
- Known non-blocking follow-ups: ratings refresh when select loses focus; preserve stopped connection status; verify provider aliases against actual fixture titles. No code changes made in cleanup.
- Branches: `task/matchday-free-first`, `task/matchday-zero-cost`, `claude/gifted-ritchie-5kctmo` are superseded by main; squash merges leave divergent history, but their delivered changes are incorporated or superseded. No open PRs at review. Branch deletion requires GitHub UI or an authenticated git client.
- Next: owner/maintainer staging pilot with no API key first, then verify optional free data and rights. Keep main free-only; any future paid edition belongs on a separate branch.
