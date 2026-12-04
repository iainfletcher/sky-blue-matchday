# Review and fixes — 4 December 2026

Reviewer: Claude (Claude Code session). This is the second pass. It covers `main` after PR #1, which merged `task/matchday-zero-cost` as 0.2.0, plus the fixes in 0.2.1.

## Checked against the live forum (public GET requests only)

| Fact | How it was confirmed |
|------|---------------------|
| XenForo **2.3** | `<html data-xf="2.3">`, `preamble.min.js` (new in 2.3) |
| Friendly URLs, Cloudflare in front, XenBase style, Tapatalk, `sv/` add-ons | Page source and headers |
| Match threads: node **7**, prefix **4**, started by "Nick" | `data-container-key="node-7"` on a thread page, `prefix_id=4` on the forum list, `data-author` |
| Title format `Coventry City vs Ipswich Town (H) - venue - date` | Forum list; a test now uses this exact title |
| **JSON requests need `_xfToken`, GETs included** | Without a token: HTTP 400 "Security error occurred". With the guest token and cookie: 200 `{status:"ok",html:{…}}` |
| `setJsonParams` values come back at the top level | XF's own `action.min.js` reads `a.reactionList`, and `defaultAjaxSuccess` reads `a.message` and `a.redirect` from the response root |
| `XF.config.csrf` is present, and KeepAlive refreshes it and every `input[name=_xfToken]` | Page source, and `XF.KeepAlive` in `core-compiled.js` |
| How `XF.ajax` sends requests | `X-Requested-With`, `Accept: application/json`, `_xfResponseType`, `_xfToken` (from `core-compiled.js`) |
| Default `Cache-Control: private, no-cache, max-age=0`, and Cloudflare `DYNAMIC` | Response headers. Personalised JSON won't be cached even if the add-on's own `header()` call is overridden. |
| `sbt-matchday` route prefix is free | `/sbt-matchday/` returns 404 |

