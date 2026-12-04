<?php
namespace Sbt\Matchday\Cron;

use Sbt\Matchday\Service\PollBudget;

final class Cleanup
{
    public static function run(): void
    {
        $db=\XF::db(); $now=time();
        $days=max(1,min(30,(int)\XF::options()->sbtMatchArchiveDays));
        $db->query('DELETE FROM xf_sbt_match_snapshot WHERE observed_at<?',$now-$days*86400);
        $db->query('DELETE FROM xf_sbt_match_quota WHERE quota_day<?',PollBudget::day($now-7*86400));
        $db->query('DELETE FROM xf_sbt_match_catalog WHERE observed_at<? AND next_poll<?',[$now-7*86400,$now]);
        $db->query('DELETE m FROM xf_sbt_match_thread m LEFT JOIN xf_thread t ON t.thread_id=m.thread_id WHERE t.thread_id IS NULL');
        $db->query('DELETE p FROM xf_sbt_match_rated_player p LEFT JOIN xf_thread t ON t.thread_id=p.thread_id WHERE t.thread_id IS NULL');
        // Provider player stats: none kept unless the admin opted in; rows past the window go, and
        // stats for fixtures nobody rated go after 7 days. Community ratings are never touched here.
        $statDays=max(0,min(3650,(int)(\XF::options()->sbtMatchStatDays??0)));
        if ($statDays===0) $db->query('DELETE FROM xf_sbt_match_player_stat');
        else {
            $db->query('DELETE FROM xf_sbt_match_player_stat WHERE observed_at<?',$now-$statDays*86400);
            $db->query('DELETE s FROM xf_sbt_match_player_stat s WHERE s.observed_at<? AND NOT EXISTS (SELECT 1 FROM xf_sbt_match_rating r WHERE r.fixture_id=s.fixture_id)',$now-7*86400);
        }
        foreach (['rating','motm'] as $table) {
            $db->query('DELETE v FROM xf_sbt_match_'.$table.' v LEFT JOIN xf_thread t ON t.thread_id=v.thread_id LEFT JOIN xf_user u ON u.user_id=v.user_id WHERE t.thread_id IS NULL OR u.user_id IS NULL');
        }
    }
}
