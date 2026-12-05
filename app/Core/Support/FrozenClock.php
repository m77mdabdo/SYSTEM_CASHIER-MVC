<?php

declare(strict_types=1);

namespace App\Core\Support;

use DateTimeImmutable;
use DateTimeZone;

/** Deterministic clock for tests and replays. */
final class FrozenClock implements Clock
{
    private DateTimeImmutable $now;

    public function __construct(string $time = '2026-01-15 09:30:00')
    {
        $this->now = new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function set(DateTimeImmutable $now): void
    {
        $this->now = $now->setTimezone(new DateTimeZone('UTC'));
    }

    public function advance(string $modifier): void
    {
        $this->now = $this->now->modify($modifier);
    }
}
