<?php
$base=__DIR__.'/../upload/src/addons/Sbt/Matchday/Service/';
foreach (['PollBudget','ProviderBusy','Provider','FixtureMatcher','MatchState','Votes'] as $class) require_once $base.$class.'.php';
use Sbt\Matchday\Service\PollBudget as P;
use Sbt\Matchday\Service\FixtureMatcher as F;
use Sbt\Matchday\Service\Provider;
use Sbt\Matchday\Service\Votes;
$n=0;
function check($actual,$expected,$label){global $n;if($actual!==$expected)throw new RuntimeException($label.': '.var_export($actual,true));$n++;echo "PASS $label\n";}
// Live cadence speeds up as the match goes on (owner's call: late goals matter most).
$early=P::interval('1H',4,0,0,10);$mid=P::interval('2H',40,0,0,60);$late=P::interval('2H',58,0,0,80);
check($early>$mid && $mid>$late,true,'later in the match polls more often');
check($late<=60,true,'final 20 minutes at a minute or better');
check(P::interval('2H',95,0,0,80),null,'hard daily cap still stops');
check(P::interval('2H',93,0,0,80),P::LIVE_MAX,'budget nearly gone: slowest live cadence, not a stop');
check(P::interval('2H',4,0,0,90,8)>=P::LIVE_MIN,true,'stoppage time never below the 30-second floor');
check(P::interval('LIVE',4,0,0,80)===P::interval('2H',4,0,0,80),true,'generic LIVE status follows the clock');
check(P::interval('P',90,0,0,120),60,'penalty shoot-out');
check(P::interval('BT',80,0,0,90),300,'break before extra time');
check(P::interval('HT',50,1000,900),300,'half-time');
check(P::interval('FT',20,1000,900),null,'full-time');
check(P::interval('PST',0,1000,900),86400,'postponed recheck');
check(P::interval('NS',0,1000,1040),60,'kickoff imminent');
check(P::interval('NS',0,1000,5000),2200,'pre-match slow');
check(P::day(86399),19700101,'UTC day');
check(P::tomorrow(86399),86400,'UTC reset');
// Whole-match simulations on a simulated clock: 1H 48', HT 15', 2H to 90+6, optional BT/ET/pens.
function simulate($used,$et=false){
    $phases=[['1H',48*60,0],['HT',15*60,45],['2H',51*60,45]];
    if($et) $phases=array_merge($phases,[['BT',5*60,90],['ET',33*60,90],['P',8*60,120]]);
    $avg=[];
    foreach($phases as [$st,$len,$base]){ $t=0;
        while($t<$len){ $m=in_array($st,['HT','BT','P'],true)?$base:$base+intdiv($t,60);
            $i=P::interval($st,$used,0,0,$m); if($i===null) return [$used,$avg];
            $k=$st==='2H'?($m<70?'2Hearly':'2Hlate'):$st; $avg[$k][]=$i; $used++; $t+=$i; } }
    return [$used,array_map(fn($v)=>array_sum($v)/count($v),$avg)];
}
[$used,$avg]=simulate(4);
check($used<=95,true,'league match stays in budget');
check($avg['1H']>$avg['2Hearly'] && $avg['2Hearly']>$avg['2Hlate'],true,'simulated cadence speeds up through the match');
check($avg['2Hlate']<=60,true,'simulated final 20 minutes under a minute');
check(95-$used>=8,true,'extra-time reserve left unused in a league match');
[$used,$avg]=simulate(4,true);
check($used<=95 && isset($avg['ET']),true,'cup match with extra time stays in budget and still covers ET');
[$used,$avg]=simulate(40);
check($used<=95 && $avg['1H']>$avg['2Hlate'],true,'budget spent elsewhere: still in budget, still faster late');
function fixture($id,$kick,$name,$status='NS',$team=1){return ['fixture'=>['id'=>$id,'timestamp'=>$kick,'status'=>['short'=>$status]],'teams'=>['home'=>['id'=>$team,'name'=>'Coventry'],'away'=>['id'=>2,'name'=>$name]]];}
$now=1800000000;$a=fixture(10,$now+300,'Norwich City');$b=fixture(11,$now+600,'Bristol City');
check(F::find([$a,$b],1,'Match Thread: Coventry v Norwich City',$now-60,$now),10,'unique opponent match');
check(F::find([$a,$b],1,'Match Thread: Coventry v Norwich',$now-60,$now),0,'partial opponent fails closed');
check(F::find([$a,fixture(12,$now+100,'Norwich City')],1,'Norwich City vs Coventry',$now-60,$now),0,'ambiguous fixture rejected');
check(F::find([$a],1,'Norwich City vs Coventry',$now-700000,$now),0,'old thread rejected');
check(F::find([fixture(10,$now+300,'Norwich City','PST')],1,'Norwich City vs Coventry',$now-60,$now),0,'postponed rejected');
check(F::find([fixture(10,$now+300,'Norwich City','NS',99)],1,'Norwich City vs Coventry',$now-60,$now),0,'wrong team rejected');
check(Votes::open(null,1),false,'no snapshot cannot vote');
check(Votes::open(['state'=>['status'=>'2H','lineups'=>[]]],1),false,'live vote closed');
check(Votes::open(['state'=>['status'=>'FT','lineups'=>[]]],1),false,'no line-ups cannot vote');
$state=['status'=>'FT','lineups'=>[['teamId'=>1,'active'=>[['id'=>1,'name'=>'Test']]]]];
check(Votes::open(['state'=>$state],1),true,'final eligible players');
check(Votes::open(['state'=>$state],2),false,'opposition-only line-up: ratings stay closed');
// A deterministic DB double verifies reservation ordering/limits; this does not replace real MySQL concurrency testing.
final class FakeDb {
    public array $used=[];private int $affected=0;private int $nextRequest=0;
    public function query($sql,$args=[]){
        $this->affected=0;
        if(str_contains($sql,'xf_sbt_match_api_gate')){
            if(str_starts_with($sql,'UPDATE') && $this->nextRequest<=$args[1]){$this->nextRequest=$args[0];$this->affected=1;}
        }
        elseif(str_starts_with($sql,'INSERT IGNORE')){$this->used[$args]??=0;}
        elseif(str_contains($sql,'used=used+1')&&$this->used[$args[0]]<$args[1]){$this->used[$args[0]]++;$this->affected=1;}
        return $this;
    }
    public function rowsAffected(){return $this->affected;}
    public function fetchOne($sql,$day){return $this->used[$day]??0;}
}
$db=new FakeDb();$provider=new Provider($db);$accepted=0;
for($i=0;$i<200;$i++)if($provider->reserve($now))$accepted++;
check($accepted,95,'shared reservation cap');
check($provider->used($now),95,'failed reservations do not increment');
check($provider->reserve(P::tomorrow($now)),true,'new UTC day available');
check($provider->claimSlot($now),true,'first global rate slot');
check($provider->claimSlot($now),false,'parallel fixture cannot acquire same slot');
check($provider->claimSlot($now+7),false,'rate limit before eight seconds');
check($provider->claimSlot($now+8),true,'new slot after eight seconds');
$gate=new Provider(new FakeDb());$slots=0;
for($second=0;$second<60;$second++)if($gate->claimSlot($now+$second))$slots++;
check($slots,8,'at most eight requests in one minute');
check(Votes::sameFixture(42,42),true,'matching fixture accepts vote');
check(Votes::sameFixture(42,43),false,'stale fixture vote rejected');
check(Votes::sameFixture(0,0),false,'empty fixture rejected');
check(P::afterTerminal('2H','1H',1000,1060),1060,'live status keeps cadence');
check(P::afterTerminal('FT','2H',1000,P::NEVER),2800,'first full-time rechecks once after 30 minutes');
check(P::afterTerminal('FT','FT',2800,2860),P::NEVER,'confirmed full-time stops');
check(P::afterTerminal('PEN','',1000,0),2800,'terminal with no history rechecks once');
$al=F::parseAliases("Wolves = Wolverhampton Wanderers, Wolverhampton\nbad line\nWest Brom = West Bromwich Albion");
check($al,['wolves'=>['wolverhampton wanderers','wolverhampton'],'west brom'=>['west bromwich albion']],'alias option parsed');
$w=fixture(20,$now+300,'Wolves');
check(F::find([$w],1,'Coventry City vs Wolverhampton Wanderers (H) - CBS Arena - Sat 5th December (3pm KO)',$now-60,$now),0,'provider short name absent fails closed');
check(F::find([$w],1,'Coventry City vs Wolverhampton Wanderers (H) - CBS Arena - Sat 5th December (3pm KO)',$now-60,$now,$al),20,'alias matches forum title');
check(F::find([$w,fixture(21,$now+600,'Wolverhampton Res')],1,'Coventry City vs Wolverhampton Wanderers (H)',$now-60,$now,['wolves'=>['wolverhampton'],'wolverhampton res'=>['wolverhampton']]),0,'alias ambiguity still fails closed');
check(F::find([fixture(22,$now+300,'Ipswich')],1,'Coventry City vs Ipswich Town (H) - Coventry Building Society Arena - Tue 1st December (8pm KO)',$now-60,$now),22,'real SBT title format matches');
check(F::season(0,gmmktime(12,0,0,12,5,2026)),2026,'auto season mid-season');
check(F::season(0,gmmktime(12,0,0,6,30,2027)),2026,'auto season: June is still last season');
check(F::season(0,gmmktime(12,0,0,7,1,2027)),2027,'auto season rolls over in July');
check(F::season(2025,gmmktime(12,0,0,12,5,2026)),2025,'explicit season overrides');
echo "$n checks passed\n";
