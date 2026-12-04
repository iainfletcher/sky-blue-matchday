<?php
namespace Sbt\Matchday\Service;

final class FeedCache
{
    private $db;
    public function __construct() { $this->db = \XF::db(); }

    public function refresh(int $fixture, string $key, int $now): void
    {
        if ($fixture <= 0 || $key === '') return;
        $this->db->query('INSERT IGNORE INTO xf_sbt_match_poll (fixture_id) VALUES (?)', $fixture);
        $lease = $this->db->query('UPDATE xf_sbt_match_poll SET next_poll = ? WHERE fixture_id = ? AND next_poll <= ?', [$now+30,$fixture,$now]);
        if (!$lease->rowsAffected()) return;
        try {
            $response = \XF::app()->http()->client()->get('https://v3.football.api-sports.io/fixtures', [
                'query'=>['ids'=>(string)$fixture], 'headers'=>['x-apisports-key'=>$key,'Accept'=>'application/json'],
                'timeout'=>5,'connect_timeout'=>3,'allow_redirects'=>false]);
            $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            if (!empty($body['errors']) || !isset($body['response'][0]) || (int)($body['response'][0]['fixture']['id'] ?? 0) !== $fixture) {
                throw new \RuntimeException('No matching fixture from provider');
            }
            $state = MatchState::project($body['response'][0]);
            $observed = time();
            $json = json_encode($state, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            $this->db->query('INSERT INTO xf_sbt_match_snapshot (fixture_id,observed_at,payload) VALUES (?,?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)', [$fixture,$observed,$json]);
            $this->db->query('UPDATE xf_sbt_match_poll SET next_poll=?,last_success=? WHERE fixture_id=?', [MatchState::nextPoll($state,$observed),$observed,$fixture]);
            $this->db->query('DELETE FROM xf_sbt_match_snapshot WHERE observed_at < ?', $observed-172800);
        } catch (\Throwable $e) {
            $this->db->query('UPDATE xf_sbt_match_poll SET next_poll=? WHERE fixture_id=?', [time()+120,$fixture]);
        }
    }

    public function at(int $fixture, int $cutoff): ?array
    {
        $row = $this->db->fetchRow('SELECT observed_at,payload FROM xf_sbt_match_snapshot WHERE fixture_id=? AND observed_at<=? ORDER BY observed_at DESC LIMIT 1', [$fixture,$cutoff]);
        if (!$row) return null;
        $data = json_decode($row['payload'],true);
        if (!is_array($data)) return null;
        return ['observedAt'=>(int)$row['observed_at'], 'state'=>$data];
    }
}
