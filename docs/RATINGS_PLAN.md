# Plan: work alongside the forum's Player Ratings threads

Branch `claude/ratings-thread-integration`. Status: **built, then split into its own add-on (Sky Blue Player Ratings 0.1.0 Alpha), not yet on staging.** The owner answered section 6 on 4 Dec 2026: latest counts; **no half marks**; partial ballots count; no closing time; nicknames yes; no private path. Sections 1–8 are the plan as written; section 9 says where the build differed, and section 10 covers the split into its own add-on, and **section 11 the fixes from the PR #7 review**. Later sections win where they disagree.

## 1. What the forum already does (checked 4 Dec 2026, public pages only)

- **Prefix 14, "Player Ratings", in node 7**, alongside the Match Thread prefix (4). The forum list has a filter for it: `/forums/coventry-city-general-chat.7/?prefix_id=14`.
- **Started by "Nick"** (member 1, the same account that starts match threads), so it's automated. It posts about 3 minutes after the hour following full time:
  - Leeds 3-0 Coventry, Sat 28 Nov, 3pm kick-off: posted 17:03:02 UTC.
  - Coventry 2-0 Ipswich, Tue 1 Dec, 8pm kick-off: posted 22:03:01 UTC.
- **Title** (as listed in the forum): `Coventry City 2-0 Ipswich Town - Tue 1st December`. (An earlier draft of this plan quoted the page's `<title>` text, which differs.) Thread 182074; that match's match thread is 182049.
- **Only two ratings threads exist so far** (182062 Leeds, 182074 Ipswich): the bot is new. So there is almost no history to backfill, and the report fills up from now on.
- **Opening post** (verbatim structure):
  ```
  Coventry City 2-0 Ipswich Town
  Half-time: 1-0 | Premier League, Gameweek 13 | Tue 1st December 2026
  Coventry City: Brandon Thomas-Asante 42', Brandon Thomas-Asante 88'
  How did they do? Copy the list below, give each player a score out of 10 and pick your man of the match.
  Starting XI
  Carl Rushworth: /10
  ... (11 lines)
  Subs
  Ephron Mason-Clark (on 77'): /10
  ... (only subs who came on)
  Man of the match:
  ```
  It lists **Coventry only**, so it agrees with our Coventry-only rule.
- **How members use it.** Ipswich: 30 replies, 8 full ballots, the rest chat. Leeds: 28 replies, 6 full ballots, plus 1 partial ("Hamer - 10/10").
  - Each thread has one decimal ballot (e.g. 6.5).
  - MOTM is sometimes written as free text ("Torp, superb in the first half").
  - Many replies are discussion or quotes of other ballots.
  - There are no published averages: the ratings sit in posts and nobody adds them up.
- **The league is the Premier League** (2026/27), not the Championship, as earlier notes assumed. That changes the API coverage question; see section 7.

## 2. The problem with what we built

0.3.0 has its own ratings: a Ratings tab with dropdowns, stored in `xf_sbt_match_rating` and `xf_sbt_match_motm`. That makes **two places to rate the same match**:
- Votes in the centre are invisible in the thread.
- Ballots in the thread are invisible to the centre.

The community splits, and neither set of numbers is complete. The thread is the established habit. The centre should feed into it, not compete with it.

## 3. Recommendation: the thread is the record; the centre reads and writes it

**Principle:** a rating counts only if it is a post in the Player Ratings thread. The add-on does two things:
1. **Reads** the thread: it parses ballots into a cache table, which feeds averages, MOTM counts, the report and "Forum − stats".
2. **Writes** to it: the centre's Ratings tab becomes a ballot form that posts an ordinary reply in the bot's exact format, using XenForo's normal reply flow (permissions, CAPTCHA, moderation, flood control). It is the same mechanism as the centre's chat box. A ballot from the centre then looks identical to a hand-typed one, and everyone in the thread sees it.

**What we keep:**
- the Coventry-only rule;
- the report page, with all its columns (avg per match, matches, ratings, vote-weighted, Stats rating, Forum − stats, Stats games, G, A) and the season filter;
- the "rating held back until you've rated" nudge;
- opt-in provider-stat storage;
- the delay and spoiler rules: the Ratings tab still opens only after full time plus the longest delay.

**What changes:** votes stop being separate database rows that people submit directly. They become **parsed from posts**, so the existing vote tables become a cache. 0.3.0 has never been installed, so no migration of live data is needed.

**What we gain:** history. The parser can read **every past Player Ratings thread**. On day one the report shows this season, and earlier ones if the prefix goes back that far, instead of starting empty.

## 4. How it would work

### 4.1 Linking a ratings thread to its match
- **Candidates:** threads in the configured node with the ratings prefix (new option, preset 14).
- **Match to the match thread** (prefix 4) and the fixture by three tests: same opponent (with the existing aliases), same date (the date in the title; the post date is within 24 hours of kick-off), and the score in the title agreeing with the provider's when a fixture is known.
- **No unique match, no link.** It fails closed, as fixture discovery already does.
- **Store** `xf_sbt_match_rating_thread (ratings_thread_id PK, match_thread_id NULL, fixture_id NULL, kickoff, opponent)`. An admin can override a link by thread ID (an option, like the manual fixture override).
- **Without an API key** (chat-only mode) the link uses title and date alone, so ratings still work with no provider at all.

### 4.2 The player list
- It comes from the **bot's opening post**: lines matching `Name[ (on N')]: /10` between "Starting XI" and "Man of the match". It records starters versus subs and sub minutes.
- This list is the ballot. It removes the guesswork of the provider's line-ups and abbreviated names ("B. Thomas-Asante").
- **Player key:** the name as the bot writes it ("Brandon Thomas-Asante"). The bot is consistent, so names are stable across matches.
- **Linking to provider stats** (Stats rating, G, A) is optional. It matches surname plus first initial against the fixture's player list, and leaves unmatched players blank rather than guessing.

### 4.3 Parsing ballots
- **Scope:** visible posts only (`message_state = visible`), excluding the opening post. Quotes (`[QUOTE]…[/QUOTE]`) are removed first, so quoting someone else's ballot never counts.
- **Rating lines:** `<name> [ (on …)] <: or - or –> <number>[/10]`.
  - The name is matched to the list by full name, surname, or a unique alias ("BTA", "MvE" from an editable alias list, like the opponent aliases).
  - The number must be 1–10. Halves allowed? See Q2.
  - Unmatched or ambiguous names are ignored, never guessed.
- **MOTM:** the text after `Man of the match:` (or `MOTM`), matched to the list the same way. Free text that matches nobody counts as no MOTM vote.
- **One ballot per member per match:** the **latest** visible ballot post counts (see Q1). Edits re-parse, and deleting the post removes the ballot.
- **Partial ballots** count for the players they mention (see Q3).
- **Cache tables** replace 0.3.0's vote tables:
  - `xf_sbt_ballot (ratings_thread_id, user_id, post_id, parsed_at)`
  - `xf_sbt_ballot_score (ratings_thread_id, user_id, player_key, rating DECIMAL(3,1))`
  - `xf_sbt_ballot_motm (ratings_thread_id, user_id, player_key)`

  They are rebuildable at any time from the posts. Nothing is lost if they are emptied.

### 4.4 Keeping the cache in step
**Recommended: lazy sync plus daily reconcile. No hooks into XenForo's post saving.**
- **On view:** when the Ratings tab or the report is viewed, the thread is re-synced if it is older than 30 seconds. One indexed query finds posts with `post_date` or `last_edit_date` newer than the last sync, and the set of visible post IDs catches deletions. That is cheap for 30–60-post threads.
- **Daily cron:** reconcile every ratings thread changed in the last 14 days. Run a one-off **backfill** from the Options page (batched, about 50 threads per run) for history.
- **Why not post-save listeners?** They are the "proper" XenForo way and update instantly. But they put add-on code on every post save sitewide, on a forum we don't own. The lazy approach only ever reads posts. Revisit if staging shows the sync cost matters.

### 4.5 The centre's Ratings tab
- **Before the ratings thread exists** (it appears about 8 minutes after full time): "Ratings open when the Player Ratings thread is posted", with no form.
- **Once linked,** the tab shows:
  - the player list from the bot, with dropdowns (1–10, plus halves if Q2 allows) and an MOTM choice;
  - a **"Post my ratings"** button. It builds exactly the bot's format (`Carl Rushworth: 7/10` … `Man of the match: Brandon Thomas-Asante`) and an optional comment box underneath, then submits through the thread's normal reply endpoint, like the chat box.
  - If you already have a ballot, a note "you rated this match in post #N; posting again replaces it". With Q1 = latest counts, that's exactly true.
- **Averages per player** come from the parsed ballots (thread plus centre alike), with the number of ballots and MOTM counts. The provider's rating shows after you've posted, as now.
- **A link to the ratings thread** ("Open the Player Ratings thread").
- **Guests and members without permission to reply:** they see the averages but no form, the same as the chat box.

### 4.6 Report
- It is the same page, now built from parsed ballots. The "match" grain is a ratings thread, and a member's ballot counts once per match.
- History appears after the backfill.
- Rows are keyed by the bot's player name. Players with no provider match show "—" for the stats columns, as now.

### 4.7 Safety and the forum's existing setup
- **No new posts by the add-on itself:** members post their own ballots. The bot's threads are never edited.
- **Off switch:** if the ratings prefix option is 0, or no ratings thread links, the Ratings tab says so and links to the forum. Nothing else changes.
- **Uninstall** drops only the cache tables. Ballots are ordinary posts and stay.

## 5. Build order (each step separately testable)

1. **Parser** (pure PHP, no XenForo): opening-post list, ballots, MOTM, aliases, quotes, decimals, partials, odd separators. Tested against the two real threads (saved as fixtures with usernames removed) and invented edge cases.
2. **Thread linker:** title and date parsing, opponent aliases, fail-closed tests.
3. **Cache tables, sync and cron:** fake-DB tests for edit, delete and reconcile; the backfill admin action.
4. **Ratings tab:** form, ballot formatting (round-trip test: format a ballot, then parse it back, and the result must match), posting via the reply flow, "already rated" state. Browser test in the demo.
5. **Report** switched to ballots, with a backfill note. The existing report tests are adapted.
6. **Remove 0.3.0's direct-vote endpoint and tables:** `actionVote`, `xf_sbt_match_rating`, `xf_sbt_match_motm`, and the rated-player identity table (replaced by the bot's names). Do this last, so nothing is lost mid-way.
7. **Docs, demo** (real subs from the Ipswich ratings thread), screenshots, version 0.4.0.

## 6. Decisions for the owner

1. **Several ballots from one member: latest counts, or first counts?** I recommend **latest**, so people can correct a ballot and the centre's "post again to replace" works.
2. **Half marks (6.5)?** About 1 in 7 ballots uses them. I recommend **accepting .5** and storing to one decimal place.
3. **Partial ballots (one or two players) count?** I recommend **yes, for the players named**. "Hamer - 10/10" is a real rating. The report's "Ratings" count stays honest because it counts per player.
4. **Late ballots: is there a closing time?** I recommend **none**, matching the thread. Offer a cutoff (e.g. 7 days) as an option, off by default.
5. **Nicknames.** I recommend seeding an editable list from usage (BTA, MvE, Saka?).
6. **Keep a centre-only rating path for people who don't want to post?** I recommend **no**. That's the split we're removing.

**Answers (4 Dec 2026):**
1. Latest counts, applied per player and to MOTM separately, so a later "Pinnock was MOTM" doesn't wipe an earlier full ballot.
2. No half marks: a "6.5/10" line is ignored; the rest of that ballot counts.
3. Partial ballots count.
4. No closing time.
5. Nicknames yes. Defaults seeded from real posts: BTA, MvE, JDS, Tats, Gus, and **Ogbo = Gboho** (not Onyeka).
6. No private path.

## 7. Risks and unknowns

- **The bot's format may change.** The parser keys on "Starting XI", "Subs", "Man of the match" and `: /10`. If those change, linking fails closed. The tab then shows "ratings thread format not recognised" and the thread link, and the parser tests show exactly what broke.
- **Whose bot is it?** If it's a third-party add-on or an external script, its owner could change the format or the timing. Worth asking the forum owner.
- **Parsing will miss some ballots.** Free text such as "Rudoni MOTM for me" may or may not count, depending on Q6 and the alias rules. Expect roughly 90–95% of what a human would count. A "ballots counted: N" figure in the tab keeps it honest.
- **Name collisions:** two players with the same surname (e.g. "Thomas", against Bobby Thomas and Thomas-Asante). That's why matching prefers the full name, then a unique surname, then aliases, and ignores anything ambiguous. There is a test for the Thomas case.
- **Premier League, not the Championship.** Provider coverage for player stats and xG is likely better. But **the free plan's access to the current season is the open question**: free keys have been limited to older seasons before. Ratings from the thread don't depend on the API at all, which is a point in this plan's favour.

## 8. Why this plan might be wrong

- **It treats posts as the record.** If the owner prefers private ratings ("I don't want my scores in the thread"), the centre-only path has to stay, and the split comes back. Q6 is the real fork.
- **The ballot volume is small:** 6–8 per match. The value is in **history** and **adding things up** (which nobody does now), not in volume. If the owner doesn't care about averages, the simplest useful integration is just a link from the Ratings tab to the thread, and none of the parsing.
- **Lazy sync is my preference, not XenForo's norm.** A XenForo developer may prefer entity listeners, and they'd be right that it's more conventional.

## 9. As built (0.4.0 Alpha)

Code: `Service/Ballot.php` (parse, tally, format, provider mapping), `Service/RatingsLink.php` (titles), `Service/RatingsThreads.php` (registry, sync, summary, catch-up), `Service/RatingsReport.php`, `Pub/Controller/Matchday.php` (`ratingsPayload`, `actionReport`), `Cron/Cleanup.php`, and `renderRatings` / `postBallot` in `matchday.js`. Tests: `test_ballot.php`, `test_ratings_link.php`, `test_ratings_threads.php` (runs the real queries on SQLite), `test_ratings_report.php`, and the Ratings part of `test_browser.py`.

Differences from the plan:
- **Linking** uses teams (in order, with the club aliases) plus day and month from the two titles. It doesn't check the score against the provider, so it works the same with or without an API key. Exactly one candidate must match, or nothing links. There's no admin override yet; add one if staging finds a title the linker misses.
- **Tables:** `xf_sbt_rating_thread` (registry: match thread, player list as JSON, fixture and provider-id map, sync time, ballot count), `xf_sbt_rating_search` (throttles the search for a match with no ratings thread to once a minute), `xf_sbt_ballot_score`, `xf_sbt_ballot_motm`. Scores are whole numbers (owner: no half marks), so there's no `xf_sbt_ballot` table; the post id sits on each row.
- **Sync** re-reads every visible post of the thread (at most every 15s, when the Ratings tab is open) instead of tracking changes incrementally. It's one query over 30–60 posts, and it can't miss an edit or deletion. The report and the daily cron call `catchUp`: register ratings threads nobody has opened (linked back to their match thread), then re-read threads with new posts or not read for a day. The cron does 200 a run, so there's no separate backfill button. An edit with no new post is picked up by the next view of the tab or the daily re-read.
- **Spoilers:** the ratings thread's title carries the score, so the tab says "waiting" until the thread is at least 180s old (the longest delay), and only shows it to members who can view it.
- **Chat-only mode:** the Ratings tab works without match data. Provider stats lines and the report's stats columns need an API key and the opt-in stats retention, as before.
- **Posting** uses XenForo's own `threads/add-reply` with the member's CSRF token, so flood checks, moderation and permissions apply. A CAPTCHA or other refusal shows the forum's error and points to the thread.
- **Removed:** 0.3.0's vote endpoint, `Service/Votes.php`, and the tables `xf_sbt_match_rating`, `xf_sbt_match_motm`, `xf_sbt_match_rated_player`. The upgrade originally dropped them; since the PR #7 review it leaves them untouched (section 11).
- **New options:** *Player Ratings prefix* (`sbtMatchRatingsPrefix`, default 14; 0 turns the integration off) and *Player nicknames* (`sbtMatchPlayerAliases`, seeded from real posts).

Known gaps: a "Man of the match:" label followed on the next line by a comment that names a player could be read as an MOTM vote; one-line corrections ("Correction: Rushworth 8") aren't read, since a rating must start its line; the parser's success rate on real threads is measured on only two threads.

## 10. Split into a separate add-on (owner's decision, 4 Dec 2026)

The owner asked for ratings to be "a separate add-on entirely from the live match centre". Their choices, from four options each:
1. **Where:** a panel at the top of each Player Ratings thread (not a separate page), plus the season report.
2. **The centre:** no Ratings tab; after full-time a "Rate the players" link to the thread.
3. **Provider stats:** optional, shown only when Sky Blue Matchday is installed and keeping them.
4. **Code:** same repository, a second add-on with its own installer.

What changed from section 9:
- **Sky Blue Player Ratings (`Sbt/Ratings`)** holds `Service/Ballot.php` (unchanged rules), `Service/Threads.php` (registry, sync, summary, catch-up; no match linking, since it runs in the ratings thread itself), `Service/Report.php`, `Pub/Controller/Ratings.php` (`summary` JSON and `report`), `Cron/Cleanup.php`, the `thread_view` modification `sbt_ratings_panel`, and `js/sbt/ratings/ratings.js`. Tables `xf_sbt_ratings_thread`, `xf_sbt_ratings_score` and `xf_sbt_ratings_motm` (section 9's `xf_sbt_rating_*` / `xf_sbt_ballot_*` were never released). Options: enable (off on install), forum 7, prefix 14, nicknames.
- **Sky Blue Matchday** keeps `Service/RatingsLink.php` (titles) and the new `Service/RatingsBridge.php`, which:
  - finds the match's ratings thread for the link, cached in `xf_sbt_match_ratings_link` and searched at most once a minute;
  - is the only door the ratings add-on uses into its data (`RatingsBridge::stats`). That maps the ratings thread to its match thread (by title), then to the fixture, then to kept provider stats by player name (`mapProvider`, unique matches only).

  `xf_sbt_match_player_stat` gained `player_name` for this. Rows kept before 0.4.0 have no name, so they match nothing.
- **Coupling is one-way and guarded.** The ratings add-on calls the bridge only if `\XF::isAddOnActive('Sbt/Matchday', 40010)` and the class exists, and any exception means "no stats". `tests/check_package.py` fails if anything else in `Sbt/Ratings` mentions `Sbt\Matchday`.
- **Posting** goes to `threads/add-reply` as before. The panel then follows XenForo's redirect to the new post.
- **Spoilers:** the centre's link is built without the title (the slug would carry the score). It appears only when the viewer's delayed feed is at full-time, and the ratings thread is at least 180s old.

Why this might be wrong:
- **The stats link is title matching twice over** (ratings thread to match thread to fixture). That's two places to fail closed, and both show "no stats" rather than wrong stats.
- **The panel adds a JSON request** on every view of a ratings thread. A class extension on XenForo's thread controller could inline the data. But that hooks into code we don't own, which is the thing the separate add-on was meant to avoid.

## 11. Fixes from the PR #7 review (4 Dec 2026)

The reviewer (the other agent) approved the split and asked for five fixes. All were agreed and made:
1. **Security token on the panel's request.** XenForo 2.3 rejects `_xfResponseType=json` without `_xfToken`, GETs included. We knew this from PR #2 and missed it here. `ratings.js` now sends a fresh token on every request and says "session expired" on a 400. `tests/test_ratings_client.py` drives the real fetch path against a fake XenForo that rejects missing or stale tokens, rotates the token before posting, and runs with no match centre.
2. **Sync under a lock.** `Threads::sync` now:
   - locks the registry row (`SELECT … FOR UPDATE`) before reading anything, and checks freshness again under the lock, so two viewers can't rebuild at once (no deadlock, and an older read can't overwrite a newer one);
   - re-reads the bot's opening post each time, so a corrected roster is picked up; if it stops parsing, the thread shows as unrecognised rather than keeping a stale list.

   A failed rebuild shows the last good figures (logged). Catch-up no longer rebuilds deleted threads.
3. **Ballot rules fail closed.**
   - A post with a quote tag left over after unquoting counts for nothing (unclosed, stray or too deeply nested).
   - MOTM counts only when exactly one player is named, so "between Grimes and BTA" is no vote rather than Grimes.
   - The report keeps MOTM-only votes: the player is listed with his MOTM count and no invented average.
   - The panel and the report both leave out deleted members.
4. **Stats bridge boundary.**
   - Cached links are re-checked on every use: both threads must exist, be visible, be in the right forum and prefix, and still pair by title. Otherwise the link is dropped and searched again.
   - Searches skip hidden threads.
   - Stats are read only if the viewer can see the linked match thread, and only within the retention window (enforced at read time, not just by the cron).
   - The cron removes links when either thread is deleted.
   - The ratings add-on's discovery of the centre (`isAddOnActive` / `class_exists`) is inside the try/catch too.
5. **No destructive upgrade.** Matchday's install and upgrade no longer drop 0.3.0's vote tables. They are left in place, unused; only a deliberate uninstall removes them. `check_package.py` fails if any install or upgrade drops a table.

Still true: none of this has run on MySQL or a real XenForo. On SQLite, `FOR UPDATE` is stripped (SQLite locks the whole database per write), so the race test checks the re-check logic, not MySQL's row locking.
