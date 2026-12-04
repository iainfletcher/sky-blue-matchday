<?php
namespace Sbt\Matchday\Service;

/**
 * Everything the match centre knows about the forum's Player Ratings threads, and the one door
 * into its data that the separate Sky Blue Player Ratings add-on (Sbt/Ratings) may use.
 *
 * - The centre links to a match's ratings thread after full-time (forMatch).
 * - The ratings add-on, when this add-on is installed, asks for provider stats for a ratings
 *   thread's players (stats). Those exist only if the admin opted in to keeping them
 *   (sbtMatchStatDays > 0); otherwise the answer is empty and the ratings add-on shows none.
 *
 * Links are cached in xf_sbt_match_ratings_link. A match with no ratings thread yet is searched
 * at most once a minute.
 */
final class RatingsBridge
{
    public const SEARCH_SECONDS = 60;
    public const VERSION = 1;   // bumped if stats()'s signature or result changes

    /** The ratings thread id for a match thread, or null. $match: thread_id, title, post_date, node_id. */
    public static function forMatch($db, array $match, int $prefix, int $now, array $clubAliases = []): ?int
    {
        if ($prefix <= 0) return null;
        $id = (int)$match['thread_id'];
        $row = $db->fetchRow('SELECT ratings_thread_id,checked_at FROM xf_sbt_match_ratings_link WHERE match_thread_id=?', $id);
        if ($row && $row['ratings_thread_id'] !== null) {
            // A cached link is re-checked every time: the ratings thread may have been deleted, moved or retitled.
            $rt = self::thread($db, (int)$row['ratings_thread_id']);
            if ($rt && (int)$rt['node_id'] === (int)$match['node_id'] && (int)$rt['prefix_id'] === $prefix && RatingsLink::pick((string)$match['title'], [$rt], true, $clubAliases) === (int)$rt['thread_id']) return (int)$rt['thread_id'];
            $row = null;   // stale: search again now
        }
        if ($row && (int)$row['checked_at'] > $now - self::SEARCH_SECONDS) return null;
        $candidates = $db->fetchAll('SELECT thread_id,title FROM xf_thread WHERE node_id=? AND prefix_id=? AND discussion_state=? AND post_date BETWEEN ? AND ? ORDER BY post_date LIMIT 50',
            [(int)$match['node_id'], $prefix, 'visible', (int)$match['post_date'], (int)$match['post_date'] + 30 * 86400]);
        $found = RatingsLink::pick((string)$match['title'], $candidates, true, $clubAliases);
        self::store($db, $id, $found, $now);
        return $found;
    }

    /** The match thread for a ratings thread, or null. $ratings: thread_id, title, post_date, node_id. */
    public static function matchFor($db, array $ratings, int $matchPrefix, int $now, array $clubAliases = []): ?int
    {
        if ($matchPrefix <= 0) return null;
        $known = $db->fetchOne('SELECT match_thread_id FROM xf_sbt_match_ratings_link WHERE ratings_thread_id=?', (int)$ratings['thread_id']);
        if ($known !== false && $known !== null) {
            $m = self::thread($db, (int)$known);
            if ($m && (int)$m['node_id'] === (int)$ratings['node_id'] && (int)$m['prefix_id'] === $matchPrefix && RatingsLink::pick((string)$ratings['title'], [$m], false, $clubAliases) === (int)$m['thread_id']) return (int)$m['thread_id'];
            $db->query('DELETE FROM xf_sbt_match_ratings_link WHERE match_thread_id=?', (int)$known);   // stale
        }
        $candidates = $db->fetchAll('SELECT thread_id,title FROM xf_thread WHERE node_id=? AND prefix_id=? AND discussion_state=? AND post_date BETWEEN ? AND ? ORDER BY post_date LIMIT 50',
            [(int)$ratings['node_id'], $matchPrefix, 'visible', (int)$ratings['post_date'] - 30 * 86400, (int)$ratings['post_date']]);
        $found = RatingsLink::pick((string)$ratings['title'], $candidates, false, $clubAliases);
        if ($found) self::store($db, $found, (int)$ratings['thread_id'], $now);
        return $found;
    }

