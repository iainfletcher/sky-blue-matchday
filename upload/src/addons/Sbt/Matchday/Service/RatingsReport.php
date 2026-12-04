<?php
namespace Sbt\Matchday\Service;

/**
 * Season report built from ballots parsed out of the forum's Player Ratings threads.
 * Players are keyed by the bot's name ("Brandon Thomas-Asante"); one ratings thread = one match.
 * The bot lists Coventry players only, so opposition players can't appear.
 */
final class RatingsReport
{
    public function __construct(private $db) {}

    public static function season(int $time): int
    {
        $year=(int)gmdate('Y',$time);
        return (int)gmdate('n',$time)<7 ? $year-1 : $year;
    }

    /**
     * $rows: ['match'=>ratings thread id,'player'=>key,'posted_at'=>,'total'=>sum,'votes'=>count] per match and player.
     * $motm: "match:player" => MOTM votes. $stats: "match:player" => [rating, goals, assists], each possibly
     * null (unknown). "coverage" counts rated matches with a stats row; "stats" averages the provider rating
     * over rated matches that have one; "gap" is forum minus stats over matches with both. Goals and
     * assists sum known values only and stay null when none are known: unknown is never zero.
     */
    public static function summarize(array $rows,int $season=0,array $stats=[],array $motm=[]): array
    {
        $players=[];$seasons=[];
        foreach ($rows as $row) {
            $count=(int)$row['votes'];$sum=(float)$row['total'];
            if ($count<1 || $sum<$count || $sum>$count*10) continue;
            $s=self::season((int)$row['posted_at']);$seasons[$s]=$s;
            if ($season && $s!==$season) continue;
            $key=(string)$row['player'];$match=(int)$row['match'];
            $players[$key]['matches'][$match]=['sum'=>$sum,'count'=>$count];
        }
        $out=[];
        foreach ($players as $name=>$p) {
            $total=0;$votes=0;$means=0;$statSum=0;$statGames=0;$gapSum=0;$goals=null;$assists=null;$coverage=0;$motmVotes=0;
            foreach ($p['matches'] as $match=>$m) {
                $total+=$m['sum'];$votes+=$m['count'];$mean=$m['sum']/$m['count'];$means+=$mean;
                $motmVotes+=(int)($motm[$match.':'.$name]??0);
                $st=$stats[$match.':'.$name]??null; if (!$st) continue;
                $coverage++;
                if (($st['goals']??null)!==null) $goals=($goals??0)+(int)$st['goals'];
                if (($st['assists']??null)!==null) $assists=($assists??0)+(int)$st['assists'];
                if (($st['rating']??null)!==null && $st['rating']!=='') {$r=(float)$st['rating'];$statSum+=$r;$statGames++;$gapSum+=$mean-$r;}
            }
            $games=count($p['matches']);
            $out[]=['name'=>$name,'matches'=>$games,'votes'=>$votes,'motm'=>$motmVotes,
                'average'=>number_format($means/$games,2,'.',''),'weighted'=>number_format($total/$votes,2,'.',''),
                'stats'=>$statGames?number_format($statSum/$statGames,2,'.',''):null,
                'gap'=>$statGames?sprintf('%+.2f',$gapSum/$statGames):null,'goals'=>$goals,'assists'=>$assists,'coverage'=>$coverage];
        }
        usort($out,static fn($a,$b)=>((float)$b['average']<=>(float)$a['average']) ?: ($b['matches']<=>$a['matches']) ?: ($b['votes']<=>$a['votes']) ?: strcasecmp($a['name'],$b['name']));
        rsort($seasons,SORT_NUMERIC);
        return ['rows'=>$out,'seasons'=>$seasons,'season'=>$season];
    }

    /** Template-ready strings: unknown is "—", a real 0 stays 0. */
    public static function display(array $r): array
    {
        $dash=static fn($v)=>$v===null?'—':(string)$v;
        return ['stats'=>$dash($r['stats']),'gap'=>$dash($r['gap']),'goals'=>$dash($r['goals']),'assists'=>$dash($r['assists']),
            'coverage'=>$r['coverage'].' of '.$r['matches']];
    }

    /** $visible: ratings thread ids the viewer can see (the controller checks XenForo permissions). */
    public function build(array $visible,int $season=0): array
    {
        $ids=array_values(array_unique(array_filter(array_map('intval',$visible),static fn($id)=>$id>0)));
        $rows=[];$motm=[];$stats=[];
        foreach (array_chunk($ids,200) as $chunk) {
            $in=implode(',',array_fill(0,count($chunk),'?'));
            foreach ($this->db->fetchAll('SELECT s.ratings_thread_id AS `match`,s.player_key AS player,r.posted_at,SUM(s.rating) AS total,COUNT(*) AS votes
                FROM xf_sbt_ballot_score s INNER JOIN xf_sbt_rating_thread r ON r.ratings_thread_id=s.ratings_thread_id INNER JOIN xf_user u ON u.user_id=s.user_id
                WHERE s.ratings_thread_id IN ('.$in.') AND s.rating BETWEEN 1 AND 10 GROUP BY s.ratings_thread_id,s.player_key,r.posted_at',$chunk) as $row) $rows[]=$row;
            foreach ($this->db->fetchAll('SELECT m.ratings_thread_id AS `match`,m.player_key AS player,COUNT(*) AS votes FROM xf_sbt_ballot_motm m INNER JOIN xf_user u ON u.user_id=m.user_id
                WHERE m.ratings_thread_id IN ('.$in.') GROUP BY m.ratings_thread_id,m.player_key',$chunk) as $m) $motm[$m['match'].':'.$m['player']]=(int)$m['votes'];
            // Provider stats (only if the admin opted in to keeping them): via the fixture and the name -> provider id map.
            foreach ($this->db->fetchAll('SELECT ratings_thread_id,fixture_id,pids FROM xf_sbt_rating_thread WHERE ratings_thread_id IN ('.$in.') AND fixture_id>0 AND pids IS NOT NULL',$chunk) as $t) {
                $pids=json_decode((string)$t['pids'],true); if (!is_array($pids) || !$pids) continue;
                $byPid=[]; foreach ($this->db->fetchAll('SELECT player_id,rating,goals,assists FROM xf_sbt_match_player_stat WHERE fixture_id=?',(int)$t['fixture_id']) as $st) $byPid[(int)$st['player_id']]=$st;
                foreach ($pids as $key=>$pid) if (isset($byPid[(int)$pid])) $stats[$t['ratings_thread_id'].':'.$key]=$byPid[(int)$pid];
            }
        }
        $report=self::summarize($rows,$season,$stats,$motm);
        foreach ($report['rows'] as &$r) $r['show']=self::display($r);
        unset($r);
        return $report;
    }
}
