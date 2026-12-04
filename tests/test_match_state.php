<?php
require __DIR__.'/../upload/src/addons/Sbt/Matchday/Service/MatchState.php';
use Sbt\Matchday\Service\MatchState as M;
$n=0;
function check($truth,$label){global $n; if(!$truth)throw new RuntimeException($label); $n++; echo "PASS $label\n";}
function p($id,$name,$grid=null){return ['player'=>['id'=>$id,'name'=>$name,'number'=>$id,'grid'=>$grid]];}
function ev($minute,$type,$detail,$player,$assist=[]){return ['time'=>['elapsed'=>$minute],'team'=>['id'=>1,'name'=>'Coventry'],'type'=>$type,'detail'=>$detail,'player'=>$player['player'],'assist'=>$assist['player']??[]];}
$raw=['fixture'=>['id'=>42,'timestamp'=>1000,'status'=>['short'=>'2H','elapsed'=>67]],'teams'=>['home'=>['id'=>1,'name'=>'Coventry'],'away'=>['id'=>2,'name'=>'Norwich']], 'goals'=>['home'=>2,'away'=>1], 'lineups'=>[['team'=>['id'=>1],'formation'=>'4-2-3-1','startXI'=>[p(1,'Keeper','1:1'),p(2,'Defender','2:1'),p(3,'Forward','4:1')],'substitutes'=>[p(4,'Sub'),p(5,'Bench')]]], 'events'=>[ev(60,'subst','Substitution 1',p(3,'Forward'),p(4,'Sub')),ev(30,'Card','Yellow Card',p(2,'Defender')),ev(65,'Card','Red Card',p(1,'Keeper'))], 'statistics'=>[['team'=>['id'=>1],'statistics'=>[['type'=>'Shots','value'=>10],['type'=>'xG','value'=>null]]],['team'=>['id'=>2],'statistics'=>[['type'=>'Shots','value'=>4]]]]];
$s=M::project($raw);$l=$s['lineups'][1];
check(M::delay(-5)===0&&M::delay(900)===180&&M::cutoff(1000,30)===970,'delay clamping and watermark');
check($s['teams']['home']['score']===2&&$s['minute']===67,'score and clock');
check(array_column($s['events'],'minute')===[30,60,65],'chronological event order');
check(array_column($l['active'],'id')===[2,4]&&$l['active'][1]['sub']&&$l['active'][1]['grid']==='4:1','substitution and inherited slot');
check($l['active'][0]['yellow']===1&&$l['dismissed'][0]['id']===1,'yellow and red card');
check(array_column($l['bench'],'id')===[5]&&$l['off'][0]['id']===3,'bench and substituted-off records');
check($s['stats']['Shots']===[1=>10,2=>4]&&array_key_exists(1,$s['stats']['xG'])&&$s['stats']['xG'][1]===null,'stats and missing values');
$corrected=$raw;$corrected['events']=array_slice($raw['events'],0,2);$corrected['goals']['home']=1;$cs=M::project($corrected);check($cs['teams']['home']['score']===1&&count($cs['lineups'][1]['active'])===3,'VAR correction / event deletion rebuilds state');
$two=$raw;$two['events'][]=ev(66,'Card','Yellow Card',p(2,'Defender'));check(count(M::project($two)['lineups'][1]['dismissed'])===2,'second caution removes player');
$bad=$raw;$bad['events'][]=ev(67,'subst','Substitution',p(99,'Unknown'),p(5,'Bench'));check(M::project($bad)['lineups'][1]['uncertain'],'unmatched substitution marks uncertainty');
// Player stats, in the provider's documented shape (fixtures?ids= response).
$ps=['players'=>[['team'=>['id'=>1],'players'=>[
  ['player'=>['id'=>3,'name'=>'Forward'],'statistics'=>[['games'=>['minutes'=>60,'number'=>9,'position'=>'F','rating'=>'7.8','substitute'=>false],'goals'=>['total'=>2,'assists'=>null,'saves'=>null,'conceded'=>0],'shots'=>['total'=>4,'on'=>3],'passes'=>['total'=>20,'key'=>2,'accuracy'=>'15'],'tackles'=>['total'=>null],'duels'=>['total'=>9,'won'=>5],'cards'=>['yellow'=>0,'red'=>0]]]],
  ['player'=>['id'=>5,'name'=>'Bench'],'statistics'=>[['games'=>['minutes'=>null,'rating'=>null,'substitute'=>true]]]],
  ['player'=>['id'=>4,'name'=>'Sub'],'statistics'=>[['games'=>['minutes'=>30,'rating'=>'11.5','substitute'=>true]]]]]]]];
