<?php
namespace Sbt\Matchday\Service;

/**
 * Reads and writes the forum's Player Ratings threads (docs/RATINGS_PLAN.md).
 * Pure functions: no XenForo, no database. The thread posts are the record; this turns them
 * into scores and back.
 *
 * Owner's rules (4 Dec 2026): latest ballot per member counts; whole numbers 1–10 only (a
 * "6.5" line is ignored); partial ballots count for the players named; no closing time;
 * nicknames via an editable alias list; no private rating path.
 */
final class Ballot
{
    /** The bot's opening post -> ordered player list, or null if the format isn't recognised. */
    public static function template(string $message): ?array
    {
        $text = self::plain($message);
        if (!preg_match('/^\s*man of the match\s*:/im', $text)) return null;
        $players = []; $section = null;
        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim($line);
            if (preg_match('/^starting xi$/i', $line)) { $section = 'start'; continue; }
            if (preg_match('/^subs$/i', $line)) { $section = 'sub'; continue; }
            if (preg_match('/^man of the match\s*:/i', $line)) break;
            if ($section && preg_match('/^(.+?)(?:\s*\(on\s+([^)]*)\))?\s*:\s*\/\s*10$/i', $line, $m)) {
                $name = trim($m[1]);
                if ($name !== '' && mb_strlen($name) <= 100) $players[] = ['key'=>$name, 'name'=>$name, 'sub'=>$section === 'sub', 'on'=>isset($m[2]) && $m[2] !== '' ? trim($m[2]) : null];
            }
        }
        return count($players) >= 7 ? $players : null;
    }

    /**
     * One post -> ['scores'=>[key=>1..10], 'motm'=>key|null], or null when it holds no ballot.
     * Quoted text never counts. Names that match nobody, or more than one player, are ignored.
     */
    public static function parse(string $message, array $players, array $aliases = []): ?array
    {
        $lookup = self::lookup($players, $aliases);
        $scores = []; $motm = null; $motmNext = false;
        foreach (preg_split('/\R/', self::plain(self::unquote($message))) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            if ($motmNext) {                                   // "Man of the match:" then the name on the next line
                $motmNext = false;
                if ($motm === null && ($motm = self::find($line, $lookup)) !== null) continue;
            }
            if ($motm === null && ($who = self::motmText($line)) !== null) {
                if (trim($who) === '') { $motmNext = true; continue; }
                $motm = self::find($who, $lookup);
                if ($motm !== null) continue;
            }
            // "Name: 7/10", "Name (on 77'): 7", "Name - 7/10", "Name – 7". A spaced dash, so
            // hyphenated names (Thomas-Asante) aren't split.
            if (preg_match('/^(.+?)\s*(?:\(on\s+[^)]*\))?\s*(?::|=|\s[-–—]|[–—])\s*(\d{1,2}(?:[.,]\d+)?)\s*(?:\/\s*10)?(?:\s|[.!,;)]|$)/u', $line, $m)) {
                if (!ctype_digit($m[2])) continue;             // half marks aren't accepted
                $n = (int)$m[2]; if ($n < 1 || $n > 10) continue;
                $key = self::resolve($m[1], $lookup);
                if ($key !== null) $scores[$key] = $n;         // a repeated line: the later one wins
            }
        }
        return $scores || $motm !== null ? ['scores'=>$scores, 'motm'=>$motm] : null;
    }

    /**
     * Posts in thread order -> each member's counted ballot. "Latest counts" applies per player and
     * to MOTM separately, so a later "Pinnock was MOTM" or "actually Torp 8/10" updates that part
     * without wiping the rest of an earlier full ballot.
     * $posts: [['post_id'=>, 'user_id'=>, 'message'=>], ...] in post order, visible posts only.
     */
    public static function tally(array $posts, array $players, array $aliases = []): array
    {
        $out = [];
        foreach ($posts as $p) {
            $user = (int)($p['user_id'] ?? 0); if ($user <= 0) continue;
            $b = self::parse((string)$p['message'], $players, $aliases);
            if ($b === null) continue;
            $out[$user] ??= ['scores'=>[], 'motm'=>null, 'post_id'=>0];
            $out[$user]['scores'] = $b['scores'] + $out[$user]['scores'];
            if ($b['motm'] !== null) $out[$user]['motm'] = $b['motm'];
            $out[$user]['post_id'] = (int)$p['post_id'];
        }
        return $out;
    }

    /** A ballot in the bot's own format, so it reads like a hand-typed one (and parses back). */
    public static function format(array $players, array $scores, ?string $motm, string $comment = ''): string
    {
        $start = []; $subs = [];
        foreach ($players as $p) {
            $n = $scores[$p['key']] ?? null;
            if (!is_int($n) || $n < 1 || $n > 10) continue;
            $line = $p['name'].($p['sub'] && $p['on'] ? " (on {$p['on']})" : '').": $n/10";
            if ($p['sub']) $subs[] = $line; else $start[] = $line;
        }
        $names = array_column($players, 'name', 'key');
        $parts = [];
        if ($start) $parts[] = "Starting XI\n".implode("\n", $start);
        if ($subs) $parts[] = "Subs\n".implode("\n", $subs);
        if ($motm !== null && isset($names[$motm])) $parts[] = 'Man of the match: '.$names[$motm];
        $comment = trim(str_replace(['[', ']'], ['(', ')'], $comment));   // no BB code smuggled in
        if ($comment !== '') $parts[] = $comment;
        return implode("\n\n", $parts);
    }

    /**
     * Bot names -> provider player ids, for the stats columns. The provider usually writes
     * "B. Thomas-Asante": the same surname part and first initial must agree, and only a unique
     * match counts. Unmatched players just show "—" for stats.
     */
    public static function mapProvider(array $players, array $provider): array
    {
        $sig = static function (string $name): array {
            $w = explode(' ', self::words($name));
            return [count($w) > 1 ? substr($w[0], 0, 1) : '', implode(' ', count($w) > 1 ? array_slice($w, 1) : $w), implode(' ', $w)];
        };
        $out = [];
        foreach ($players as $p) {
            [$i, $rest, $full] = $sig($p['name']); $hits = [];
            foreach ($provider as $q) {
                [$qi, $qrest, $qfull] = $sig((string)($q['name'] ?? ''));
                if ($qfull === $full || ($qrest === $rest && $qi !== '' && $qi === $i)) $hits[(int)$q['id']] = true;
            }
            if (count($hits) === 1) $out[$p['key']] = array_key_first($hits);
        }
        return $out;
    }

    /** Text after "Man of the match:" / "MOTM", or before "… was MOTM" / "… MOTM for me". */
    private static function motmText(string $line): ?string
    {
        if (preg_match('/^(?:man of the match|motm)\b\s*(?:[:\-–—=]|is|was)?\s*(.*)$/i', $line, $m)) return $m[1];
        if (preg_match('/^(.{2,40}?)\s+(?:(?:is|was|=|-)\s+)?(?:my\s+)?(?:man of the match|motm)\b/i', $line, $m)) return $m[1];
        return null;
    }

    /** Normalised words: lower case, accents and punctuation dropped, hyphens as spaces. */
    public static function words(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $t = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) : $s;
        $s = $t === false ? $s : $t;
        $s = preg_replace('/[\-–—_]+/u', ' ', $s);
        $s = preg_replace('/[^a-z0-9 ]+/', '', $s);
        return trim(preg_replace('/\s+/', ' ', $s));
    }

    /**
     * name variant -> key. Full name, name without the first name ("van ewijk", "thomas asante"),
     * first name, and aliases. A variant shared by two players is dropped, so "thomas" can only
     * mean Bobby Thomas if nobody else is called Thomas.
     */
    private static function lookup(array $players, array $aliases): array
    {
        $map = []; $byName = [];
        foreach ($players as $p) {
            $w = explode(' ', self::words($p['name']));
            $byName[self::words($p['name'])] = $p['key'];
            $variants = [implode(' ', $w)];
            if (count($w) > 1) { $variants[] = implode(' ', array_slice($w, 1)); if (strlen($w[0]) >= 3) $variants[] = $w[0]; }
            foreach (array_unique($variants) as $v) $map[$v][$p['key']] = true;
        }
        foreach ($aliases as $full => $names) {
            $key = $byName[self::words((string)$full)] ?? null; if ($key === null) continue;
            foreach ((array)$names as $n) { $n = self::words((string)$n); if ($n !== '') $map[$n][$key] = true; }
        }
        $out = [];
        foreach ($map as $v => $keys) if (count($keys) === 1) $out[$v] = array_key_first($keys);
        return $out;
    }

    private static function resolve(string $name, array $lookup): ?string
    {
        $w = self::words(preg_replace('/\(on\s+[^)]*\)/i', '', $name));
        return $lookup[$w] ?? null;
    }

    /** Free text ("Torp, superb in the first half") -> the first player named, longest name first. */
    private static function find(string $text, array $lookup): ?string
    {
        $w = explode(' ', self::words($text));
        for ($i = 0; $i < count($w); $i++) {
            for ($len = min(4, count($w) - $i); $len >= 1; $len--) {
                $v = implode(' ', array_slice($w, $i, $len));
                if (isset($lookup[$v])) return $lookup[$v];
            }
        }
        return null;
    }

    /** Remove quoted text, innermost first, so quoting someone's ballot never counts. */
    public static function unquote(string $message): string
    {
        $re = '/\[quote(?:=[^\]]*)?\](?:(?!\[quote(?:=[^\]]*)?\]).)*?\[\/quote\]/is';
        for ($i = 0; $i < 20 && preg_match($re, $message); $i++) $message = preg_replace($re, "\n", $message);
        return $message;
    }

    /** BB code to plain lines: drop tags, keep the text. */
    private static function plain(string $message): string
    {
        $message = preg_replace('/\[(\/?)(?:b|i|u|s|color|size|font|center|left|right|indent|url|user|icode|plain)(?:=[^\]]*)?\]/i', '', $message);
        return html_entity_decode($message, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
