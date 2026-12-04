<?php
namespace Sbt\Matchday\Service;

/**
 * Pairs a Player Ratings thread with its match thread by title. Pure functions.
 *   match:   "Coventry City vs Ipswich Town (H) - Coventry Building Society Arena - Tue 1st December (8pm KO)"
 *   ratings: "Coventry City 2-0 Ipswich Town - Tue 1st December"
 * Both teams and the day and month must agree, and exactly one candidate may match: otherwise
 * nothing is linked (fails closed).
 */
final class RatingsLink
{
    private const MONTHS = ['jan'=>1,'feb'=>2,'mar'=>3,'apr'=>4,'may'=>5,'jun'=>6,'jul'=>7,'aug'=>8,'sep'=>9,'oct'=>10,'nov'=>11,'dec'=>12];

    /** -> ['home','away','homeGoals','awayGoals','day','month'] or null. */
    public static function ratingsTitle(string $title): ?array
    {
        if (!preg_match('/^\s*(.+?)\s+(\d{1,2})\s*[-–]\s*(\d{1,2})\s+(.+?)\s+[-–]\s+(.+?)\s*$/u', $title, $m)) return null;
        $date = self::date($m[5]); if (!$date) return null;
        return ['home'=>trim($m[1]),'away'=>trim($m[4]),'homeGoals'=>(int)$m[2],'awayGoals'=>(int)$m[3]] + $date;
    }

    /** -> ['home','away','day','month'] or null. "[PL]"/"[LC]" competition tags and "(H)"/"(A)" ignored. */
    public static function matchTitle(string $title): ?array
    {
        $t = preg_replace('/\[[^\]]*\]/', '', $title);
        if (!preg_match('/^\s*(.+?)\s+vs?\.?\s+(.+?)\s*(?:\((?:H|A|N)\))?\s+[-–]\s+(.*)$/iu', $t, $m)) return null;
        $date = null;
        foreach (array_reverse(preg_split('/\s+[-–]\s+/u', $m[3])) as $part) if ($date = self::date($part)) break;
        if (!$date) return null;
        return ['home'=>trim($m[1]),'away'=>trim($m[2])] + $date;
    }

    /** "Tue 1st December", "Mon 12 October (8pm KO)" -> ['day'=>1,'month'=>12] */
    public static function date(string $s): ?array
    {
        if (!preg_match('/\b(\d{1,2})(?:st|nd|rd|th)?\s+([a-z]{3,9})\b/i', $s, $m)) return null;
        $month = self::MONTHS[strtolower(substr($m[2], 0, 3))] ?? null;
        $day = (int)$m[1];
        return $month && $day >= 1 && $day <= 31 ? ['day'=>$day, 'month'=>$month] : null;
    }

    /** Same teams (in order) and same date. Team names compared loosely, with the opponent aliases. */
    public static function same(array $match, array $ratings, array $aliases = []): bool
    {
        return $match['day'] === $ratings['day'] && $match['month'] === $ratings['month']
            && self::team($match['home'], $ratings['home'], $aliases) && self::team($match['away'], $ratings['away'], $aliases);
    }

    /**
     * The one candidate that matches, or null. $candidates: [['thread_id'=>,'title'=>], ...].
     * $wantRatings: true when $title is a match thread and the candidates are ratings threads.
     */
    public static function pick(string $title, array $candidates, bool $wantRatings, array $aliases = []): ?int
    {
        $self = $wantRatings ? self::matchTitle($title) : self::ratingsTitle($title);
        if (!$self) return null;
        $found = [];
        foreach ($candidates as $c) {
            $other = $wantRatings ? self::ratingsTitle((string)$c['title']) : self::matchTitle((string)$c['title']);
            if ($other && ($wantRatings ? self::same($self, $other, $aliases) : self::same($other, $self, $aliases))) $found[] = (int)$c['thread_id'];
        }
        return count($found) === 1 ? $found[0] : null;
    }

    private static function team(string $a, string $b, array $aliases): bool
    {
        $na = self::name($a); $nb = self::name($b);
        if ($na === $nb) return true;
        // Aliases are "provider name = forum names" (sbtMatchAliases); any two names of one club agree.
        foreach ($aliases as $full => $names) {
            $all = array_map([self::class, 'name'], array_merge([(string)$full], (array)$names));
            if (in_array($na, $all, true) && in_array($nb, $all, true)) return true;
        }
        return false;
    }

    /** Lower case, ASCII, hyphens as spaces: "Thomas-Asante" -> "thomas asante". */
    public static function words(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $t = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) : $s;
        $s = $t === false ? $s : $t;
        $s = preg_replace('/[\-–—_]+/u', ' ', $s);
        $s = preg_replace('/[^a-z0-9 ]+/', '', $s);
        return trim(preg_replace('/\s+/', ' ', $s));
    }

    private static function name(string $s): string
    {
        $w = explode(' ', self::words($s));
        $w = array_values(array_filter($w, static fn($x) => !in_array($x, ['fc','afc'], true)));
        return implode(' ', $w);
    }
}
