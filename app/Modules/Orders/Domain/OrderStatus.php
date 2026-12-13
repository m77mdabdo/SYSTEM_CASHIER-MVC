<?php

declare(strict_types=1);

namespace App\Modules\Orders\Domain;

/** Order lifecycle — the single source of truth for allowed transitions. */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Pending => [self::Preparing, self::Cancelled],
            self::Preparing => [self::Ready, self::Cancelled],
            // A paid order can still be refunded after it left the kitchen.
            self::Ready => [self::Completed, self::Cancelled],
            self::Completed => [self::Cancelled],
            self::Cancelled => [],
        }, true);
    }

    /** The next step in the normal flow, or null when finished. */
    public function next(): ?self
    {
        return match ($this) {
            self::Pending => self::Preparing,
            self::Preparing => self::Ready,
            self::Ready => self::Completed,
            self::Completed, self::Cancelled => null,
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Pending, self::Preparing, self::Ready], true);
    }

    /** Column holding the moment the order entered this status. */
    public function timestampColumn(): string
    {
        return match ($this) {
            self::Pending => 'placed_at',
            self::Preparing => 'preparing_at',
            self::Ready => 'ready_at',
            self::Completed => 'completed_at',
            self::Cancelled => 'cancelled_at',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }
}
