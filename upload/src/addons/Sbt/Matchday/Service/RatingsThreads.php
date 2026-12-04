<?php
namespace Sbt\Matchday\Service;

/**
 * The forum's Player Ratings threads as the record of ratings (docs/RATINGS_PLAN.md).
 * Reads posts only: it never writes to XenForo's own tables. Ballots are parsed into
 * xf_sbt_ballot_score / xf_sbt_ballot_motm, which can be emptied and rebuilt at any time.
 */
final class RatingsThreads
{
    public const SYNC_SECONDS = 15;     // a thread is re-read at most this often
    public const SEARCH_SECONDS = 60;   // a match without a ratings thread is searched at most this often

    private $db;
    private array $aliases; private array $clubAliases;

    public function __construct($db, array $playerAliases = [], array $clubAliases = [])
    {
        $this->db = $db; $this->aliases = $playerAliases; $this->clubAliases = $clubAliases;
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

    /**
     * The ratings thread for a match thread, registering it the first time it's found.
     * $match: ['thread_id','title','post_date','node_id']. Returns the registry row or null.
     */
    public function forMatch(array $match, int $prefix, int $now): ?array
    {
        if ($prefix <= 0) return null;
        $row = $this->db->fetchRow('SELECT * FROM xf_sbt_rating_thread WHERE match_thread_id=?', (int)$match['thread_id']);
        if ($row) return $row;
        $checked = $this->db->fetchOne('SELECT checked_at FROM xf_sbt_rating_search WHERE match_thread_id=?', (int)$match['thread_id']);
        if ($checked !== false && $checked !== null && (int)$checked > $now - self::SEARCH_SECONDS) return null;
        $this->db->query('INSERT INTO xf_sbt_rating_search (match_thread_id,checked_at) VALUES (?,?) ON DUPLICATE KEY UPDATE checked_at=VALUES(checked_at)', [(int)$match['thread_id'], $now]);
        $candidates = $this->db->fetchAll('SELECT thread_id,title FROM xf_thread WHERE node_id=? AND prefix_id=? AND discussion_state=? AND post_date BETWEEN ? AND ? ORDER BY post_date LIMIT 50',
            [(int)$match['node_id'], $prefix, 'visible', (int)$match['post_date'], (int)$match['post_date'] + 30 * 86400]);
        $id = RatingsLink::pick((string)$match['title'], $candidates, true, $this->clubAliases);
        if (!$id) return null;
        $this->register($id, (int)$match['thread_id']);
        return $this->db->fetchRow('SELECT * FROM xf_sbt_rating_thread WHERE ratings_thread_id=?', $id);
    }

    /** Record a ratings thread and read its player list from the bot's opening post. */
    public function register(int $ratingsThread, ?int $matchThread): void
    {
        $t = $this->db->fetchRow('SELECT t.thread_id,t.post_date,t.first_post_id,p.message FROM xf_thread t INNER JOIN xf_post p ON p.post_id=t.first_post_id WHERE t.thread_id=?', $ratingsThread);
        if (!$t) return;
        $players = Ballot::template((string)$t['message']);
        $this->db->query('INSERT INTO xf_sbt_rating_thread (ratings_thread_id,match_thread_id,posted_at,players,synced_at,ballots) VALUES (?,?,?,?,0,0) ON DUPLICATE KEY UPDATE match_thread_id=COALESCE(VALUES(match_thread_id),match_thread_id),players=VALUES(players)',
            [$ratingsThread, $matchThread, (int)$t['post_date'], $players ? json_encode($players, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null]);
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
        $id = (int)$row['ratings_thread_id'];
        $posts = $this->db->fetchAll('SELECT p.post_id,p.user_id,p.message FROM xf_post p INNER JOIN xf_thread t ON t.thread_id=p.thread_id WHERE p.thread_id=? AND p.message_state=? AND p.post_id<>t.first_post_id AND p.user_id>0 ORDER BY p.post_date,p.post_id', [$id, 'visible']);
        $ballots = Ballot::tally($posts, $players, $this->aliases);
        $this->db->beginTransaction();
        try {
            $this->db->query('DELETE FROM xf_sbt_ballot_score WHERE ratings_thread_id=?', $id);
            $this->db->query('DELETE FROM xf_sbt_ballot_motm WHERE ratings_thread_id=?', $id);
            foreach ($ballots as $user => $b) {
                foreach ($b['scores'] as $key => $score) $this->db->query('INSERT INTO xf_sbt_ballot_score (ratings_thread_id,user_id,player_key,rating,post_id) VALUES (?,?,?,?,?)', [$id, $user, $key, $score, $b['post_id']]);
                if ($b['motm'] !== null) $this->db->query('INSERT INTO xf_sbt_ballot_motm (ratings_thread_id,user_id,player_key,post_id) VALUES (?,?,?,?)', [$id, $user, $b['motm'], $b['post_id']]);
            }
            $this->db->query('UPDATE xf_sbt_rating_thread SET synced_at=?,ballots=? WHERE ratings_thread_id=?', [$now, count($ballots), $id]);
            $this->db->commit();
        } catch (\Throwable $e) { $this->db->rollback(); throw $e; }
        $row['synced_at'] = $now; $row['ballots'] = count($ballots);
        return $row;
    }

    /** The Ratings tab: players in the bot's order with averages, counts and the viewer's own ballot. */
    public function summary(array $row, int $user): array
    {
        $id = (int)$row['ratings_thread_id']; $players = self::players($row) ?? [];
        $scores = []; foreach ($this->db->fetchAll('SELECT player_key,AVG(rating) AS average,COUNT(*) AS count,MAX(CASE WHEN user_id=? THEN rating END) AS mine FROM xf_sbt_ballot_score WHERE ratings_thread_id=? GROUP BY player_key', [$user, $id]) as $r) $scores[$r['player_key']] = $r;
        $motm = []; foreach ($this->db->fetchAll('SELECT player_key,COUNT(*) AS count,MAX(CASE WHEN user_id=? THEN 1 ELSE 0 END) AS mine FROM xf_sbt_ballot_motm WHERE ratings_thread_id=? GROUP BY player_key', [$user, $id]) as $r) $motm[$r['player_key']] = $r;
        $out = [];
        foreach ($players as $p) {
            $s = $scores[$p['key']] ?? null; $m = $motm[$p['key']] ?? null;
            $out[] = $p + ['average'=>$s ? round((float)$s['average'], 1) : null, 'count'=>$s ? (int)$s['count'] : 0,
                'mine'=>$s && $s['mine'] !== null ? (int)$s['mine'] : null, 'motm'=>$m ? (int)$m['count'] : 0, 'myMotm'=>$m ? (bool)$m['mine'] : false];
        }
        $myPost = $user ? $this->db->fetchOne('SELECT MAX(post_id) FROM (SELECT post_id FROM xf_sbt_ballot_score WHERE ratings_thread_id=? AND user_id=? UNION ALL SELECT post_id FROM xf_sbt_ballot_motm WHERE ratings_thread_id=? AND user_id=?) x', [$id, $user, $id, $user]) : null;
        return ['players'=>$out, 'ballots'=>(int)$row['ballots'], 'myPostId'=>$myPost ? (int)$myPost : null];
    }

    /**
     * Find and read ratings threads the add-on hasn't seen, and re-read changed ones.
     * The report calls this with a small limit; the daily cron with a large one (backfill).
     */
    public function catchUp(int $node, int $prefix, int $matchPrefix, int $now, int $limit): int
    {
        if ($node <= 0 || $prefix <= 0) return 0;
        $done = 0;
        foreach ($this->db->fetchAll('SELECT t.thread_id,t.title,t.post_date FROM xf_thread t LEFT JOIN xf_sbt_rating_thread r ON r.ratings_thread_id=t.thread_id WHERE t.node_id=? AND t.prefix_id=? AND t.discussion_state=? AND r.ratings_thread_id IS NULL ORDER BY t.post_date DESC LIMIT '.(int)$limit, [$node, $prefix, 'visible']) as $t) {
            $matches = $matchPrefix > 0 ? $this->db->fetchAll('SELECT thread_id,title FROM xf_thread WHERE node_id=? AND prefix_id=? AND post_date BETWEEN ? AND ? ORDER BY post_date LIMIT 50', [$node, $matchPrefix, (int)$t['post_date'] - 30 * 86400, (int)$t['post_date']]) : [];
            $this->register((int)$t['thread_id'], RatingsLink::pick((string)$t['title'], $matches, false, $this->clubAliases));
            $done++;
        }
        $left = max(0, $limit - $done);
        if ($left) foreach ($this->db->fetchAll('SELECT r.* FROM xf_sbt_rating_thread r INNER JOIN xf_thread t ON t.thread_id=r.ratings_thread_id WHERE r.players IS NOT NULL AND (r.synced_at=0 OR t.last_post_date>r.synced_at OR r.synced_at<?) ORDER BY t.last_post_date DESC LIMIT '.(int)$left, [$now - 86400]) as $row) {
            $this->sync($row, $now, true); $done++;
        }
        return $done;
    }
}
