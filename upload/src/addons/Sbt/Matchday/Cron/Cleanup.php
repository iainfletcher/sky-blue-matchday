<?php
namespace Sbt\Matchday\Cron;

use Sbt\Matchday\Service\PollBudget;
use Sbt\Matchday\Service\RatingsThreads;
use Sbt\Matchday\Service\FixtureMatcher;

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
        // stats for fixtures nobody rated go after 7 days. Community ratings are never touched here.
        $statDays=max(0,min(3650,(int)(\XF::options()->sbtMatchStatDays??0)));
        if ($statDays===0) $db->query('DELETE FROM xf_sbt_match_player_stat');
        else {
            $db->query('DELETE FROM xf_sbt_match_player_stat WHERE observed_at<?',$now-$statDays*86400);
            $db->query('DELETE s FROM xf_sbt_match_player_stat s WHERE s.observed_at<? AND NOT EXISTS (SELECT 1 FROM xf_sbt_rating_thread r WHERE r.fixture_id=s.fixture_id AND r.ballots>0)',$now-7*86400);
        }
        // Ratings-thread cache: forget deleted threads and deleted members (their posts are gone too).
        $db->query('DELETE r FROM xf_sbt_rating_thread r LEFT JOIN xf_thread t ON t.thread_id=r.ratings_thread_id WHERE t.thread_id IS NULL');
        foreach (['score','motm'] as $table) {
            $db->query('DELETE b FROM xf_sbt_ballot_'.$table.' b LEFT JOIN xf_sbt_rating_thread r ON r.ratings_thread_id=b.ratings_thread_id LEFT JOIN xf_user u ON u.user_id=b.user_id WHERE r.ratings_thread_id IS NULL OR u.user_id IS NULL');
        }
        $db->query('DELETE FROM xf_sbt_rating_search WHERE checked_at<?',$now-30*86400);
        // Read any ratings threads not seen yet (first run = backfill) and re-read changed ones.
        $o=\XF::options();
        (new RatingsThreads($db,RatingsThreads::parseAliases((string)($o->sbtMatchPlayerAliases??'')),FixtureMatcher::parseAliases((string)($o->sbtMatchAliases??''))))
            ->catchUp((int)$o->sbtMatchAutoNode,(int)($o->sbtMatchRatingsPrefix??0),(int)$o->sbtMatchAutoPrefix,$now,200);
    }
}
