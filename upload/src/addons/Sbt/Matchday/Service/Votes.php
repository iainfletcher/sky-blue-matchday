<?php
namespace Sbt\Matchday\Service;

final class Votes
{
    private $db;
    public function __construct() { $this->db=\XF::db(); }

    /** The final score must already be visible at the maximum delay before votes open. */
    public static function open(?array $snapshot, int $team): bool
    {
        return $snapshot && in_array($snapshot['state']['status']??'', ['FT','AET','PEN'], true) && count(MatchState::rateable($snapshot['state'],$team))>0;
    }

    public static function sameFixture(int $requested,int $configured): bool
    {
        return $requested>0 && $requested===$configured;
    }

    public function summary(int $thread,int $fixture,int $user,array $snapshot,bool $canVote,int $team): array
    {
        $players=MatchState::rateable($snapshot['state'],$team);
        foreach ($players as &$p) $p+=['average'=>null,'count'=>0,'mine'=>null,'motm'=>0,'myMotm'=>false];
        unset($p);
        $rows=$this->db->fetchAll('SELECT player_id,AVG(rating) AS average,COUNT(*) AS count,MAX(CASE WHEN user_id=? THEN rating ELSE NULL END) AS mine FROM xf_sbt_match_rating WHERE thread_id=? AND fixture_id=? GROUP BY player_id',[$user,$thread,$fixture]);
        foreach ($rows as $r) {
            $id=(int)$r['player_id']; if (!isset($players[$id])) continue;
            $players[$id]['average']=round((float)$r['average'],1);
            $players[$id]['count']=(int)$r['count'];
            $players[$id]['mine']=$r['mine']===null?null:(int)$r['mine'];
        }
        $rows=$this->db->fetchAll('SELECT player_id,COUNT(*) AS count,MAX(CASE WHEN user_id=? THEN 1 ELSE 0 END) AS mine FROM xf_sbt_match_motm WHERE thread_id=? AND fixture_id=? GROUP BY player_id',[$user,$thread,$fixture]);
        foreach ($rows as $r) {
            $id=(int)$r['player_id']; if (!isset($players[$id])) continue;
            $players[$id]['motm']=(int)$r['count']; $players[$id]['myMotm']=(bool)$r['mine'];
        }
        return ['open'=>true,'canVote'=>$canVote,'players'=>array_values($players)];
    }

    public function save(int $thread,int $fixture,int $user,int $player,string $kind,int $rating,array $identity): void
    {
        if ($kind==='rating' && $rating>=1 && $rating<=10) {
            // Keep the minimum identity needed for the report, independently of snapshot retention.
            $this->db->query('INSERT INTO xf_sbt_match_rated_player (thread_id,fixture_id,player_id,team_id,player_name,team_name,kickoff) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE team_id=VALUES(team_id),player_name=VALUES(player_name),team_name=VALUES(team_name),kickoff=VALUES(kickoff)',[$thread,$fixture,$player,(int)$identity['teamId'],mb_substr($identity['name'],0,255),mb_substr($identity['teamName'],0,255),(int)$identity['kickoff']]);
            $this->db->query('INSERT INTO xf_sbt_match_rating (thread_id,fixture_id,user_id,player_id,rating) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE rating=VALUES(rating)',[$thread,$fixture,$user,$player,$rating]);
        } elseif ($kind==='motm') {
            $this->db->query('INSERT INTO xf_sbt_match_motm (thread_id,fixture_id,user_id,player_id) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE player_id=VALUES(player_id)',[$thread,$fixture,$user,$player]);
        } else throw new \InvalidArgumentException('Invalid vote');
    }
}
