<?php
namespace Sbt\Matchday\Pub\Controller;

use XF\Pub\Controller\AbstractController;
use Sbt\Matchday\Service\FeedCache;
use Sbt\Matchday\Service\MatchState;
use Sbt\Matchday\Service\FixtureCatalog;
use Sbt\Matchday\Service\Ballot;
use Sbt\Matchday\Service\RatingsThreads;
use Sbt\Matchday\Service\FixtureMatcher;
use Sbt\Matchday\Service\RatingsReport;

class Matchday extends AbstractController
{
    private function configuredThread(): ?\XF\Entity\Thread
    {
        $id=$this->filter('thread_id','uint');
        $o=$this->options();
        if (!$o->sbtMatchEnabled || !$id) return null;
        $thread = $this->em()->find('XF:Thread', $id);
        // Ignoring the thread starter must not hide the centre: every automated match thread on
        // the forum is started by the same account. Ignore is applied per post in the feed instead.
        if (!$thread || $thread->discussion_state !== 'visible' || !$thread->canView()) return null;
        $manual=$id===(int)$o->sbtMatchThread;
        $auto=(int)$o->sbtMatchAutoNode && (int)$o->sbtMatchAutoPrefix && (int)$thread->node_id===(int)$o->sbtMatchAutoNode && (int)$thread->prefix_id===(int)$o->sbtMatchAutoPrefix;
        return ($manual || $auto)?$thread:null;
    }

    public function actionIndex()
    {
        $thread = $this->configuredThread();
        if (!$thread) return $this->notFound();
        return $this->view('Sbt\\Matchday:Matchday', 'sbt_matchday', ['thread'=>$thread,
            'canReply'=>\XF::visitor()->user_id && $thread->canReply()]);
    }

    private function ratingsService(): RatingsThreads
    {
        $o=$this->options();
        return new RatingsThreads(\XF::db(),RatingsThreads::parseAliases((string)($o->sbtMatchPlayerAliases??'')),FixtureMatcher::parseAliases((string)($o->sbtMatchAliases??'')));
    }

    /**
     * The Ratings tab reads and writes the forum's Player Ratings thread (docs/RATINGS_PLAN.md).
     * Nothing is stored here that isn't a post: ballots are parsed from the thread, and the centre's
     * form posts an ordinary reply through XenForo's own reply flow.
     */
    private function ratingsPayload(\XF\Entity\Thread $thread,int $fixture,?array $final,int $now): array
    {
        $o=$this->options(); $prefix=(int)($o->sbtMatchRatingsPrefix??0);
        if ($prefix<=0) return ['status'=>'off'];
        $service=$this->ratingsService();
        $row=$service->forMatch(['thread_id'=>$thread->thread_id,'title'=>$thread->title,'post_date'=>$thread->post_date,'node_id'=>$thread->node_id],$prefix,$now);
        // The ratings thread's title carries the score: show it only once it's older than the longest delay.
        if (!$row || (int)$row['posted_at']>$now-180) return ['status'=>'waiting'];
        $rt=$this->em()->find('XF:Thread',(int)$row['ratings_thread_id']);
        if (!$rt || $rt->discussion_state!=='visible' || !$rt->canView()) return ['status'=>'waiting'];
        $links=['threadUrl'=>$this->buildLink('threads',$rt)];
        if (!RatingsThreads::players($row)) return ['status'=>'unrecognised']+$links;
        $row=$service->sync($row,$now);
        // Link the bot's names to provider player ids once, for the stats line and the report's stats columns.
        $team=(string)(int)$o->sbtMatchTeam;
        if ($fixture && !empty($final['state']['players'][$team]) && ((int)$row['fixture_id']!==$fixture || $row['pids']===null)) {
            $pids=Ballot::mapProvider(RatingsThreads::players($row),$final['state']['players'][$team]);
            \XF::db()->query('UPDATE xf_sbt_rating_thread SET fixture_id=?,pids=? WHERE ratings_thread_id=?',[$fixture,json_encode($pids,JSON_UNESCAPED_UNICODE),(int)$row['ratings_thread_id']]);
            $row['pids']=json_encode($pids);
        }
        $pids=json_decode((string)($row['pids']??''),true) ?: [];
        $visitor=\XF::visitor();
        $summary=$service->summary($row,(int)$visitor->user_id);
        foreach ($summary['players'] as &$p) $p['pid']=$pids[$p['key']]??null;
        unset($p);
        $myPost=$summary['myPostId']?$this->em()->find('XF:Post',$summary['myPostId']):null;
        return ['status'=>'open','threadId'=>(int)$rt->thread_id,'players'=>$summary['players'],'ballots'=>$summary['ballots'],
            'canPost'=>$visitor->user_id && !$visitor->is_banned && $rt->canReply(),'replyUrl'=>$this->buildLink('threads/add-reply',$rt),
            'myPostUrl'=>$myPost?$this->buildLink('posts',$myPost):null]+$links;
    }

