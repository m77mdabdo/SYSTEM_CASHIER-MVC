<?php

declare(strict_types=1);

namespace App\Core\Database;

use PDO;
use PDOStatement;
use Throwable;

/**
 * Thin PDO wrapper: one lazily opened connection per process, real prepared
 * statements, transactions, and an optional read replica for reporting.
 */
final class Connection
{
    private ?PDO $pdo = null;

    private ?PDO $readPdo = null;

    private int $transactionDepth = 0;

    /**
     * @param array{host: string, port: int, database: string, username: string, password: string, charset?: string, read_host?: ?string} $config
     */
    public function __construct(private array $config)
    {
    }

    public static function fromPdo(PDO $pdo): self
    {
        $connection = new self(['host' => '', 'port' => 0, 'database' => '', 'username' => '', 'password' => '']);
        $connection->pdo = $pdo;

        return $connection;
    }

    public function pdo(): PDO
    {
        return $this->pdo ??= $this->connect($this->config['host']);
    }

    /**
     * Connection for heavy reads (reports). Falls back to the primary when no
     * replica is configured or while inside a transaction.
     */
    public function readPdo(): PDO
    {
        $replica = $this->config['read_host'] ?? null;
        if ($replica === null || $replica === '' || $this->transactionDepth > 0) {
            return $this->pdo();
        }

        return $this->readPdo ??= $this->connect($replica);
    }

    /**
     * @param array<int|string, mixed> $bindings
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $bindings = [], bool $useReplica = false): array
    {
        return $this->run($useReplica ? $this->readPdo() : $this->pdo(), $sql, $bindings)->fetchAll();
    }

    /**
     * @param array<int|string, mixed> $bindings
     * @return array<string, mixed>|null
     */
    public function selectOne(string $sql, array $bindings = []): ?array
    {
        $row = $this->run($this->pdo(), $sql, $bindings)->fetch();

        return $row === false ? null : $row;
    }

    /** @param array<int|string, mixed> $bindings */
    public function scalar(string $sql, array $bindings = []): mixed
    {
        $value = $this->run($this->pdo(), $sql, $bindings)->fetchColumn();

        return $value === false ? null : $value;
    }

    /**
     * @param array<int|string, mixed> $bindings
     * @return int last insert id
     */
    public function insert(string $sql, array $bindings = []): int
    {
        $this->run($this->pdo(), $sql, $bindings);

        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * @param array<int|string, mixed> $bindings
     * @return int affected rows
     */
    public function execute(string $sql, array $bindings = []): int
    {
        return $this->run($this->pdo(), $sql, $bindings)->rowCount();
    }

    /**
     * Run $callback in a transaction; nested calls join the outer one.
     *
     * @template T
     * @param callable(self): T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        if ($this->transactionDepth === 0) {
            $this->pdo()->beginTransaction();
        }
        $this->transactionDepth++;

        try {
            $result = $callback($this);
            $this->transactionDepth--;
            if ($this->transactionDepth === 0) {
                $this->pdo()->commit();
            }

            return $result;
        } catch (Throwable $e) {
            $this->transactionDepth = 0;
            if ($this->pdo()->inTransaction()) {
                $this->pdo()->rollBack();
            }
            throw $e;
        }
    }

    public function inTransaction(): bool
    {
        return $this->transactionDepth > 0;
    }

    /** "?, ?, ?" for an IN (...) list of $count items. */
    public static function placeholders(int $count): string
    {
        return implode(', ', array_fill(0, max(1, $count), '?'));
    }

    /** @param array<int|string, mixed> $bindings */
    private function run(PDO $pdo, string $sql, array $bindings): PDOStatement
    {
        $statement = $pdo->prepare($sql);
        foreach ($bindings as $key => $value) {
            $statement->bindValue(
                is_int($key) ? $key + 1 : $key,
                is_bool($value) ? (int) $value : $value,
                match (true) {
                    is_int($value), is_bool($value) => PDO::PARAM_INT,
                    $value === null => PDO::PARAM_NULL,
                    default => PDO::PARAM_STR,
                },
            );
        }
        $statement->execute();

        return $statement;
    }

    private function connect(string $host): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $host,
            $this->config['port'],
            $this->config['database'],
            $this->config['charset'] ?? 'utf8mb4',
        );

        $pdo = new PDO($dsn, $this->config['username'], $this->config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");

        return $pdo;
    }
}
