<?php
$base = __DIR__.'/../upload/src/addons/Sbt/Matchday/Service/';
require_once $base.'MatchState.php';
require_once $base.'ThreadFeed.php';

use Sbt\Matchday\Service\ThreadFeed;

$n = 0;
function check($actual, $expected, string $label): void {
    global $n;
    if ($actual !== $expected) {
        throw new RuntimeException($label.': got '.var_export($actual, true).' expected '.var_export($expected, true));
    }
    $n++;
    echo "PASS $label\n";
}

function post(int $id, int $userId, string $username, int $date, string $message, bool $viewable = true): object {
    return (object)[
        'post_id' => $id,
        'user_id' => $userId,
        'username' => $username,
        'post_date' => $date,
        'message' => $message,
        'viewable' => $viewable,
    ];
}

// Ordered newest-first like the XenForo finder query.
$initial = [
    post(100, 10, 'Alice', 1100, 'What a save!'),
    post(90, 20, 'Bob', 1050, 'Great cross'),
    post(80, 30, 'Charlie', 1000, 'Come on [B]City[/B]'),
];

$allView = static fn($p): bool => (bool)$p->viewable;
$noIgnore = static fn(int $uid): bool => false;
$noCensor = static fn(string $t): string => $t;

$c1 = ThreadFeed::collectVisible($initial, $allView, $noIgnore, $noCensor);
check(array_column($c1['posts'], 'id'), [80, 90, 100], 'collectVisible orders chronologically');
check($c1['latestTime'], 1100, 'latestTime tracks newest visible post');
check($c1['posts'][0]['text'], 'Come on City', 'BBCode stripped to plain text');

// 1. Initial load & unchanged poll.
$p1 = ThreadFeed::packWindow($c1['posts'], '');
check($p1['postsUnchanged'], false, 'empty client hash returns full window');
check(count($p1['posts']), 3, 'full window includes all visible posts');

$pSame = ThreadFeed::packWindow($c1['posts'], $p1['postsHash']);
check($pSame['postsUnchanged'], true, 'matching window hash marks unchanged');
check($pSame['posts'], [], 'unchanged poll omits post array');
check($pSame['postsHash'], $p1['postsHash'], 'unchanged poll keeps identical hash');

// 2. Edit at delay=0 (same IDs, changed message text).
$edited = [
    post(100, 10, 'Alice', 1100, 'What a save!'),
    post(90, 20, 'Bob', 1050, 'Great cross — meant Rudoni!'),
    post(80, 30, 'Charlie', 1000, 'Come on [B]City[/B]'),
];
$cEdited = ThreadFeed::collectVisible($edited, $allView, $noIgnore, $noCensor);
$pEdited = ThreadFeed::packWindow($cEdited['posts'], $p1['postsHash']);
check($pEdited['postsUnchanged'], false, 'edit at delay=0 invalidates window hash');
check($pEdited['posts'][1]['text'], 'Great cross — meant Rudoni!', 'edited older post text is resent');

// 3. Delayed reappearance after edit: post 90 temporarily withheld at cutoff, then returns while 100 stays latest.
$withheld = [
    post(100, 10, 'Alice', 1100, 'What a save!'),
    post(80, 30, 'Charlie', 1000, 'Come on [B]City[/B]'),
];
$cWithheld = ThreadFeed::collectVisible($withheld, $allView, $noIgnore, $noCensor);
$pWithheld = ThreadFeed::packWindow($cWithheld['posts'], $p1['postsHash']);
check($pWithheld['postsUnchanged'], false, 'withholding edited post updates window');
check(array_column($pWithheld['posts'], 'id'), [80, 100], 'withheld post removed from window');

$pReappear = ThreadFeed::packWindow($cEdited['posts'], $pWithheld['postsHash']);
check($pReappear['postsUnchanged'], false, 'reappearing older post invalidates window hash');
check(array_column($pReappear['posts'], 'id'), [80, 90, 100], 'reappearing post 90 is resent even though 100 is still latest');

// 4. Unignore: viewer stops ignoring user 20 whose older post 90 enters the window.
$cIgnored = ThreadFeed::collectVisible($initial, $allView, static fn(int $uid): bool => $uid === 20, $noCensor);
$pIgnored = ThreadFeed::packWindow($cIgnored['posts'], '');
check(array_column($pIgnored['posts'], 'id'), [80, 100], 'ignored user post excluded');

$pUnignored = ThreadFeed::packWindow($c1['posts'], $pIgnored['postsHash']);
check($pUnignored['postsUnchanged'], false, 'unignoring user invalidates window hash');
check(array_column($pUnignored['posts'], 'id'), [80, 90, 100], 'unignored older post 90 is resent');

// 5. Moderation hide / deletion and restore (immediate, no TTL lag).
$hiddenPost = [
    post(100, 10, 'Alice', 1100, 'What a save!'),
    post(90, 20, 'Bob', 1050, 'Great cross', false),
    post(80, 30, 'Charlie', 1000, 'Come on [B]City[/B]'),
];
$cHidden = ThreadFeed::collectVisible($hiddenPost, $allView, $noIgnore, $noCensor);
$pHidden = ThreadFeed::packWindow($cHidden['posts'], $p1['postsHash']);
check($pHidden['postsUnchanged'], false, 'moderated post immediately invalidates window');
check(array_column($pHidden['posts'], 'id'), [80, 100], 'moderated post immediately removed');

$pRestored = ThreadFeed::packWindow($c1['posts'], $pHidden['postsHash']);
check($pRestored['postsUnchanged'], false, 'restored older post invalidates window');
check(array_column($pRestored['posts'], 'id'), [80, 90, 100], 'restored older post 90 is resent');

// 6. Per-viewer canView hook & per-viewer censor isolation.
$raw = [post(101, 10, 'Alice', 1200, 'Blimey ref!')];
$viewerA = ThreadFeed::collectVisible($raw, $allView, $noIgnore, static fn(string $t): string => str_replace('Blimey', '****', $t));
$viewerB = ThreadFeed::collectVisible($raw, $allView, $noIgnore, $noCensor);
check($viewerA['posts'][0]['text'], '**** ref!', 'viewer A gets censored text');
check($viewerB['posts'][0]['text'], 'Blimey ref!', 'viewer B keeps uncensored text when exempt');
check(ThreadFeed::windowHash($viewerA['posts']) !== ThreadFeed::windowHash($viewerB['posts']), true, 'distinct censor output produces distinct window hashes');

// 7. Cap at MAX_VISIBLE (40) even when more than 40 visible posts exist.
$many = [];
for ($i = 60; $i >= 1; $i--) {
    $many[] = post($i, 1, 'Fan', 1000 + $i, 'Post '.$i);
}
$cMany = ThreadFeed::collectVisible($many, $allView, $noIgnore, $noCensor);
check(count($cMany['posts']), ThreadFeed::MAX_VISIBLE, 'capped at 40 visible posts');
check($cMany['posts'][0]['id'], 21, 'oldest retained post is #21');
check($cMany['posts'][39]['id'], 60, 'newest retained post is #60');

echo "$n thread feed checks passed\n";
