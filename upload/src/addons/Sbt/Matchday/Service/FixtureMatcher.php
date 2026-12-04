<?php
namespace Sbt\Matchday\Service;

final class FixtureMatcher
{
    private static function words(string $s): string
    {
        return ' '.trim(preg_replace('/[^\pL\pN]+/u',' ',strtolower($s)) ?? '').' ';
    }

    /** Fail closed unless exactly one nearby fixture contains the full opponent name. */
    public static function find(array $fixtures, int $team, string $title, int $created, int $now): int
    {
        $title=self::words($title); $matches=[];
        foreach ($fixtures as $f) {
            $id=(int)($f['fixture']['id']??0); $kick=(int)($f['fixture']['timestamp']??0);
            if (!$id || !$kick || $kick<$now-21600 || $kick>$now+604800 || $created<$kick-604800 || $created>$kick+14400) continue;
            if (in_array($f['fixture']['status']['short']??'', ['CANC','PST','ABD','TBD'], true)) continue;
            $home=$f['teams']['home']??[]; $away=$f['teams']['away']??[];
            $opponent=(int)($home['id']??0)===$team?$away:((int)($away['id']??0)===$team?$home:[]);
            $name=trim((string)($opponent['name']??''));
            if ($name!=='' && str_contains($title,self::words($name))) $matches[$id]=true;
        }
        return count($matches)===1?(int)array_key_first($matches):0;
    }
}
