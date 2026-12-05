<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Database\Connection;
use App\Core\Support\Clock;

/**
 * Fixed-window rate limiter backed by the `rate_limits` table.
 * Keys are hashed so raw emails / IPs are not stored.
 */
final class RateLimiter
{
    public function __construct(private Connection $db, private Clock $clock)
    {
    }

    public function tooManyAttempts(string $key, int $maxAttempts): bool
    {
        $row = $this->row($key);

        return $row !== null && $row['reset_at'] > $this->now() && $row['hits'] >= $maxAttempts;
    }

    public function hit(string $key, int $decaySeconds): int
    {
        $now = $this->now();
        $this->db->execute(
            'INSERT INTO rate_limits (`key`, hits, reset_at) VALUES (?, 1, ?)
             ON DUPLICATE KEY UPDATE
                hits = IF(reset_at <= ?, 1, hits + 1),
                reset_at = IF(reset_at <= ?, VALUES(reset_at), reset_at)',
            [$this->hashKey($key), $now + $decaySeconds, $now, $now],
        );

        return (int) ($this->row($key)['hits'] ?? 1);
    }

    public function availableIn(string $key): int
    {
        $row = $this->row($key);

        return $row === null ? 0 : max(0, $row['reset_at'] - $this->now());
    }

    public function clear(string $key): void
    {
        $this->db->execute('DELETE FROM rate_limits WHERE `key` = ?', [$this->hashKey($key)]);
    }

    /** @return array{hits: int, reset_at: int}|null */
    private function row(string $key): ?array
    {
        $row = $this->db->selectOne('SELECT hits, reset_at FROM rate_limits WHERE `key` = ?', [$this->hashKey($key)]);

        return $row === null ? null : ['hits' => (int) $row['hits'], 'reset_at' => (int) $row['reset_at']];
    }

    private function hashKey(string $key): string
    {
        return hash('sha256', $key);
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
