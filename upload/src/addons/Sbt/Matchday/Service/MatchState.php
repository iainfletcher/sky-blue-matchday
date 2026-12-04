<?php
namespace Sbt\Matchday\Service;

final class MatchState
{
    public static function delay(int $seconds): int { return max(0, min(180, $seconds)); }
    public static function cutoff(int $now, int $seconds): int { return $now - self::delay($seconds); }

    public static function player(array $p): array
    {
        return ['id' => (int)($p['id'] ?? 0), 'name' => (string)($p['name'] ?? ''),
            'number' => $p['number'] ?? null, 'grid' => $p['grid'] ?? null, 'pos' => $p['pos'] ?? null];
    }

    public static function project(array $raw): array
    {
        $teams = [];
        foreach (['home','away'] as $side) {
            $t = $raw['teams'][$side] ?? [];
            $teams[$side] = ['id' => (int)($t['id'] ?? 0), 'name' => (string)($t['name'] ?? $side),
                'score' => $raw['goals'][$side] ?? null];
        }
        $lineups = [];
        foreach ($raw['lineups'] ?? [] as $lineup) {
            $id = (int)($lineup['team']['id'] ?? 0);
            if (!$id) continue;
            $active = []; $bench = [];
            foreach ($lineup['startXI'] ?? [] as $entry) {
                $p = self::player($entry['player'] ?? []);
                if ($p['id']) $active[$p['id']] = $p + ['yellow'=>0,'sub'=>false];
            }
            foreach ($lineup['substitutes'] ?? [] as $entry) {
                $p = self::player($entry['player'] ?? []);
                if ($p['id']) $bench[$p['id']] = $p;
            }
            $lineups[$id] = ['teamId'=>$id, 'formation'=>$lineup['formation'] ?? null,
                'active'=>$active, 'bench'=>$bench, 'off'=>[], 'dismissed'=>[], 'uncertain'=>false];
        }
        $events = []; $indexed = [];
        foreach ($raw['events'] ?? [] as $index => $e) {
            $indexed[] = ['event'=>$e, 'order'=>$index, 'minute'=>(int)($e['time']['elapsed'] ?? 0),
                'extra'=>(int)($e['time']['extra'] ?? 0)];
        }
        usort($indexed, static fn($a,$b) => [$a['minute'],$a['extra'],$a['order']] <=> [$b['minute'],$b['extra'],$b['order']]);
        foreach ($indexed as $item) {
            $e = $item['event']; $team = (int)($e['team']['id'] ?? 0);
            $player = self::player($e['player'] ?? []); $other = self::player($e['assist'] ?? []);
            $type = (string)($e['type'] ?? ''); $detail = (string)($e['detail'] ?? '');
            $events[] = ['minute'=>$item['minute'],'extra'=>$item['extra'],'teamId'=>$team,
                'team'=>(string)($e['team']['name'] ?? ''), 'type'=>$type, 'detail'=>$detail,
                'player'=>$player['name'], 'other'=>$other['name'], 'playerId'=>$player['id'], 'otherId'=>$other['id']];
            if (!isset($lineups[$team])) continue;
            $l = &$lineups[$team]; $pid = $player['id']; $oid = $other['id'];
            if (strtolower($type) === 'subst') {
                if (isset($l['active'][$pid]) && $oid && $oid !== $pid && !isset($l['active'][$oid]) && !isset($l['dismissed'][$oid]) && !isset($l['off'][$oid])) {
                    $old = $l['active'][$pid]; unset($l['active'][$pid]);
                    $l['off'][$pid] = $old;
                    $incoming = $l['bench'][$oid] ?? $other; unset($l['bench'][$oid]);
                    $l['active'][$oid] = $incoming + ['yellow'=>0,'sub'=>true];
                    $l['active'][$oid]['grid'] = $old['grid'];
                } else { $l['uncertain'] = true; }
            } elseif (strcasecmp($type,'Card') === 0) {
                $d = strtolower($detail);
                if (isset($l['active'][$pid])) {
                    if (str_contains($d, 'red') || str_contains($d, 'second yellow') || str_contains($d, 'yellow red')) {
                        $l['dismissed'][$pid] = $l['active'][$pid]; unset($l['active'][$pid]);
                    } elseif (str_contains($d, 'yellow')) {
                        $l['active'][$pid]['yellow']++;
                        if ($l['active'][$pid]['yellow'] >= 2) {
                            $l['dismissed'][$pid] = $l['active'][$pid]; unset($l['active'][$pid]);
                        }
                    }
                } elseif (isset($l['bench'][$pid]) && (str_contains($d,'red') || str_contains($d,'second yellow'))) {
                    $l['dismissed'][$pid] = $l['bench'][$pid]; unset($l['bench'][$pid]);
                }
            }
            unset($l);
        }
        foreach ($lineups as &$l) {
            foreach (['active','bench','off','dismissed'] as $key) $l[$key] = array_values($l[$key]);
        }
        unset($l);
        $stats = [];
        foreach ($raw['statistics'] ?? [] as $s) {
            $id = (int)($s['team']['id'] ?? 0); if (!$id) continue;
            foreach ($s['statistics'] ?? [] as $v) {
                if (isset($v['type']) && (is_scalar($v['value'] ?? null) || ($v['value'] ?? null) === null)) $stats[(string)$v['type']][$id] = $v['value'] ?? null;
            }
        }
        $f = $raw['fixture'] ?? [];
        $players = self::playerStats($raw['players'] ?? []);
        return ['fixtureId'=>(int)($f['id'] ?? 0),'kickoff'=>(int)($f['timestamp'] ?? 0),
            'status'=>(string)($f['status']['short'] ?? 'NS'),'minute'=>$f['status']['elapsed'] ?? null,
            'extra'=>$f['status']['extra'] ?? null, 'teams'=>$teams,'lineups'=>$lineups,'events'=>$events,'stats'=>$stats,'players'=>$players];
    }

