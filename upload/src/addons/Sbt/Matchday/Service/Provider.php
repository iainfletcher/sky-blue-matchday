<?php
namespace Sbt\Matchday\Service;

/** Shared per-site daily budget: every attempt, including failed requests and discovery, counts. */
final class Provider
{
    private $db;
    public function __construct($db = null) { $this->db = $db ?? \XF::db(); }

    public function used(int $now): int
    {
        return (int)$this->db->fetchOne('SELECT used FROM xf_sbt_match_quota WHERE quota_day=?', PollBudget::day($now));
    }

    public function reserve(int $now): bool
    {
        $day = PollBudget::day($now);
        $this->db->query('INSERT IGNORE INTO xf_sbt_match_quota (quota_day) VALUES (?)', $day);
        return (bool)$this->db->query('UPDATE xf_sbt_match_quota SET used=used+1 WHERE quota_day=? AND used<?', [$day, PollBudget::DAILY_LIMIT])->rowsAffected();
    }

    public function fixtures(array $query, string $key, int $now): array
    {
        if ($key === '' || !$this->reserve($now)) throw new \RuntimeException('Provider disabled or daily budget exhausted');
        $response = \XF::app()->http()->client()->get('https://v3.football.api-sports.io/fixtures', [
            'query'=>$query, 'headers'=>['x-apisports-key'=>$key,'Accept'=>'application/json'],
            'timeout'=>5,'connect_timeout'=>3,'allow_redirects'=>false,'http_errors'=>false]);
        // Reconcile the provider's daily allowance if the key is used elsewhere.
        $remaining = $response->getHeaderLine('x-ratelimit-requests-remaining');
        $limit = $response->getHeaderLine('x-ratelimit-requests-limit');
        if (ctype_digit($remaining) && ctype_digit($limit)) {
            $used = (int)$remaining <= 5 ? PollBudget::DAILY_LIMIT : ((int)$limit <= 100 ? max(0,100-(int)$remaining) : 0);
            $this->db->query('UPDATE xf_sbt_match_quota SET used=GREATEST(used,?) WHERE quota_day=?', [$used,PollBudget::day($now)]);
        }
        if ($response->getStatusCode() !== 200) throw new \RuntimeException('Provider unavailable');
        $body = json_decode((string)$response->getBody(),true,512,JSON_THROW_ON_ERROR);
        if (!empty($body['errors']) || !isset($body['response']) || !is_array($body['response'])) throw new \RuntimeException('Provider returned no usable data');
        return $body['response'];
    }
}