**Not checkable from outside:**
- the PHP version (the add-on needs 8.0+; the installer refuses cleanly if it's older);
- whether `</xf:title>` exists in XenBase's customised `thread_view` (the template modification depends on it);
- the reply endpoint's behaviour on POST (I didn't post to a forum we don't own);
- how session activity handles XHR requests;
- the archive import itself.

These need a staging install.

## Fixed in 0.2.1

| # | Was | Fix | Test |
|---|-----|-----|------|
| **S1** | **Showstopper:** the feed fetch sent no `_xfToken`. Confirmed live: XF 2.3 answers 400, so the centre would never have loaded for anyone. | It now sends `_xfToken` (fresh from `XF.config.csrf`, falling back to `<html data-csrf>`), `X-Requested-With` and `Accept`. The vote and reply POSTs also refresh the token. | `tests/test_feed_client.py`, which fails against the 0.2.0 JS |
| B1 | Every poll ran INSERT plus UPDATE on one hot row | Read `next_poll` first, and write only when a poll is due | `tests/test_feed_cache.php` |
| B3 | The chat showed raw BBCode (`[USER=5]`, `[URL unfurl="true"]`, `[B]`) | `MatchState::plainText()` after `safeMessage()`. Labelled links keep their target. Custom tags and plain brackets are left alone. | 7 cases in `test_match_state.php` |
| B4 | Ignoring the thread starter (Nick starts every match thread) gave a 404 for the centre and an empty report | Removed. Ignore still applies to each post. | Not testable without XF |
| B6 | The ratings tab rebuilt every 5 seconds and destroyed an open dropdown | It skips the rebuild while a rating select has focus | Browser demo |
| B7 | The fixture matcher needed the provider's name inside the title | New option, **Opponent name aliases**, prefilled for Wolves, QPR, West Brom and others. It still fails closed if the match is ambiguous. | 5 cases in `test_free_first.php` |
| B8 | It polled for ever after the centre was switched off | It stops on 403/404 ("Match centre closed") or 400 ("Session expired · refresh"), and backs off 5→60 seconds on other errors | `test_feed_client.py` |
| B9 | `version_id` 1000020 meant 1.0.0 in XF's scheme | 0.2.1 Alpha = **20110**. `check_package.py` now enforces the scheme. Safe now because it has never been installed. | `check_package.py` |
| B14 | It never re-polled after full time | One re-check 30 minutes after the first terminal status, then stop | 4 cases in `test_free_first.php` |

`demo.html` embeds the JS word for word. Run `python3 tests/sync_demo.py` after editing the JS; `check_package.py` fails if the two drift apart.

## 0.2.2: live polling speeds up through the match (owner's decision)

0.2.1 spent the budget first come, first served: 60s from kick-off, slowing to 90/120/180s as calls ran out. That put the slowest updates in the last 20 minutes, exactly when late goals happen. `PollBudget::interval()` now spreads the remaining daily calls over the rest of the match by weight (first half ×1, 46'–70' ×1.5, 70'–FT ×3), keeping reserves for half-time (3), possible extra time (8) and retries (3). It recalculates after every call from the provider's match minute.

Simulated on a match clock (`tests/test_free_first.php`):
- League match from kick-off: ~127s, then ~86s, then ~45s; 82 of 95 calls.
- Cup match: extra time ~5 minutes, penalties 60s, staying inside 95.
- 40 calls already spent elsewhere: ~238s, ~166s, ~91s; still faster late.

The ×3 weighting for the closing stage is more than goal-timing statistics alone justify; that's deliberate, and the weights are constants in `liveShape()`. The trade-off: first-half data is about two minutes behind at worst, against one minute before.

## 0.2.2: Sky Blues Talk presets (owner's decision)

The option defaults are now SBT's values: node 7, prefix 4 (both confirmed live), team 1346 and season 0. Season 0 means automatic, rolling over each July (`FixtureMatcher::season()`). Enabled still defaults to off and the API key is blank, so installing changes nothing until an admin ticks Enable; chat-only needs nothing else. `check_package.py` asserts these defaults.
- Team 1346 is inferred from API-Sports' badge URL for Coventry, not from their docs. If it's wrong, discovery finds no match and fails closed to chat only.
- XenForo applies option defaults on install. An existing staging install keeps its saved values (0) on upgrade, so set them by hand there.
- A bundled API key was considered and rejected: the repo is public, the free quota is per key, and the key would tie your account to a forum you don't run.

## 0.2.3: readable stat names (owner's request)

The Stats tab showed API-Football's raw type names, including `expected_goals` and "Shots on Goal". `matchday.js` now maps every documented type to a plain name ("Expected goals (xG)", "Shots on target", "Corners", "Saves", "Pass accuracy" and so on) and a fixed order (possession and xG first). Unknown future types keep the provider's name, with underscores turned into spaces, and go last. Rows where both sides are null are hidden (`goals_prevented` is usually null). The provider sends null for zero when the other side has a value, as with yellow cards, so that shows as 0. The demo now carries the full set of types the provider returns, with invented values. Tested in `tests/test_browser.py`.

No new API calls: the `fixtures?ids=` request already returns all of these.

**Free data not yet used.** The same `fixtures?ids=` response also carries:
- `players`: per-player match stats, including the provider's own rating, minutes, shots, passes, tackles, duels, dribbles and saves;
- `score.halftime`: the half-time score.

Using them costs no extra calls, only storage and UI. Other endpoints cost calls from the 95-a-day budget: the league table (`standings`, about 1 a day), `injuries` and `fixtures/headtohead`. Not built; owner to decide.

## 0.3.0: Players tab and stats in the ratings review (owner's request)

- **Players tab.** `MatchState::playerStats()` reads the `players` block of the existing `fixtures?ids=` response, so there are no extra API calls. Only players with minutes are kept. Null counts become 0; minutes and rating stay null if unknown; ratings outside 0–10 are dropped. Note the provider quirk: in fixture responses `passes.accuracy` is a **count** of accurate passes, not a percentage, and we show it as a count. The JS renders a sortable table per team, defaulting to rating. Snapshots grow by roughly 6 KB each (about 0.5 MB per match at 2-day retention).
- **Ratings tab.** Each player shows minutes, goals and assists. The provider rating appears only after you've rated that player, as a nudge against anchoring. It isn't blind voting, because the Players tab and the report still show the rating (reworded after PR #5 review). Also fixed B16 (singular "1 vote").
- **Report.** New table `xf_sbt_match_player_stat`, created by install and by upgrade (`CREATE TABLE IF NOT EXISTS`, so no ALTER is needed), upserted at every FT/AET/PEN poll. That includes the 30-minute re-check, so late rating corrections land. `RatingsReport::summarize()` takes the stats map and adds `stats` (provider rating averaged over rated games that have one), `gap` (forum minus stats over games with both, so both sides cover the same games) and summed goals and assists. When there are no stats it shows blanks, not zeros.
- **Demo.** Invented per-player stats, apart from the real goals and booking, with no invented assists. Also fixed a demo bug: the full-time state dropped the 42′ goal and the booking from Events.
- **Tests.** 4 new match-state checks, 4 report checks, 1 feed-cache check (one upsert per player), and browser checks for sorting, the team toggle, unused substitutes and the held-back rating.
- **Unverified:** whether the free plan returns `players` for the Premier League (Coventry's league in 2026/27; an earlier note wrongly said the Championship), and whether API-Football's terms allow keeping their ratings indefinitely. The table holds only minutes, rating, goals and assists, but that is still their data. If the terms say no, drop the table and the report columns; the Players tab is unaffected.

## 0.3.0: Coventry only for ratings (owner's decision)

`MatchState::rateable($state,$team)` lists only `sbtMatchTeam`'s players. `Votes::open`, `Votes::summary`, vote validation in the controller, `FeedCache::keepPlayerStats` and the report all use it, or take the configured team. A vote for an opposition player is rejected server-side, not just hidden. Team 0, or a team not in the fixture, means nobody is rateable, so ratings stay closed rather than showing the wrong side. That ties ratings to team ID 1346 being right; it was already needed for fixture discovery. The report lost its team filter and Team column. Tests: `test_match_state.php` (rateable, fail-closed) and `test_free_first.php` (opposition-only line-up stays closed).

## 0.3.0: fixes from the PR #5 review (owner agreed: unknown is "no data", not 0)

1. **The report failed open when no team was set.** `RatingsReport::build()` now takes the team as a required argument. Team 0 returns an empty report with no SQL, and the query itself has `p.team_id=?`. The test feeds historical votes for both teams through a fake DB that ignores the SQL filter, and checks only ours come back.
2. **Unknown is not zero.**
   - `playerStats()` keeps null or missing values as null.
   - The Stats tab no longer turns null into 0. Yellow cards with a null now show —. That's the trade-off: the provider probably means 0 there, but it isn't documented.
   - The Players tab shows — per cell; `pair()` handles "shots (on target)" and similar.
   - In the report, goals and assists sum only known values and stay null otherwise. The new `coverage` field is shown as **Stats games** ("1 of 2"). `RatingsReport::display()` turns null into "—" and keeps 0 as "0", so the template never does truthiness tricks.
   - The `xf_sbt_match_player_stat` columns are nullable. The table never shipped, so the definition was changed in place.
3. **Provider-data retention is opt-in.**
   - New option `sbtMatchStatDays`, default 0, which means nothing is stored. `check_package.py` asserts the default.
   - `FeedCache::keepPlayerStats()` runs only when the option is over 0. It deletes this fixture and team's rows that are missing from the current list, then upserts. An empty list (no coverage) changes nothing.
   - Cron: option 0 empties the table; otherwise rows past the window go, and stats for unrated fixtures go after 7 days. Votes are never touched.

Non-blocking items: the Ratings-tab reveal is now described as a nudge. Pass-accuracy semantics (count, not %) still need checking against a real fixture sample before release.

Tests: `test_feed_cache.php` 7 (delete-then-upsert, null stored as NULL, no coverage leaves rows alone, unset team stores nothing), `test_ratings_report.php` 26, `test_match_state.php` 33, `test_free_first.php` 56, browser (— for yellow cards and unknown player cells).

## 0.4.0: ratings work alongside the forum's Player Ratings threads (owner's request)

- The owner pointed out that the forum already has automated Player Ratings threads (prefix 14). 0.3.0's separate vote tables would have split ratings in two. Now the thread is the record. The centre parses ballots from it and posts members' ballots into it as ordinary replies in the bot's layout. Plan, owner's answers and as-built differences: `docs/RATINGS_PLAN.md`.
- Owner's answers: latest counts (per player and for MOTM separately), no half marks, partial ballots count, no closing time, nicknames yes, no private rating path.
- Verified on the two real ratings threads (anonymised fixtures in `tests/fixtures/`). Ipswich: 10 members with a ballot or MOTM vote; quotes, "n/a" and decimals ignored. Leeds: a nickname ballot (BTA, MVE, JDS, Tats, Ogbo) fully read.
- The sync, summary, catch-up and report queries run against SQLite in `tests/test_ratings_threads.php` (MySQL upserts translated by the test's adapter). They have still not run on MySQL or a real XenForo.
- 0.3.0's vote tables (`xf_sbt_match_rating`, `xf_sbt_match_motm`, `xf_sbt_match_rated_player`) are no longer used. Since the PR #7 review the upgrade leaves them in place; only uninstall removes them.

## 0.4.0 / Ratings 0.1.0: ratings become a separate add-on (owner's decision)

- The owner asked for ratings to be "a separate add-on entirely from the live match centre". Now: **Sky Blue Player Ratings** (`Sbt/Ratings` 0.1.0 Alpha) has a panel inside each Player Ratings thread and the season report. **Sky Blue Matchday** 0.4.0 has no Ratings tab; after full-time it shows a link to the thread. Details and reasoning: `docs/RATINGS_PLAN.md` section 10.
- Provider stats reach the ratings add-on only through `Sbt\Matchday\Service\RatingsBridge::stats`, guarded by `XF::isAddOnActive`. With the centre absent or stats retention at 0, the ratings add-on shows no stats.
- Spoiler fix found while splitting: XenForo's thread URLs carry a slug of the title, and the ratings thread's title contains the score. The centre's link now uses `threads/<id>` without a title.
- Tests: `test_ratings_threads.php` (Threads + Report on SQLite, 26), `test_ratings_bridge.php` (links and stats on SQLite, 17), and `test_ratings_browser.py`. The last drives `demo-ratings.html` and checks that the JS and PHP ballot formats are identical. Two installers, each holding only its own files; `package.py` asserts that.

## PR #7 review fixes

All five points were agreed and fixed: the security token, sync locking and roster re-reads, fail-closed ballot rules, the stats bridge boundary, and no destructive upgrade. Details are in `docs/RATINGS_PLAN.md` section 11. New tests:
- `test_ratings_client.py`: real fetch against a fake XenForo 2.3, checking the token, its rotation and the redirect after posting.
- Six more in `test_ballot.php`.
- Ten more in `test_ratings_threads.php`: the race, a roster edit, a broken roster, delete and restore, deleted members, and MOTM-only votes in the report.
- Four more in `test_ratings_report.php`.
- Ten more in `test_ratings_bridge.php`: permission, retention, and hidden, moved or retitled threads.

The reviewer also suggests porting PR #6 (0.3.1: scaling, XenForo 2.3 fixes, mobile UX) onto this branch after merge, rather than bringing back the old vote tables.

## Still open

- **B10:** the cap of 95 calls a day is hard-coded, even for a paid key. That's deliberate under the README's free-first policy; revisit it if a paid key ever appears.
- **B12:** replay hides posts edited after the replay moment (documented).
- **B13:** UI strings are not phrases.
- ~~B15~~ resolved (owner: "we don't rate opposition players"): ratings, votes, stored player stats and the report now cover the configured team only (`MatchState::rateable`). The live Players tab still shows both teams.
- ~~B16~~ fixed in 0.3.0.
- **Load:** every viewer costs a full XF bootstrap plus about 5 SELECTs every 5 seconds. That is fine for dozens of viewers. For hundreds, add a shared feed cache per thread and delay bucket.
- **Free API plan:** current-season access and display rights are unverified. A free key and one `fixtures?ids=` call settles it.
- All the staging items in the README's acceptance list.

## Why this might be wrong

- The CSRF finding was made as a guest. A logged-in member gets the same check with their own token, and the fix handles both cases. Even so, logged-in behaviour was not observed directly.
- The plain-text conversion is my own regex, not XF's BB code parser. Unusual nesting might produce odd text. It can't leak spoilers, because `safeMessage()` runs first.
- The alias defaults are from my memory of the provider's short names. Wrong ones are harmless: they fail closed, and the owner can edit them.
