<?php
// Sky Blue Player Ratings: Threads and Report::build against a real SQL engine (SQLite in memory),
// so the queries the add-on runs in production are the ones tested.
require __DIR__.'/lib/litedb.php';
foreach (['Ballot','Threads','Report'] as $c) require __DIR__."/../upload/src/addons/Sbt/Ratings/Service/$c.php";
use Sbt\Ratings\Service\{Ballot,Threads,Report};
$n=0;
function check($a,$b,$label){global $n;if($a!==$b)throw new RuntimeException($label.': '.var_export($a,true));$n++;echo "PASS $label\n";}

$db = new LiteDb(); forumTables($db);
// The add-on's tables, as in Ratings/Setup.php (types simplified for SQLite).
foreach (['CREATE TABLE xf_sbt_ratings_thread (thread_id INTEGER PRIMARY KEY,players TEXT NULL,synced_at INT NOT NULL DEFAULT 0,ballots INT NOT NULL DEFAULT 0)',
          'CREATE TABLE xf_sbt_ratings_score (thread_id INT,user_id INT,player_key TEXT,rating INT,post_id INT,PRIMARY KEY (thread_id,user_id,player_key))',
          'CREATE TABLE xf_sbt_ratings_motm (thread_id INT,user_id INT,player_key TEXT,post_id INT,PRIMARY KEY (thread_id,user_id))'] as $sql) $db->pdo->exec($sql);

$fx = json_decode(file_get_contents(__DIR__.'/fixtures/ratings_ipswich.json'), true);
$ft = strtotime('2026-12-01 21:00 UTC');
$postId = 1000;
function thread($id, $prefix, $title, $date, $first = '') { global $db, $postId;
    $db->query('INSERT INTO xf_thread VALUES (?,?,?,?,?,?,?,?)', [$id, 7, $prefix, $title, $date, 'visible', ++$postId, $date]);
    $db->query('INSERT INTO xf_post VALUES (?,?,?,?,?,?)', [$postId, $id, 1, $first, 'visible', $date]); }
function post($thread, $user, $text, $time) { global $db, $postId;
    $db->query('INSERT OR IGNORE INTO xf_user VALUES (?)', [$user]);
    $db->query('INSERT INTO xf_post VALUES (?,?,?,?,?,?)', [++$postId, $thread, $user, $text, 'visible', $time]);
    $db->query('UPDATE xf_thread SET last_post_date=MAX(last_post_date,?) WHERE thread_id=?', [$time, $thread]); return $postId; }

$svc = new Threads($db, ['Brandon Thomas-Asante'=>['BTA'], 'Gustavo Hamer'=>['Gus']]);
thread(600, 14, 'Coventry City 2-0 Ipswich Town - Tue 1st December', $ft + 480, $fx['template']);
thread(601, 14, 'Leeds United 1-1 Coventry City - Sat 28th November', $ft - 3 * 86400, $fx['template']);
thread(602, 14, 'A ratings thread someone typed by hand', $ft, "Rudoni: /10\nThomas: /10");

// --- registering
$row = $svc->get(600);
check(count(Threads::players($row)), 15, 'player list read from the bot\'s first post');
check(Threads::players($svc->get(602)), null, 'not the bot\'s format: no player list (the panel says so)');
$db->query('UPDATE xf_post SET message=? WHERE post_id=(SELECT first_post_id FROM xf_thread WHERE thread_id=602)', [$fx['template']]);
check(count(Threads::players($svc->get(602))), 15, 'an unrecognised opening post is re-read, so fixing it fixes the panel');
check($svc->get(999), null, 'no such thread: nothing registered');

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

// A ballot posted from the panel is the same as a typed one.
$players = Threads::players($row);
post(600, 25, Ballot::format($players, ['Jack Rudoni'=>9, 'Gustavo Hamer'=>6], 'Jack Rudoni', 'Grand'), $ft + 950);
$row = $svc->sync($row, $ft + 1000);
$by = array_column($svc->summary($row, 25)['players'], null, 'key');
check([$by['Jack Rudoni']['mine'], $by['Gustavo Hamer']['mine'], $by['Jack Rudoni']['myMotm']], [9, 6, true], 'panel-formatted ballot read back');

// --- catch-up: the cron registers threads nobody opened, and re-reads changed ones
post(601, 30, 'Carl Rushworth: 5/10', $ft - 3 * 86400 + 100);
check($svc->catchUp(7, 14, $ft + 2000, 10) >= 1, true, 'catch-up did work');
check((int)$db->fetchOne('SELECT ballots FROM xf_sbt_ratings_thread WHERE thread_id=601'), 1, 'unseen ratings thread registered and read');
$before = count($db->log); $svc->catchUp(7, 14, $ft + 2001, 10);
check($db->count('DELETE FROM xf_sbt_ratings_score', $before), 0, 'nothing changed: nothing re-read');
check($svc->catchUp(7, 0, $ft, 10), 0, 'prefix unset: off');

// --- the season report from the same tables
$rep = (new Report($db))->build([600, 601], 0);
$r = array_column($rep['rows'], null, 'name');
check([$r['Carl Rushworth']['matches'], $r['Carl Rushworth']['votes'], $r['Carl Rushworth']['average']], [2, 2, '6.50'], 'report: Rushworth over two matches (8 and 5)');
check([$r['Carl Rushworth']['stats'], $r['Carl Rushworth']['show']['coverage']], [null, '0 of 2'], 'report without the match centre: no stats, shown as unknown');
check($r['Jack Rudoni']['motm'], 1, 'report: MOTM column');
$seen = [];
$stats = function (array $t, array $players) use (&$seen) { $seen[] = [(int)$t['thread_id'], $t['title'], count($players)];
    return (int)$t['thread_id'] === 600 ? ['Carl Rushworth'=>['minutes'=>90, 'rating'=>7.1, 'goals'=>0, 'assists'=>0]] : []; };
