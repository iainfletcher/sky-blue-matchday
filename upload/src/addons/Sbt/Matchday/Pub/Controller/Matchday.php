<?php
namespace Sbt\Matchday\Pub\Controller;

use XF\Pub\Controller\AbstractController;
use Sbt\Matchday\Service\FeedCache;
use Sbt\Matchday\Service\MatchState;
use Sbt\Matchday\Service\FixtureCatalog;
use Sbt\Matchday\Service\Votes;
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

    private function canVote($thread): bool
    {
        $visitor=\XF::visitor();
        return (bool)$visitor->user_id && !$visitor->is_banned && $visitor->user_state==='valid' && $thread->canView();
    }

    public function actionVote()
    {
        $this->assertPostOnly(); // XF's public controller also enforces CSRF.
        $this->setResponseType('json');
        header('Cache-Control: private, no-store, max-age=0');
        $thread=$this->configuredThread();
        if (!$thread || !$this->canVote($thread)) return $this->noPermission();
        $now=time();
        // No provider call on write. Only previously mapped fixtures can be voted on.
        $fixture=(int)$this->options()->sbtMatchThread===(int)$thread->thread_id
            ? (int)$this->options()->sbtMatchFixture
            : (int)\XF::db()->fetchOne('SELECT fixture_id FROM xf_sbt_match_thread WHERE thread_id=?',$thread->thread_id);
        if (!$fixture || trim((string)$this->options()->sbtMatchApiKey)==='') return $this->noPermission();
        if (!Votes::sameFixture($this->filter('fixture_id','uint'),$fixture)) return $this->error('Match fixture changed; reload the match centre before voting.');
        $snapshot=(new FeedCache())->at($fixture,$now-180);
        $team=(int)$this->options()->sbtMatchTeam;
        if (!Votes::open($snapshot,$team)) return $this->noPermission();
        $player=$this->filter('player_id','uint');
        $kind=$this->filter('kind','str'); $rating=$this->filter('rating','uint');
        if (!isset(MatchState::rateable($snapshot['state'],$team)[$player]) || !in_array($kind,['rating','motm'],true) || ($kind==='rating' && ($rating<1 || $rating>10))) return $this->error('Invalid vote');
        $identity=MatchState::rateable($snapshot['state'],$team)[$player];
        $identity['teamName']='Unknown team';
        foreach ($snapshot['state']['teams']??[] as $team) if ((int)$team['id']===(int)$identity['teamId']) $identity['teamName']=(string)$team['name'];
        $identity['kickoff']=(int)($snapshot['state']['kickoff']??0) ?: (int)$snapshot['observedAt'];
        (new Votes())->save((int)$thread->thread_id,$fixture,(int)\XF::visitor()->user_id,$player,$kind,$rating,$identity);
        $reply=$this->view('Sbt\\Matchday:Vote','',[]);
        $reply->setJsonParams(['saved'=>true]);
        return $reply;
    }

    public function actionReport()
    {
        header('Cache-Control: private, no-store, max-age=0');
        $thread=$this->configuredThread();
        if (!$thread) return $this->notFound();
        $db=\XF::db();
        // The report is limited to the anchor's forum/prefix, and each candidate
        // thread must independently pass current XF visibility/ignore checks.
        $candidates=$db->fetchAll('SELECT DISTINCT p.thread_id FROM xf_sbt_match_rated_player p INNER JOIN xf_thread t ON t.thread_id=p.thread_id WHERE t.node_id=? AND t.prefix_id=? AND t.discussion_state=?',[(int)$thread->node_id,(int)$thread->prefix_id,'visible']);
        $visible=[];
        foreach (array_chunk(array_column($candidates,'thread_id'),100) as $ids) {
            $threads=$this->finder('XF:Thread')->where('thread_id',$ids)->fetch();
            foreach ($threads as $candidate) {
                if ($candidate->discussion_state==='visible' && $candidate->canView()) $visible[]=(int)$candidate->thread_id;
            }
        }
        $report=(new RatingsReport($db))->build($visible,$this->filter('season','uint'),(int)$this->options()->sbtMatchTeam);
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
        $votes=null;
        if (!$replay && $this->filter('ratings','uint') && $key!=='' && $fixture && Votes::open($latest,(int)$this->options()->sbtMatchTeam)) {
            $safeFinal=$cache->at($fixture,min($cutoff,time()-180));
            if (Votes::open($safeFinal,(int)$this->options()->sbtMatchTeam)) $votes=(new Votes())->summary((int)$thread->thread_id,$fixture,(int)\XF::visitor()->user_id,$safeFinal,$this->canVote($thread),(int)$this->options()->sbtMatchTeam);
        }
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
            'cutoff'=>$cutoff,'snapshot'=>$snapshot,'posts'=>array_reverse($messages),'dataEnabled'=>$key!==''&&$fixture>0,'replay'=>$replay?$cutoff:0,'replayStart'=>$start,'replayEnd'=>$end,'votes'=>$votes]]);
        return $reply;
    }
}
