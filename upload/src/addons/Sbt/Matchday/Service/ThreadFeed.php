<?php
namespace Sbt\Matchday\Service;

/**
 * Pure post-window helper for the matchday feed.
 *
 * Visibility ($post->canView()), ignore rules, BBCode sanitization, and censoring
 * remain per-viewer on real XenForo Post entities so third-party add-on hooks,
 * censor permissions, and immediate moderation/deletion semantics are preserved.
 *
 * Bandwidth is saved with a deterministic SHA-256 fingerprint of the viewer's
 * rendered window: unchanged polls omit the post array, while any change
 * (new post, edit at delay=0, delayed reappearance, unignore, moderation restore,
 * or deletion) automatically triggers a compact full window resend.
 */
final class ThreadFeed
{
    public const INITIAL_FETCH = 45;
    public const EXPANDED_FETCH = 100;
    public const MAX_VISIBLE = 40;

    /**
     * Collects up to MAX_VISIBLE posts in chronological order from an iterable of
     * Post-like objects/arrays (ordered newest first), applying per-viewer checks.
     *
     * @param iterable<mixed> $posts
     * @param callable $canView fn($post): bool
     * @param callable $isIgnoring fn(int $userId): bool
     * @param callable $censor fn(string $text): string
     * @return array{posts: array<int, array{id:int, author:string, time:int, text:string}>, latestTime: int, scanned: int}
     */
    public static function collectVisible(iterable $posts, callable $canView, callable $isIgnoring, callable $censor): array
    {
        $messages = [];
        $latestTime = 0;
        $scanned = 0;
        foreach ($posts as $p) {
            $scanned++;
            $userId = is_array($p) ? (int)$p['user_id'] : (int)$p->user_id;
            if (!$canView($p) || $isIgnoring($userId)) {
                continue;
            }
            $postDate = is_array($p) ? (int)$p['post_date'] : (int)$p->post_date;
            if ($postDate > $latestTime) {
                $latestTime = $postDate;
            }
            $raw = is_array($p) ? (string)$p['message'] : (string)$p->message;
            $text = (string)$censor(MatchState::plainText(MatchState::safeMessage($raw)));
            $messages[] = [
                'id' => is_array($p) ? (int)$p['post_id'] : (int)$p->post_id,
                'author' => is_array($p) ? (string)$p['username'] : (string)$p->username,
                'time' => $postDate,
                'text' => $text,
            ];
            if (count($messages) >= self::MAX_VISIBLE) {
                break;
            }
        }
        return [
            'posts' => array_reverse($messages),
            'latestTime' => $latestTime,
            'scanned' => $scanned,
        ];
    }

    /**
     * Deterministic fingerprint over the ordered visible post window. Any edit,
     * deletion, moderation restore, unignore, or delayed reappearance alters the hash.
     *
     * @param array<int, array{id:int, author:string, time:int, text:string}> $posts
     */
    public static function windowHash(array $posts): string
    {
        $encoded = json_encode($posts, JSON_INVALID_UTF8_SUBSTITUTE);
        return hash('sha256', is_string($encoded) ? $encoded : '');
    }

    /**
     * Packs the rendered window for the JSON feed. When the client's hash matches
     * the current window hash exactly, the post array is omitted.
     *
     * @param array<int, array{id:int, author:string, time:int, text:string}> $posts
     * @return array{posts: array<int, array{id:int, author:string, time:int, text:string}>, postsHash: string, postsUnchanged: bool}
     */
    public static function packWindow(array $posts, string $clientHash): array
    {
        $hash = self::windowHash($posts);
        if ($clientHash !== '' && hash_equals($hash, $clientHash)) {
            return [
                'posts' => [],
                'postsHash' => $hash,
                'postsUnchanged' => true,
            ];
        }
        return [
            'posts' => $posts,
            'postsHash' => $hash,
            'postsUnchanged' => false,
        ];
    }
}
