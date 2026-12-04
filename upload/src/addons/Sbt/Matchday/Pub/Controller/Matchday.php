<?php
namespace Sbt\Matchday\Pub\Controller;

use XF\Pub\Controller\AbstractController;
use Sbt\Matchday\Service\FeedCache;
use Sbt\Matchday\Service\MatchState;

class Matchday extends AbstractController
{
    private function configuredThread(): ?\XF\Entity\Thread
    {
        $id = (int)$this->options()->sbtMatchThread;
        if (!$this->options()->sbtMatchEnabled || !$id || !$this->options()->sbtMatchFixture || $id !== $this->filter('thread_id','uint')) return null;
        $thread = $this->em()->find('XF:Thread', $id);
        if (!$thread || $thread->discussion_state !== 'visible' || !$thread->canView() || \XF::visitor()->isIgnoring($thread->user_id)) return null;
        return $thread;
    }

    public function actionIndex()
    {
        $thread = $this->configuredThread();
        if (!$thread) return $this->notFound();
        return $this->view('Sbt\\Matchday:Matchday', 'sbt_matchday', ['thread'=>$thread,
            'canReply'=>\XF::visitor()->user_id && $thread->canReply()]);
    }

    public function actionFeed()
    {
        $this->setResponseType('json');
        header('Cache-Control: private, no-store, max-age=0');
        $thread = $this->configuredThread();
        if (!$thread) return $this->notFound();
        $now = time(); $delay = MatchState::delay($this->filter('delay','uint'));
        $cutoff = MatchState::cutoff($now,$delay);
        $fixture = (int)$this->options()->sbtMatchFixture;
        $cache = new FeedCache();
        $cache->refresh($fixture, trim((string)$this->options()->sbtMatchApiKey),$now);
        $cutoff = $delay ? $cutoff : time();
        $snapshot = $cache->at($fixture, $cutoff);
        $posts = $this->finder('XF:Post')->where('thread_id',$thread->thread_id)
            ->where('message_state','visible')->where('post_date','<=',$cutoff)
            ->where('last_edit_date','<=',$cutoff)->order('post_date','DESC')->order('post_id','DESC')->limit(100)->fetch();
        $messages=[]; $visitor=\XF::visitor();
        foreach ($posts as $p) {
            if (!$p->canView() || $visitor->isIgnoring($p->user_id)) continue;
            $text = MatchState::safeMessage((string)$p->message);
            $text = \XF::app()->stringFormatter()->censorText($text);
            $messages[]=['id'=>(int)$p->post_id,'author'=>(string)$p->username,'time'=>(int)$p->post_date,
                'text'=>$text,'url'=>$this->buildLink('posts',$p)];
            if (count($messages)>=40) break;
        }
        $reply = $this->view('Sbt\\Matchday:Feed','',[]);
        $reply->setJsonParams(['matchday'=>['threadId'=>(int)$thread->thread_id,'fixtureId'=>$fixture,'delay'=>$delay,
            'cutoff'=>$cutoff,'snapshot'=>$snapshot,'posts'=>array_reverse($messages)]]);
        return $reply;
    }
}
