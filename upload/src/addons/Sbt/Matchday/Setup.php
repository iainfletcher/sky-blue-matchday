<?php
namespace Sbt\Matchday;

use XF\AddOn\AbstractSetup;

class Setup extends AbstractSetup
{
    public function install(array $stepParams = [])
    {
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_poll (
            fixture_id INT UNSIGNED NOT NULL PRIMARY KEY,
            next_poll INT UNSIGNED NOT NULL DEFAULT 0,
            last_success INT UNSIGNED NOT NULL DEFAULT 0
        ) ENGINE=InnoDB');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_match_snapshot (
            fixture_id INT UNSIGNED NOT NULL,
            observed_at INT UNSIGNED NOT NULL,
            payload MEDIUMTEXT NOT NULL,
            PRIMARY KEY (fixture_id, observed_at), KEY observed_at (observed_at)
        ) ENGINE=InnoDB');
    }

    public function upgrade(array $stepParams = []) {}

    public function uninstall(array $stepParams = [])
    {
        $this->db()->query('DROP TABLE IF EXISTS xf_sbt_match_snapshot');
        $this->db()->query('DROP TABLE IF EXISTS xf_sbt_match_poll');
    }
}
