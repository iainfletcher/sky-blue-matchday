<?php
namespace Sbt\Ratings\Service;

/**
 * Season report built from ballots parsed out of the forum's Player Ratings threads.
 * Players are keyed by the bot's name ("Brandon Thomas-Asante"); one ratings thread = one match.
 * The bot lists Coventry players only, so opposition players can't appear.
 */
final class Report
{
    public function __construct(private $db) {}

    public static function season(int $time): int
    {
        $year=(int)gmdate('Y',$time);
        return (int)gmdate('n',$time)<7 ? $year-1 : $year;
    }

    /**
     * $rows: ['match'=>ratings thread id,'player'=>key,'posted_at'=>,'total'=>sum,'votes'=>count] per match and player.
     * $motm: ['match'=>,'player'=>,'posted_at'=>,'votes'=>MOTM votes] per match and player. A player can have
     * MOTM votes in a match with no scores (an MOTM-only ballot): he's still listed, with the MOTM counted
     * and no average invented (average null, matches counts rated matches only).
     * $stats: "match:player" => [rating, goals, assists], each possibly null (unknown). "coverage" counts
     * rated matches with a stats row; "stats" averages the provider rating over rated matches that have
     * one; "gap" is forum minus stats over matches with both. Goals and assists sum known values only and
     * stay null when none are known: unknown is never zero.
     */
    public static function summarize(array $rows,int $season=0,array $stats=[],array $motm=[]): array
    {
        $players=[];$seasons=[];
        foreach ($rows as $row) {
            $count=(int)$row['votes'];$sum=(float)$row['total'];
            if ($count<1 || $sum<$count || $sum>$count*10) continue;
            $s=self::season((int)$row['posted_at']);$seasons[$s]=$s;
            if ($season && $s!==$season) continue;
            $players[(string)$row['player']]['matches'][(int)$row['match']]=['sum'=>$sum,'count'=>$count];
        }
        foreach ($motm as $m) {
            if ((int)$m['votes']<1) continue;
            $s=self::season((int)$m['posted_at']);$seasons[$s]=$s;
            if ($season && $s!==$season) continue;
            $key=(string)$m['player'];
            $players[$key]['motm']=($players[$key]['motm']??0)+(int)$m['votes'];
        }
        $out=[];
        foreach ($players as $name=>$p) {
            $total=0;$votes=0;$means=0;$statSum=0;$statGames=0;$gapSum=0;$goals=null;$assists=null;$coverage=0;
            foreach ($p['matches']??[] as $match=>$m) {
                $total+=$m['sum'];$votes+=$m['count'];$mean=$m['sum']/$m['count'];$means+=$mean;
                $st=$stats[$match.':'.$name]??null; if (!$st) continue;
                $coverage++;
                if (($st['goals']??null)!==null) $goals=($goals??0)+(int)$st['goals'];
                if (($st['assists']??null)!==null) $assists=($assists??0)+(int)$st['assists'];
                if (($st['rating']??null)!==null && $st['rating']!=='') {$r=(float)$st['rating'];$statSum+=$r;$statGames++;$gapSum+=$mean-$r;}
            }
            $games=count($p['matches']??[]);
            $out[]=['name'=>$name,'matches'=>$games,'votes'=>$votes,'motm'=>(int)($p['motm']??0),
                'average'=>$games?number_format($means/$games,2,'.',''):null,'weighted'=>$votes?number_format($total/$votes,2,'.',''):null,
                'stats'=>$statGames?number_format($statSum/$statGames,2,'.',''):null,
                'gap'=>$statGames?sprintf('%+.2f',$gapSum/$statGames):null,'goals'=>$goals,'assists'=>$assists,'coverage'=>$coverage];
        }
        // Rated players by average; MOTM-only players after them, by MOTM votes.
        usort($out,static fn($a,$b)=>(($a['average']===null)<=>($b['average']===null)) ?: ((float)$b['average']<=>(float)$a['average']) ?: ($b['motm']<=>$a['motm']) ?: ($b['matches']<=>$a['matches']) ?: ($b['votes']<=>$a['votes']) ?: strcasecmp($a['name'],$b['name']));
        rsort($seasons,SORT_NUMERIC);
        return ['rows'=>$out,'seasons'=>$seasons,'season'=>$season];
    }

    /** Template-ready strings: unknown is "—", a real 0 stays 0. */
    public static function display(array $r): array
    {
        $dash=static fn($v)=>$v===null?'—':(string)$v;
        return ['average'=>$dash($r['average']),'weighted'=>$dash($r['weighted']),'stats'=>$dash($r['stats']),'gap'=>$dash($r['gap']),'goals'=>$dash($r['goals']),'assists'=>$dash($r['assists']),
            'coverage'=>$r['coverage'].' of '.$r['matches']];
    }

    /**
     * $visible: ratings thread ids the viewer can see (the controller checks XenForo permissions).
     * $stats: optional fn(array $thread, array $players): key => ['rating','goals','assists',...], supplied
     * when the Sky Blue Matchday add-on is installed and keeping provider stats. Without it, the stats columns show —.
     */
    public function build(array $visible,int $season=0,?callable $stats=null): array
    {
        $ids=array_values(array_unique(array_filter(array_map('intval',$visible),static fn($id)=>$id>0)));
        $rows=[];$motm=[];$known=[];
        foreach (array_chunk($ids,200) as $chunk) {
            $in=implode(',',array_fill(0,count($chunk),'?'));
            foreach ($this->db->fetchAll('SELECT s.thread_id AS `match`,s.player_key AS player,t.post_date AS posted_at,SUM(s.rating) AS total,COUNT(*) AS votes
                FROM xf_sbt_ratings_score s INNER JOIN xf_thread t ON t.thread_id=s.thread_id INNER JOIN xf_user u ON u.user_id=s.user_id
                WHERE s.thread_id IN ('.$in.') AND s.rating BETWEEN 1 AND 10 GROUP BY s.thread_id,s.player_key,t.post_date',$chunk) as $row) $rows[]=$row;
            foreach ($this->db->fetchAll('SELECT m.thread_id AS `match`,m.player_key AS player,t.post_date AS posted_at,COUNT(*) AS votes FROM xf_sbt_ratings_motm m INNER JOIN xf_thread t ON t.thread_id=m.thread_id INNER JOIN xf_user u ON u.user_id=m.user_id
                WHERE m.thread_id IN ('.$in.') GROUP BY m.thread_id,m.player_key,t.post_date',$chunk) as $m) $motm[]=$m;
            if ($stats) foreach ($this->db->fetchAll('SELECT t.thread_id,t.title,t.post_date,t.node_id,r.players FROM xf_sbt_ratings_thread r INNER JOIN xf_thread t ON t.thread_id=r.thread_id WHERE r.thread_id IN ('.$in.') AND r.players IS NOT NULL',$chunk) as $t) {
                $players=Threads::players($t); if (!$players) continue;
                foreach ($stats($t,$players) as $key=>$st) $known[$t['thread_id'].':'.$key]=$st;
            }
        }
        $report=self::summarize($rows,$season,$known,$motm);
        foreach ($report['rows'] as &$r) $r['show']=self::display($r);
        unset($r);
        return $report;
    }
}
