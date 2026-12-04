# Sky Blue Matchday — 0.4.0 Alpha (free-first)

Independent XenForo 2.3 add-on for Sky Blues Talk. Existing match threads remain canonical. No affiliation with the forum. **Staging candidate only:** no licensed XenForo installation or live provider key is available to this project.

[Latest CI builds and installation ZIPs](https://github.com/iainfletcher/sky-blue-matchday/actions/workflows/checks.yml) · [Review notes](docs/REVIEW.md)

**Upgrading from an earlier alpha:** 0.2.0 and earlier had incorrectly high numeric XenForo version IDs. 0.2.1 corrects the numbering to 20110, so XenForo may not recognise it as an upgrade. Prefer a fresh staging installation. If an earlier alpha is already installed, back up its database and files and plan a migration with the owner before uninstalling or reinstalling; uninstall removes add-on ratings and snapshots.

## Sky Blues Talk facts (checked on the live forum, 4 Dec 2026)

- XenForo **2.3** (`data-xf="2.3"`), friendly URLs, behind Cloudflare, XenBase style, Tapatalk and some `sv/` add-ons installed. PHP version is not visible from outside; the add-on declares a PHP 8.0+ installation requirement.
- Automated match threads: forum node **7** (Coventry City General Chat), prefix **4** ("Match Thread"), started by the account "Nick" a few days before kickoff, titled like `Coventry City vs Ipswich Town (H) - Coventry Building Society Arena - Tue 1st December (8pm KO)`. So automatic mode is: node 7, prefix 4.
- XF 2.3 rejects every `_xfResponseType=json` request without `_xfToken`, GETs included (HTTP 400, "Security error occurred"). The feed sends it. Default response header is `Cache-Control: private, no-cache, max-age=0`; Cloudflare reports `DYNAMIC` (not cached).
- The `sbt-matchday` route prefix is unused (404 today).
- Automated **Player Ratings** threads: same node 7, prefix **14**, started by "Nick" about 8 minutes after full time. They contain a copy-and-fill template (`Name: /10` per Coventry player, then `Man of the match:`). The 0.3.0 Ratings tab doesn't use them yet; the plan to work alongside them is in `docs/RATINGS_PLAN.md` (branch `claude/ratings-thread-integration`).
- Coventry are in the **Premier League** in 2026/27 (the bot's ratings posts say "Premier League, Gameweek 13"). Earlier notes that assumed the Championship were wrong.

## Owner setup

1. Back up the forum database and files. Use a staging copy with PHP 8+ and XenForo 2.3.x.
2. Build the installer with `python3 package.py`, or download the ZIP artifact from a successful GitHub Actions build. In Admin CP → Add-ons → Install/upgrade from archive, choose `SkyBlueMatchday-0.4.0-alpha.zip`. Alternatively copy the contents of `upload/` into the XenForo root and use Admin CP to install/upgrade `Sbt/Matchday`. The ZIP is assembled from source, not exported by a licensed XenForo installation; verify import and file checks before enabling. Archive installer config: https://docs.xenforo.com/manual/configuration/add-ons.
3. Go to Setup → Options → Sky Blue Matchday. **Everything is preset for Sky Blues Talk** and the add-on installs switched off:
   - Forum node **7** and prefix **4** (automatic mode): every Match Thread in Coventry City General Chat gets the centre, with no per-match setup.
   - Team **1346** (Coventry City in API-Football; please confirm on the API dashboard) and season **0 = automatic**, which rolls over each July.
   - Opponent name aliases for clubs whose provider name differs from the thread title (e.g. Wolves).
   - **Player Ratings prefix 14** (the bot's ratings threads) and **Player nicknames** (BTA, MvE, JDS, Tats, Ogbo, Gus). Add a line when members start using a new nickname; set the prefix to 0 to switch the ratings integration off.
4. **Chat-only (free, no account):** leave the API key blank and tick **Enable matchday centre**. That's the whole setup. The centre uses the forum's existing sessions, permissions and native posts. No new accounts, services or API calls.
5. **Optional match data:** register a free key at dashboard.api-football.com and paste it into **API-Football key**. Use the forum's own key; don't share one key between sites, because the 100-a-day quota is per key. Check that the free plan covers the current season and allows public display. The fixture for each thread is found from its title; if a title can't be matched uniquely, the centre shows chat only rather than guess.
6. **Stats in the ratings report (optional, off by default):** leave **Keep provider player stats (days)** at 0 unless API-Football's terms allow storing their data. At 0, the report still works; its Stats rating, Forum − stats, G and A columns show —.
7. **Manual override (rarely needed):** set Match thread ID and API-Football fixture ID to link one specific thread. This takes precedence over automatic mode.
8. Enable the centre, open a match thread and click Open live matchday centre. If a custom style prevents the template modification from applying, check Appearance → Template modifications → sbt_matchday_link. Direct route: `index.php?sbt-matchday/&thread_id=12345` or `/sbt-matchday/?thread_id=12345` relative to the board root. Disable immediately to roll back; uninstall removes add-on tables/options, not native threads/posts.

## Zero additional subscription target

- Existing PHP/MySQL hosting; vanilla JavaScript and native XenForo cron for retention. No Redis, WebSocket SaaS, LLM calls, paid API plan, external images, or frontend build required.
- Chat polls every five seconds while foregrounded. Each active viewer reads up to 100 native post entities, shows at most 40 permitted posts. Load test on the forum before a busy match.
- Shared DB reservation counts each provider request including discovery, failures and retries, capped at **95 per UTC day per installation**, even on paid keys. The provider's daily quota headers can tighten this cap. Use a dedicated key; other users/installations using the same account are outside this local cap. A separate atomic site-wide gate spaces attempts at least eight seconds apart, including fixture discovery, so the free 10/min limit is respected by this installation. The provider has 100 daily requests and 10/min on free, but limits seasons: https://www.api-football.com/pricing/.
- Live polling gets faster as the match goes on: the remaining daily budget is spread over the rest of the match, weighted first half ×1, 46'–70' ×1.5, 70' to the final whistle ×3, keeping small reserves for half-time, possible extra time and retries. From kick-off that is roughly every 125s, 85s and 45s (82 calls for a league match); extra time is covered at about 5-minute intervals. Half-time 5 minutes; far before kickoff slow (up to daily); completed fixtures are rechecked once after 30 minutes for late corrections, then stop. No viewer = no API calls; no key = no API calls. Discovery has a shared daily cache; errors back off. Quota exhaustion does not stop chat. Current-season access and data coverage are not verified; do not buy anything merely to use chat. No guarantee that 95 requests will cover every long match or multiple fixtures.
- Data requests are server-side to the fixed API-Football endpoint; key stays in trusted admin options. Do not commit or share keys. Provider response can include events, line-ups and stats in one request, depending on coverage. See https://www.api-football.com/documentation-v3 and https://www.api-football.com/terms.

## Features

- Native posts with 0–180s per-device delay, pause, text reply through XenForo's normal POST/CSRF/CAPTCHA/moderation. No direct writes to core post tables. Normal forum remains untouched.
- Score, match clock, both starting/current listed XIs (two direct team tabs), substitutions, cards and stats if provided. Stats are every type the provider sends for the fixture (possession, xG, shots on/off target, blocked, inside/outside the box, corners, offsides, fouls, cards, saves, passes, pass accuracy), renamed to plain English and ordered in `matchday.js` (`statNames`); a stat both sides report as null is hidden, and a null or missing value shows as — (no data), never as 0. That includes counts like yellow cards, because the provider doesn't document null as meaning zero. Positions are inherited starting formation slots, not real-time tracking. Missing coverage is not invented.
- **Players tab** (0.3.0, both teams, since it's live stats rather than ratings): per-player match stats from the same `fixtures?ids=` response, no extra API calls. Minutes, API-Football's own rating (it changes during the match), goals, assists, shots (on target), key passes, passes (accurate), tackles, interceptions, duels, dribbles, fouls, saves, cards. Team toggle; tap a heading to sort (default: rating). Unused substitutes are left out. Delayed like everything else, because it lives in the snapshot.
- Server observation timestamps, snapshot watermark and post/edit cutoff are shared by all panels. Goals/cards/substitution/VAR markers in chat use first observation timestamps, not guessed event wall-clock times. Corrected/removed provider events disappear from the next eligible snapshot.
- Replay seeks by server timestamp and is clamped to the selected broadcast delay; it never refreshes the provider. Latest 40 eligible posts at that time, not a perfect reconstruction of old edited/deleted posts. Snapshot retention defaults to two days, configurable 1–30 only if provider rights allow. Native daily cleanup plus opportunistic pruning. Old native posts remain in XenForo.
- **Player ratings work alongside the forum's Player Ratings threads** (0.4.0; plan and as-built notes in `docs/RATINGS_PLAN.md`). The thread is the record. The add-on finds the ratings thread for the match (prefix set by **Player Ratings prefix**, default 14; matched by teams and date in the titles, and only if exactly one thread matches), reads the bot's player list, and parses members' ballots from the posts: `Name: 7/10`, nicknames from **Player nicknames**, "X was MOTM", partial ballots. Quotes are ignored, whole numbers only, and each member's latest score per player (and latest MOTM) counts. The Ratings tab shows averages, counts, MOTM votes and "N ballots counted", and lets members post a ballot: it writes a normal reply in the bot's layout through XenForo's own reply flow, so it reads like a typed one and goes through flood checks, moderation and permissions. Coventry only, because the bot lists Coventry only. The parsed tables can be emptied and rebuilt from the posts at any time. The add-on never writes to XenForo's tables except through that normal reply. It works without an API key.
- After full-time the Ratings tab also shows each player's minutes, goals and assists (with an API key). The provider's rating is held back on that tab until you've posted a ballot. That is a nudge against anchoring, not blind voting: the Players tab and the report still show it.
- Historical player ratings report: open the link under the match information panel. Built from the ballots in the Player Ratings threads (only two existed when 0.4.0 was written, so history starts now). Filter by July-to-June season and compare equal-match averages, vote-weighted averages, matches rated, ratings and MOTM votes. Since 0.3.0 it also shows the provider's average rating over the same games (**Stats rating**), **Forum − stats** (who the forum rates above or below the numbers, over games with both), and goals and assists in rated games. Those come from `xf_sbt_match_player_stat`, which is **off by default**. The option **Keep provider player stats (days)** defaults to 0, so nothing is stored and those columns show —. Set it only after confirming API-Football's terms allow storing their data. When on, the add-on writes the configured team's minutes, rating, goals and assists at each full-time poll. The 30-minute re-check replaces the fixture's rows (players dropped from a corrected list are removed), but a response with no player data leaves an earlier result alone. The daily cron removes rows past the window, removes stats for unrated games after 7 days, and empties the table when the option is 0; community ratings are never touched. A **Stats games** column ("4 of 6") shows how many rated games have stats, so G and A are never mistaken for full-season totals. Unknown values show —, a real 0 shows 0. Reports are limited to currently viewable threads in the anchor thread's forum/prefix; ignoring the thread starter does not exclude its ratings, while ignored authors' posts remain hidden in chat; each ratings thread is one match. No API calls. No names of voters are exposed; deleted users' ballots are excluded and cleaned up. Parsed ballots are removed on thread deletion or uninstall (the posts themselves stay); confirm storage rights and privacy with the owner.
- Delay is a viewing convenience, **not** site-wide spoiler protection. Normal threads, search, notifications, emails, other pages and user-authored contextual spoilers remain unfiltered. Provider latency is additional.

## Local development

```sh
php tests/test_match_state.php
php tests/test_free_first.php
php tests/test_ratings_report.php
php tests/test_ratings_threads.php   # needs pdo_sqlite
php tests/test_ballot.php
php tests/test_ratings_link.php
php tests/test_feed_cache.php
find upload -name '*.php' -exec php -l {} \;
node --check upload/js/sbt/matchday/matchday.js
python3 tests/sync_demo.py      # after editing matchday.js: demo.html embeds it verbatim
python3 tests/check_package.py
python3 package.py
```

Open `demo.html` in a browser (no API calls; line-ups and goals from Coventry City 2-0 Ipswich Town, 1 Dec 2026, with the substitution, chat, stats and ratings invented). Use delay, replay and Preview full-time for ratings. To run browser checks, install Playwright (`python3 -m pip install playwright; python3 -m playwright install chromium`), then `python3 tests/test_browser.py` and `python3 tests/test_feed_client.py` (the second drives the real network path against a fake XF 2.3 that rejects requests without a CSRF token). If Chromium is already installed elsewhere, set `CHROMIUM_PATH`. No proprietary XenForo code included.

## Staging acceptance (required before production)

- Install/upgrade archive, validate all XML, options, templates, native cron execution, custom theme, disable/uninstall with native posts intact.
- Test guest, member, banned/ignored author, private forum, locked thread, moderated/edited/deleted posts; verify no private data leaks and CDN does not cache personalised JSON. Native posting, CSRF, CAPTCHA, flood check, reply redirect and moderation must be tested with the real XF version.
- Check exact automatic prefix/node, ambiguous/no fixture, manual override, match remap, blank key and current-season free-plan coverage. Live data requires provider public-display and retention permission; club crests are deliberately omitted.
- Test simultaneous PHP workers and a fake or historical API response: atomic quota reservations, 95 cap, reset at UTC midnight, provider errors/rate-limit headers, no replay or voting HTTP calls; inspect actual quota dashboard.
- Compare live/30s/90s/180s views, VAR correction, replay bounds, edits, and ratings eligibility/CSRF/range. Check ratings-thread linking and ballot parsing on real threads, posting a ballot from the centre (flood check, CAPTCHA, moderation), and manual remap. Assess GDPR/privacy, licences and retention with owner.
- Load test expected concurrency (5-second feed); no production capacity claim. A lightweight incremental feed can follow if the existing server needs it.

## Branch policy

`main` is the canonical free-only version. Every feature must run on existing XenForo hosting without a paid service or subscription; optional data must remain usable within free quotas or gracefully degrade. Temporary task branches are for review and should be deleted after merging. Any future paid edition must live on a separate branch and must not remove or degrade free features in `main`.

## Scope / roadmap

No paid feature dependencies. Automatic creation of new forum threads, league tables, site-wide spoiler filtering, native rich-text composer/reactions, and perfect historical replay are deliberately deferred. Open issues for staging failures. Licence selection pending repository owner's decision.
