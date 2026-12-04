<?php
namespace Sbt\Matchday;

use XF\AddOn\AbstractSetup;

class Setup extends AbstractSetup
{
    public function install(array $stepParams = [])
    {
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_poll (fixture_id INT UNSIGNED NOT NULL PRIMARY KEY,next_poll INT UNSIGNED NOT NULL DEFAULT 0,last_success INT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_snapshot (fixture_id INT UNSIGNED NOT NULL,observed_at INT UNSIGNED NOT NULL,payload MEDIUMTEXT NOT NULL,PRIMARY KEY (fixture_id,observed_at),KEY observed_at (observed_at)) ENGINE=InnoDB');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_api_gate (gate_id TINYINT UNSIGNED NOT NULL PRIMARY KEY,next_request INT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_quota (quota_day INT UNSIGNED NOT NULL PRIMARY KEY,used INT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_thread (thread_id INT UNSIGNED NOT NULL PRIMARY KEY,fixture_id INT UNSIGNED NOT NULL) ENGINE=InnoDB');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_catalog (team_id INT UNSIGNED NOT NULL,season SMALLINT UNSIGNED NOT NULL,next_poll INT UNSIGNED NOT NULL DEFAULT 0,observed_at INT UNSIGNED NOT NULL DEFAULT 0,payload MEDIUMTEXT NULL,PRIMARY KEY (team_id,season)) ENGINE=InnoDB');
        // Per-player provider stats for the ratings report. Written only when sbtMatchStatDays > 0 (default 0)
        // and purged by the daily cron. Created by upgrade too (IF NOT EXISTS). NULL means unknown, never zero.
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_player_stat (fixture_id INT UNSIGNED NOT NULL,player_id INT UNSIGNED NOT NULL,team_id INT UNSIGNED NOT NULL,minutes SMALLINT UNSIGNED NULL,rating DECIMAL(3,1) NULL,goals TINYINT UNSIGNED NULL,assists TINYINT UNSIGNED NULL,observed_at INT UNSIGNED NOT NULL,PRIMARY KEY (fixture_id,player_id),KEY observed_at (observed_at)) ENGINE=InnoDB');
        // Player Ratings threads (docs/RATINGS_PLAN.md). The posts are the record; these tables are a rebuildable cache.
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_rating_thread (ratings_thread_id INT UNSIGNED NOT NULL PRIMARY KEY,match_thread_id INT UNSIGNED NULL,posted_at INT UNSIGNED NOT NULL,players MEDIUMTEXT NULL,fixture_id INT UNSIGNED NOT NULL DEFAULT 0,pids TEXT NULL,synced_at INT UNSIGNED NOT NULL DEFAULT 0,ballots INT UNSIGNED NOT NULL DEFAULT 0,KEY match_thread (match_thread_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_rating_search (match_thread_id INT UNSIGNED NOT NULL PRIMARY KEY,checked_at INT UNSIGNED NOT NULL) ENGINE=InnoDB');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_ballot_score (ratings_thread_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,player_key VARCHAR(100) NOT NULL,rating TINYINT UNSIGNED NOT NULL,post_id INT UNSIGNED NOT NULL,PRIMARY KEY (ratings_thread_id,user_id,player_key),KEY player (ratings_thread_id,player_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_ballot_motm (ratings_thread_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,player_key VARCHAR(100) NOT NULL,post_id INT UNSIGNED NOT NULL,PRIMARY KEY (ratings_thread_id,user_id),KEY player (ratings_thread_id,player_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        // 0.3.0's separate vote tables are replaced by ballots read from the ratings threads. 0.3.0 was never
        // released, so a staging copy loses only test votes.
        foreach (['rating','motm','rated_player'] as $old) $this->db()->query('DROP TABLE IF EXISTS xf_sbt_match_'.$old);
    }

    public function upgrade(array $stepParams = []) { $this->install($stepParams); }

    public function uninstall(array $stepParams = [])
    {
        foreach (['ballot_motm','ballot_score','rating_search','rating_thread','player_stat','rated_player','motm','rating','catalog','thread','quota','api_gate','snapshot','poll'] as $name) $this->db()->query('DROP TABLE IF EXISTS '.(str_starts_with($name,'ballot_')||str_starts_with($name,'rating_')?'xf_sbt_':'xf_sbt_match_').$name);
    }
}
