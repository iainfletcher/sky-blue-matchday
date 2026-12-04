<?php
namespace Sbt\Matchday\Service;

final class FixtureCatalog
{
    private $db;
    public function __construct() { $this->db=\XF::db(); }

    public function resolve($thread, $options, string $key, int $now, bool $allowDiscovery=true): int
    {
        $id=(int)$thread->thread_id;
        if ($id===(int)$options->sbtMatchThread) {
            $fixture=(int)$options->sbtMatchFixture;
            if ($fixture && $fixture!==(int)$this->db->fetchOne('SELECT fixture_id FROM xf_sbt_match_thread WHERE thread_id=?',$id)) $this->db->query('INSERT INTO xf_sbt_match_thread (thread_id,fixture_id) VALUES (?,?) ON DUPLICATE KEY UPDATE fixture_id=VALUES(fixture_id)',[$id,$fixture]);
            return $fixture; // explicit manual setting takes precedence, including chat-only.
        }
        $mapped=(int)$this->db->fetchOne('SELECT fixture_id FROM xf_sbt_match_thread WHERE thread_id=?',$id);
        if ($mapped) return $mapped;
        $team=(int)$options->sbtMatchTeam; $season=FixtureMatcher::season((int)$options->sbtMatchSeason,$now);
        if (!$allowDiscovery || $key==='' || !$team || $season<2000 || $season>2100 || $thread->post_date<$now-1209600) return 0;
        $this->db->query('INSERT IGNORE INTO xf_sbt_match_catalog (team_id,season) VALUES (?,?)',[$team,$season]);
        $lease=$this->db->query('UPDATE xf_sbt_match_catalog SET next_poll=? WHERE team_id=? AND season=? AND next_poll<=?',[$now+60,$team,$season,$now]);
        if ($lease->rowsAffected()) {
            try {
                $fixtures=(new Provider())->fixtures(['team'=>$team,'season'=>$season,'from'=>gmdate('Y-m-d',$now-86400),'to'=>gmdate('Y-m-d',$now+604800)],$key,$now);
                $fixtures=array_map(static fn($f)=>['fixture'=>['id'=>$f['fixture']['id']??0,'timestamp'=>$f['fixture']['timestamp']??0,'status'=>['short'=>$f['fixture']['status']['short']??'TBD']],'teams'=>['home'=>['id'=>$f['teams']['home']['id']??0,'name'=>$f['teams']['home']['name']??''],'away'=>['id'=>$f['teams']['away']['id']??0,'name'=>$f['teams']['away']['name']??'']]],$fixtures);
                $this->db->query('UPDATE xf_sbt_match_catalog SET payload=?, observed_at=?, next_poll=? WHERE team_id=? AND season=?',[json_encode($fixtures,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),time(),$now+86400,$team,$season]);
            } catch (ProviderBusy $e) {
                $this->db->query('UPDATE xf_sbt_match_catalog SET next_poll=? WHERE team_id=? AND season=?',[$now+$e->retrySeconds(),$team,$season]);
            } catch (\Throwable $e) {
                if (class_exists('\\XF', false)) {
                    \XF::logError('Sbt\\Matchday: fixture catalog refresh failed for team '.$team.' ('.get_class($e).': '.substr($e->getMessage(), 0, 120).')');
                }
                $this->db->query('UPDATE xf_sbt_match_catalog SET next_poll=? WHERE team_id=? AND season=?',[$now+3600,$team,$season]);
            }
        }
        $row=$this->db->fetchRow('SELECT payload,observed_at FROM xf_sbt_match_catalog WHERE team_id=? AND season=?',[$team,$season]);
        if (!$row || (int)$row['observed_at']<$now-86400) return 0;
        $fixtures=json_decode((string)$row['payload'],true);
        $match=FixtureMatcher::find(is_array($fixtures)?$fixtures:[],$team,(string)$thread->title,(int)$thread->post_date,$now,FixtureMatcher::parseAliases((string)($options->sbtMatchAliases??'')));
        if (!$match) return 0;
        $this->db->query('INSERT IGNORE INTO xf_sbt_match_thread (thread_id,fixture_id) VALUES (?,?)',[$id,$match]);
        return (int)$this->db->fetchOne('SELECT fixture_id FROM xf_sbt_match_thread WHERE thread_id=?',$id);
    }
}
