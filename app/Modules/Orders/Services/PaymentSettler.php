<?php

declare(strict_types=1);

namespace App\Modules\Orders\Services;

use App\Core\Exceptions\DomainException;
use App\Modules\Orders\Domain\PaymentMethod;

/**
 * Splits a bill across tenders. Card pays an exact amount; cash covers the
 * rest and may be over-tendered, the difference being change. The result
 * says how much of the total each tender actually paid (for the drawer).
 */
final class PaymentSettler
{
    /** More than 1,000 change on one bill is almost certainly a typo. */
    public const MAX_CHANGE_MINOR = 100_000;

    /**
     * @param list<array{method: string, amount_minor: ?int}> $tenders amount null = "the rest" (card) or "exact" (cash)
     * @return array{payment_method: string, paid_minor: int, change_minor: int, cash_minor: int, card_minor: int}
     */
    public function settle(int $total, array $tenders): array
    {
        $card = 0;
        $cash = 0;
        $cashExact = false;
        $methods = [];
        foreach ($tenders as $tender) {
            $method = PaymentMethod::tryFrom($tender['method']);
            if ($method === null || $method === PaymentMethod::Mixed) {
                throw new DomainException('orders.invalid_tender', [], 'payments');
            }
            $amount = $tender['amount_minor'];
            if ($amount !== null && $amount < 0) {
                throw new DomainException('orders.invalid_tender', [], 'payments');
            }
            $methods[$method->value] = true;
            if ($method === PaymentMethod::Card) {
                $card += $amount ?? max(0, $total - $card - $cash);
            } elseif ($amount === null) {
                $cashExact = true;
            } else {
                $cash += $amount;
            }
        }

        if ($card > $total) {
            throw new DomainException('orders.card_over_total', [], 'payments');
        }
        $cashDue = $total - $card;
        if ($cashExact) {
            $cash += $cashDue;
        }
        if ($cash < $cashDue) {
            throw new DomainException('orders.insufficient_cash', [], 'paid');
        }
        if ($cashDue === 0 && $cash > 0) {
            throw new DomainException('orders.invalid_tender', [], 'payments');
        }
        $change = $cash - $cashDue;
        if ($change > self::MAX_CHANGE_MINOR) {
            throw new DomainException('orders.cash_too_high', [], 'paid');
        }

        $method = match (true) {
            count($methods) > 1 => PaymentMethod::Mixed,
            isset($methods['card']) => PaymentMethod::Card,
            default => PaymentMethod::Cash,
        };

        return [
            'payment_method' => $method->value,
            'paid_minor' => $cash + $card,
            'change_minor' => $change,
            'cash_minor' => $cashDue,
            'card_minor' => $card,
        ];
    }
}
