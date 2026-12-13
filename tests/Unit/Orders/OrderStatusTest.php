<?php

declare(strict_types=1);

namespace Tests\Unit\Orders;

use App\Modules\Orders\Domain\OrderStatus as S;
use PHPUnit\Framework\TestCase;

final class OrderStatusTest extends TestCase
{
    public function test_transition_table_matches_the_state_diagram(): void
    {
        $allowed = [
            'pending' => ['preparing', 'cancelled'],
            'preparing' => ['ready', 'cancelled'],
            'ready' => ['completed', 'cancelled'],
            'completed' => ['cancelled'],
            'cancelled' => [],
        ];

        foreach (S::cases() as $from) {
            foreach (S::cases() as $to) {
                $this->assertSame(
                    in_array($to->value, $allowed[$from->value], true),
                    $from->canTransitionTo($to),
                    "{$from->value} → {$to->value}",
                );
            }
        }
    }

    public function test_next_follows_the_happy_path(): void
    {
        $this->assertSame(S::Preparing, S::Pending->next());
        $this->assertSame(S::Ready, S::Preparing->next());
        $this->assertSame(S::Completed, S::Ready->next());
        $this->assertNull(S::Completed->next());
        $this->assertNull(S::Cancelled->next());
    }

    public function test_open_statuses(): void
    {
        $this->assertSame([S::Pending, S::Preparing, S::Ready], array_values(array_filter(S::cases(), static fn (S $s) => $s->isOpen())));
    }
}
