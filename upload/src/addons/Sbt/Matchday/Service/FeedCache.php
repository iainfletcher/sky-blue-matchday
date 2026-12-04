<?php
namespace Sbt\Matchday\Service;

final class FeedCache
{
    private $db;
    public function __construct() { $this->db = \XF::db(); }

    public function refresh(int $fixture, string $key, int $now, int $archiveDays=2, int $team=0, int $statDays=0): void
    {
        if ($fixture<=0 || $key==='') return;
        // Every viewer hits this every 5 seconds: read first, and only write when a poll is actually due.
        $due=$this->db->fetchOne('SELECT next_poll FROM xf_sbt_match_poll WHERE fixture_id=?',$fixture);
        if ($due===false || $due===null) $this->db->query('INSERT IGNORE INTO xf_sbt_match_poll (fixture_id) VALUES (?)',$fixture);
        elseif ((int)$due>$now) return;
        $lease=$this->db->query('UPDATE xf_sbt_match_poll SET next_poll=? WHERE fixture_id=? AND next_poll<=?',[$now+60,$fixture,$now]);
        if (!$lease->rowsAffected()) return;
        $provider=new Provider();
        if ($provider->used($now)>=PollBudget::DAILY_LIMIT) {
            $this->db->query('UPDATE xf_sbt_match_poll SET next_poll=? WHERE fixture_id=?',[PollBudget::tomorrow($now),$fixture]);
            return;
        }
        try {
            $rows=$provider->fixtures(['ids'=>(string)$fixture],$key,$now);
            if ((int)($rows[0]['fixture']['id']??0)!==$fixture) throw new \RuntimeException('No matching fixture');
            $observed=time();
            $previous=$this->at($fixture,$observed)['state']??null;
            $state=MatchState::annotateEvents(MatchState::project($rows[0]),$previous,$observed);
            $json=json_encode($state,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
            $this->db->query('INSERT INTO xf_sbt_match_snapshot (fixture_id,observed_at,payload) VALUES (?,?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)',[$fixture,$observed,$json]);
            if ($statDays>0 && in_array($state['status'],['FT','AET','PEN'],true)) $this->keepPlayerStats($fixture,$state,$observed,$team);
            $used=$provider->used($observed);
            $interval=PollBudget::interval($state['status'],$used,$observed,$state['kickoff'],isset($state['minute'])?(int)$state['minute']:null,isset($state['extra'])?(int)$state['extra']:null);
            $next=$interval===null?($used>=PollBudget::DAILY_LIMIT?PollBudget::tomorrow($observed):2147483647):$observed+$interval;
            // Terminal state wins over the quota reset, after one re-check 30 minutes later
            // to pick up late corrections (score/VAR fixes, a wrongly reported FT).
            $next=PollBudget::afterTerminal($state['status'],(string)($previous['status']??''),$observed,$next);
            $this->db->query('UPDATE xf_sbt_match_poll SET next_poll=?,last_success=? WHERE fixture_id=?',[$next,$observed,$fixture]);
            $days=max(1,min(30,$archiveDays));
            $this->db->query('DELETE FROM xf_sbt_match_snapshot WHERE observed_at<?',$observed-$days*86400);
            $this->db->query('DELETE FROM xf_sbt_match_quota WHERE quota_day<?',PollBudget::day($observed-7*86400));
        } catch (ProviderBusy $e) {
            $this->db->query('UPDATE xf_sbt_match_poll SET next_poll=? WHERE fixture_id=?',[time()+$e->retrySeconds(),$fixture]);
        } catch (\Throwable $e) {
            // Log only sanitized failure summary — never credentials or raw HTTP headers.
            if (class_exists('\\XF', false)) {
                \XF::logError('Sbt\\Matchday: snapshot refresh failed for fixture '.$fixture.' ('.get_class($e).': '.substr($e->getMessage(), 0, 120).')');
            }
            $next=$provider->used(time())>=PollBudget::DAILY_LIMIT?PollBudget::tomorrow(time()):time()+300;
            $this->db->query('UPDATE xf_sbt_match_poll SET next_poll=? WHERE fixture_id=?',[$next,$fixture]);
        }
    }

    /**
     * Only called when the admin has opted in (sbtMatchStatDays > 0). Configured team only
     * (SBT doesn't rate the opposition). Each terminal poll replaces the fixture's rows, so the
     * 30-minute re-check can correct ratings and drop players removed from a corrected list.
     * An empty player list (missing coverage) changes nothing, so a complete earlier result survives.
 * The provider's name is kept so the ratings add-on can match it to the ratings thread's names (RatingsBridge).
     */
    private function keepPlayerStats(int $fixture, array $state, int $observed, int $team): void
    {
        $players=$team>0?($state['players'][(string)$team] ?? []):[];
        if (!$players) return;
        $cap=static fn($v,$max)=>$v===null?null:min($max,max(0,(int)$v));
        $ids=array_map(static fn($p)=>(int)$p['id'],$players);
        $this->db->query('DELETE FROM xf_sbt_match_player_stat WHERE fixture_id=? AND team_id=? AND player_id NOT IN ('.implode(',',array_fill(0,count($ids),'?')).')',array_merge([$fixture,$team],$ids));
        foreach ($players as $p) {
            $this->db->query('INSERT INTO xf_sbt_match_player_stat (fixture_id,player_id,team_id,player_name,minutes,rating,goals,assists,observed_at) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE team_id=VALUES(team_id),player_name=VALUES(player_name),minutes=VALUES(minutes),rating=VALUES(rating),goals=VALUES(goals),assists=VALUES(assists),observed_at=VALUES(observed_at)',
                [$fixture,(int)$p['id'],$team,isset($p['name'])?mb_substr((string)$p['name'],0,100):null,$cap($p['minutes']??null,65535),$p['rating']??null,$cap($p['goals']??null,255),$cap($p['assists']??null,255),$observed]);
        }
    }

    public function latestObserved(int $fixture, int $cutoff): int
    {
        if (!$fixture) return 0;
        return (int)$this->db->fetchOne('SELECT observed_at FROM xf_sbt_match_snapshot WHERE fixture_id=? AND observed_at<=? ORDER BY observed_at DESC LIMIT 1',[$fixture,$cutoff]);
    }

    public function at(int $fixture, int $cutoff): ?array
    {
        if (!$fixture) return null;
        $row=$this->db->fetchRow('SELECT observed_at,payload FROM xf_sbt_match_snapshot WHERE fixture_id=? AND observed_at<=? ORDER BY observed_at DESC LIMIT 1',[$fixture,$cutoff]);
        if (!$row) return null;
        $data=json_decode($row['payload'],true);
        return is_array($data)?['observedAt'=>(int)$row['observed_at'],'state'=>$data]:null;
    }
}
