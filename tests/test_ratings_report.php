<?php
// RatingsReport::summarize and display (pure). build() runs against SQLite in test_ratings_threads.php.
require __DIR__.'/../upload/src/addons/Sbt/Matchday/Service/RatingsReport.php';
use Sbt\Matchday\Service\RatingsReport as R;
$n=0;
function check($a,$b,$label){global $n;if($a!==$b)throw new RuntimeException($label.': '.var_export($a,true));$n++;echo "PASS $label\n";}
function row($match,$player,$date,$sum,$count) { return ['match'=>$match,'player'=>$player,'posted_at'=>strtotime($date.' UTC'),'total'=>$sum,'votes'=>$count]; }
$rows=[row(1,'Jack Rudoni','2026-08-01',90,10),row(2,'Jack Rudoni','2026-08-08',10,2),row(3,'Jack Rudoni','2027-08-01',8,1),row(2,'Matt Grimes','2026-08-08',7,1)];
$a=R::summarize($rows,2026);
check(count($a['rows']),2,'season filter');
$p=$a['rows'][0];
check([$p['name'],$p['matches'],$p['votes']],['Jack Rudoni',2,12],'one row per player, matches and ratings counted');
check($p['average'],'7.00','equal-match average: (9 + 5) / 2');
check($p['weighted'],'8.33','vote-weighted average: 100 / 12');
check($a['seasons'],[2027,2026],'season choices');
check(R::season(strtotime('2027-06-30 UTC')),2026,'June belongs to previous season');
check(R::season(strtotime('2027-07-01 UTC')),2027,'July starts season');
check(count(R::summarize($rows)['rows']),2,'all seasons: still one row per player');
check(R::summarize([row(1,'X','2026-08-01',0,1),row(1,'Y','2026-08-01',11,1)])['rows'],[],'impossible totals ignored');
check(R::summarize($rows,2026,[],['1:Jack Rudoni'=>3,'2:Jack Rudoni'=>1,'3:Jack Rudoni'=>5])['rows'][0]['motm'],4,'MOTM summed over the season\'s matches only');
// Provider stats: averaged over rated matches that have a rating; gap uses only matches with both.
$st=['1:Jack Rudoni'=>['rating'=>'7.5','goals'=>1,'assists'=>0],'2:Jack Rudoni'=>['rating'=>null,'goals'=>0,'assists'=>2]];
$q=R::summarize($rows,2026,$st)['rows'][0];
check($q['stats'],'7.50','stats rating averaged where present');
check($q['gap'],'+1.50','forum minus stats over the same matches (9.0 - 7.5)');
check([$q['goals'],$q['assists']],[1,2],'goals and assists summed over known values');
check($q['coverage'],2,'coverage: rated matches with a stats row');
$q2=R::summarize($rows,2026)['rows'][1];
check([$q2['stats'],$q2['gap'],$q2['goals'],$q2['assists'],$q2['coverage']],[null,null,null,null,0],'no provider stats: unknown, not zero');
$part=R::summarize($rows,2026,['1:Jack Rudoni'=>['rating'=>'7.5','goals'=>null,'assists'=>0]])['rows'][0];
check([$part['goals'],$part['assists'],$part['coverage'],$part['matches']],[null,0,1,2],'partial coverage: unknown goals stay null, a real 0 stays 0');
check(R::display($part),['stats'=>'7.50','gap'=>'+1.50','goals'=>'—','assists'=>'0','coverage'=>'1 of 2'],'display: unknown is —, zero is 0');
$db=new class {public $calls=0; public function fetchAll($sql,$args){$this->calls++;return [];}};
check((new R($db))->build([0,-1],0)['rows'],[],'no visible threads: empty report');
check($db->calls,0,'no SQL when nothing is visible');
echo "$n ratings report checks passed\n";
