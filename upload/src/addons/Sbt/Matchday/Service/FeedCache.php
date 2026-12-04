<?php
namespace Sbt\Matchday\Service;

final class FeedCache
{
    private $db;
    public function __construct() { $this->db = \XF::db(); }

    public function refresh(int $fixture, string $key, int $now, int $archiveDays=2): void
    {
        if ($fixture<=0 || $key==='') return;
        $this->db->query('INSERT IGNORE INTO xf_sbt_match_poll (fixture_id) VALUES (?)',$fixture);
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
            $state=MatchState::annotateEvents(MatchState::project($rows[0]),$this->at($fixture,$observed)['state']??null,$observed);
            $json=json_encode($state,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
            $this->db->query('INSERT INTO xf_sbt_match_snapshot (fixture_id,observed_at,payload) VALUES (?,?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)',[$fixture,$observed,$json]);
            $used=$provider->used($observed);
            $interval=PollBudget::interval($state['status'],$used,$observed,$state['kickoff']);
            $next=$interval===null?($used>=PollBudget::DAILY_LIMIT?PollBudget::tomorrow($observed):2147483647):$observed+$interval;
            // Terminal state wins over the quota reset.
            if (in_array($state['status'],['FT','AET','PEN','CANC','ABD','AWD','WO'],true)) $next=2147483647;
            $this->db->query('UPDATE xf_sbt_match_poll SET next_poll=?,last_success=? WHERE fixture_id=?',[$next,$observed,$fixture]);
            $days=max(1,min(30,$archiveDays));
            $this->db->query('DELETE FROM xf_sbt_match_snapshot WHERE observed_at<?',$observed-$days*86400);
            $this->db->query('DELETE FROM xf_sbt_match_quota WHERE quota_day<?',PollBudget::day($observed-7*86400));
        } catch (ProviderBusy $e) {
            $this->db->query('UPDATE xf_sbt_match_poll SET next_poll=? WHERE fixture_id=?',[time()+$e->retrySeconds(),$fixture]);
        } catch (\Throwable $e) {
            // Do not log provider exceptions that may contain credentials.
            $next=$provider->used(time())>=PollBudget::DAILY_LIMIT?PollBudget::tomorrow(time()):time()+300;
            $this->db->query('UPDATE xf_sbt_match_poll SET next_poll=? WHERE fixture_id=?',[$next,$fixture]);
        }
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
