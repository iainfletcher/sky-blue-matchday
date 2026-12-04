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
        // Provider player stats: none kept unless the admin opted in; rows past the window go, and
        // stats for matches with no Player Ratings thread go after 7 days.
        $statDays=max(0,min(3650,(int)(\XF::options()->sbtMatchStatDays??0)));
        if ($statDays===0) $db->query('DELETE FROM xf_sbt_match_player_stat');
        else {
            $db->query('DELETE FROM xf_sbt_match_player_stat WHERE observed_at<?',$now-$statDays*86400);
            $db->query('DELETE s FROM xf_sbt_match_player_stat s WHERE s.observed_at<? AND NOT EXISTS (SELECT 1 FROM xf_sbt_match_thread m INNER JOIN xf_sbt_match_ratings_link l ON l.match_thread_id=m.thread_id WHERE m.fixture_id=s.fixture_id AND l.ratings_thread_id IS NOT NULL)',$now-7*86400);
        }
        // Ratings links: forget them when either thread is gone, and retry "none found" only for a month.
        // (Moved, hidden or retitled threads are re-checked whenever a link is used: RatingsBridge.)
        $db->query('DELETE l FROM xf_sbt_match_ratings_link l LEFT JOIN xf_thread t ON t.thread_id=l.match_thread_id WHERE t.thread_id IS NULL');
        $db->query('DELETE l FROM xf_sbt_match_ratings_link l LEFT JOIN xf_thread t ON t.thread_id=l.ratings_thread_id WHERE l.ratings_thread_id IS NOT NULL AND t.thread_id IS NULL');
        $db->query('DELETE FROM xf_sbt_match_ratings_link WHERE ratings_thread_id IS NULL AND checked_at<?',$now-30*86400);
    }
}
