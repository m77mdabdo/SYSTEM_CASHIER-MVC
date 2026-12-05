<?php

declare(strict_types=1);

namespace App\Core\Logging;

use App\Core\Support\Clock;

/** Structured JSON-lines logger (one file per day, easy to ship to a log pipeline). */
final class Logger
{
    /** @var array<string, scalar|null> */
    private array $context = [];

    public function __construct(private string $directory, private Clock $clock)
    {
    }

    /** Context added to every subsequent line (request id, restaurant id, user id). */
    public function withContext(string $key, string|int|null $value): void
    {
        $this->context[$key] = $value;
    }

    /** @param array<string, mixed> $context */
    public function info(string $message, array $context = []): void
    {
        $this->write('info', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function warning(string $message, array $context = []): void
    {
        $this->write('warning', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function error(string $message, array $context = []): void
    {
        $this->write('error', $message, $context);
    }

    /** @param array<string, mixed> $context */
    private function write(string $level, string $message, array $context): void
    {
        $now = $this->clock->now();
        $line = json_encode([
            'time' => $now->format(DATE_ATOM),
            'level' => $level,
            'message' => $message,
        ] + $this->context + $context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

        if (! is_dir($this->directory)) {
            @mkdir($this->directory, 0775, true);
        }
        @file_put_contents(
            $this->directory . '/app-' . $now->format('Y-m-d') . '.log',
            $line . PHP_EOL,
            FILE_APPEND | LOCK_EX,
        );
    }
}
