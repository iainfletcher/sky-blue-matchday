<?php
// Ballot parsing against the forum's real Player Ratings threads (anonymised fixtures) and edge cases.
require __DIR__.'/../upload/src/addons/Sbt/Ratings/Service/Ballot.php';
use Sbt\Ratings\Service\Ballot as B;
$n=0;
function check($a,$b,$label){global $n;if($a!==$b)throw new RuntimeException($label.': '.var_export($a,true));$n++;echo "PASS $label\n";}
function load($f){$d=json_decode(file_get_contents(__DIR__."/fixtures/$f.json"),true);$posts=[];foreach($d['posts'] as $i=>$p)$posts[]=['post_id'=>$i+2,'user_id'=>$p['user'],'message'=>$p['text']];return [$d,$posts];}
// The option's default aliases (options.xml), taken from real posts.
$aliases=['Brandon Thomas-Asante'=>['BTA'],'Milan van Ewijk'=>['MvE'],'Jay Dasilva'=>['JDS'],'Tatsuhiro Sakamoto'=>['Tats'],'Yann Gboho'=>['Ogbo'],'Gustavo Hamer'=>['Gus']];

// --- Ipswich, 1 Dec 2026
[$d,$posts]=load('ratings_ipswich');
$pl=B::template($d['template']);
check(count($pl),15,'Ipswich template: 11 starters + 4 subs');
check([$pl[0]['key'],$pl[0]['sub']],['Carl Rushworth',false],'first starter');
check([$pl[14]['key'],$pl[14]['sub'],$pl[14]['on']],['Sidiki Cherif',true,"90+2'"],'sub with minute on');
$t=B::tally($posts,$pl,$aliases);
check(count($t),10,'Ipswich: 10 members with a ballot or MOTM (quotes and chat excluded)');
check([$t[2]['scores']['Brandon Thomas-Asante'],$t[2]['motm']],[9,'Brandon Thomas-Asante'],'full template ballot');
check([$t[3]['scores'],$t[3]['motm']],[[],'Ethan Pinnock'],'"Pinnock was Man of the Match" counts as an MOTM vote');
check(isset($t[4]),false,'quoting someone else\'s MOTM is not a vote');
check(isset($t[9]),false,'quoting someone else\'s full ballot is not a ballot');
check([$t[10]['scores'],$t[10]['motm']],[[],'Jack Rudoni'],'"Rudoni MOTM for me"');
check(isset($t[16]['scores']['Carl Rushworth']),false,'7.5/10 ignored: whole numbers only (owner)');
check($t[16]['scores']['Ethan Pinnock'],8,'rest of that ballot still counts');
check(isset($t[8]['scores']['Sidiki Cherif']),false,'"n/a /10" ignored');
check($t[8]['scores']['Milan van Ewijk'],8,'"Milan van Ewijk:8 /10" (odd spacing)');

// --- Leeds, 28 Nov 2026
[$d,$posts]=load('ratings_leeds');
$pl=B::template($d['template']);
check(count($pl),16,'Leeds template: 11 + 5 subs');
$t=B::tally($posts,$pl,$aliases);
check(count($t[9]['scores']),16,'nickname ballot ("Name – 6/10", JDS, Tats, Ogbo, BTA, MVE) fully understood');
check([$t[9]['scores']['Bobby Thomas'],$t[9]['scores']['Brandon Thomas-Asante']],[5,7],'"Thomas" is Bobby; "BTA" is Thomas-Asante');
check($t[9]['scores']['Yann Gboho'],6,'"Ogbo" is Gboho');
check([$t[18]['scores'],$t[18]['motm']],[['Gustavo Hamer'=>10],null],'partial ballot "Hamer - 10/10" counts for Hamer only');
check($t[2]['motm'],'Gustavo Hamer','"Man of the match: Gus" via alias');
check(isset($t[22]['scores']['Brandon Thomas-Asante']),false,'6.5/10 ignored');

