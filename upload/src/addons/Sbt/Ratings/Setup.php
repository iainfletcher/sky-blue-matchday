<?php
namespace Sbt\Ratings;

use XF\AddOn\AbstractSetup;

/**
 * Three tables, all a rebuildable cache of what the Player Ratings threads' posts say.
 * Uninstalling drops them; the posts (the actual ratings) stay in the forum.
 */
class Setup extends AbstractSetup
{
    public function install(array $stepParams = [])
    {
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_ratings_thread (thread_id INT UNSIGNED NOT NULL PRIMARY KEY,players MEDIUMTEXT NULL,synced_at INT UNSIGNED NOT NULL DEFAULT 0,ballots INT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_ratings_score (thread_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,player_key VARCHAR(100) NOT NULL,rating TINYINT UNSIGNED NOT NULL,post_id INT UNSIGNED NOT NULL,PRIMARY KEY (thread_id,user_id,player_key),KEY player (thread_id,player_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->db()->query('CREATE TABLE IF NOT EXISTS xf_sbt_ratings_motm (thread_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,player_key VARCHAR(100) NOT NULL,post_id INT UNSIGNED NOT NULL,PRIMARY KEY (thread_id,user_id),KEY player (thread_id,player_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    public function upgrade(array $stepParams = []) { $this->install($stepParams); }

    public function uninstall(array $stepParams = [])
    {
        foreach (['motm','score','thread'] as $name) $this->db()->query('DROP TABLE IF EXISTS xf_sbt_ratings_'.$name);
    }
}
