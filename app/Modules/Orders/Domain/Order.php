<?php

declare(strict_types=1);

namespace App\Modules\Orders\Domain;

final class Order
{
    /**
     * @param list<array{id: int, menu_item_id: ?int, name: string, unit_price_minor: int, quantity: int, line_total_minor: int, note: ?string, modifiers: list<array{group: string, name: string, price_minor: int}>, station_id: ?int}> $items
     */
    public function __construct(
        public readonly int $id,
        public readonly string $businessDate,
        public readonly int $number,
        public readonly OrderType $type,
        public readonly ?int $diningTableId,
        public readonly ?string $tableName,
        public readonly OrderStatus $status,
        public readonly PaymentMethod $paymentMethod,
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
            PaymentMethod::from((string) $row['payment_method']),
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
                'line_total_minor' => (int) $i['line_total_minor'],
                'note' => isset($i['note']) ? (string) $i['note'] : null,
                'modifiers' => self::decodeModifiers($i['modifiers'] ?? null),
                'station_id' => isset($i['station_id']) ? (int) $i['station_id'] : null,
            ], $items),
        );
    }

    /** @return list<array{group: string, name: string, price_minor: int}> */
    private static function decodeModifiers(mixed $json): array
    {
        $list = is_string($json) ? json_decode($json, true) : null;
        if (! is_array($list)) {
            return [];
        }

        return array_values(array_map(static fn (array $m): array => [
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

    public function itemCount(): int
    {
        return array_sum(array_column($this->items, 'quantity'));
    }
}
