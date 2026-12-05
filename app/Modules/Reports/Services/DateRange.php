<?php

declare(strict_types=1);

namespace App\Modules\Reports\Services;

use DateTimeImmutable;
use DateTimeZone;

/** Inclusive range of business dates (Y-m-d) in the restaurant's time zone. */
final class DateRange
{
    public const MAX_DAYS = 366;

    private function __construct(public readonly string $from, public readonly string $to)
    {
    }

    /**
     * Parse user input; anything invalid falls back to the last 7 days, and
     * ranges are clamped to MAX_DAYS so a report can never scan unbounded data.
     */
    public static function fromInput(mixed $from, mixed $to, DateTimeImmutable $now, string $timezone, int $cutoffHour = 0): self
    {
        $today = $now->setTimezone(new DateTimeZone($timezone))->modify("-{$cutoffHour} hours")->setTime(0, 0);
        $end = self::parse($to) ?? $today;
        $start = self::parse($from) ?? $end->modify('-6 days');

        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }
        if ($start->diff($end)->days >= self::MAX_DAYS) {
            $start = $end->modify('-' . (self::MAX_DAYS - 1) . ' days');
        }

        return new self($start->format('Y-m-d'), $end->format('Y-m-d'));
    }

    public static function lastDays(int $days, DateTimeImmutable $now, string $timezone, int $cutoffHour = 0): self
    {
        $today = $now->setTimezone(new DateTimeZone($timezone))->modify("-{$cutoffHour} hours");

        return new self($today->modify('-' . ($days - 1) . ' days')->format('Y-m-d'), $today->format('Y-m-d'));
    }

    public static function day(string $date): self
    {
        return new self($date, $date);
    }

    /** @return list<string> every date in the range */
    public function days(): array
    {
        $days = [];
        for ($d = new DateTimeImmutable($this->from); $d->format('Y-m-d') <= $this->to; $d = $d->modify('+1 day')) {
            $days[] = $d->format('Y-m-d');
        }

        return $days;
    }

    public function length(): int
    {
        return count($this->days());
    }

    /** Same-length range immediately before this one (for comparisons). */
    public function previous(): self
    {
        $len = $this->length();
        $start = new DateTimeImmutable($this->from);

        return new self($start->modify("-{$len} days")->format('Y-m-d'), $start->modify('-1 day')->format('Y-m-d'));
    }

    private static function parse(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
