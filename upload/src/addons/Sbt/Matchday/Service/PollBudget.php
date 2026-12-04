<?php
namespace Sbt\Matchday\Service;

final class PollBudget
{
    public const DAILY_LIMIT = 95;
    public const MIN_SPACING = 8;

    public static function day(int $now): int { return (int)gmdate('Ymd', $now); }
    public static function tomorrow(int $now): int { return (int)(floor($now / 86400) + 1) * 86400; }

    public const TERMINAL = ['FT','AET','PEN','CANC','ABD','AWD','WO'];
    public const NEVER = 2147483647;

    /** First terminal snapshot: one more look in 30 minutes. Terminal twice in a row: stop. */
    public static function afterTerminal(string $status, string $previous, int $now, int $next): int
    {
        if (!in_array($status, self::TERMINAL, true)) return $next;
        return in_array($previous, self::TERMINAL, true) ? self::NEVER : $now + 1800;
    }

    /**
     * Live cadence gets FASTER as the match goes on. The day's remaining calls (minus small
     * reserves for half-time, a possible extra time and retries) are spread over the rest of the
     * match by weight, so late goals are seen soonest. Recomputed after every call, so it
     * self-corrects when budget was spent elsewhere or the match runs long.
     *
     * Weights per match minute: first half x1, 46'-70' x1.5, 70' to the final whistle x3.
     * From kick-off with ~4 calls already used this gives roughly 125s, 85s and 40s.
     */
    public const LIVE_MIN = 30;
    public const LIVE_MAX = 300;
    private const RESERVE_HT = 3, RESERVE_ET = 8, RESERVE_SAFETY = 3, RESERVE_PENS = 3;

    /** [remaining weighted minutes, weight now] for a live status at match minute $m. */
    public static function liveShape(string $status, int $m): array
    {
        $late = static fn(int $from) => max(96 - $from, 4) * 3.0;   // 70'..90'+~6 stoppage
        $firstHalf = $status === '1H' || ($status === 'LIVE' && $m <= 45);
        if ($firstHalf) return [max(48 - $m, 2) * 1.0 + 24 * 1.5 + $late(70), 1.0];
        if ($status === 'ET') return [max(123 - $m, 4) * 1.0, 1.0];
        $m = max($m, 46);
        return $m < 70 ? [(70 - $m) * 1.5 + $late(70), 1.5] : [$late($m), 3.0];
    }

    public static function interval(string $status, int $used, int $now, int $kickoff, ?int $minute = null, ?int $extra = null): ?int
    {
        if ($used >= self::DAILY_LIMIT) return null;
        if (in_array($status, self::TERMINAL, true)) return null;
        if (in_array($status, ['TBD','PST'], true)) return 86400;
        if (in_array($status, ['HT','BT','SUSP','INT'], true)) return 300;
        if ($status === 'NS' && $kickoff > $now) {
            return $kickoff - $now > 3600 ? min(86400, $kickoff - $now - 1800) : min(900, max(60, $kickoff - $now));
        }
        if ($status === 'NS' && $kickoff && $now > $kickoff + 14400) return 3600;
        if ($status === 'NS') return 60; // past kick-off time but not started: watch for the start
        if ($status === 'P') return 60;  // penalty shoot-out: short, spend what's left
        $m = (int)($minute ?? 0) + (int)($extra ?? 0);
        [$remaining, $weight] = self::liveShape($status, $m);
        $reserve = self::RESERVE_SAFETY + match (true) {
            $status === 'ET' => self::RESERVE_PENS,
            $status === '1H' || ($status === 'LIVE' && $m <= 45) => self::RESERVE_HT + self::RESERVE_ET,
            default => self::RESERVE_ET,
        };
        $available = self::DAILY_LIMIT - $used - $reserve;
        if ($available <= 0) return self::LIVE_MAX;
        $seconds = (int)round($remaining * 60 / $available / $weight);
        return max(self::LIVE_MIN, min(self::LIVE_MAX, $seconds));
    }
}
