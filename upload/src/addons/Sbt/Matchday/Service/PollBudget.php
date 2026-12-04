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

    public static function interval(string $status, int $used, int $now, int $kickoff): ?int
    {
        if ($used >= self::DAILY_LIMIT) return null;
        if (in_array($status, ['FT','AET','PEN','CANC','ABD','AWD','WO'], true)) return null;
        if (in_array($status, ['TBD','PST'], true)) return 86400;
        if ($status === 'HT') return 300;
        if ($status === 'NS' && $kickoff > $now) {
            return $kickoff - $now > 3600 ? min(86400, $kickoff - $now - 1800) : min(900, max(60, $kickoff - $now));
        }
        if ($status === 'NS' && $kickoff && $now > $kickoff + 14400) return 3600;
        if ($used >= 90) return 180;
        if ($used >= 80) return 120;
        if ($used >= 65) return 90;
        return 60;
    }
}
