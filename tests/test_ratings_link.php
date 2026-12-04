<?php
// Pairing Player Ratings threads with match threads, using real titles from the forum (4 Dec 2026).
foreach (['Ballot','RatingsLink'] as $c) require __DIR__.'/../upload/src/addons/Sbt/Matchday/Service/'.$c.'.php';
use Sbt\Matchday\Service\RatingsLink as L;
$n=0;
function check($a,$b,$label){global $n;if($a!==$b)throw new RuntimeException($label.': '.var_export($a,true));$n++;echo "PASS $label\n";}
check(L::ratingsTitle('Coventry City 2-0 Ipswich Town - Tue 1st December'),['home'=>'Coventry City','away'=>'Ipswich Town','homeGoals'=>2,'awayGoals'=>0,'day'=>1,'month'=>12],'ratings title');
check(L::matchTitle('Coventry City vs Ipswich Town (H) - Coventry Building Society Arena - Tue 1st December (8pm KO)'),['home'=>'Coventry City','away'=>'Ipswich Town','day'=>1,'month'=>12],'match title');
check(L::matchTitle('Coventry City vs Newcastle United [PL] (H) - CBS Arena - Mon 12 October (8pm KO)')['month'],10,'competition tag and "12 October" without suffix');
check(L::matchTitle('Coventry City vs Brighton & Hove Albion FC (H) - Match Thread - Sun 13th September (2pm KO)')['away'],'Brighton & Hove Albion FC','"- Match Thread -" middle part');
check(L::matchTitle('Blackburn away'),null,'free-form title: not parsed (fails closed)');
$matches=[['thread_id'=>182070,'title'=>'Manchester United vs Coventry City (A) - Old Trafford - Sat 5th December (3pm KO)'],
  ['thread_id'=>182049,'title'=>'Coventry City vs Ipswich Town (H) - Coventry Building Society Arena - Tue 1st December (8pm KO)'],
  ['thread_id'=>182040,'title'=>'Leeds United vs Coventry City (A) - Elland Road - Sat 28th November (3pm KO)']];
check(L::pick('Coventry City 2-0 Ipswich Town - Tue 1st December',$matches,false),182049,'ratings -> match: Ipswich');
check(L::pick('Leeds United 3-0 Coventry City - Sat 28th November',$matches,false),182040,'ratings -> match: Leeds');
$ratings=[['thread_id'=>182074,'title'=>'Coventry City 2-0 Ipswich Town - Tue 1st December'],['thread_id'=>182062,'title'=>'Leeds United 3-0 Coventry City - Sat 28th November']];
check(L::pick($matches[1]['title'],$ratings,true),182074,'match -> ratings: Ipswich');
check(L::pick($matches[0]['title'],$ratings,true),null,'no ratings thread yet: nothing linked');
check(L::pick('Coventry City 2-0 Ipswich Town - Wed 2nd December',$matches,false),null,'wrong date: no link');
check(L::pick('Coventry City 2-0 Ipswich - Tue 1st December',$matches,false),null,'unknown short name without an alias: no link');
check(L::pick('Coventry City 2-0 Ipswich - Tue 1st December',$matches,false,['ipswich town'=>['ipswich']]),182049,'opponent alias lets it link');
check(L::pick('Brighton & Hove Albion 1-1 Coventry City - Sun 13th September',[['thread_id'=>1,'title'=>'Brighton & Hove Albion FC vs Coventry City (A) - Amex - Sun 13th September (2pm KO)']],false),1,'"FC" ignored');
$twice=array_merge($matches,[['thread_id'=>9,'title'=>'Coventry City vs Ipswich Town (H) - CBS Arena - Tue 1st December (8pm KO)']]);
check(L::pick('Coventry City 2-0 Ipswich Town - Tue 1st December',$twice,false),null,'two candidates: ambiguous, no link');
echo "$n ratings link checks passed\n";