// --- edge cases
$small=[['key'=>'Bobby Thomas','name'=>'Bobby Thomas','sub'=>false,'on'=>null],['key'=>'Brandon Thomas-Asante','name'=>'Brandon Thomas-Asante','sub'=>false,'on'=>null],
        ['key'=>'Jack Rudoni','name'=>'Jack Rudoni','sub'=>false,'on'=>null],['key'=>'Jack Grealish','name'=>'Jack Grealish','sub'=>true,'on'=>"60'"]];
check(B::parse("Thomas: 7\nThomas-Asante: 9/10",$small)['scores'],['Bobby Thomas'=>7,'Brandon Thomas-Asante'=>9],'surnames resolve, hyphenated name not split');
check(B::parse("Jack: 8/10",$small),null,'a first name shared by two players is ignored, not guessed');
check(B::parse("Rudoni: 0/10\nThomas: 11/10\nNobody: 7/10",$small),null,'out-of-range scores and unknown names ignored');
check(B::parse("Man of the match:\n\nRudoni, superb",$small)['motm'],'Jack Rudoni','MOTM on the line after the label');
check(B::parse('[QUOTE="someone, post: 1, member: 2"]Rudoni: 9/10[QUOTE]Thomas: 3[/QUOTE][/QUOTE]Thomas: 6/10',$small)['scores'],['Bobby Thomas'=>6],'nested quotes with attributes removed');
check(B::parse("[B]Rudoni[/B]: [COLOR=red]8[/COLOR]/10",$small)['scores'],['Jack Rudoni'=>8],'BB formatting ignored');
check(B::template("Rudoni: /10\nThomas: /10"),null,'not the bot\'s format: no template (fails closed)');
$posts=[['post_id'=>1,'user_id'=>7,'message'=>"Rudoni: 6/10\nThomas: 6/10\nMOTM: Rudoni"],['post_id'=>2,'user_id'=>7,'message'=>"Correction:\nThomas: 8/10"],['post_id'=>3,'user_id'=>7,'message'=>'Thomas-Asante was MOTM']];
$t=B::tally($posts,$small);
check([$t[7]['scores'],$t[7]['motm'],$t[7]['post_id']],[['Bobby Thomas'=>8,'Jack Rudoni'=>6],'Brandon Thomas-Asante',3],'latest counts per player and for MOTM, earlier scores kept');
// --- review of PR #7: fail closed on quotes and ambiguous MOTM
check(B::parse("[QUOTE=\"x\"]Rudoni: 9/10\nThomas: 3/10",$small),null,'unclosed quote: the whole post counts for nothing');
check(B::parse("Rudoni: 9/10[/QUOTE]",$small),null,'stray closing quote tag: nothing counts');
check(B::parse(str_repeat('[QUOTE]',25).'Rudoni: 9/10'.str_repeat('[/QUOTE]',25)."\nThomas: 6/10",$small),null,'quotes nested deeper than we unwrap: nothing counts');
check(B::parse("Man of the match: hard to choose between Rudoni and Thomas-Asante",$small),null,'two players named for MOTM: no vote, not the first one');
check(B::parse("Man of the match: Thomas-Asante, ahead of nobody",$small)['motm'],'Brandon Thomas-Asante','"Thomas-Asante" is one player, not Thomas plus Asante');
check(B::parse("Man of the match:\nRudoni or Thomas, can't split them",$small),null,'name on the next line: still exactly one or nothing');
// --- formatting: the centre's ballot reads like a hand-typed one and parses back exactly
$text=B::format($small,['Bobby Thomas'=>7,'Jack Grealish'=>6,'Jack Rudoni'=>9],'Jack Rudoni','Great [b]game[/b]');
check($text,"Starting XI\nBobby Thomas: 7/10\nJack Rudoni: 9/10\n\nSubs\nJack Grealish (on 60'): 6/10\n\nMan of the match: Jack Rudoni\n\nGreat (b)game(/b)",'format: bot layout, unrated players left out, no BB code from the comment');
check(B::parse($text,$small),['scores'=>['Bobby Thomas'=>7,'Jack Rudoni'=>9,'Jack Grealish'=>6],'motm'=>'Jack Rudoni'],'round trip: format then parse gives the same ballot');
echo "$n ballot checks passed\n";
