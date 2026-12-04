# Sky Blue Matchday — 0.1.0 Alpha

An independent XenForo 2.3 add-on for Sky Blues Talk (not affiliated with the forum). Existing match threads remain canonical. The add-on adds a dedicated live match centre, not a second chat database or a replacement for the forum.

**Status: staging candidate, NOT production-verified.** See `docs/REVIEW.md` for the latest review and `CHECKPOINT.md` for branch state. The PHP match projection and the actual UI JavaScript have been tested locally; no licensed XenForo instance, owner access, real API key or live API response was available. Verify all XenForo integration points on a staging installation first.

## Installation for the owner

1. Back up the forum database and files. Confirm XenForo 2.3.x and PHP 8.0+; test on a clone using the forum's actual style and add-ons.
2. In the staging Admin CP, open **Add-ons → Install/upgrade from archive**, select `SkyBlueMatchday-0.1.0-alpha.zip`, and install. This requires XenForo archive installation to be enabled and writable files. Alternatively extract the ZIP, merge the contents of `upload/` into the XenForo root, then install **Sky Blue Matchday** in Admin CP (or `php cmd.php xf-addon:install Sbt/Matchday`). The ZIP is manually assembled in XenForo's release layout, not exported by a running XF installation. If data import fails, stop and inspect the errors, don't enable the add-on on production.
3. Go to **Setup → Options → Sky Blue Matchday**. Leave it disabled while configuring. Enter the existing match thread ID (number at the end of its URL, e.g. `threads/example.12345/` → `12345`), a positive API-Football fixture ID, and the direct API-Sports API key. Find fixture IDs in the API-Football dashboard or use its `/fixtures` endpoint. API key stored in XenForo options, accessible to trusted admins; do not share it. Leave key blank to test chat-only mode, but a positive fixture ID is still required.
4. Enable the match centre. Open that thread and click **Open live matchday centre**. If the template modification does not match the custom style, check Appearance → Template modifications → `sbt_matchday_link`; the direct URL is `index.php?sbt-matchday/&thread_id=12345` for a non-friendly URL setup, or `/sbt-matchday/?thread_id=12345` for friendly URLs (relative to the board root).
5. Confirm the score is for the correct fixture and complete the staging acceptance checklist below. Only then consider a low-risk production pilot. Disable the option immediately if anything is wrong. Disable before switching fixtures and update both IDs together. Uninstall removes only the two add-on tables plus XF-managed add-on data; original threads/posts remain intact.

No Redis, npm build, separate server, cron, external JavaScript or external imagery is required. API requests are made only by the server; users never receive the API key. API-Football `fixtures?ids=...` includes embedded events/line-ups/statistics when available. An active viewer triggers refresh attempts; the SQL lease caps polling across workers. No background polling when no one is watching. A key and plan granting public display rights are required for live data. Do not assume an API subscription includes redistribution rights; check terms with the provider and site owner.

## How it works

- One active thread and fixture at a time, enabled explicitly by the admin.
- The view shows the latest 40 eligible visible native posts, refreshed every 5 seconds while foregrounded; ignores and entity visibility are checked on each response. Native post creation uses XenForo's existing reply endpoint, CSRF, permissions, CAPTCHA and moderation path; no direct post writes. The client never follows reply redirects or displays native response bodies. The composer is text-only; use the original thread for rich replies, attachments and moderation.
- Each football API response is projected into a whole-state snapshot after receipt. SQL selects only snapshots with `observed_at <= server_time - selected_delay`. Chat uses the same cutoff on post and last-edit dates. Delay 0–180 seconds, stored locally per browser, not a permanent account preference. Changing delay clears prior state and invalidates old requests. Pausing freezes the visible data. Delayed posts appear after their timestamp becomes eligible. Recently edited posts are withheld instead of showing their earlier version.
- Starting XI + substitutions/dismissals reconstruct current listed players, inherited formation slots only; no real-time tactical position tracking. Missing/unmatched changes are marked where detected. Score and stats come from provider snapshots, so VAR corrections can replace earlier values. Missing data is not invented.
- Provider polling is limited to once every 30 seconds around the match; slower far before/after and a 120-second retry after errors. About 240 requests per two live hours with continuous viewers (not per user). Snapshots retained for 48 hours and pruned during successful refresh. Provider coverage and latency vary; delaying observed data is conservative and may compound broadcast latency. Delayed feed does not guarantee synchronisation across different viewers' streams.
- Normal threads, alerts, search, widgets, emails and other pages are **not spoiler-filtered**. Native alert generation is unchanged. Chat plain text hides common quote/spoiler/media blocks but custom BBCode and contextual spoilers are not guaranteed hidden. Users can deliberately choose Live. This is a viewing convenience, not a security boundary.

## Staging acceptance checklist (not yet run)

- Archive installation, options rendering, template compile, link insertion, both URL modes, native dark/light styles; disable/uninstall with normal thread intact.
- Guest, normal member, ignored author, restricted forum, locked thread, moderated/deleted/edited posts. Ensure feed returns no private data and CDN/proxy does not cache personalised JSON. Test user bans, native spam controls and permissions.
- Verify actual reply submission, CSRF, flood check, CAPTCHA and pending moderation; native response formats may differ by XenForo version/add-ons. Check duplicate submission after ambiguous responses. Confirm JS never follows native redirects.
- Use a licensed live API key and historical fixture first; validate real response shape, scoring, card/substitution directions, VAR corrections, missing coverage and API limits. During a test match compare live/30s/90s browser windows. Verify error/recovery and changing fixture.
- Load test with expected concurrent viewers: each active viewer makes a request every ~5 sec and may load 100 native post entities. This is not a production capacity guarantee. Consider a permission-aware cache/incremental feed before a high-traffic fixture. Verify the lease under concurrency and quota usage.
- Check keyboard operation, mobile, accessibility, custom styles and no JavaScript errors on actual forum. Review privacy, licence and retention with owner.

## Local development and tests

`php tests/test_match_state.php` — pure PHP projection, delay, cards, substitutions, correction, missing data, redaction, poll timing.

`python tests/build_demo.py` — creates standalone fictional HTML using actual add-on templates/CSS/JS.

`python tests/test_browser.py` — Chromium/Playwright smoke test for live and delayed states, tabs, pause, demo compose and mobile width. Requires Python Playwright + Chromium at `/usr/bin/chromium` (adjust for other OS). No real reply is sent in demo.

`python package.py` — generates file integrity hashes and install archive. PHP `php -l` and `node --check` provide syntax checks. No proprietary XenForo code included.

## Next iterations

Admin fixture picker, automatic thread-to-fixture mapping, incremental permission-aware post feeds, match event markers in chat, native rich reply/quote/reaction controls, stronger spoiler mode, calibration based on goal arrival, load testing and opt-in fixture replay. Do not turn on site-wide spoiler suppression without a full design review.

References: https://docs.xenforo.com/devs/lets-build-an-add-on ; https://docs.xenforo.com/manual/configuration/add-ons ; https://www.api-football.com/documentation-v3 ; https://www.api-football.com/news/post/how-to-optimize-api-sports-calls-and-quota-usage
