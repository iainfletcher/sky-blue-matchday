# Sky Blue Matchday 0.4.1 Alpha and Sky Blue Player Ratings 0.1.0 Alpha (free-first)

Two independent XenForo 2.3 add-ons for Sky Blues Talk, built and installed separately from this repository:

- **Sky Blue Matchday** (`Sbt/Matchday`, `SkyBlueMatchday-*.zip`): the delayed live match centre.
- **Sky Blue Player Ratings** (`Sbt/Ratings`, `SkyBluePlayerRatings-*.zip`): averages, MOTM counts and a rate-the-players form inside the forum's own Player Ratings threads, plus a season report. It needs no API key and works without the match centre. When both are installed, it can show the centre's kept provider stats (optional).

The owner split ratings out of the centre on 4 Dec 2026, so each can be installed, judged or switched off on its own. See `docs/RATINGS_PLAN.md` section 10.
 Existing match threads remain canonical. No affiliation with the forum. **Staging candidate only:** no licensed XenForo installation or live provider key is available to this project.

[Latest CI builds and installation ZIPs](https://github.com/iainfletcher/sky-blue-matchday/actions/workflows/checks.yml) · [Review notes](docs/REVIEW.md)

**Upgrading from 0.3.0:** ratings moved to the separate Sky Blue Player Ratings add-on, and the forum's Player Ratings threads are now the record. 0.3.0's vote tables (`xf_sbt_match_rating`, `_motm`, `_rated_player`) are left in place and unused by the upgrade; uninstalling the add-on removes them. Export them first if any real votes matter.

**Upgrading from an earlier alpha:** 0.2.0 and earlier had incorrectly high numeric XenForo version IDs. 0.2.1 corrects the numbering to 20110, so XenForo may not recognise it as an upgrade. Prefer a fresh staging installation. If an earlier alpha is already installed, back up its database and files and plan a migration with the owner before uninstalling or reinstalling; uninstall removes add-on ratings and snapshots.

## Sky Blues Talk facts (checked on the live forum, 4 Dec 2026)

- XenForo **2.3** (`data-xf="2.3"`), friendly URLs, behind Cloudflare, XenBase style, Tapatalk and some `sv/` add-ons installed. PHP version is not visible from outside; the add-on declares a PHP 8.0+ installation requirement.
- Automated match threads: forum node **7** (Coventry City General Chat), prefix **4** ("Match Thread"), started by the account "Nick" a few days before kickoff, titled like `Coventry City vs Ipswich Town (H) - Coventry Building Society Arena - Tue 1st December (8pm KO)`. So automatic mode is: node 7, prefix 4.
- XF 2.3 rejects every `_xfResponseType=json` request without `_xfToken`, GETs included (HTTP 400, "Security error occurred"). The feed sends it. Default response header is `Cache-Control: private, no-cache, max-age=0`; Cloudflare reports `DYNAMIC` (not cached).
- The `sbt-matchday` route prefix is unused (404 today).
- Automated **Player Ratings** threads: same node 7, prefix **14**, started by "Nick" about 8 minutes after full time. They contain a copy-and-fill template (`Name: /10` per Coventry player, then `Man of the match:`). The Sky Blue Player Ratings add-on works inside them; see `docs/RATINGS_PLAN.md` (branch `claude/ratings-thread-integration`).
- Coventry are in the **Premier League** in 2026/27 (the bot's ratings posts say "Premier League, Gameweek 13"). Earlier notes that assumed the Championship were wrong.

## Owner setup

1. Back up the forum database and files. Use a staging copy with PHP 8+ and XenForo 2.3.x.
2. Build the installer with `python3 package.py`, or download the ZIP artifact from a successful GitHub Actions build. In Admin CP → Add-ons → Install/upgrade from archive, choose `SkyBlueMatchday-0.4.1-alpha.zip`. Alternatively copy the contents of `upload/` into the XenForo root and use Admin CP to install/upgrade `Sbt/Matchday`. The ZIP is assembled from source, not exported by a licensed XenForo installation; verify import and file checks before enabling. Archive installer config: https://docs.xenforo.com/manual/configuration/add-ons.
3. Go to Setup → Options → Sky Blue Matchday. **Everything is preset for Sky Blues Talk** and the add-on installs switched off:
   - Forum node **7** and prefix **4** (automatic mode): every Match Thread in Coventry City General Chat gets the centre, with no per-match setup.
   - Team **1346** (Coventry City in API-Football; please confirm on the API dashboard) and season **0 = automatic**, which rolls over each July.
   - Opponent name aliases for clubs whose provider name differs from the thread title (e.g. Wolves).
   - **Player Ratings prefix 14**: after full-time the centre shows a "Rate the players" link to the match's ratings thread. 0 hides it.
4. **Chat-only (free, no account):** leave the API key blank and tick **Enable matchday centre**. That's the whole setup. The centre uses the forum's existing sessions, permissions and native posts. No new accounts, services or API calls.
5. **Optional match data:** register a free key at dashboard.api-football.com and paste it into **API-Football key**. Use the forum's own key; don't share one key between sites, because the 100-a-day quota is per key. Check that the free plan covers the current season and allows public display. The fixture for each thread is found from its title; if a title can't be matched uniquely, the centre shows chat only rather than guess.
6. **Stats for the ratings add-on (optional, off by default):** leave **Keep provider player stats (days)** at 0 unless API-Football's terms allow storing their data. At 0, the ratings add-on works without them: no stats line in the panel and no stats columns in its report.
7. **Manual override (rarely needed):** set Match thread ID and API-Football fixture ID to link one specific thread. This takes precedence over automatic mode.
8. Enable the centre, open a match thread and click Open live matchday centre. If a custom style prevents the template modification from applying, check Appearance → Template modifications → sbt_matchday_link. Direct route: `index.php?sbt-matchday/&thread_id=12345` or `/sbt-matchday/?thread_id=12345` relative to the board root. Disable immediately to roll back; uninstall removes add-on tables/options, not native threads/posts.

### Sky Blue Player Ratings

1. Install `SkyBluePlayerRatings-0.1.0-alpha.zip` the same way. It doesn't need the match centre.
2. Setup → Options → Sky Blue Player Ratings. Preset: forum **7**, prefix **14**, and **Player nicknames** seeded from real posts (BTA, MvE, JDS, Tats, Ogbo = Gboho, Gus). Add a line when members start using a new nickname.
3. Tick **Enable player ratings**. Each Player Ratings thread gets a panel at the top. The daily cron reads past ratings threads (the backfill), so the season report fills in. Untick to roll back: ratings are members' posts, so nothing is lost.
4. Optional: with Sky Blue Matchday 0.4.0+ installed and **Keep provider player stats (days)** above 0, the panel shows minutes, goals and the provider's rating (held back until you've rated), and the report gains Stats rating, Forum − stats, G and A.

## Zero additional subscription target

- Existing PHP/MySQL hosting; vanilla JavaScript and native XenForo cron for retention. No Redis, WebSocket SaaS, LLM calls, paid API plan, external images, or frontend build required.
- Chat polls every 5 seconds while foregrounded by default (configurable 3–30s via **Live feed poll interval**; automatically slows to 15s when the match is not in play and chat is quiet, stops polling in Replay mode, and adds ±15% client jitter). Feed polls skip `xf_session_activity` writes, check snapshots via an index-only `observed_at` lookup when unchanged, hydrate 45 native `XF:Post` entities first (expanding to 100 only when ignored/unviewable posts leave fewer than 40 visible) with full per-viewer `canView()` and `censorText()`, and omit the post list when the viewer's SHA-256 window hash (`posts_hash`) is unchanged. Load test on the forum before a busy match.
- Shared DB reservation counts each provider request including discovery, failures and retries, capped at **95 per UTC day per installation**, even on paid keys. The provider's daily quota headers can tighten this cap. Use a dedicated key; other users/installations using the same account are outside this local cap. A separate atomic site-wide gate spaces attempts at least eight seconds apart, including fixture discovery, so the free 10/min limit is respected by this installation. The provider has 100 daily requests and 10/min on free, but limits seasons: https://www.api-football.com/pricing/.
- Live polling gets faster as the match goes on: the remaining daily budget is spread over the rest of the match, weighted first half ×1, 46'–70' ×1.5, 70' to the final whistle ×3, keeping small reserves for half-time, possible extra time and retries. From kick-off that is roughly every 125s, 85s and 45s (82 calls for a league match); extra time is covered at about 5-minute intervals. Half-time 5 minutes; far before kickoff slow (up to daily); completed fixtures are rechecked once after 30 minutes for late corrections, then stop. No viewer = no API calls; no key = no API calls. Discovery has a shared daily cache; errors back off. Quota exhaustion does not stop chat. Current-season access and data coverage are not verified; do not buy anything merely to use chat. No guarantee that 95 requests will cover every long match or multiple fixtures.
- Data requests are server-side to the fixed API-Football endpoint; key stays in trusted admin options. Do not commit or share keys. Provider response can include events, line-ups and stats in one request, depending on coverage. See https://www.api-football.com/documentation-v3 and https://www.api-football.com/terms.

## Features

- Native posts with 0–180s per-device delay, pause, text reply through XenForo's normal POST/CSRF/CAPTCHA/moderation. No direct writes to core post tables. Normal forum remains untouched.
- Score, match clock, both starting/current listed XIs (two direct team tabs), substitutions, cards and stats if provided. Stats are every type the provider sends for the fixture (possession, xG, shots on/off target, blocked, inside/outside the box, corners, offsides, fouls, cards, saves, passes, pass accuracy), renamed to plain English and ordered in `matchday.js` (`statNames`); a stat both sides report as null is hidden, and a null or missing value shows as — (no data), never as 0. That includes counts like yellow cards, because the provider doesn't document null as meaning zero. Positions are inherited starting formation slots, not real-time tracking. Missing coverage is not invented.
- **Players tab** (0.3.0, both teams, since it's live stats rather than ratings): per-player match stats from the same `fixtures?ids=` response, no extra API calls. Minutes, API-Football's own rating (it changes during the match), goals, assists, shots (on target), key passes, passes (accurate), tackles, interceptions, duels, dribbles, fouls, saves, cards. Team toggle; tap a heading to sort (default: rating). Unused substitutes are left out. Delayed like everything else, because it lives in the snapshot.
- Server observation timestamps, snapshot watermark and post/edit cutoff are shared by all panels. Goals/cards/substitution/VAR markers in chat use first observation timestamps, not guessed event wall-clock times. Corrected/removed provider events disappear from the next eligible snapshot.
- Replay seeks by server timestamp and is clamped to the selected broadcast delay; it never refreshes the provider. Latest 40 eligible posts at that time, not a perfect reconstruction of old edited/deleted posts. Snapshot retention defaults to two days, configurable 1–30 only if provider rights allow. Native daily cleanup plus opportunistic pruning. Old native posts remain in XenForo.
- After full-time (at your delay), a **Rate the players** link to the match's Player Ratings thread. The link carries no title, because the thread's title (and so its URL slug) contains the score. Ratings themselves are the separate add-on below.
- The centre can keep the configured team's provider player stats (**Keep provider player stats (days)**, default 0 = off) for the ratings add-on. When on, it writes each player's name, minutes, rating, goals and assists at each full-time poll. The 30-minute re-check replaces the fixture's rows, but a response with no player data leaves an earlier result alone. The daily cron removes rows past the window, removes stats for matches with no Player Ratings thread after 7 days, and empties the table when the option is 0. The ratings add-on reads them only through `Service/RatingsBridge.php`.
- Delay is a viewing convenience, **not** site-wide spoiler protection. Normal threads, search, notifications, emails, other pages and user-authored contextual spoilers remain unfiltered. Provider latency is additional.

## Sky Blue Player Ratings features

- **The Player Ratings thread is the record.** Every thread in the configured forum with the ratings prefix gets a panel at the top. The add-on reads the bot's player list from the opening post and parses members' ballots from the replies: `Name: 7/10`, nicknames, "X was MOTM", partial ballots. Quotes are ignored (a post with an unclosed quote counts for nothing), whole numbers only, an MOTM counts only when exactly one player is named, and each member's latest score per player (and latest MOTM) counts. Coventry only, because the bot lists Coventry only.
- **The panel** shows each player's average, number of ratings and MOTM votes, and "N ballots counted". It is open until you've rated, then folds to a one-line summary. **Post my ratings** writes an ordinary reply in the bot's own layout through XenForo's `threads/add-reply`, so permissions, flood checks, CAPTCHA and moderation all apply, and the page then goes to your new post. Your previous ballot fills the form; posting again replaces it. Guests and members who can't reply see the averages only.
- **Season report** (`/sbt-ratings/report`, linked from the panel): equal-match and vote-weighted averages, matches, ratings and MOTM votes by July-to-June season, from threads the viewer can see. Only two ratings threads existed when this was written, so history starts now. With the match centre's stats: Stats rating, Forum − stats, Stats games ("4 of 6") and G/A; unknown is —, a real 0 is 0.
- **Storage:** three tables (`xf_sbt_ratings_thread`, `_score`, `_motm`) that cache what the posts say and can be emptied and rebuilt. A thread is re-read at most every 15 seconds when viewed, under a per-thread lock so two viewers can't rebuild it at once; the bot's opening post is re-read too, so a corrected roster is picked up. The daily cron registers new threads and re-reads changed ones (200 a run), and drops ballots of deleted threads and members. No voter names are exposed. Uninstall drops the tables; the posts stay.

## Local development

```sh
php tests/test_match_state.php
php tests/test_free_first.php
php tests/test_ratings_report.php
php tests/test_ratings_threads.php   # Player Ratings, on SQLite (needs pdo_sqlite)
php tests/test_ballot.php
php tests/test_ratings_link.php
php tests/test_ratings_bridge.php    # the centre's side of ratings, on SQLite
php tests/test_feed_cache.php
php tests/test_thread_feed.php
find upload -name '*.php' -exec php -l {} \;
node --check upload/js/sbt/matchday/matchday.js upload/js/sbt/ratings/ratings.js
python3 tests/sync_demo.py      # after editing matchday.js or sbt_matchday.less: demo.html embeds both verbatim
python3 tests/check_package.py
python3 package.py              # both installers; python3 package.py Ratings for one
```

Open `demo.html` in a browser for the centre (no API calls; line-ups and goals from Coventry City 2-0 Ipswich Town, 1 Dec 2026, with the substitution, chat and stats invented; Preview full-time shows the ratings link), and `demo-ratings.html` for the ratings panel in a mock ratings thread (the bot's real opening post; other members' scores and the stats invented). Browser checks: `tests/test_browser.py`, `tests/test_feed_client.py`, `tests/test_ratings_browser.py` and `tests/test_ratings_client.py` (the panel's real network path against a fake XenForo 2.3 that enforces `_xfToken`). To run browser checks, install Playwright (`python3 -m pip install playwright; python3 -m playwright install chromium`), then `python3 tests/test_browser.py` and `python3 tests/test_feed_client.py` (the second drives the real network path against a fake XF 2.3 that rejects requests without a CSRF token). If Chromium is already installed elsewhere, set `CHROMIUM_PATH`. No proprietary XenForo code included.

## Staging acceptance (required before production)

- Install/upgrade archive, validate all XML, options, templates, native cron execution, custom theme, disable/uninstall with native posts intact.
- Test guest, member, banned/ignored author, private forum, locked thread, moderated/edited/deleted posts; verify no private data leaks and CDN does not cache personalised JSON. Native posting, CSRF, CAPTCHA, flood check, reply redirect and moderation must be tested with the real XF version.
- Check exact automatic prefix/node, ambiguous/no fixture, manual override, match remap, blank key and current-season free-plan coverage. Live data requires provider public-display and retention permission; club crests are deliberately omitted.
- Test simultaneous PHP workers and a fake or historical API response: atomic quota reservations, 95 cap, reset at UTC midnight, provider errors/rate-limit headers, no replay or voting HTTP calls; inspect actual quota dashboard.
- Compare live/30s/90s/180s views, VAR correction, replay bounds, edits, the ratings link's timing, and manual remap. For Player Ratings: install it with and without the centre; check the panel's template modification in the XenBase style, ballot parsing on real threads, posting a ballot (flood check, CAPTCHA, moderation, the redirect to the new post), and the report's permissions. Assess GDPR/privacy, licences and retention with owner.
- Load test expected concurrency (5-second feed); no production capacity claim. A lightweight incremental feed can follow if the existing server needs it.

## Branch policy

`main` is the canonical free-only version. Every feature must run on existing XenForo hosting without a paid service or subscription; optional data must remain usable within free quotas or gracefully degrade. Temporary task branches are for review and should be deleted after merging. Any future paid edition must live on a separate branch and must not remove or degrade free features in `main`.

## Scope / roadmap

No paid feature dependencies. Automatic creation of new forum threads, league tables, site-wide spoiler filtering, native rich-text composer/reactions, and perfect historical replay are deliberately deferred. Open issues for staging failures. Licence selection pending repository owner's decision.
