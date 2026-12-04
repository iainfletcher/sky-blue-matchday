<?php
// RatingsThreads and RatingsReport::build against a real SQL engine (SQLite in memory), with the forum's
// own tables reduced to the columns used. MySQL-only syntax is translated by the adapter below, so the
// queries the add-on runs in production are the ones tested here.
foreach (['Ballot','RatingsLink','RatingsThreads','RatingsReport'] as $c) require __DIR__."/../upload/src/addons/Sbt/Matchday/Service/$c.php";
use Sbt\Matchday\Service\{Ballot,RatingsThreads,RatingsReport};
$n=0;
function check($a,$b,$label){global $n;if($a!==$b)throw new RuntimeException($label.': '.var_export($a,true));$n++;echo "PASS $label\n";}

final class LiteDb
{
    public PDO $pdo; public array $log = [];
    public function __construct() { $this->pdo = new PDO('sqlite::memory:'); $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); }
    private function run(string $sql, $args): PDOStatement
    {
        // MySQL upserts -> SQLite (the add-on's tables each have one primary key, which is the conflict target).
        $sql = preg_replace_callback('/ON DUPLICATE KEY UPDATE (.+)$/s', fn($m) => 'ON CONFLICT DO UPDATE SET '.preg_replace('/VALUES\((\w+)\)/', 'excluded.$1', $m[1]), $sql);
        $this->log[] = $sql;
        $st = $this->pdo->prepare($sql); $st->execute(is_array($args) ? array_values($args) : ($args === null ? [] : [$args])); return $st;
    }
    public function fetchAll($sql, $args = []) { return $this->run($sql, $args)->fetchAll(PDO::FETCH_ASSOC); }
    public function fetchRow($sql, $args = []) { return $this->run($sql, $args)->fetch(PDO::FETCH_ASSOC) ?: false; }
    public function fetchOne($sql, $args = []) { return $this->run($sql, $args)->fetchColumn(); }
    public function query($sql, $args = []) { return $this->run($sql, $args); }
    public function beginTransaction() { $this->pdo->beginTransaction(); }
    public function commit() { $this->pdo->commit(); }
    public function rollback() { $this->pdo->rollBack(); }
}

$db = new LiteDb();
// The add-on's tables, as in Setup.php (types simplified for SQLite).
foreach (['CREATE TABLE xf_sbt_rating_thread (ratings_thread_id INTEGER PRIMARY KEY,match_thread_id INT NULL,posted_at INT NOT NULL,players TEXT NULL,fixture_id INT NOT NULL DEFAULT 0,pids TEXT NULL,synced_at INT NOT NULL DEFAULT 0,ballots INT NOT NULL DEFAULT 0)',
          'CREATE TABLE xf_sbt_rating_search (match_thread_id INTEGER PRIMARY KEY,checked_at INT NOT NULL)',
          'CREATE TABLE xf_sbt_ballot_score (ratings_thread_id INT,user_id INT,player_key TEXT,rating INT,post_id INT,PRIMARY KEY (ratings_thread_id,user_id,player_key))',
          'CREATE TABLE xf_sbt_ballot_motm (ratings_thread_id INT,user_id INT,player_key TEXT,post_id INT,PRIMARY KEY (ratings_thread_id,user_id))',
          'CREATE TABLE xf_sbt_match_player_stat (fixture_id INT,player_id INT,rating TEXT NULL,goals INT NULL,assists INT NULL)',
          // XenForo's, reduced.
          'CREATE TABLE xf_thread (thread_id INTEGER PRIMARY KEY,node_id INT,prefix_id INT,title TEXT,post_date INT,discussion_state TEXT,first_post_id INT,last_post_date INT)',
          'CREATE TABLE xf_post (post_id INTEGER PRIMARY KEY,thread_id INT,user_id INT,message TEXT,message_state TEXT,post_date INT)',
          'CREATE TABLE xf_user (user_id INTEGER PRIMARY KEY)'] as $sql) $db->pdo->exec($sql);