    /** A visible thread's id, title, node and prefix, or null. */
    private static function thread($db, int $id): ?array
    {
        $t = $db->fetchRow('SELECT thread_id,title,node_id,prefix_id FROM xf_thread WHERE thread_id=? AND discussion_state=?', [$id, 'visible']);
        return $t ?: null;
    }

    private static function store($db, int $match, ?int $ratings, int $now): void
    {
        $db->query('INSERT INTO xf_sbt_match_ratings_link (match_thread_id,ratings_thread_id,checked_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE ratings_thread_id=VALUES(ratings_thread_id),checked_at=VALUES(checked_at)', [$match, $ratings, $now]);
    }

    /**
     * For the ratings add-on: provider stats for a ratings thread's players, keyed by the bot's name.
     * $players: [['key'=>,'name'=>], ...]. Returns key => ['minutes','rating','goals','assists'] (each
     * possibly null = unknown) for players that match one provider player; [] when nothing is known,
     * retention is off, or the viewer can't see the linked match thread.
     */
    public static function stats(array $ratings, array $players): array
    {
        $o = \XF::options();
        $days = (int)($o->sbtMatchStatDays ?? 0);
        if ($days <= 0 || (int)$o->sbtMatchTeam <= 0) return [];
        $canView = static function (int $match): bool { $t = \XF::em()->find('XF:Thread', $match); return $t && $t->canView(); };
        return self::statsFrom(\XF::db(), $ratings, $players, (int)$o->sbtMatchAutoPrefix, (int)$o->sbtMatchTeam, time(),
            FixtureMatcher::parseAliases((string)($o->sbtMatchAliases ?? '')), $days, $canView);
    }

    /** stats() without XenForo, for tests. $canView(match thread id) is the viewer's permission check. */
    public static function statsFrom($db, array $ratings, array $players, int $matchPrefix, int $team, int $now, array $clubAliases = [], int $days = 3650, ?callable $canView = null): array
    {
        if ($days <= 0) return [];
        $match = self::matchFor($db, $ratings, $matchPrefix, $now, $clubAliases);
        if (!$match || ($canView && !$canView($match))) return [];
        $fixture = (int)$db->fetchOne('SELECT fixture_id FROM xf_sbt_match_thread WHERE thread_id=?', $match);
        if ($fixture <= 0) return [];
        // Retention is applied here too, not only by the daily cron.
        $rows = $db->fetchAll('SELECT player_id AS id,player_name AS name,minutes,rating,goals,assists FROM xf_sbt_match_player_stat WHERE fixture_id=? AND team_id=? AND player_name IS NOT NULL AND observed_at>=?', [$fixture, $team, $now - $days * 86400]);
        $byId = array_column($rows, null, 'id');
        $out = [];
        foreach (self::mapProvider($players, $rows) as $key => $pid) {
            $r = $byId[$pid];
            $num = static fn($v) => $v === null ? null : (int)$v;
            $out[$key] = ['minutes'=>$num($r['minutes']), 'rating'=>$r['rating'] === null ? null : (float)$r['rating'], 'goals'=>$num($r['goals']), 'assists'=>$num($r['assists'])];
        }
        return $out;
    }

    /**
     * Bot names -> provider player ids, for the stats columns. The provider usually writes
     * "B. Thomas-Asante": the same surname part and first initial must agree, and only a unique
     * match counts. Unmatched players just show "—" for stats.
     */
    public static function mapProvider(array $players, array $provider): array
    {
        $sig = static function (string $name): array {
            $w = explode(' ', RatingsLink::words($name));
            return [count($w) > 1 ? substr($w[0], 0, 1) : '', implode(' ', count($w) > 1 ? array_slice($w, 1) : $w), implode(' ', $w)];
        };
        $out = [];
        foreach ($players as $p) {
            [$i, $rest, $full] = $sig($p['name']); $hits = [];
            foreach ($provider as $q) {
                [$qi, $qrest, $qfull] = $sig((string)($q['name'] ?? ''));
                if ($qfull === $full || ($qrest === $rest && $qi !== '' && $qi === $i)) $hits[(int)$q['id']] = true;
            }
            if (count($hits) === 1) $out[$p['key']] = array_key_first($hits);
        }
        return $out;
    }

}
