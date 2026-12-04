# Sky Blue Matchday

Two independent XenForo 2.3 add-ons for Sky Blues Talk. Both use existing forum accounts and posts, with no additional subscription required.

| Add-on | What it does |
| --- | --- |
| **Matchday** (0.4.1 alpha) | Live match chat, personal broadcast delay (0–180s), pause and replay, mobile Chat/Match view. Optional scores, line-ups, events and player stats. |
| **Player Ratings** (0.1.0 alpha) | Ratings form, averages, man of the match and season reports inside existing Player Ratings threads. No API key needed. |

Install either or both. Matchday links to the ratings thread after full-time. Player Ratings can optionally include stored match statistics.

**Alpha software:** automated checks pass on the reviewed build, but installation and load have not yet been tested on a real XenForo server. Use staging first.

## Install

1. Back up the forum and use a staging copy running XenForo 2.3 and PHP 8+.
2. Open the [latest successful build](https://github.com/iainfletcher/sky-blue-matchday/actions/workflows/checks.yml), download the `SkyBlue-installers` artifact and extract it. GitHub may require sign-in.
3. In Admin CP → Add-ons → Install/upgrade from archive, select the enclosed ZIP for the add-on you want. Alternatively, extract its `upload/` contents into the XenForo root and install via Admin CP.
4. Check the imported templates and options before enabling.

Both add-ons install disabled, with Sky Blues Talk settings already filled in.

## Configure

**Matchday:** Setup → Options → Sky Blue Matchday. Enable the centre and open a match thread. The presets are forum 7, Match Thread prefix 4 and Coventry team ID 1346. Leave the API key blank for chat-only mode. Adjust the viewer poll interval if needed (default 5s; quiet threads slow down). The **Open live matchday centre** link appears in eligible threads.

**Player Ratings:** Setup → Options → Sky Blue Player Ratings. Enable the add-on. Forum 7 and Player Ratings prefix 14 are preset. The panel appears in ratings threads and the daily cron builds the season report from existing posts. Edit the nickname list if necessary.

### Optional live football data

Create a dedicated free key at [API-Football](https://dashboard.api-football.com/) and enter it in Matchday's options. Verify current-season coverage and public-display rights first. The add-on caps requests at 95 per UTC day and spaces them by at least eight seconds. No key or exhausted quota? Chat still works. Leave historical provider-stat retention at 0 unless storage rights are confirmed.

### Upgrades and rollback

Disable either add-on to remove its interface without deleting native posts. Back up before uninstalling: uninstall deletes its own tables. Upgrades from 0.3.0 preserve the old voting tables, but new ratings are derived from forum posts. Releases 0.2.0 and earlier used incorrect version IDs; plan a migration rather than assuming an in-place upgrade.

## How it works

- Matchday checks native post visibility, applies each viewer's delay and refreshes the chat. Scores and match events share the same delay. Ordinary forum pages and alerts may still spoil the result.
- Player Ratings reads whole-number scores and MOTM choices from members' posts. The latest score per member/player counts, partial ballots are allowed, and quoted scores are ignored. The panel submits a normal forum reply. Season averages weight each rated match equally; missing provider statistics remain unknown.

## Development

Open `demo.html` and `demo-ratings.html` locally for illustrative demos (no live API calls). Build both ZIPs with `python3 package.py`. See [maintainer notes](docs/MAINTAINERS.md) for tests, retention, permissions and the staging checklist.

`main` is the free-only edition. Any future paid features belong on a separate branch. No affiliation with Sky Blues Talk; software licence to be agreed by the repository owner.