$r = array_column((new Report($db))->build([600, 601], 0, $stats)['rows'], null, 'name');
check([$r['Carl Rushworth']['stats'], $r['Carl Rushworth']['gap'], $r['Carl Rushworth']['show']['coverage']], ['7.10', '+0.90', '1 of 2'], 'report with stats from the match centre: over the matching match only');
check($seen, [[600, 'Coventry City 2-0 Ipswich Town - Tue 1st December', 15], [601, 'Leeds United 1-1 Coventry City - Sat 28th November', 15]], 'the stats source gets each thread\'s title, date and player list');
check(array_column((new Report($db))->build([601], 0)['rows'], 'name'), ['Carl Rushworth'], 'report: only threads the viewer can see');
$db->query('DELETE FROM xf_user WHERE user_id=25');
check(isset(array_column((new Report($db))->build([600], 0)['rows'], null, 'name')['Jack Rudoni']), false, 'report: deleted members\' ballots drop out');

// --- review of PR #7: races, roster edits, deletion and restore
$base = $ft + 5000;
// Two viewers read the row at the same moment; B rebuilds first. A's rebuild, with its older read, must not run.
$a = $svc->get(600); $b = $a;
post(600, 26, 'Rudoni: 4/10', $base);
$b = $svc->sync($b, $base + 1, true);
$from = count($db->log);
$a = $svc->sync($a, $base + 2, true);
check($db->count('DELETE FROM xf_sbt_ratings_score', $from), 0, 'race: the second rebuild sees the first under the lock and stops');
check((int)$a['synced_at'], $base + 1, 'and gets the winner\'s row back');
check($db->log[$from] ?? '', 'SELECT * FROM xf_sbt_ratings_thread WHERE thread_id=?', 'the registry row is locked before anything else is read (FOR UPDATE on MySQL)');
// The bot corrects its roster (a sub's minute): the next rebuild uses the corrected list.
$first = (int)$db->fetchOne('SELECT first_post_id FROM xf_thread WHERE thread_id=600');
$db->query('UPDATE xf_post SET message=? WHERE post_id=?', [str_replace("Sidiki Cherif (on 90+2')", "Sidiki Cherif (on 90+3')", $fx['template']), $first]);
$row = $svc->sync($svc->get(600), $base + 100);
check(array_column(Threads::players($row), 'on', 'key')['Sidiki Cherif'], "90+3'", 'edited opening post: roster re-read on the next rebuild');
$db->query('UPDATE xf_post SET message=? WHERE post_id=?', ['The bot broke', $first]);
$row = $svc->sync($row, $base + 200);
check([Threads::players($row), $db->fetchOne('SELECT COUNT(*) FROM xf_sbt_ratings_score WHERE thread_id=600')], [null, 0], 'opening post no longer in the format: unrecognised, no stale ballots kept');
$db->query('UPDATE xf_post SET message=? WHERE post_id=?', [$fx['template'], $first]);
$row = $svc->sync($svc->get(600), $base + 300);
check((int)$row['ballots'] > 0, true, 'fixed again: ballots back (the posts are the record)');
// A deleted (soft) thread isn't rebuilt by the cron; restored, it is.
$db->query("UPDATE xf_thread SET discussion_state='deleted',last_post_date=? WHERE thread_id=601", [$base + 400]);
$from = count($db->log); $svc->catchUp(7, 14, $base + 500, 10);
check($db->count('DELETE FROM xf_sbt_ratings_score', $from), 0, 'deleted thread: not rebuilt by catch-up');
$db->query("UPDATE xf_thread SET discussion_state='visible' WHERE thread_id=601");
$from = count($db->log); $svc->catchUp(7, 14, $base + 600, 10);
check($db->count('DELETE FROM xf_sbt_ratings_score', $from), 1, 'restored: rebuilt');
// Deleted members: the panel and the report use the same rule.
post(600, 27, "Rudoni: 10/10\nMOTM: Rudoni", $base + 700); post(600, 28, 'Rudoni: 2/10', $base + 701);
$row = $svc->sync($svc->get(600), $base + 800);
$before = $svc->summary($row, 0);
$db->query('DELETE FROM xf_user WHERE user_id IN (27,28)');
$after = $svc->summary($row, 0);
$rud = fn($sum) => array_column($sum['players'], null, 'key')['Jack Rudoni'];
check([$after['ballots'], $rud($after)['count'], $rud($after)['motm']], [$before['ballots'] - 2, $rud($before)['count'] - 2, $rud($before)['motm'] - 1], 'panel: deleted members\' ballots drop out, as in the report');
// MOTM-only ballots reach the season report.
post(600, 29, 'Pinnock was MOTM', $base + 900);
$row = $svc->sync($row, $base + 1000);
$pin = array_column((new Report($db))->build([600], 0)['rows'], null, 'name')['Ethan Pinnock'] ?? null;
check([$pin['matches'], $pin['motm'], $pin['average']], [0, 2, null], 'report: MOTM-only votes (member 24\'s earlier one and this) listed without inventing an average');
echo "$n ratings thread checks passed\n";
