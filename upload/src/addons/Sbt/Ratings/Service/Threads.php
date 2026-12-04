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
     * Re-read the thread's visible posts and rebuild its ballots. Every post is re-parsed, so edits
     * and deletions are always reflected; a thread of 30–60 posts costs one query and a few ms.
     */
    public function sync(array $row, int $now, bool $force = false): array
    {
        $players = self::players($row);
        if (!$players) return $row;
        if (!$force && (int)$row['synced_at'] > $now - self::SYNC_SECONDS) return $row;
        $id = (int)$row['thread_id'];
        $posts = $this->db->fetchAll('SELECT p.post_id,p.user_id,p.message FROM xf_post p INNER JOIN xf_thread t ON t.thread_id=p.thread_id WHERE p.thread_id=? AND p.message_state=? AND p.post_id<>t.first_post_id AND p.user_id>0 ORDER BY p.post_date,p.post_id', [$id, 'visible']);
        $ballots = Ballot::tally($posts, $players, $this->aliases);
        $this->db->beginTransaction();
        try {
            $this->db->query('DELETE FROM xf_sbt_ratings_score WHERE thread_id=?', $id);
            $this->db->query('DELETE FROM xf_sbt_ratings_motm WHERE thread_id=?', $id);
            foreach ($ballots as $user => $b) {
                foreach ($b['scores'] as $key => $score) $this->db->query('INSERT INTO xf_sbt_ratings_score (thread_id,user_id,player_key,rating,post_id) VALUES (?,?,?,?,?)', [$id, $user, $key, $score, $b['post_id']]);
                if ($b['motm'] !== null) $this->db->query('INSERT INTO xf_sbt_ratings_motm (thread_id,user_id,player_key,post_id) VALUES (?,?,?,?)', [$id, $user, $b['motm'], $b['post_id']]);
            }
            $this->db->query('UPDATE xf_sbt_ratings_thread SET synced_at=?,ballots=? WHERE thread_id=?', [$now, count($ballots), $id]);
            $this->db->commit();
        } catch (\Throwable $e) { $this->db->rollback(); throw $e; }
        $row['synced_at'] = $now; $row['ballots'] = count($ballots);
        return $row;
    }

    /** The thread's panel: players in the bot's order with averages, counts and the viewer's own ballot. */
    public function summary(array $row, int $user): array
    {
        $id = (int)$row['thread_id']; $players = self::players($row) ?? [];
        $scores = []; foreach ($this->db->fetchAll('SELECT player_key,AVG(rating) AS average,COUNT(*) AS count,MAX(CASE WHEN user_id=? THEN rating END) AS mine FROM xf_sbt_ratings_score WHERE thread_id=? GROUP BY player_key', [$user, $id]) as $r) $scores[$r['player_key']] = $r;
        $motm = []; foreach ($this->db->fetchAll('SELECT player_key,COUNT(*) AS count,MAX(CASE WHEN user_id=? THEN 1 ELSE 0 END) AS mine FROM xf_sbt_ratings_motm WHERE thread_id=? GROUP BY player_key', [$user, $id]) as $r) $motm[$r['player_key']] = $r;
        $out = [];
        foreach ($players as $p) {
            $s = $scores[$p['key']] ?? null; $m = $motm[$p['key']] ?? null;
            $out[] = $p + ['average'=>$s ? round((float)$s['average'], 1) : null, 'count'=>$s ? (int)$s['count'] : 0,
                'mine'=>$s && $s['mine'] !== null ? (int)$s['mine'] : null, 'motm'=>$m ? (int)$m['count'] : 0, 'myMotm'=>$m ? (bool)$m['mine'] : false];
        }
        $myPost = $user ? $this->db->fetchOne('SELECT MAX(post_id) FROM (SELECT post_id FROM xf_sbt_ratings_score WHERE thread_id=? AND user_id=? UNION ALL SELECT post_id FROM xf_sbt_ratings_motm WHERE thread_id=? AND user_id=?) x', [$id, $user, $id, $user]) : null;
        return ['players'=>$out, 'ballots'=>(int)$row['ballots'], 'myPostId'=>$myPost ? (int)$myPost : null];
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
        if ($left) foreach ($this->db->fetchAll('SELECT r.* FROM xf_sbt_ratings_thread r INNER JOIN xf_thread t ON t.thread_id=r.thread_id WHERE t.node_id=? AND t.prefix_id=? AND r.players IS NOT NULL AND (r.synced_at=0 OR t.last_post_date>r.synced_at OR r.synced_at<?) ORDER BY t.last_post_date DESC LIMIT '.(int)$left, [$node, $prefix, $now - 86400]) as $row) {
            $this->sync($row, $now, true); $done++;
        }
        return $done;
    }
}