$fx = json_decode(file_get_contents(__DIR__.'/fixtures/ratings_ipswich.json'), true);
$t0 = strtotime('2026-12-01 19:00 UTC'); $ft = $t0 + 7200;
$postId = 1000;
function thread($id, $prefix, $title, $date, $first = '') { global $db, $postId;
    $db->query('INSERT INTO xf_thread VALUES (?,?,?,?,?,?,?,?)', [$id, 7, $prefix, $title, $date, 'visible', ++$postId, $date]);
    $db->query('INSERT INTO xf_post VALUES (?,?,?,?,?,?)', [$postId, $id, 1, $first, 'visible', $date]); }
function post($thread, $user, $text, $time) { global $db, $postId;
    $db->query('INSERT OR IGNORE INTO xf_user VALUES (?)', [$user]);
    $db->query('INSERT INTO xf_post VALUES (?,?,?,?,?,?)', [++$postId, $thread, $user, $text, 'visible', $time]);
    $db->query('UPDATE xf_thread SET last_post_date=MAX(last_post_date,?) WHERE thread_id=?', [$time, $thread]); return $postId; }

$matchTitle = 'Coventry City vs Ipswich Town (H) - Coventry Building Society Arena - Tue 1st December (8pm KO)';
thread(500, 4, $matchTitle, $t0 - 86400);
thread(501, 4, 'Leeds United vs Coventry City (A) - Elland Road - Sat 28th November (3pm KO)', $t0 - 4 * 86400);
$aliases = ['Brandon Thomas-Asante'=>['BTA'], 'Gustavo Hamer'=>['Gus']];
$svc = new RatingsThreads($db, $aliases);
$match = ['thread_id'=>500, 'title'=>$matchTitle, 'post_date'=>$t0 - 86400, 'node_id'=>7];

// --- finding the ratings thread
check($svc->forMatch($match, 14, $ft), null, 'no ratings thread yet: nothing linked');
$searches = count($db->log);
check($svc->forMatch($match, 14, $ft + 30), null, 'searched again within a minute: no query to xf_thread');
check(count(array_filter(array_slice($db->log, $searches), fn($s) => str_contains($s, 'FROM xf_thread'))), 0, 'throttle holds');
thread(600, 14, 'Coventry City 2-0 Ipswich Town - Tue 1st December', $ft + 480, $fx['template']);
thread(601, 14, 'Leeds United 1-1 Coventry City - Sat 28th November', $t0 - 3 * 86400, $fx['template']);
$row = $svc->forMatch($match, 14, $ft + 600);
check((int)$row['ratings_thread_id'], 600, 'found and linked after the throttle: same teams and date, not the Leeds thread');
check(count(RatingsThreads::players($row)), 15, 'player list read from the bot\'s first post');
check($svc->forMatch($match, 0, $ft + 600), null, 'prefix unset: off');

// --- ballots
$p1 = post(600, 21, "Carl Rushworth: 7/10\nBTA: 9/10\nMan of the match: BTA", $ft + 700);
post(600, 22, "Rushworth: 9/10\nEthan Pinnock: 8/10", $ft + 710);
post(600, 23, "[QUOTE=\"x, post: $p1\"]Carl Rushworth: 7/10[/QUOTE]Agree with that", $ft + 720);
post(600, 24, 'Pinnock was MOTM', $ft + 730);
$row = $svc->sync($row, $ft + 800);
check((int)$row['ballots'], 3, 'three members counted; a quote-only post is not a ballot');
$sum = $svc->summary($row, 21);
$by = array_column($sum['players'], null, 'key');
check([$by['Carl Rushworth']['average'], $by['Carl Rushworth']['count'], $by['Carl Rushworth']['mine']], [8.0, 2, 7], 'average, count and your own score');
check([$by['Brandon Thomas-Asante']['motm'], $by['Brandon Thomas-Asante']['myMotm'], $by['Ethan Pinnock']['motm'], $by['Ethan Pinnock']['myMotm']], [1, true, 1, false], 'MOTM counts and yours');
check($sum['myPostId'], $p1, 'your ballot\'s post');
check($svc->summary($row, 0)['myPostId'], null, 'guests have no ballot');