$pp=M::project($raw+$ps)['players']['1'];
check(count($pp)===2&&$pp[0]['id']===3,'unused substitutes are left out of player stats');
check($pp[0]['rating']===7.8&&$pp[0]['goals']===2&&$pp[0]['shotsOn']===3&&$pp[0]['passesAccurate']===15,'player stats: numeric strings become numbers');
check($pp[0]['assists']===null&&$pp[0]['tackles']===null&&$pp[0]['saves']===null&&$pp[0]['conceded']===0,'null or missing stays null (unknown); an explicit 0 stays 0');
check($pp[1]['goals']===null&&$pp[1]['shots']===null,'player with no stats blocks: everything unknown, not zero');
check($pp[1]['rating']===null&&$pp[1]['sub']===true,'out-of-range rating dropped, not shown');
check(M::project($raw)['players']===[],'no player coverage: empty');
check(M::project([])['events']===[]&&M::project([])['teams']['home']['score']===null,'absent provider coverage');
check(M::safeMessage('hello [SPOILER]secret[/SPOILER] world')==='hello [hidden spoiler] world','spoiler removed with descriptive placeholder');
check(M::safeMessage('[IMG]https://example.com/a.jpg[/IMG]')==='[image]','image replaced cleanly');
check(M::safeMessage('[ATTACH type="full"]123[/ATTACH]')==='[image]','space-attributed attach replaced cleanly');
check(M::safeMessage('[MEDIA=youtube]abc[/MEDIA]')==='[embedded media]','media replaced cleanly');
check(M::safeMessage('[QUOTE]some text[/QUOTE]')==='[quoted post]','anonymous quote replaced cleanly');
check(!str_contains(M::safeMessage('[QUOTE]outer [QUOTE]inner[/QUOTE] secret[/QUOTE] hi'),'secret'),'nested quote fails closed');
check(M::safeMessage('[IMG]private')==='[content hidden in live view]','unclosed media fails closed');
$a=M::annotateEvents($s,null,100);$b=M::annotateEvents($cs,$a,200);
check(array_column($a['events'],'observedAt')===[100,100,100],'initial event observation');
check(array_column($b['events'],'observedAt')===[100,100],'preserve first observation and remove corrected events');
$c=M::annotateEvents($s,$b,300);check(array_column($c['events'],'observedAt')===[100,100,300],'reappearing event uses new observation time');
check(array_keys(M::players($s))===[2,4,3,1],'votable players exclude unused bench');
$plain=fn($m)=>M::plainText(M::safeMessage($m));
check($plain('[USER=55]@Dave[/USER] get in [B]YES[/B]')==='@Dave get in YES','mention and bold become plain text');
check($plain('[URL unfurl="true"]https://example.com/a[/URL]')==='https://example.com/a','XF 2.3 unfurl link keeps URL');
check($plain("[URL='https://example.com']the goal[/URL]")==='the goal (https://example.com)','labelled link keeps its target');
check($plain('[URL=https://example.com]https://example.com[/URL]')==='https://example.com','label equal to target not repeated');
check($plain('[COLOR=rgb(26, 188, 156)]green[/COLOR] [SIZE=5]big[/SIZE] [LIST][*]one[*]two[/LIST]')==="green big\n- one\n- two",'formatting tags dropped and list bullets separated');
check($plain('[QUOTE="Bob, post: 1, member: 2"]1-0![/QUOTE]'."\n".'[I]agreed[/I]')==="[Replying to Bob]\nagreed",'quote preserves author without leaking body');
check($plain('Score was [1-0] at HT, [sic]')==='Score was [1-0] at HT, [sic]','ordinary brackets untouched');
echo "$n checks passed\n";
