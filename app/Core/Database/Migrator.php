<?php

declare(strict_types=1);

namespace App\Core\Database;

/**
 * Runs plain-SQL migrations from database/migrations in file-name order and
 * records each one in the `migrations` table so it runs exactly once.
 */
final class Migrator
{
    public function __construct(private Connection $db, private string $path)
    {
    }

    /** @return list<string> migrations not applied yet (all of them on an empty database) */
    public function pending(): array
    {
        try {
            $done = array_column($this->db->select('SELECT migration FROM migrations'), 'migration');
        } catch (\PDOException) {
            $done = [];
        }

        return array_values(array_filter(
            array_map(static fn (string $f): string => basename($f, '.sql'), $this->files()),
            static fn (string $name): bool => ! in_array($name, $done, true),
        ));
    }

    /** @return list<string> names of migrations that ran */
    public function migrate(): array
    {
        $this->db->pdo()->exec(
            'CREATE TABLE IF NOT EXISTS migrations (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                migration VARCHAR(191) NOT NULL UNIQUE,
                ran_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );

        $done = array_column($this->db->select('SELECT migration FROM migrations'), 'migration');
        $ran = [];

        foreach ($this->files() as $file) {
            $name = basename($file, '.sql');
            if (in_array($name, $done, true)) {
                continue;
            }
            foreach (self::statements((string) file_get_contents($file)) as $statement) {
                $this->db->pdo()->exec($statement);
            }
            $this->db->insert('INSERT INTO migrations (migration) VALUES (?)', [$name]);
            $ran[] = $name;
        }

        return $ran;
    }

    /**
     * Drop every table, then migrate from scratch. Never run in production.
     *
     * @return list<string>
     */
    public function fresh(): array
    {
        $pdo = $this->db->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(\PDO::FETCH_NUM) as $row) {
            $pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '', (string) $row[0]) . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        return $this->migrate();
    }

    /** @return list<string> */
    public static function statements(string $sql): array
    {
        $sql = (string) preg_replace('/^\s*--.*$/m', '', $sql);
        $parts = preg_split('/;\s*(?:\R|$)/', $sql) ?: [];

        return array_values(array_filter(array_map('trim', $parts), static fn (string $s): bool => $s !== ''));
    }

    /** @return list<string> */
    private function files(): array
    {
        $files = glob(rtrim($this->path, '/') . '/*.sql') ?: [];
        sort($files);

        return $files;
    }
}