    public function actionReport()
    {
        header('Cache-Control: private, no-store, max-age=0');
        $thread=$this->configuredThread();
        if (!$thread) return $this->notFound();
        $db=\XF::db(); $o=$this->options(); $prefix=(int)($o->sbtMatchRatingsPrefix??0);
        $visible=[];
        if ($prefix>0) {
            // Pick up new ratings threads and recent edits (the daily cron does the rest, including the first backfill).
            $this->ratingsService()->catchUp((int)$thread->node_id,$prefix,(int)$o->sbtMatchAutoPrefix,time(),5);
            $candidates=$db->fetchAll('SELECT r.ratings_thread_id FROM xf_sbt_rating_thread r INNER JOIN xf_thread t ON t.thread_id=r.ratings_thread_id WHERE t.node_id=? AND t.prefix_id=? AND t.discussion_state=?',[(int)$thread->node_id,$prefix,'visible']);
            foreach (array_chunk(array_column($candidates,'ratings_thread_id'),100) as $ids) {
                foreach ($this->finder('XF:Thread')->where('thread_id',$ids)->fetch() as $candidate) {
                    if ($candidate->discussion_state==='visible' && $candidate->canView()) $visible[]=(int)$candidate->thread_id;
                }
            }
        }
        $report=(new RatingsReport($db))->build($visible,$this->filter('season','uint'));
        return $this->view('Sbt\\Matchday:Report','sbt_matchday_report',['thread'=>$thread]+$report);
    }

    public function actionFeed()
    {
        $this->setResponseType('json');
        header('Cache-Control: private, no-store, max-age=0');
        $thread = $this->configuredThread();
        if (!$thread) return $this->notFound();
        $now = time(); $delay = MatchState::delay($this->filter('delay','uint'));
        $cutoff = MatchState::cutoff($now,$delay);
        $key=trim((string)$this->options()->sbtMatchApiKey);
        $replay=$this->filter('replay','uint');
        $fixture=(new FixtureCatalog())->resolve($thread,$this->options(),$key,$now,!$replay);
        $cache = new FeedCache();
        if (!$replay) $cache->refresh($fixture,$key,$now,(int)$this->options()->sbtMatchArchiveDays,(int)$this->options()->sbtMatchTeam,(int)($this->options()->sbtMatchStatDays??0));
        $liveCutoff=$delay?$cutoff:time();
        // Turning off data also suppresses cached data immediately.
        $latest=$key!==''?$cache->at($fixture,$liveCutoff):null;
        $start=(int)$thread->post_date;
        if (!empty($latest['state']['kickoff'])) $start=max($start,(int)$latest['state']['kickoff']-3600);
        $end=$liveCutoff;
        if (in_array($latest['state']['status']??'',['FT','AET','PEN'],true)) $end=min($end,(int)$latest['observedAt']+1800);
        $start=min($start,$end);
        $cutoff=$replay?max($start,min($replay,$end)):$liveCutoff;
        $snapshot=$key!==''?$cache->at($fixture,$cutoff):null;
        $ratings=null;
        if (!$replay && $this->filter('ratings','uint')) $ratings=$this->ratingsPayload($thread,$fixture,$key!==''?$latest:null,time());
        $posts = $this->finder('XF:Post')->where('thread_id',$thread->thread_id)
            ->where('message_state','visible')->where('post_date','<=',$cutoff)
            ->where('last_edit_date','<=',$cutoff)->order('post_date','DESC')->order('post_id','DESC')->limit(100)->fetch();
        $messages=[]; $visitor=\XF::visitor();
        foreach ($posts as $p) {
            if (!$p->canView() || $visitor->isIgnoring($p->user_id)) continue;
            $text = MatchState::plainText(MatchState::safeMessage((string)$p->message));
            $text = \XF::app()->stringFormatter()->censorText($text);
            $messages[]=['id'=>(int)$p->post_id,'author'=>(string)$p->username,'time'=>(int)$p->post_date,
                'text'=>$text,'url'=>$this->buildLink('posts',$p)];
            if (count($messages)>=40) break;
        }
        $reply = $this->view('Sbt\\Matchday:Feed','',[]);
        $reply->setJsonParams(['matchday'=>['threadId'=>(int)$thread->thread_id,'fixtureId'=>$fixture,'delay'=>$delay,
            'cutoff'=>$cutoff,'snapshot'=>$snapshot,'posts'=>array_reverse($messages),'dataEnabled'=>$key!==''&&$fixture>0,'replay'=>$replay?$cutoff:0,'replayStart'=>$start,'replayEnd'=>$end,'ratings'=>$ratings]]);
        return $reply;
    }
}
