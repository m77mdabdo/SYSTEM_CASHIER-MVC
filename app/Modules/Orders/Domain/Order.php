<?php

declare(strict_types=1);

namespace App\Modules\Orders\Domain;

final class Order
{
    /**
     * @param list<array{id: int, menu_item_id: ?int, name: string, unit_price_minor: int, quantity: int, refunded_qty: int, line_total_minor: int, note: ?string, modifiers: list<array{id: ?int, group: string, name: string, price_minor: int}>, station_id: ?int, round: int, voided: bool, void_reason: ?string}> $items
     */
    public function __construct(
        public readonly int $id,
        public readonly string $businessDate,
        public readonly int $number,
        public readonly OrderType $type,
        public readonly ?int $diningTableId,
        public readonly ?string $tableName,
        public readonly OrderStatus $status,
        public readonly ?PaymentMethod $paymentMethod,
        public readonly int $subtotalMinor,
        public readonly int $taxMinor,
        public readonly int $totalMinor,
        public readonly int $paidMinor,
        public readonly int $changeMinor,
        public readonly int $taxRateBps,
        public readonly ?string $note,
        public readonly ?int $cashierId,
        public readonly ?string $cashierName,
        public readonly ?string $cancelReason,
        public readonly string $placedAt,
        public readonly ?string $preparingAt,
        public readonly ?string $readyAt,
        public readonly ?string $completedAt,
        public readonly ?string $cancelledAt,
        public readonly array $items = [],
        public readonly bool $isPaid = true,
        public readonly int $itemsTotalMinor = 0,
        public readonly ?string $discountType = null,
        public readonly ?int $discountValue = null,
        public readonly int $discountMinor = 0,
        public readonly ?string $discountReason = null,
        public readonly int $cashMinor = 0,
        public readonly int $cardMinor = 0,
        public readonly ?string $customerName = null,
        public readonly ?int $guests = null,
        public readonly int $version = 1,
        public readonly ?string $paidAt = null,
        public readonly ?int $shiftId = null,
        public readonly ?int $customerId = null,
        public readonly int $refundedMinor = 0,
        public readonly int $refundedTaxMinor = 0,
        public readonly int $refundedCashMinor = 0,
        public readonly int $refundedCardMinor = 0,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     * @param list<array<string, mixed>> $items
     */
    public static function fromRow(array $row, array $items = []): self
    {
        $nullable = static fn (string $key): ?string => isset($row[$key]) ? (string) $row[$key] : null;

        return new self(
            (int) $row['id'],
            (string) $row['business_date'],
            (int) $row['number'],
            OrderType::from((string) $row['type']),
            isset($row['dining_table_id']) ? (int) $row['dining_table_id'] : null,
            $nullable('table_name'),
            OrderStatus::from((string) $row['status']),
            isset($row['payment_method']) ? PaymentMethod::from((string) $row['payment_method']) : null,
            (int) $row['subtotal_minor'],
            (int) $row['tax_minor'],
            (int) $row['total_minor'],
            (int) $row['paid_minor'],
            (int) $row['change_minor'],
            (int) $row['tax_rate_bps'],
            $nullable('note'),
            isset($row['cashier_id']) ? (int) $row['cashier_id'] : null,
            $nullable('cashier_name'),
            $nullable('cancel_reason'),
            (string) $row['placed_at'],
            $nullable('preparing_at'),
            $nullable('ready_at'),
            $nullable('completed_at'),
            $nullable('cancelled_at'),
            array_map(static fn (array $i): array => [
                'id' => (int) $i['id'],
                'menu_item_id' => isset($i['menu_item_id']) ? (int) $i['menu_item_id'] : null,
                'name' => (string) $i['name'],
                'unit_price_minor' => (int) $i['unit_price_minor'],
                'quantity' => (int) $i['quantity'],
                'refunded_qty' => (int) ($i['refunded_qty'] ?? 0),
                'line_total_minor' => (int) $i['line_total_minor'],
                'note' => isset($i['note']) ? (string) $i['note'] : null,
                'modifiers' => self::decodeModifiers($i['modifiers'] ?? null),
                'station_id' => isset($i['station_id']) ? (int) $i['station_id'] : null,
                'round' => (int) ($i['round'] ?? 1),
                'voided' => isset($i['voided_at']),
                'void_reason' => isset($i['void_reason']) ? (string) $i['void_reason'] : null,
            ], $items),
            ($row['payment_status'] ?? 'paid') === 'paid',
            (int) ($row['items_total_minor'] ?? 0),
            $nullable('discount_type'),
            isset($row['discount_value']) ? (int) $row['discount_value'] : null,
            (int) ($row['discount_minor'] ?? 0),
            $nullable('discount_reason'),
            (int) ($row['cash_minor'] ?? 0),
            (int) ($row['card_minor'] ?? 0),
            $nullable('customer_name'),
            isset($row['guests']) ? (int) $row['guests'] : null,
            (int) ($row['version'] ?? 1),
            $nullable('paid_at'),
            isset($row['shift_id']) ? (int) $row['shift_id'] : null,
            isset($row['customer_id']) ? (int) $row['customer_id'] : null,
            (int) ($row['refunded_minor'] ?? 0),
            (int) ($row['refunded_tax_minor'] ?? 0),
            (int) ($row['refunded_cash_minor'] ?? 0),
            (int) ($row['refunded_card_minor'] ?? 0),
        );
    }

    /** @return list<array{id: ?int, group: string, name: string, price_minor: int}> */
    private static function decodeModifiers(mixed $json): array
    {
        $list = is_string($json) ? json_decode($json, true) : null;
        if (! is_array($list)) {
            return [];
        }

        return array_values(array_map(static fn (array $m): array => [
            'id' => isset($m['id']) ? (int) $m['id'] : null,
            'group' => (string) ($m['group'] ?? ''),
            'name' => (string) ($m['name'] ?? ''),
            'price_minor' => (int) ($m['price_minor'] ?? 0),
        ], array_filter($list, 'is_array')));
    }

    /** Receipt / screen number, e.g. "042". Resets daily per restaurant. */
    public function displayNumber(): string
    {
        return str_pad((string) $this->number, 3, '0', STR_PAD_LEFT);
    }

    /** @return list<array<string, mixed>> lines that still count (not voided) */
    public function liveItems(): array
    {
        return array_values(array_filter($this->items, static fn (array $i): bool => ! $i['voided']));
    }

    public function itemCount(): int
    {
        return array_sum(array_column($this->liveItems(), 'quantity'));
    }

    /** Unpaid and not cancelled: items can still be added, voided or discounted. */
    public function isEditable(): bool
    {
        return ! $this->isPaid && $this->status !== OrderStatus::Cancelled;
    }

    public function nextRound(): int
    {
        return $this->items === [] ? 1 : max(array_column($this->items, 'round')) + 1;
    }
}