    /**
     * Per-player match stats from the same fixtures?ids= response (no extra call).
     * Only players who have been on the pitch are kept. A missing or null value stays null
     * (shown as "—"): the provider doesn't document null as meaning zero, so we don't guess.
     * Note: in fixture responses passes.accuracy is a count of accurate passes, not a percentage.
     */
    public static function playerStats(array $raw): array
    {
        $int = static fn($v) => is_numeric($v) ? (int)$v : null;
        $out = [];
        foreach ($raw as $team) {
            $tid = (int)($team['team']['id'] ?? 0); if (!$tid) continue;
            $list = [];
            foreach ($team['players'] ?? [] as $entry) {
                $id = (int)($entry['player']['id'] ?? 0); $s = $entry['statistics'][0] ?? [];
                $min = $s['games']['minutes'] ?? null;
                if (!$id || !is_numeric($min) || (int)$min < 1) continue;
                $rating = $s['games']['rating'] ?? null;
                $rating = is_numeric($rating) && (float)$rating >= 0 && (float)$rating <= 10 ? round((float)$rating, 1) : null;
                $list[] = ['id'=>$id, 'name'=>(string)($entry['player']['name'] ?? ''), 'number'=>$s['games']['number'] ?? null,
                    'pos'=>$s['games']['position'] ?? null, 'sub'=>(bool)($s['games']['substitute'] ?? false),
                    'minutes'=>(int)$min, 'rating'=>$rating,
                    'goals'=>$int($s['goals']['total'] ?? null), 'assists'=>$int($s['goals']['assists'] ?? null),
                    'shots'=>$int($s['shots']['total'] ?? null), 'shotsOn'=>$int($s['shots']['on'] ?? null),
                    'keyPasses'=>$int($s['passes']['key'] ?? null), 'passes'=>$int($s['passes']['total'] ?? null),
                    'passesAccurate'=>$int($s['passes']['accuracy'] ?? null),
                    'tackles'=>$int($s['tackles']['total'] ?? null), 'interceptions'=>$int($s['tackles']['interceptions'] ?? null),
                    'duels'=>$int($s['duels']['total'] ?? null), 'duelsWon'=>$int($s['duels']['won'] ?? null),
                    'dribbles'=>$int($s['dribbles']['attempts'] ?? null), 'dribblesWon'=>$int($s['dribbles']['success'] ?? null),
                    'foulsCommitted'=>$int($s['fouls']['committed'] ?? null), 'foulsDrawn'=>$int($s['fouls']['drawn'] ?? null),
                    'saves'=>$int($s['goals']['saves'] ?? null), 'conceded'=>$int($s['goals']['conceded'] ?? null),
                    'yellow'=>$int($s['cards']['yellow'] ?? null), 'red'=>$int($s['cards']['red'] ?? null)];
            }
            if ($list) $out[(string)$tid] = $list;
        }
        return $out;
    }

