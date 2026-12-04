<?php
namespace Sbt\Matchday\Service;

final class FixtureMatcher
{
    private static function words(string $s): string
    {
        return ' '.trim(preg_replace('/[^\pL\pN]+/u',' ',strtolower($s)) ?? '').' ';
    }

    /** Season option: 0 = automatic. API-Football seasons are named by start year; English seasons start in July. */
    public static function season(int $option, int $now): int
    {
        if ($option) return $option;
        $year = (int)gmdate('Y', $now);
        return (int)gmdate('n', $now) < 7 ? $year - 1 : $year;
    }

    /**
     * Admin option text, one club per line: "API name = forum name, other name".
     * Needed where the provider's short name isn't inside the forum's title, e.g. "Wolves".
     */
    public static function parseAliases(string $text): array
    {
        $out=[];
        foreach (preg_split('/\R/',$text) ?: [] as $line) {
            if (!str_contains($line,'=')) continue;
            [$api,$names]=explode('=',$line,2);
            $api=trim(self::words($api)); if ($api==='') continue;
            foreach (explode(',',$names) as $n) { $n=trim(self::words($n)); if ($n!=='') $out[$api][]=$n; }
        }
        return $out;
    }

    /** Fail closed unless exactly one nearby fixture's opponent (provider name or an alias) is in the title. */
    public static function find(array $fixtures, int $team, string $title, int $created, int $now, array $aliases=[]): int
    {
        $title=self::words($title); $matches=[];
        foreach ($fixtures as $f) {
            $id=(int)($f['fixture']['id']??0); $kick=(int)($f['fixture']['timestamp']??0);
            if (!$id || !$kick || $kick<$now-21600 || $kick>$now+604800 || $created<$kick-1209600 || $created>$kick+14400) continue;
            if (in_array($f['fixture']['status']['short']??'', ['CANC','PST','ABD','TBD'], true)) continue;
            $home=$f['teams']['home']??[]; $away=$f['teams']['away']??[];
            $opponent=(int)($home['id']??0)===$team?$away:((int)($away['id']??0)===$team?$home:[]);
            $name=trim((string)($opponent['name']??''));
            if ($name==='') continue;
            foreach (array_merge([trim(self::words($name))],$aliases[trim(self::words($name))]??[]) as $candidate) {
                if (str_contains($title,' '.$candidate.' ')) { $matches[$id]=true; break; }
            }
        }
        return count($matches)===1?(int)array_key_first($matches):0;
    }
}