// Throttle, then an edit, a deletion and a correction post: a re-read reflects all of them.
$db->query('UPDATE xf_post SET message=? WHERE post_id=?', ["Carl Rushworth: 6/10\nBTA: 9/10", $p1]);
check((int)$svc->sync($row, $ft + 805)['ballots'], 3, 'within 15s: not re-read');
check($svc->summary($row, 21)['players'][0]['mine'], 7, 'so the old score still shows');
$db->query("UPDATE xf_post SET message_state='deleted' WHERE user_id=22 AND thread_id=600");
$fix = post(600, 21, "Correction:\nRushworth: 8/10", $ft + 900);
$row = $svc->sync($row, $ft + 901);
$by = array_column($svc->summary($row, 21)['players'], null, 'key');
check([$by['Carl Rushworth']['average'], $by['Carl Rushworth']['count'], $by['Carl Rushworth']['mine']], [8.0, 1, 8], 'edit, then later correction wins; deleted ballot gone');
check([$by['Brandon Thomas-Asante']['motm'], $by['Ethan Pinnock']['count']], [0, 0], 'MOTM removed by the edit stays removed; deleted member\'s scores gone');
check($svc->summary($row, 21)['myPostId'], $fix, 'your ballot now points at the latest post');

// A ballot posted from the centre is the same as a typed one.
$players = RatingsThreads::players($row);
post(600, 25, Ballot::format($players, ['Jack Rudoni'=>9, 'Gustavo Hamer'=>6], 'Jack Rudoni', 'Grand'), $ft + 950);
$row = $svc->sync($row, $ft + 1000);
$by = array_column($svc->summary($row, 25)['players'], null, 'key');
check([$by['Jack Rudoni']['mine'], $by['Gustavo Hamer']['mine'], $by['Jack Rudoni']['myMotm']], [9, 6, true], 'centre-formatted ballot read back');

// --- catch-up: the cron registers threads nobody opened, linked back to their match thread, and re-reads changed ones
$db->query('DELETE FROM xf_sbt_rating_thread WHERE ratings_thread_id=601');
post(601, 30, 'Carl Rushworth: 5/10', $t0 - 3 * 86400 + 100);
check($svc->catchUp(7, 14, 4, $ft + 2000, 10) >= 1, true, 'catch-up did work');
$leeds = $db->fetchRow('SELECT * FROM xf_sbt_rating_thread WHERE ratings_thread_id=601');
check([(int)$leeds['match_thread_id'], (int)$leeds['ballots']], [501, 1], 'unseen ratings thread registered, reverse-linked and read');
$before = count($db->log); $svc->catchUp(7, 14, 4, $ft + 2001, 10);
check(count(array_filter(array_slice($db->log, $before), fn($s) => str_contains($s, 'DELETE FROM xf_sbt_ballot_score'))), 0, 'nothing changed: nothing re-read');

// --- the season report from the same tables
$db->query('INSERT INTO xf_sbt_match_player_stat VALUES (?,?,?,?,?)', [77, 9001, '7.1', 0, 0]);
$db->query('UPDATE xf_sbt_rating_thread SET fixture_id=77,pids=? WHERE ratings_thread_id=600', [json_encode(['Carl Rushworth'=>9001])]);
$rep = (new RatingsReport($db))->build([600, 601], 0);
$r = array_column($rep['rows'], null, 'name');
check([$r['Carl Rushworth']['matches'], $r['Carl Rushworth']['votes'], $r['Carl Rushworth']['average']], [2, 2, '6.50'], 'report: Rushworth over two matches (8 and 5)');
check([$r['Carl Rushworth']['stats'], $r['Carl Rushworth']['gap'], $r['Carl Rushworth']['show']['coverage']], ['7.10', '+0.90', '1 of 2'], 'report: stats via fixture and name map, over the matching match only');
check($r['Jack Rudoni']['motm'], 1, 'report: MOTM column');
check(array_column((new RatingsReport($db))->build([601], 0)['rows'], 'name'), ['Carl Rushworth'], 'report: only threads the viewer can see');
$db->query('DELETE FROM xf_user WHERE user_id=25');
check(isset(array_column((new RatingsReport($db))->build([600], 0)['rows'], null, 'name')['Jack Rudoni']), false, 'report: deleted members\' ballots drop out');
echo "$n ratings thread checks passed\n";
