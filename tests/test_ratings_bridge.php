<?php
// Sky Blue Matchday's RatingsBridge on SQLite: the centre's link to the ratings thread, and the
// provider stats it offers the separate ratings add-on.
require __DIR__.'/lib/litedb.php';
foreach (['RatingsLink','RatingsBridge'] as $c) require __DIR__."/../upload/src/addons/Sbt/Matchday/Service/$c.php";
use Sbt\Matchday\Service\RatingsBridge as B;
$n=0;
function check($a,$b,$label){global $n;if($a!==$b)throw new RuntimeException($label.': '.var_export($a,true));$n++;echo "PASS $label\n";}

$db = new LiteDb(); forumTables($db);
foreach (['CREATE TABLE xf_sbt_match_ratings_link (match_thread_id INTEGER PRIMARY KEY,ratings_thread_id INT NULL,checked_at INT NOT NULL)',
          'CREATE TABLE xf_sbt_match_thread (thread_id INTEGER PRIMARY KEY,fixture_id INT NOT NULL)',
          'CREATE TABLE xf_sbt_match_player_stat (fixture_id INT,player_id INT,team_id INT,player_name TEXT NULL,minutes INT NULL,rating REAL NULL,goals INT NULL,assists INT NULL,observed_at INT,PRIMARY KEY (fixture_id,player_id))'] as $sql) $db->pdo->exec($sql);
$t0 = strtotime('2026-12-01 19:00 UTC');
function thread($id, $prefix, $title, $date) { global $db; $db->query('INSERT INTO xf_thread VALUES (?,?,?,?,?,?,?,?)', [$id, 7, $prefix, $title, $date, 'visible', 0, $date]); }
$matchTitle = 'Coventry City vs Ipswich Town (H) - Coventry Building Society Arena - Tue 1st December (8pm KO)';
thread(500, 4, $matchTitle, $t0 - 86400);
thread(501, 4, 'Leeds United vs Coventry City (A) - Elland Road - Sat 28th November (3pm KO)', $t0 - 4 * 86400);
$match = ['thread_id'=>500, 'title'=>$matchTitle, 'post_date'=>$t0 - 86400, 'node_id'=>7];

// --- the centre's link
check(B::forMatch($db, $match, 14, $t0 + 7300), null, 'no ratings thread yet');
$from = count($db->log);
check(B::forMatch($db, $match, 14, $t0 + 7330), null, 'asked again within a minute');
check($db->count('FROM xf_thread', $from), 0, 'and the forum wasn\'t searched again (throttled)');
thread(600, 14, 'Coventry City 2-0 Ipswich Town - Tue 1st December', $t0 + 7680);
thread(601, 14, 'Leeds United 1-1 Coventry City - Sat 28th November', $t0 - 3 * 86400);
check(B::forMatch($db, $match, 14, $t0 + 7800), 600, 'found after the throttle: same teams and date, not the Leeds thread');
$from = count($db->log);
check(B::forMatch($db, $match, 14, $t0 + 7801), 600, 'then remembered');
check($db->count('post_date BETWEEN', $from), 0, 'without searching (only a by-id check that it\'s still valid)');
check(B::forMatch($db, $match, 0, $t0), null, 'prefix 0: no link');

// --- the other way, for the ratings add-on
$leeds = ['thread_id'=>601, 'title'=>'Leeds United 1-1 Coventry City - Sat 28th November', 'post_date'=>$t0 - 3 * 86400, 'node_id'=>7];
check(B::matchFor($db, $leeds, 4, $t0), 501, 'ratings thread -> its match thread by title');
check((int)$db->fetchOne('SELECT ratings_thread_id FROM xf_sbt_match_ratings_link WHERE match_thread_id=501'), 601, 'and the link is stored for the centre too');
check(B::matchFor($db, ['thread_id'=>602, 'title'=>'Nonsense', 'post_date'=>$t0, 'node_id'=>7], 4, $t0), null, 'no match thread: null');

// --- stats by name
$players = [['key'=>'Brandon Thomas-Asante', 'name'=>'Brandon Thomas-Asante'], ['key'=>'Bobby Thomas', 'name'=>'Bobby Thomas'], ['key'=>'Jack Rudoni', 'name'=>'Jack Rudoni'], ['key'=>'Ellis Simms', 'name'=>'Ellis Simms']];
$ipswich = ['thread_id'=>600, 'title'=>'Coventry City 2-0 Ipswich Town - Tue 1st December', 'post_date'=>$t0 + 7680, 'node_id'=>7];
check(B::statsFrom($db, $ipswich, $players, 4, 1346, $t0), [], 'no fixture for the match thread: no stats');
$db->query('INSERT INTO xf_sbt_match_thread VALUES (500, 77)');
foreach ([[10, 1346, 'B. Thomas-Asante', 90, 8.6, 2, 0], [11, 1346, 'B. Thomas', 90, 7.3, 0, null], [12, 1346, 'J. Rudoni', 90, null, null, null], [13, 1346, null, 4, 6.6, 0, 0], [99, 9999, 'B. Thomas', 90, 6.0, 0, 0]] as [$id, $team, $name, $min, $rt, $g, $a])
    $db->query('INSERT INTO xf_sbt_match_player_stat VALUES (?,?,?,?,?,?,?,?,?)', [77, $id, $team, $name, $min, $rt, $g, $a, $t0]);
