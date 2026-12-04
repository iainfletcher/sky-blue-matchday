<?php
namespace Sbt\Ratings\Service;

/**
 * The forum's Player Ratings threads as the record of ratings (docs/RATINGS_PLAN.md).
 * Reads posts only: it never writes to XenForo's own tables. Ballots are parsed into
 * xf_sbt_ratings_score / xf_sbt_ratings_motm, which can be emptied and rebuilt at any time.
 * Callers decide which threads are ratings threads (forum and prefix options) and check permissions.
 */
final class Threads
{
    public const SYNC_SECONDS = 15;     // a thread is re-read at most this often

    private $db;
    private array $aliases;

    public function __construct($db, array $playerAliases = [])
    {
        $this->db = $db; $this->aliases = $playerAliases;
    }

    /** "Full Name = nick, nick" lines -> ['Full Name'=>['nick',...]] (names kept as written). */
    public static function parseAliases(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (!str_contains($line, '=')) continue;
            [$full, $names] = explode('=', $line, 2);
            $full = trim($full); if ($full === '') continue;
            foreach (explode(',', $names) as $n) if (($n = trim($n)) !== '') $out[$full][] = $n;
        }
        return $out;
    }

    /** The registry row for a ratings thread, registering it (and re-reading an unrecognised opening post) as needed. */
    public function get(int $thread): ?array
    {
        $row = $this->db->fetchRow('SELECT * FROM xf_sbt_ratings_thread WHERE thread_id=?', $thread);
        if (!$row || $row['players'] === null) {
            $this->register($thread);
            $row = $this->db->fetchRow('SELECT * FROM xf_sbt_ratings_thread WHERE thread_id=?', $thread);
        }
        return $row ?: null;
    }

    /** Record a ratings thread and read its player list from the bot's opening post. */
    public function register(int $thread): void
    {
        $t = $this->db->fetchRow('SELECT t.thread_id,p.message FROM xf_thread t INNER JOIN xf_post p ON p.post_id=t.first_post_id WHERE t.thread_id=?', $thread);
        if (!$t) return;
        $players = Ballot::template((string)$t['message']);
        $this->db->query('INSERT INTO xf_sbt_ratings_thread (thread_id,players,synced_at,ballots) VALUES (?,?,0,0) ON DUPLICATE KEY UPDATE players=VALUES(players)',
            [$thread, $players ? json_encode($players, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null]);
    }

    public static function players(array $row): ?array
    {
        $p = isset($row['players']) && $row['players'] !== null ? json_decode((string)$row['players'], true) : null;
        return is_array($p) && $p ? $p : null;
    }

    /**
     * Re-read the thread and rebuild its ballots. Every post is re-parsed, so edits and deletions are
     * always reflected; a thread of 30–60 posts costs one query and a few ms.
     *
     * Concurrency: the registry row is locked (FOR UPDATE) before anything is read, and freshness is
     * checked again under the lock. So two viewers can't rebuild at once (no deadlock between their
     * DELETE/INSERTs), and a slower, older read can't overwrite a newer one. The bot's opening post is
     * re-read too, so an edited roster (a corrected sub) is picked up; if it stops parsing, the thread
     * shows as unrecognised rather than keeping a list that no longer matches the post.
     */
    public function sync(array $row, int $now, bool $force = false): array
    {
        if (!self::players($row)) return $row;
        if (!$force && (int)$row['synced_at'] > $now - self::SYNC_SECONDS) return $row;
        $id = (int)$row['thread_id'];
        $this->db->beginTransaction();
        try {
            $locked = $this->db->fetchRow('SELECT * FROM xf_sbt_ratings_thread WHERE thread_id=? FOR UPDATE', $id);
            // Someone else rebuilt it while we waited (or since the caller read the row): use theirs.
            if (!$locked || (int)$locked['synced_at'] > $now - self::SYNC_SECONDS || ($force && (int)$locked['synced_at'] !== (int)$row['synced_at'])) {
                $this->db->commit();
                return $locked ?: $row;
            }
            $first = $this->db->fetchOne('SELECT p.message FROM xf_thread t INNER JOIN xf_post p ON p.post_id=t.first_post_id WHERE t.thread_id=?', $id);
            $players = $first === false ? null : Ballot::template((string)$first);
            $json = $players ? json_encode($players, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null;
            $ballots = [];
            if ($players) {
                $posts = $this->db->fetchAll('SELECT p.post_id,p.user_id,p.message FROM xf_post p INNER JOIN xf_thread t ON t.thread_id=p.thread_id WHERE p.thread_id=? AND p.message_state=? AND p.post_id<>t.first_post_id AND p.user_id>0 ORDER BY p.post_date,p.post_id', [$id, 'visible']);
                $ballots = Ballot::tally($posts, $players, $this->aliases);
            }
            $this->db->query('DELETE FROM xf_sbt_ratings_score WHERE thread_id=?', $id);
            $this->db->query('DELETE FROM xf_sbt_ratings_motm WHERE thread_id=?', $id);
            foreach ($ballots as $user => $b) {
                foreach ($b['scores'] as $key => $score) $this->db->query('INSERT INTO xf_sbt_ratings_score (thread_id,user_id,player_key,rating,post_id) VALUES (?,?,?,?,?)', [$id, $user, $key, $score, $b['post_id']]);
                if ($b['motm'] !== null) $this->db->query('INSERT INTO xf_sbt_ratings_motm (thread_id,user_id,player_key,post_id) VALUES (?,?,?,?)', [$id, $user, $b['motm'], $b['post_id']]);
            }
            $this->db->query('UPDATE xf_sbt_ratings_thread SET players=?,synced_at=?,ballots=? WHERE thread_id=?', [$json, $now, count($ballots), $id]);
            $this->db->commit();
        } catch (\Throwable $e) { $this->db->rollback(); throw $e; }
        return ['players'=>$json, 'synced_at'=>$now, 'ballots'=>count($ballots)] + $row;
    }

    /** The thread's panel: players in the bot's order with averages, counts and the viewer's own ballot. */
    public function summary(array $row, int $user): array
    {
        $id = (int)$row['thread_id']; $players = self::players($row) ?? [];
        $scores = []; foreach ($this->db->fetchAll('SELECT s.player_key,AVG(s.rating) AS average,COUNT(*) AS count,MAX(CASE WHEN s.user_id=? THEN s.rating END) AS mine FROM xf_sbt_ratings_score s INNER JOIN xf_user u ON u.user_id=s.user_id WHERE s.thread_id=? GROUP BY s.player_key', [$user, $id]) as $r) $scores[$r['player_key']] = $r;
        $motm = []; foreach ($this->db->fetchAll('SELECT m.player_key,COUNT(*) AS count,MAX(CASE WHEN m.user_id=? THEN 1 ELSE 0 END) AS mine FROM xf_sbt_ratings_motm m INNER JOIN xf_user u ON u.user_id=m.user_id WHERE m.thread_id=? GROUP BY m.player_key', [$user, $id]) as $r) $motm[$r['player_key']] = $r;
        $out = [];
        foreach ($players as $p) {
            $s = $scores[$p['key']] ?? null; $m = $motm[$p['key']] ?? null;
            $out[] = $p + ['average'=>$s ? round((float)$s['average'], 1) : null, 'count'=>$s ? (int)$s['count'] : 0,
                'mine'=>$s && $s['mine'] !== null ? (int)$s['mine'] : null, 'motm'=>$m ? (int)$m['count'] : 0, 'myMotm'=>$m ? (bool)$m['mine'] : false];
        }
        $myPost = $user ? $this->db->fetchOne('SELECT MAX(post_id) FROM (SELECT post_id FROM xf_sbt_ratings_score WHERE thread_id=? AND user_id=? UNION ALL SELECT post_id FROM xf_sbt_ratings_motm WHERE thread_id=? AND user_id=?) x', [$id, $user, $id, $user]) : null;
        // Ballots by members who still exist, the same rule as the season report.
        $ballots = (int)$this->db->fetchOne('SELECT COUNT(DISTINCT x.user_id) FROM (SELECT user_id FROM xf_sbt_ratings_score WHERE thread_id=? UNION ALL SELECT user_id FROM xf_sbt_ratings_motm WHERE thread_id=?) x INNER JOIN xf_user u ON u.user_id=x.user_id', [$id, $id]);
        return ['players'=>$out, 'ballots'=>$ballots, 'myPostId'=>$myPost ? (int)$myPost : null];
    }

    /**
     * Register ratings threads nobody has opened yet, and re-read ones with new posts or not read for a day.
     * The report calls this with a small limit; the daily cron with a large one (the first run is the backfill).
     */
    public function catchUp(int $node, int $prefix, int $now, int $limit): int
    {
        if ($node <= 0 || $prefix <= 0) return 0;
        $done = 0;
        foreach ($this->db->fetchAll('SELECT t.thread_id FROM xf_thread t LEFT JOIN xf_sbt_ratings_thread r ON r.thread_id=t.thread_id WHERE t.node_id=? AND t.prefix_id=? AND t.discussion_state=? AND r.thread_id IS NULL ORDER BY t.post_date DESC LIMIT '.(int)$limit, [$node, $prefix, 'visible']) as $t) {
            $this->register((int)$t['thread_id']); $done++;
        }
        $left = max(0, $limit - $done);
        if ($left) foreach ($this->db->fetchAll('SELECT r.* FROM xf_sbt_ratings_thread r INNER JOIN xf_thread t ON t.thread_id=r.thread_id WHERE t.node_id=? AND t.prefix_id=? AND t.discussion_state=? AND r.players IS NOT NULL AND (r.synced_at=0 OR t.last_post_date>r.synced_at OR r.synced_at<?) ORDER BY t.last_post_date DESC LIMIT '.(int)$left, [$node, $prefix, 'visible', $now - 86400]) as $row) {
            $this->sync($row, $now, true); $done++;
        }
        return $done;
    }
}
