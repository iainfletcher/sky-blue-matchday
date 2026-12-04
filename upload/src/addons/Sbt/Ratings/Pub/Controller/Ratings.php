<?php
namespace Sbt\Ratings\Pub\Controller;

use XF\Pub\Controller\AbstractController;
use Sbt\Ratings\Service\Threads;
use Sbt\Ratings\Service\Report;

/**
 * summary: JSON for the panel at the top of a Player Ratings thread (ratings.js).
 * report:  the season report.
 * Posting a ballot doesn't come through here: the panel posts an ordinary reply to the thread
 * through XenForo's own threads/add-reply, so permissions, flood checks and moderation all apply.
 */
class Ratings extends AbstractController
{
    private function service(): Threads
    {
        return new Threads(\XF::db(),Threads::parseAliases((string)$this->options()->sbtRatingsAliases));
    }

    private function isRatingsThread(?\XF\Entity\Thread $t): bool
    {
        $o=$this->options();
        return $t && $o->sbtRatingsEnabled && (int)$o->sbtRatingsPrefix>0 && (int)$t->node_id===(int)$o->sbtRatingsNode && (int)$t->prefix_id===(int)$o->sbtRatingsPrefix
            && $t->discussion_state==='visible' && $t->canView();
    }

    /**
     * Provider stats from the Sky Blue Matchday add-on, when it's installed and keeping them. It's optional:
     * any failure there means no stats here, never a broken ratings panel.
     */
    private function statsSource(): ?callable
    {
        try { if (!\XF::isAddOnActive('Sbt/Matchday',40010) || !class_exists('Sbt\Matchday\Service\RatingsBridge')) return null; }
        catch (\Throwable $e) { return null; }
        return static function (array $thread,array $players): array {
            try { return \Sbt\Matchday\Service\RatingsBridge::stats(['thread_id'=>(int)$thread['thread_id'],'title'=>(string)$thread['title'],'post_date'=>(int)$thread['post_date'],'node_id'=>(int)$thread['node_id']],$players); }
            catch (\Throwable $e) { return []; }
        };
    }

    public function actionSummary()
    {
        $this->setResponseType('json');
        header('Cache-Control: private, no-store, max-age=0');
        $thread=$this->em()->find('XF:Thread',$this->filter('thread_id','uint'));
        if (!$this->isRatingsThread($thread)) return $this->notFound();
        $service=$this->service(); $now=time();
        $row=$service->get((int)$thread->thread_id);
        $out=['threadId'=>(int)$thread->thread_id,'reportUrl'=>$this->buildLink('sbt-ratings/report')];
        if ($row && Threads::players($row)) {
            // A failed rebuild (e.g. a lock timeout under load) shows the last good figures rather than an error.
            try { $row=$service->sync($row,$now); } catch (\Throwable $e) { \XF::logException($e,false,'Sky Blue Player Ratings sync: '); }
        }
        // Sync may invalidate the opening roster. Check again before invoking the optional
        // stats bridge (which requires an array) or offering the ballot composer.
        $players=$row?Threads::players($row):null;
        if (!$players) $out['status']='unrecognised';
        else {
            $visitor=\XF::visitor();
            $summary=$service->summary($row,(int)$visitor->user_id);
            $stats=($source=$this->statsSource())?$source(['thread_id'=>$thread->thread_id,'title'=>$thread->title,'post_date'=>$thread->post_date,'node_id'=>$thread->node_id],$players):[];
            foreach ($summary['players'] as &$p) $p['stats']=$stats[$p['key']]??null;
            unset($p);
            $myPost=$summary['myPostId']?$this->em()->find('XF:Post',$summary['myPostId']):null;
            $out+=['status'=>'open','players'=>$summary['players'],'ballots'=>$summary['ballots'],
                'canPost'=>$visitor->user_id && !$visitor->is_banned && $thread->canReply(),'replyUrl'=>$this->buildLink('threads/add-reply',$thread),
                'myPostUrl'=>$myPost?$this->buildLink('posts',$myPost):null];
        }
        $reply=$this->view('Sbt\\Ratings:Summary','',[]);
        $reply->setJsonParams(['ratings'=>$out]);
        return $reply;
    }

    public function actionReport()
    {
        header('Cache-Control: private, no-store, max-age=0');
        $o=$this->options();
        if (!$o->sbtRatingsEnabled || (int)$o->sbtRatingsPrefix<=0) return $this->notFound();
        $db=\XF::db(); $node=(int)$o->sbtRatingsNode; $prefix=(int)$o->sbtRatingsPrefix;
        // Pick up new ratings threads and recent posts (the daily cron does the rest, including the first backfill).
        $this->service()->catchUp($node,$prefix,time(),5);
        $visible=[];
        $ids=array_column($db->fetchAll('SELECT r.thread_id FROM xf_sbt_ratings_thread r INNER JOIN xf_thread t ON t.thread_id=r.thread_id WHERE t.node_id=? AND t.prefix_id=? AND t.discussion_state=?',[$node,$prefix,'visible']),'thread_id');
        foreach (array_chunk($ids,100) as $chunk) {
            foreach ($this->finder('XF:Thread')->where('thread_id',$chunk)->fetch() as $t) if ($this->isRatingsThread($t)) $visible[]=(int)$t->thread_id;
        }
        $report=(new Report($db))->build($visible,$this->filter('season','uint'),$this->statsSource());
        $report['hasStats']=(bool)array_filter($report['rows'],static fn($r)=>$r['coverage']>0);
        return $this->view('Sbt\\Ratings:Report','sbt_ratings_report',$report);
    }
}