$s = B::statsFrom($db, $ipswich, $players, 4, 1346, $t0);
check($s['Brandon Thomas-Asante'], ['minutes'=>90, 'rating'=>8.6, 'goals'=>2, 'assists'=>0], 'initial + surname: Thomas-Asante');
check($s['Bobby Thomas'], ['minutes'=>90, 'rating'=>7.3, 'goals'=>0, 'assists'=>null], '"B. Thomas" is Bobby, not Thomas-Asante; unknown assists stay null');
check($s['Jack Rudoni'], ['minutes'=>90, 'rating'=>null, 'goals'=>null, 'assists'=>null], 'unknowns stay unknown');
check(isset($s['Ellis Simms']), false, 'a row without a stored name (kept before 0.4.0) can\'t be matched: no stats, no guess');
check(count($s), 3, 'the other team\'s players are never used');
check(B::mapProvider([['key'=>'X', 'name'=>'Jack Smith']], [['id'=>1, 'name'=>'J. Smith'], ['id'=>2, 'name'=>'J. Smith']]), [], 'two provider players fit: no match (fails closed)');

// --- review of PR #7: cached links are re-checked, permissions and retention apply when reading
$players1 = [['key'=>'Brandon Thomas-Asante', 'name'=>'Brandon Thomas-Asante']];
check(B::statsFrom($db, $ipswich, $players1, 4, 1346, $t0, [], 3650, fn($m) => false), [], 'viewer can\'t see the linked match thread: no stats');
check(count(B::statsFrom($db, $ipswich, $players1, 4, 1346, $t0, [], 3650, fn($m) => $m === 500)), 1, 'viewer can: stats (and the check was for the match thread, 500)');
check(B::statsFrom($db, $ipswich, $players1, 4, 1346, $t0 + 3 * 86400, [], 2), [], 'stats older than the retention window: not read, even before the cron removes them');
check(B::statsFrom($db, $ipswich, $players1, 4, 1346, $t0, [], 0), [], 'retention off: nothing');
// The ratings thread is hidden: the centre's cached link is dropped and nothing is offered.
$db->query("UPDATE xf_thread SET discussion_state='deleted' WHERE thread_id=600");
check(B::forMatch($db, $match, 14, $t0 + 9000), null, 'cached link to a now-hidden ratings thread: not used');
$db->query("UPDATE xf_thread SET discussion_state='visible' WHERE thread_id=600");
check(B::forMatch($db, $match, 14, $t0 + 9100), 600, 'visible again: found again');
// The match thread is moved out of the match prefix: the reverse cached link isn't trusted.
$db->query('UPDATE xf_thread SET prefix_id=99 WHERE thread_id=500');
check(B::statsFrom($db, $ipswich, $players1, 4, 1346, $t0), [], 'linked match thread no longer a match thread: no stats');
check($db->fetchOne('SELECT COUNT(*) FROM xf_sbt_match_ratings_link WHERE ratings_thread_id=600'), 0, 'and the stale link is removed');
$db->query('UPDATE xf_thread SET prefix_id=4 WHERE thread_id=500');
// Retitled so the pair no longer agrees: the cached link isn't trusted.
B::forMatch($db, $match, 14, $t0 + 9200);
$db->query("UPDATE xf_thread SET title='Coventry City 2-0 Norwich City - Tue 1st December' WHERE thread_id=600");
check(B::statsFrom($db, ['title'=>'Coventry City 2-0 Norwich City - Tue 1st December'] + $ipswich, $players1, 4, 1346, $t0), [], 'retitled ratings thread no longer pairs with the match: no stats');
// A hidden match thread is never picked by the reverse search.
$db->query("UPDATE xf_thread SET title='Coventry City 2-0 Ipswich Town - Tue 1st December' WHERE thread_id=600");
$db->query('DELETE FROM xf_sbt_match_ratings_link');
$db->query("UPDATE xf_thread SET discussion_state='deleted' WHERE thread_id=500");
check(B::matchFor($db, $ipswich, 4, $t0), null, 'deleted match thread: not linked');
echo "$n ratings bridge checks passed\n";
