# Code review — 4 December 2026

Reviewer: Claude (Claude Code session). Scope: all three branches, `main` (0.1.0 alpha), `task/matchday-free-first` (a fragment) and `task/matchday-zero-cost` (0.2.0 alpha, the most complete).

Requirement under review: a live match-day add-on for the Sky Blues Talk XenForo forum. It must be easy for the forum owner (not us) to install, and easy to test alongside the forum's existing automated match threads.

## What was checked, and how

- `php -l` on every PHP file and `node --check` on the JS: all pass, on both `main` and `zero-cost`.
- All `_data/*.xml` parse.
- `MatchState::project()` was run on a synthetic fixture: the yellow card, the substitution and the red card for a substitute all came out right.
- `safeMessage()` was run on a real-looking post. It hides the quote, but the raw BBCode is left in (bug B3 below).
- Both `demo.html` files were driven in Chromium, through every tab, a 90-second delay and replay. No JS errors.
- The only test file that exists (`tests/test_poll_budget.php`, on `free-first`) **fails** against the `zero-cost` `PollBudget`: PST now returns 86400 rather than null. The test was never updated.
- The live forum's public pages were checked. Match threads are created days before kickoff by the user **Nick**, in node **7** (Coventry City General Chat), with prefix **4** ("Match Thread"). Titles look like `Coventry City vs Ipswich Town (H) - Coventry Building Society Arena - Tue 1st December (8pm KO)`. One thread reached 42 pages.

**Not checked: nothing has ever run inside XenForo.** Every XF integration point (routes, the JSON view, template modifications, the reply endpoint, CSRF, the option import) is unverified. The same goes for the API: no real API-Football response has been used.

## Bugs

Severity: **High** means fix it before anyone installs it. **Medium** means fix it before a live match. **Low** means fix it when convenient.

| # | Sev | Branch | Where | Problem |
|---|-----|--------|-------|---------|
| B1 | High | both | `FeedCache::refresh` | Every feed request (every viewer, every 5 seconds) runs `INSERT IGNORE` and then `UPDATE` on the same row of `xf_sbt_match_poll`. That is two writes on one hot row per request. Three hundred viewers means about 120 writes a second on a host we don't control. Fix: read `next_poll` with a plain SELECT first, and only try the lease when it is due. |
| B2 | High | zero-cost | `FixtureCatalog::resolve` | For the manual thread, every feed request runs `INSERT … ON DUPLICATE KEY UPDATE` into `xf_sbt_match_thread`. That is a third write per poll. Write it only when the value has changed. |
| B3 | High (UX) | both | `MatchState::safeMessage` | The chat shows **raw BBCode**: `[USER=55]@Dave[/USER]`, `[B]`, `[URL=…]`. Every @mention and link will look broken. Use XF's `stringFormatter()->stripBbCode($msg, ['stripQuote'=>true])`, or render with a restricted BB code rule set. |
| B4 | Medium | both | `configuredThread` | If the visitor ignores the thread starter, the whole centre returns 404. The automated threads are all started by **Nick**, so anyone who ignores Nick loses the feature. Drop that check. Ignore is already applied per post. |
| B5 | Medium | both | JS `tick()` | The feed `fetch` doesn't send `X-Requested-With: XMLHttpRequest`. XF probably treats each poll as a page view, which updates session activity and puts "viewing unknown page" on the online list. Unverified; check on staging. The reply and vote fetches already send the header. |
| B6 | Medium | zero-cost | JS ratings tab | Once votes open, any change in anyone's vote rebuilds the ratings tab every 5 seconds. A dropdown someone has open gets destroyed mid-choice. Update the counts in place, or skip the rebuild while a control has focus. |
| B7 | Medium | zero-cost | `FixtureMatcher` | Matching needs the opponent's API name, word for word, inside the thread title. That works for "Ipswich" and "Manchester United". It fails wherever the API's short name isn't in the forum's long name, e.g. API "Wolves" against "Wolverhampton Wanderers". It fails closed (shows chat only), which is right, but it needs an alias table and an admin override per thread. |
| B8 | Medium | both | JS | When the add-on is disabled or the thread stops matching, the feed returns 404. The client then shows "Connection lost · retrying" and keeps polling every 5 seconds for ever. Stop polling, or back off, on a 404. |
| B9 | Low | both | `addon.json` | `version_id` 1000010/1000020 means 1.0.0 Alpha 1/2 in XF's scheme, not 0.1/0.2. It is consistent today, but moving to the correct ids later (e.g. 20010) would look like a downgrade. Fix it before the first real install. |
| B10 | Low | zero-cost | `PollBudget::DAILY_LIMIT` | The cap of 95 is hard-coded. A paid key would still be held to 95 calls a day. Make it an option. |
| B11 | Low | both | controller | `header('Cache-Control…')` uses raw PHP, and XF's own response headers will probably override it. Use `$this->app()->response()->header()`. |
| B12 | Low | zero-cost | replay | The query excludes any post edited after the replay moment, so edited posts vanish from replays for good. |
| B13 | Low | both | template | The UI text is hard-coded English, not phrases, so the owner can't change the wording without editing the template. |
| B14 | Low | zero-cost | `FeedCache` | At FT/AET/PEN, `next_poll` is set to "never". A later score correction is never fetched, and neither is a wrong FT status that the provider later revises. |

