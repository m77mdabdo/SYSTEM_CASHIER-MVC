<?php

declare(strict_types=1);

namespace App\Modules\Orders\Services;

use App\Core\Exceptions\DomainException;
use App\Modules\Catalog\Domain\ModifierGroup;
use App\Modules\Catalog\Repositories\MenuItemRepository;
use App\Modules\Catalog\Repositories\ModifierRepository;
use App\Modules\Orders\Domain\Totals;
use App\Modules\Tenancy\Domain\Restaurant;

/** Prices order lines from the database (items and modifiers) and computes totals. */
final class LinePricer
{
    public function __construct(
        private MenuItemRepository $menu,
        private ModifierRepository $modifiers,
        private PriceCalculator $calculator,
    ) {
    }

    /**
     * Totals after an order discount. The discount comes off the items total in
     * the restaurant's pricing basis, then VAT is computed once on what is left.
     *
     * @return array{items_total: int, discount: int, totals: Totals}
     */
    public function totals(int $itemsTotal, ?string $discountType, ?int $discountValue, Restaurant $restaurant): array
    {
        $discount = match ($discountType) {
            'percent' => intdiv($itemsTotal * (int) $discountValue * 2 + 10000, 20000),
            'amount' => (int) $discountValue,
            default => 0,
        };
        $discount = min($discount, $itemsTotal);
        $totals = $this->calculator->calculate([['unit_price_minor' => $itemsTotal - $discount, 'quantity' => 1]], $restaurant->taxRateBps, $restaurant->pricesIncludeTax);

        return ['items_total' => $itemsTotal, 'discount' => $discount, 'totals' => $totals];
    }

    /**
     * Merge duplicate lines, load prices from the database and build snapshots.
     * Modifiers are checked against the groups offered on each item and their
     * min/max rules; their prices come from the database like the item's.
     *
     * @param list<array{id: int, qty: int, note?: ?string, modifiers?: list<int>}> $requested
     * @return list<array{menu_item_id: int, name: string, unit_price_minor: int, quantity: int, line_total_minor: int, note: ?string, modifiers: list<array{id: int, group: string, name: string, price_minor: int}>, station_id: ?int}>
     */
    public function price(array $requested): array
    {
        $merged = [];
        foreach ($requested as $line) {
            $note = isset($line['note']) && $line['note'] !== '' ? (string) $line['note'] : null;
            $modifiers = array_values(array_unique(array_map('intval', $line['modifiers'] ?? [])));
            sort($modifiers);
            $key = $line['id'] . '|' . implode(',', $modifiers) . '|' . $note;
            $merged[$key] = ['id' => $line['id'], 'qty' => ($merged[$key]['qty'] ?? 0) + $line['qty'], 'note' => $note, 'modifiers' => $modifiers];
        }

        $itemIds = array_values(array_unique(array_column($merged, 'id')));
        $items = $this->menu->findSellable($itemIds);
        $offered = $this->modifiers->forItems($itemIds);

        $lines = [];
        foreach ($merged as $line) {
            $item = $items[$line['id']] ?? throw new DomainException('orders.item_unavailable', [], 'items');
            if ($line['qty'] > 999) {
                throw new DomainException('orders.quantity_too_large', [], 'items');
            }
            $chosen = $this->chooseModifiers($item->name, $offered['byItem'][$item->id] ?? [], $offered['groups'], $line['modifiers']);
            $unit = $item->priceMinor + array_sum(array_column($chosen, 'price_minor'));
            $lines[] = [
                'menu_item_id' => $item->id,
                'name' => $item->name,
                'unit_price_minor' => $unit,
                'quantity' => $line['qty'],
                'line_total_minor' => $unit * $line['qty'],
                'note' => $line['note'],
                'modifiers' => $chosen,
                'station_id' => $item->stationId,
            ];
        }

        return $lines;
    }

    /**
     * @param list<int>                 $groupIds groups offered on the item
     * @param array<int, ModifierGroup> $groups
     * @param list<int>                 $modifierIds
     * @return list<array{id: int, group: string, name: string, price_minor: int}>
     */
    private function chooseModifiers(string $itemName, array $groupIds, array $groups, array $modifierIds): array
    {
        $chosen = [];
        $remaining = array_flip($modifierIds);
        foreach ($groupIds as $groupId) {
            $group = $groups[$groupId] ?? null;
            if ($group === null) {
                continue;
            }
            $picked = 0;
            foreach ($group->available() as $modifier) {
                if (isset($remaining[$modifier->id])) {
                    unset($remaining[$modifier->id]);
                    $picked++;
                    $chosen[] = ['id' => $modifier->id, 'group' => $group->name, 'name' => $modifier->name, 'price_minor' => $modifier->priceMinor];
                }
            }
            if ($picked < $group->minSelect || $picked > $group->maxSelect) {
                throw new DomainException('orders.modifier_rule', ['item' => $itemName, 'group' => $group->name], 'items');
            }
        }
        if ($remaining !== []) {
            // An option that is not offered on this item, sold out, or from another restaurant.
            throw new DomainException('orders.modifier_unavailable', ['item' => $itemName], 'items');
        }

        return $chosen;
    }

}
