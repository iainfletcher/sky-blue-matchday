<?php
namespace Sbt\Ratings\Cron;

use Sbt\Ratings\Service\Threads;

final class Cleanup
{
    public static function run(): void
    {
        $db=\XF::db(); $now=time(); $o=\XF::options();
        // Forget deleted threads, and ballots of deleted members (their posts are gone too).
        $db->query('DELETE r FROM xf_sbt_ratings_thread r LEFT JOIN xf_thread t ON t.thread_id=r.thread_id WHERE t.thread_id IS NULL');
        foreach (['score','motm'] as $table) {
            $db->query('DELETE b FROM xf_sbt_ratings_'.$table.' b LEFT JOIN xf_sbt_ratings_thread r ON r.thread_id=b.thread_id LEFT JOIN xf_user u ON u.user_id=b.user_id WHERE r.thread_id IS NULL OR u.user_id IS NULL');
        }
        if (!$o->sbtRatingsEnabled) return;
        // Read ratings threads not seen yet (the first run is the backfill) and re-read changed ones.
        (new Threads($db,Threads::parseAliases((string)$o->sbtRatingsAliases)))->catchUp((int)$o->sbtRatingsNode,(int)$o->sbtRatingsPrefix,$now,200);
    }
}
