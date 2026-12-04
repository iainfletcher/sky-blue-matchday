<?php
namespace Sbt\Matchday;

use XF\AddOn\AbstractSetup;

class Setup extends AbstractSetup
{
    public function install(array $stepParams = [])
    {
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_poll (fixture_id INT UNSIGNED NOT NULL PRIMARY KEY,next_poll INT UNSIGNED NOT NULL DEFAULT 0,last_success INT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_snapshot (fixture_id INT UNSIGNED NOT NULL,observed_at INT UNSIGNED NOT NULL,payload MEDIUMTEXT NOT NULL,PRIMARY KEY (fixture_id,observed_at),KEY observed_at (observed_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_api_gate (gate_id TINYINT UNSIGNED NOT NULL PRIMARY KEY,next_request INT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_quota (quota_day INT UNSIGNED NOT NULL PRIMARY KEY,used INT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_thread (thread_id INT UNSIGNED NOT NULL PRIMARY KEY,fixture_id INT UNSIGNED NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_catalog (team_id INT UNSIGNED NOT NULL,season SMALLINT UNSIGNED NOT NULL,next_poll INT UNSIGNED NOT NULL DEFAULT 0,observed_at INT UNSIGNED NOT NULL DEFAULT 0,payload MEDIUMTEXT NULL,PRIMARY KEY (team_id,season)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        // Per-player provider stats for the ratings report. Written only when sbtMatchStatDays > 0 (default 0)
        // and purged by the daily cron. Created by upgrade too (IF NOT EXISTS). NULL means unknown, never zero.
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_player_stat (fixture_id INT UNSIGNED NOT NULL,player_id INT UNSIGNED NOT NULL,team_id INT UNSIGNED NOT NULL,minutes SMALLINT UNSIGNED NULL,rating DECIMAL(3,1) NULL,goals TINYINT UNSIGNED NULL,assists TINYINT UNSIGNED NULL,observed_at INT UNSIGNED NOT NULL,PRIMARY KEY (fixture_id,player_id),KEY observed_at (observed_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        // 0.4.0: the provider's player name, so the ratings add-on can match players by name (RatingsBridge).
        if (!$this->db()->fetchRow("SHOW COLUMNS FROM xf_sbt_match_player_stat LIKE 'player_name'")) $this->db()->query('ALTER TABLE xf_sbt_match_player_stat ADD player_name VARCHAR(100) NULL AFTER team_id');
        // Match thread -> Player Ratings thread, for the centre's link after full-time (ratings_thread_id NULL = searched, none yet).
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_ratings_link (match_thread_id INT UNSIGNED NOT NULL PRIMARY KEY,ratings_thread_id INT UNSIGNED NULL,checked_at INT UNSIGNED NOT NULL,KEY ratings_thread (ratings_thread_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        // Ratings moved to the separate Sky Blue Player Ratings add-on (Sbt/Ratings) in 0.4.0, and the forum's
        // Player Ratings threads are now the record. 0.3.0's vote tables (xf_sbt_match_rating, _motm, _rated_player)
        // are deliberately left alone by install and upgrade: nothing reads or writes them any more, but votes cast
        // in 0.3.0 aren't thrown away silently. They go only on a deliberate uninstall (below). See README "Upgrading".
    }

    public function upgrade(array $stepParams = []) { $this->install($stepParams); }

    public function uninstall(array $stepParams = [])
    {
        foreach (['ratings_link','player_stat','rated_player','motm','rating','catalog','thread','quota','api_gate','snapshot','poll'] as $name) $this->db()->query('DROP TABLE IF EXISTS xf_sbt_match_'.$name);
    }
}