## Feature completeness against the requirement

**Integration with the existing match threads.** `main` needs an admin to type a thread ID and a fixture ID into the options before every match. That's a non-starter for an owner who isn't us. `zero-cost` fixes this: set node = 7 and prefix = 4, and every automated match thread gets the button and the chat view with no work per match. Add the API team ID and season, and it finds the fixture by itself. This is the right design, and it fits how the forum actually works. **Base all further work on `zero-cost`.**

**What's there.** It reuses the forum's own thread, so it doesn't fork the discussion. It has a delayed chat mirror, posting through XF's own reply endpoint (so permissions, CSRF and moderation are kept), a score, events, inferred line-ups, stats, event markers in the chat, replay, and post-match ratings and man of the match. It's off by default, it makes no edits to XF's core files, and uninstalling leaves the threads alone.

**Missing or weak:**
- **No tests in the repo.** The README cites `tests/test_match_state.php`, `build_demo.py` and `test_browser.py`, but none of them were ever committed. The one test that exists fails against the current code.
- **No XenForo verification at all** (see above). This is the biggest risk, and only a staging install can retire it.
- **Free-plan data is the weak link.**
  - I *believe* API-Football's free plan has refused current seasons ("try from 2021 to 2023"), but I couldn't confirm it from official sources. If that's still true, the zero-cost branch shows chat only.
  - Even if the season is covered, the 95-call budget means the score is polled every 2–3 minutes in the last 20 minutes of a match. The chat will beat the scoreboard by minutes.
  - Display and redistribution rights on the free plan are unverified.
- Chat only: no avatars, reactions, quoting, or links back to posts (`url` is sent but never used).
- No admin "test connection" button. The owner can't tell a bad key from a quiet API.
- Load: every viewer makes a full XF bootstrap plus about 6 queries every 5 seconds. Fixing B1 and B2 helps, but a shared cached feed per (thread, delay bucket) would be the real fix before a big match.

**Repo hygiene.** There are three branches, two contradictory `CHECKPOINT.md` files, and a README that describes `main` (30-second polling) while the work lives on `zero-cost`. Merge `zero-cost` into `main` once B1–B4 are fixed, then delete the other branches.

## Recommended next steps (in order)

1. Fix B1–B4 and B8 on `zero-cost`, and commit real tests: the projection, the poll budget, the fixture matcher, and the browser demo.
2. **You can do this yourself, without the forum:** register a free API-Football key and call `fixtures?ids=<a recent Coventry match>` and `fixtures?team=1346&season=2026`. Check the team ID first; 1346 is from memory. Run `MatchState::project` on the result. That settles season access and the real response shape in an hour.
3. Give the owner a one-page install sheet: upload the ZIP, set node 7 / prefix 4, leave it disabled, preview at `/sbt-matchday/?thread_id=N`, then enable. A XenForo licence permits a test install, so ask the owner to try it there first.
4. Pilot one match in chat-only mode (no API key). That tests the XF side with zero data risk.

## Why this review might be wrong

- I don't have XenForo source here. My claims about XF behaviour (B5's session activity, B11's header override, the JSON view working with an empty template) are from memory of XF 2.x and may be off in 2.3.
- The free-plan season restriction is from memory of community reports, not the official docs.
- The load figures are back-of-envelope. A well-provisioned host may shrug off 120 small writes a second.
