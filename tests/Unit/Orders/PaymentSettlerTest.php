<?php

declare(strict_types=1);

namespace Tests\Unit\Orders;

use App\Core\Exceptions\DomainException;
use App\Modules\Orders\Services\PaymentSettler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaymentSettlerTest extends TestCase
{
    /** @return iterable<string, array{int, list<array{method: string, amount_minor: ?int}>, array<string, int|string>}> */
    public static function bills(): iterable
    {
        yield 'cash with change' => [3450, [['method' => 'cash', 'amount_minor' => 5000]], ['payment_method' => 'cash', 'paid_minor' => 5000, 'change_minor' => 1550, 'cash_minor' => 3450, 'card_minor' => 0]];
        yield 'exact cash' => [3450, [['method' => 'cash', 'amount_minor' => null]], ['payment_method' => 'cash', 'paid_minor' => 3450, 'change_minor' => 0, 'cash_minor' => 3450, 'card_minor' => 0]];
        yield 'card for the rest' => [3450, [['method' => 'card', 'amount_minor' => null]], ['payment_method' => 'card', 'paid_minor' => 3450, 'change_minor' => 0, 'cash_minor' => 0, 'card_minor' => 3450]];
        yield 'split card then cash with change' => [10000, [['method' => 'card', 'amount_minor' => 6000], ['method' => 'cash', 'amount_minor' => 5000]], ['payment_method' => 'mixed', 'paid_minor' => 11000, 'change_minor' => 1000, 'cash_minor' => 4000, 'card_minor' => 6000]];
        yield 'free order' => [0, [], ['payment_method' => 'cash', 'paid_minor' => 0, 'change_minor' => 0, 'cash_minor' => 0, 'card_minor' => 0]];
    }

    /**
     * @param list<array{method: string, amount_minor: ?int}> $tenders
     * @param array<string, int|string>                       $expected
     */
    #[DataProvider('bills')]
    public function test_settles(int $total, array $tenders, array $expected): void
    {
        $this->assertSame($expected, (new PaymentSettler())->settle($total, $tenders));
    }

    /** @return iterable<string, array{int, list<array{method: string, amount_minor: ?int}>, string}> */
    public static function invalid(): iterable
    {
        yield 'not enough cash' => [3450, [['method' => 'cash', 'amount_minor' => 3000]], 'orders.insufficient_cash'];
        yield 'card above total' => [3450, [['method' => 'card', 'amount_minor' => 4000]], 'orders.card_over_total'];
        yield 'cash on a fully carded bill' => [3450, [['method' => 'card', 'amount_minor' => null], ['method' => 'cash', 'amount_minor' => 100]], 'orders.invalid_tender'];
        yield 'unknown method' => [3450, [['method' => 'voucher', 'amount_minor' => 3450]], 'orders.invalid_tender'];
        yield 'nothing tendered' => [3450, [], 'orders.insufficient_cash'];
        yield 'absurd change' => [1000, [['method' => 'cash', 'amount_minor' => 200000]], 'orders.cash_too_high'];
    }

    /** @param list<array{method: string, amount_minor: ?int}> $tenders */
    #[DataProvider('invalid')]
    public function test_rejects(int $total, array $tenders, string $key): void
    {
        try {
            (new PaymentSettler())->settle($total, $tenders);
            $this->fail('Expected a DomainException');
        } catch (DomainException $e) {
            $this->assertSame($key, $e->translationKey());
        }
    }
}
