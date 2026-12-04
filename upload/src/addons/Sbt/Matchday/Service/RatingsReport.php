<?php
namespace Sbt\Matchday\Service;

final class RatingsReport
{
    public function __construct(private $db) {}

    public static function season(int $kickoff): int
    {
        $year=(int)gmdate('Y',$kickoff);
        return (int)gmdate('n',$kickoff)<7 ? $year-1 : $year;
    }

    /**
     * Input grain: thread + fixture + player + team. Multiple visible threads
     * for the same fixture are combined before calculating the match average.
     * Count is rating submissions (not unique people across duplicate threads).
     */
    public static function summarize(array $rows,int $season=0,int $teamId=0): array
    {
        $matches=[];$seasons=[];$teams=[];
        foreach ($rows as $row) {
            $count=(int)$row['votes'];$sum=(float)$row['total'];
            if ($count<1 || $sum<$count || $sum>$count*10) continue;
            $s=self::season((int)$row['kickoff']);$team=(int)$row['team_id'];
            $seasons[$s]=$s;
            if ($season && $s!==$season) continue;
            $teams[$team]=(string)$row['team_name'];
            if ($teamId && $team!==$teamId) continue;
            $player=(int)$row['player_id'];$key=$team.':'.$player;$fixture=(int)$row['fixture_id'];
            if (!isset($matches[$key])) $matches[$key]=['playerId'=>$player,'teamId'=>$team,'name'=>(string)$row['player_name'],'teamName'=>(string)$row['team_name'],'latest'=>0,'fixtures'=>[]];
            $p=&$matches[$key];
            if ((int)$row['kickoff']>=$p['latest']) {
                $p['latest']=(int)$row['kickoff'];$p['name']=(string)$row['player_name'];$p['teamName']=(string)$row['team_name'];
            }
            if (!isset($p['fixtures'][$fixture])) $p['fixtures'][$fixture]=['sum'=>0,'count'=>0];
            $p['fixtures'][$fixture]['sum']+=$sum;$p['fixtures'][$fixture]['count']+=$count;
            unset($p);
        }
        $out=[];
        foreach ($matches as $p) {
            $total=0;$votes=0;$means=0;
            foreach ($p['fixtures'] as $fixture) {
                $total+=$fixture['sum'];$votes+=$fixture['count'];$means+=$fixture['sum']/$fixture['count'];
            }
            $games=count($p['fixtures']);$avg=$means/$games;$weighted=$total/$votes;
            unset($p['fixtures'],$p['latest']);
            $out[]=$p+['matches'=>$games,'votes'=>$votes,'average'=>number_format($avg,2,'.',''),'weighted'=>number_format($weighted,2,'.','')];
        }
        usort($out,static fn($a,$b)=> ((float)$b['average']<=>(float)$a['average']) ?: ($b['matches']<=>$a['matches']) ?: ($b['votes']<=>$a['votes']) ?: strcasecmp($a['name'],$b['name']) ?: ($a['teamId']<=>$b['teamId']) ?: ($a['playerId']<=>$b['playerId']));
        rsort($seasons,SORT_NUMERIC);asort($teams,SORT_NATURAL|SORT_FLAG_CASE);
        return ['rows'=>$out,'seasons'=>$seasons,'teams'=>$teams,'season'=>$season,'teamId'=>$teamId];
    }

    public function build(array $visibleThreadIds,int $season=0,int $teamId=0): array
    {
        $rows=[];
        $ids=array_values(array_unique(array_filter(array_map('intval',$visibleThreadIds),static fn($id)=>$id>0)));
        foreach (array_chunk($ids,200) as $chunk) {
            $placeholders=implode(',',array_fill(0,count($chunk),'?'));
            $sql='SELECT p.thread_id,p.fixture_id,p.player_id,p.team_id,p.player_name,p.team_name,p.kickoff,SUM(r.rating) AS total,COUNT(*) AS votes
              FROM xf_sbt_match_rated_player p INNER JOIN xf_sbt_match_rating r
              ON r.thread_id=p.thread_id AND r.fixture_id=p.fixture_id AND r.player_id=p.player_id
              INNER JOIN xf_user u ON u.user_id=r.user_id
              WHERE p.thread_id IN ('.$placeholders.') AND r.rating BETWEEN 1 AND 10
              GROUP BY p.thread_id,p.fixture_id,p.player_id,p.team_id,p.player_name,p.team_name,p.kickoff
              ORDER BY p.kickoff,p.thread_id';
            foreach ($this->db->fetchAll($sql,$chunk) as $row) $rows[]=$row;
        }
        return self::summarize($rows,$season,$teamId);
    }
}