    /** First observation survives repeated snapshots; disappeared events are not carried forward. */
    public static function annotateEvents(array $state, ?array $previous, int $observed): array
    {
        $key = static function(array $e): string {
            unset($e['observedAt']);
            return hash('sha256', json_encode($e, JSON_INVALID_UTF8_SUBSTITUTE));
        };
        $old=[];
        foreach ($previous['events']??[] as $e) $old[$key($e)][]=(int)($e['observedAt']??$observed);
        foreach ($state['events'] as &$event) {
            $k=$key($event);
            $event['observedAt']=!empty($old[$k])?array_shift($old[$k]):$observed;
        }
        unset($event);
        return $state;
    }

    public static function players(array $state): array
    {
        $out=[];
        foreach ($state['lineups']??[] as $lineup) {
            foreach (['active','off','dismissed'] as $group) {
                foreach ($lineup[$group]??[] as $p) {
                    if (!empty($p['id']) && ($group!=='dismissed' || array_key_exists('sub',$p))) $out[(int)$p['id']]=['id'=>(int)$p['id'],'name'=>(string)$p['name'],'teamId'=>(int)$lineup['teamId']];
                }
            }
        }
        return $out;
    }

    /** XF BB code tags whose markup is dropped and whose inner text is kept. */
    private const PLAIN_TAGS = 'b|i|u|s|color|font|size|url|email|user|left|center|right|justify|indent|list|\\*|plain|code|icode|php|html|heading|table|tr|th|td|sub|sup|hr';

    /**
     * Run after safeMessage(): turns remaining BB code into readable plain text, e.g.
     * [USER=5]@Dave[/USER] -> @Dave, [URL unfurl="true"]https://x[/URL] -> https://x,
     * [URL='https://x']link[/URL] -> link (https://x). Unknown/custom tags are left as typed.
     */
    public static function plainText(string $message): string
    {
        // Links with a separate label keep their target so nothing is hidden behind a word.
        $message = preg_replace_callback('~\\[url=([\'"]?)([^\\]\'"]*)\\1\\](.*?)\\[/url\\]~is', static function ($m) {
            $label = trim($m[3]); $href = trim($m[2]);
            return ($label === '' || $label === $href) ? $href : $label.' ('.$href.')';
        }, $message) ?? $message;
        // Turn list bullets into clean lines before stripping wrapper tags.
        $message = preg_replace('~\\[\\*\\]\\s*~i', "\n- ", $message) ?? $message;
        $message = preg_replace('~\\[/?(?:'.self::PLAIN_TAGS.')(?:=[^\\]]*)?(?:\\s[^\\]]*)?\\]~i', '', $message) ?? $message;
        $message = preg_replace('~[ \\t]+\\n~', "\n", $message) ?? $message;
        return trim(preg_replace("~\n{3,}~", "\n\n", $message) ?? $message);
    }

    /**
     * Replaces rich/spoiler/quoted BBCode with clear non-spoiler placeholders, failing closed
     * if nested or unclosed restricted tags remain.
     */
    public static function safeMessage(string $message): string
    {
        $message = preg_replace_callback(
            '~\\[(quote|spoiler|ispoiler|hide|media|img|attach)((?:=[^\\]]*|\\s+[^\\]]*)?)\\].*?\\[/\\1\\]~is',
            static function (array $m): string {
                $tag = strtolower($m[1]);
                if ($tag === 'quote') {
                    $attr = trim($m[2]);
                    if ($attr !== '' && $attr[0] === '=') {
                        $author = trim(substr($attr, 1), " \t\n\r\"'");
                        if (($comma = strpos($author, ',')) !== false) {
                            $author = trim(substr($author, 0, $comma));
                        }
                        if ($author !== '' && !preg_match('~[\\[\\]]~', $author)) {
                            return '[Replying to '.$author.']';
                        }
                    }
                    return '[quoted post]';
                }
                if ($tag === 'img' || $tag === 'attach') return '[image]';
                if ($tag === 'media') return '[embedded media]';
                return '[hidden spoiler]';
            },
            $message
        ) ?? '';
        if (preg_match('~\\[/?(?:quote|spoiler|ispoiler|hide|media|img|attach)\\b~i', $message)) return '[content hidden in live view]';
        return trim($message);
    }
}
