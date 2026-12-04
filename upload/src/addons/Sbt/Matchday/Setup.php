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
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_rating (thread_id INT UNSIGNED NOT NULL,fixture_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,player_id INT UNSIGNED NOT NULL,rating TINYINT UNSIGNED NOT NULL,PRIMARY KEY (thread_id,fixture_id,user_id,player_id),KEY player (thread_id,fixture_id,player_id)) ENGINE=InnoDB');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_motm (thread_id INT UNSIGNED NOT NULL,fixture_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,player_id INT UNSIGNED NOT NULL,PRIMARY KEY (thread_id,fixture_id,user_id),KEY player (thread_id,fixture_id,player_id)) ENGINE=InnoDB');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_rated_player (thread_id INT UNSIGNED NOT NULL,fixture_id INT UNSIGNED NOT NULL,player_id INT UNSIGNED NOT NULL,team_id INT UNSIGNED NOT NULL,player_name VARCHAR(255) NOT NULL,team_name VARCHAR(255) NOT NULL,kickoff INT UNSIGNED NOT NULL,PRIMARY KEY (thread_id,fixture_id,player_id),KEY team_date (team_id,kickoff)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        // Per-player provider stats for the ratings report. Written only when sbtMatchStatDays > 0 (default 0)
        // and purged by the daily cron. Created by upgrade too (IF NOT EXISTS). NULL means unknown, never zero.
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_player_stat (fixture_id INT UNSIGNED NOT NULL,player_id INT UNSIGNED NOT NULL,team_id INT UNSIGNED NOT NULL,minutes SMALLINT UNSIGNED NULL,rating DECIMAL(3,1) NULL,goals TINYINT UNSIGNED NULL,assists TINYINT UNSIGNED NULL,observed_at INT UNSIGNED NOT NULL,PRIMARY KEY (fixture_id,player_id),KEY observed_at (observed_at)) ENGINE=InnoDB');
    }

    public function upgrade(array $stepParams = []) { $this->install($stepParams); }

    public function uninstall(array $stepParams = [])
    {
        foreach (['player_stat','rated_player','motm','rating','catalog','thread','quota','api_gate','snapshot','poll'] as $name) $this->db()->query('DROP TABLE IF EXISTS xf_sbt_match_'.$name);
    }
}
