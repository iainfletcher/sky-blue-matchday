<?php
require __DIR__.'/../upload/src/addons/Sbt/Matchday/Service/RatingsReport.php';
use Sbt\Matchday\Service\RatingsReport as R;
$n=0;
function check($a,$b,$label){global $n;if($a!==$b)throw new RuntimeException($label.': '.var_export($a,true));$n++;echo "PASS $label\n";}
function row($thread,$fixture,$player,$team,$date,$sum,$count,$name='Player') {
    return ['thread_id'=>$thread,'fixture_id'=>$fixture,'player_id'=>$player,'team_id'=>$team,'player_name'=>$name,'team_name'=>'Team '.$team,'kickoff'=>strtotime($date.' UTC'),'total'=>$sum,'votes'=>$count];
}
$rows=[row(1,10,5,1,'2026-08-01',90,10),row(2,11,5,1,'2026-08-08',4,1),row(3,11,5,1,'2026-08-08',6,1),row(4,12,5,2,'2027-08-01',8,1),row(5,13,6,1,'2026-08-08',7,1,'Another')];
$a=R::summarize($rows,2026,1);
check(count($a['rows']),2,'season and team filter');
$p=$a['rows'][0];
check($p['playerId'],5,'deterministic rank tie broken by matches');
check($p['matches'],2,'duplicate thread is one rated fixture');
check($p['votes'],12,'all submissions counted');
check($p['average'],'7.00','equal-match average');
check($p['weighted'],'8.33','vote-weighted average');
check($a['seasons'],[2027,2026],'season choices');
check(R::season(strtotime('2027-06-30 UTC')),2026,'June belongs to previous season');
check(R::season(strtotime('2027-07-01 UTC')),2027,'July starts season');
check(count(R::summarize($rows)['rows']),3,'player transfer creates separate team row');
check(R::summarize([row(1,1,1,1,'2026-08-01',0,1)])['rows'],[],'invalid rating totals ignored');
// Provider stats: averaged over rated matches that have a rating; gap uses only matches with both.
$st=['10:5'=>['rating'=>'7.5','goals'=>1,'assists'=>0],'11:5'=>['rating'=>null,'goals'=>0,'assists'=>2]];
$q=R::summarize($rows,2026,1,$st)['rows'][0];
check($q['stats'],'7.50','stats rating averaged where present');
check($q['gap'],'+1.50','forum minus stats over the same matches (9.0 - 7.5)');
check([$q['goals'],$q['assists']],[1,2],'goals and assists summed over rated matches');
$q2=R::summarize($rows,2026,1)['rows'][1];
check([$q2['stats'],$q2['gap'],$q2['goals']],[null,null,0],'no provider stats: blanks, not zeros');
$db=new class {public $calls=0;public function fetchAll($sql,$ids){$this->calls++;if($ids!==[1,2])throw new RuntimeException('Unexpected visibility scope');return [];}};
$report=new R($db);
check($report->build([])['rows'],[],'no visible threads no report');
check($db->calls,0,'no SQL when visibility is empty');
$report->build([1,2,1,0]);
check($db->calls,1,'deduplicated visible IDs only');
echo "$n ratings report checks passed\n";
