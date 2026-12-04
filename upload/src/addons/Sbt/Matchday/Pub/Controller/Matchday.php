<?php
namespace Sbt\Matchday\Pub\Controller;

use XF\Pub\Controller\AbstractController;
use Sbt\Matchday\Service\FeedCache;
use Sbt\Matchday\Service\MatchState;
use Sbt\Matchday\Service\FixtureCatalog;
use Sbt\Matchday\Service\RatingsBridge;
use Sbt\Matchday\Service\FixtureMatcher;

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

    /**
     * After full-time, a link to the forum's Player Ratings thread for this match. Ratings themselves
     * live in the separate Sky Blue Player Ratings add-on. The thread's title carries the score, so
     * it is offered only once it's older than the longest broadcast delay (180s).
     */
    private function ratingsUrl(\XF\Entity\Thread $thread,int $now): ?string
    {
        $o=$this->options();
        $id=RatingsBridge::forMatch(\XF::db(),['thread_id'=>$thread->thread_id,'title'=>$thread->title,'post_date'=>$thread->post_date,'node_id'=>$thread->node_id],
            (int)($o->sbtMatchRatingsPrefix??0),$now,FixtureMatcher::parseAliases((string)($o->sbtMatchAliases??'')));
        $rt=$id?$this->em()->find('XF:Thread',$id):null;
        if (!$rt || $rt->discussion_state!=='visible' || !$rt->canView() || (int)$rt->post_date>$now-180) return null;
        // No title in the URL: the slug would carry the score.
        return $this->buildLink('threads',['thread_id'=>(int)$rt->thread_id]);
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
        // Chat-only mode has no final whistle to go on, so the link is looked for from 90 minutes after the thread starts.
        $final=$key!==''?in_array($latest['state']['status']??'',['FT','AET','PEN'],true):$now>(int)$thread->post_date+5400;
        $ratingsUrl=!$replay&&$final?$this->ratingsUrl($thread,$now):null;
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
            'cutoff'=>$cutoff,'snapshot'=>$snapshot,'posts'=>array_reverse($messages),'dataEnabled'=>$key!==''&&$fixture>0,'replay'=>$replay?$cutoff:0,'replayStart'=>$start,'replayEnd'=>$end,'ratingsUrl'=>$ratingsUrl]]);
        return $reply;
    }
}
