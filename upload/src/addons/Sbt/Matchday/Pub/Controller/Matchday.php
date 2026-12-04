<?php
namespace Sbt\Matchday\Pub\Controller;

use XF\Mvc\ParameterBag;
use XF\Mvc\Reply\AbstractReply;
use XF\Pub\Controller\AbstractController;
use Sbt\Matchday\Service\FeedCache;
use Sbt\Matchday\Service\MatchState;
use Sbt\Matchday\Service\FixtureCatalog;
use Sbt\Matchday\Service\RatingsBridge;
use Sbt\Matchday\Service\FixtureMatcher;
use Sbt\Matchday\Service\ThreadFeed;

class Matchday extends AbstractController
{
    /**
     * Skip writing xf_session_activity on every 5-second JSON feed poll.
     * Index page loads still record normal user activity.
     */
    public function canUpdateSessionActivity($action, ParameterBag $params, AbstractReply &$reply)
    {
        if (strtolower((string)$action) === 'feed') return false;
        return parent::canUpdateSessionActivity($action, $params, $reply);
    }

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

    private function collectPosts(\XF\Entity\Thread $thread, int $cutoff, int $limit): array
    {
        $posts = $this->finder('XF:Post')->where('thread_id', $thread->thread_id)
            ->where('message_state', 'visible')->where('post_date', '<=', $cutoff)
            ->where('last_edit_date', '<=', $cutoff)->order('post_date', 'DESC')->order('post_id', 'DESC')
            ->limit($limit)->fetch();
        $visitor = \XF::visitor();
        $formatter = \XF::app()->stringFormatter();
        return ThreadFeed::collectVisible(
            $posts,
            static fn($p): bool => (bool)$p->canView(),
            static fn(int $userId): bool => (bool)$visitor->isIgnoring($userId),
            static fn(string $text): string => (string)$formatter->censorText($text)
        );
    }

    public function actionFeed()
    {
        $this->setResponseType('json');
        $this->app->response()->header('Cache-Control', 'private, no-store, max-age=0');
        $thread = $this->configuredThread();
        if (!$thread) return $this->notFound();
        $now = time(); $delay = MatchState::delay($this->filter('delay','uint'));
        $cutoff = MatchState::cutoff($now,$delay);
        $o = $this->options();
        $key=trim((string)$o->sbtMatchApiKey);
        $replay=$this->filter('replay','uint');
        $snapAt=$this->filter('snap_at','uint');
        $snapFixture=$this->filter('snap_fixture','uint');
        $postsHash=$this->filter('posts_hash','str');
        $fixture=(new FixtureCatalog())->resolve($thread,$o,$key,$now,!$replay);
        $cache = new FeedCache();
        if (!$replay) $cache->refresh($fixture,$key,$now,(int)$o->sbtMatchArchiveDays,(int)$o->sbtMatchTeam,(int)($o->sbtMatchStatDays??0));
        $liveCutoff=$delay?$cutoff:time();
        $cutoff=$liveCutoff;
        $dataStatus=$key===''?'disabled':($fixture>0?'active':'unmatched');

        // Turning off data also suppresses cached data immediately.
        $snapshot=null; $snapshotUnchanged=false; $snapshotAt=0; $latest=null;
        $start=(int)$thread->post_date; $end=$liveCutoff;
        if ($dataStatus==='active') {
            $latestObs = (!$replay && $snapAt && $snapFixture===$fixture) ? $cache->latestObserved($fixture, $liveCutoff) : 0;
            if (!$replay && $snapAt && $latestObs && $latestObs === $snapAt) {
                $snapshotUnchanged = true;
                $snapshotAt = $latestObs;
            } else {
                $latest = $cache->at($fixture, $liveCutoff);
                if (!empty($latest['state']['kickoff'])) $start = max($start, (int)$latest['state']['kickoff'] - 3600);
                if (in_array($latest['state']['status'] ?? '', ['FT','AET','PEN'], true)) $end = min($end, (int)$latest['observedAt'] + 1800);
                $start = min($start, $end);
                $cutoff = $replay ? max($start, min($replay, $end)) : $liveCutoff;
                // Reuse $latest on live polls instead of loading the MEDIUMTEXT payload twice.
                $snapshot = $replay ? $cache->at($fixture, $cutoff) : $latest;
                $snapshotAt = (int)($snapshot['observedAt'] ?? 0);
            }
        } else {
            $start = min($start, $end);
            $cutoff = $replay ? max($start, min($replay, $end)) : $liveCutoff;
        }

        // Chat-only mode has no final whistle to go on, so the link is looked for from 90 minutes after the thread starts.
        // While terminal, clients omit snap_at so $latest is loaded and ratingsUrl is always validated server-side.
        $final=$key!==''?in_array($latest['state']['status']??'',['FT','AET','PEN'],true):$now>(int)$thread->post_date+5400;
        $ratingsUrl=!$replay&&$final?$this->ratingsUrl($thread,$now):null;

        // Hydrate 45 XF:Post entities first, expanding to 100 only if ignored/unviewable posts leave < 40 visible.
        $collected = $this->collectPosts($thread, $cutoff, ThreadFeed::INITIAL_FETCH);
        if (count($collected['posts']) < ThreadFeed::MAX_VISIBLE && $collected['scanned'] === ThreadFeed::INITIAL_FETCH) {
            $collected = $this->collectPosts($thread, $cutoff, ThreadFeed::EXPANDED_FETCH);
        }
        $packed = ThreadFeed::packWindow($collected['posts'], $postsHash);

        $baseSeconds = max(3, min(30, (int)($o->sbtMatchPollSeconds ?? 5)));
        $baseMs = $baseSeconds * 1000;
        $status = (string)($latest['state']['status'] ?? '');
        $inPlay = in_array($status, ['1H','HT','2H','ET','P','BT','LIVE'], true);
        $recentlyActive = ($snapshotAt > 0 && $now - $snapshotAt <= 120) || ($collected['latestTime'] > 0 && $now - $collected['latestTime'] <= 90);
        $pollMs = ($inPlay || $recentlyActive) ? $baseMs : max($baseMs, 15000);

        $reply = $this->view('Sbt\\Matchday:Feed','',[]);
        $reply->setJsonParams(['matchday'=>[
            'threadId'=>(int)$thread->thread_id,
            'fixtureId'=>$fixture,
            'delay'=>$delay,
            'cutoff'=>$cutoff,
            'snapshot'=>$snapshot,
            'snapshotAt'=>$snapshotAt,
            'snapshotUnchanged'=>$snapshotUnchanged,
            'posts'=>$packed['posts'],
            'postsHash'=>$packed['postsHash'],
            'postsUnchanged'=>$packed['postsUnchanged'],
            'dataEnabled'=>$dataStatus==='active',
            'dataStatus'=>$dataStatus,
            'canReply'=>\XF::visitor()->user_id && $thread->canReply(),
            'pollMs'=>$pollMs,
            'replay'=>$replay?$cutoff:0,
            'replayStart'=>$start,
            'replayEnd'=>$end,
            'ratingsUrl'=>$ratingsUrl,
        ]]);
        return $reply;
    }
}
