<?php
// A tiny stand-in for XenForo's DB adapter, on SQLite in memory, so tests run the add-ons' real SQL.
// MySQL-only syntax is translated: upserts (ON DUPLICATE KEY UPDATE) and multi-table DELETE aren't used in tested paths otherwise.
final class LiteDb
{
    public PDO $pdo; public array $log = [];
    public function __construct() { $this->pdo = new PDO('sqlite::memory:'); $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); }
    private function run(string $sql, $args): PDOStatement
    {
        // Each add-on table has one primary key, which is the conflict target.
        $sql = preg_replace_callback('/ON DUPLICATE KEY UPDATE (.+)$/s', fn($m) => 'ON CONFLICT DO UPDATE SET '.preg_replace('/VALUES\((\w+)\)/', 'excluded.$1', $m[1]), $sql);
        $sql = preg_replace('/\s+FOR UPDATE\b/i', '', $sql);   // SQLite locks the whole database per write transaction
        $this->log[] = $sql;
        $st = $this->pdo->prepare($sql); $st->execute(is_array($args) ? array_values($args) : ($args === null ? [] : [$args])); return $st;
    }
    public function fetchAll($sql, $args = []) { return $this->run($sql, $args)->fetchAll(PDO::FETCH_ASSOC); }
    public function fetchRow($sql, $args = []) { return $this->run($sql, $args)->fetch(PDO::FETCH_ASSOC) ?: false; }
    public function fetchOne($sql, $args = []) { return $this->run($sql, $args)->fetchColumn(); }
    public function query($sql, $args = []) { return $this->run($sql, $args); }
    public function beginTransaction() { $this->pdo->beginTransaction(); }
    public function commit() { $this->pdo->commit(); }
    public function rollback() { $this->pdo->rollBack(); }
    public function count(string $needle, int $from = 0): int { return count(array_filter(array_slice($this->log, $from), fn($s) => str_contains($s, $needle))); }
}

/** XenForo's own tables, reduced to the columns the add-ons read. */
function forumTables(LiteDb $db): void
{
    foreach (['CREATE TABLE xf_thread (thread_id INTEGER PRIMARY KEY,node_id INT,prefix_id INT,title TEXT,post_date INT,discussion_state TEXT,first_post_id INT,last_post_date INT)',
              'CREATE TABLE xf_post (post_id INTEGER PRIMARY KEY,thread_id INT,user_id INT,message TEXT,message_state TEXT,post_date INT)',
              'CREATE TABLE xf_user (user_id INTEGER PRIMARY KEY)'] as $sql) $db->pdo->exec($sql);
}
