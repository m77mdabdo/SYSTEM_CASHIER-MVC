<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Repositories;

use App\Core\Database\Connection;
use App\Modules\Catalog\Domain\Modifier;
use App\Modules\Catalog\Domain\ModifierGroup;
use App\Modules\Tenancy\TenantContext;

final class ModifierRepository
{
    public function __construct(private Connection $db, private TenantContext $tenant)
    {
    }

    /** @return list<ModifierGroup> every group with all its modifiers (two queries) */
    public function groups(): array
    {
        $groups = $this->db->select('SELECT * FROM modifier_groups WHERE restaurant_id = ? ORDER BY sort_order, name', [$this->tenant->id()]);

        return $this->withModifiers($groups);
    }

    public function findGroup(int $id): ?ModifierGroup
    {
        $row = $this->db->selectOne('SELECT * FROM modifier_groups WHERE id = ? AND restaurant_id = ?', [$id, $this->tenant->id()]);

        return $row === null ? null : $this->withModifiers([$row])[0];
    }

    public function groupNameTaken(string $name, ?int $exceptId = null): bool
    {
        return $this->db->scalar(
            'SELECT 1 FROM modifier_groups WHERE restaurant_id = ? AND name = ? AND id <> ?',
            [$this->tenant->id(), $name, $exceptId ?? 0],
        ) !== null;
    }

    public function createGroup(string $name, int $min, int $max): int
    {
        return $this->db->insert(
            'INSERT INTO modifier_groups (restaurant_id, name, min_select, max_select, sort_order)
             SELECT ?, ?, ?, ?, COALESCE(MAX(sort_order), 0) + 1 FROM modifier_groups WHERE restaurant_id = ?',
            [$this->tenant->id(), $name, $min, $max, $this->tenant->id()],
        );
    }

    public function updateGroup(int $id, string $name, int $min, int $max): void
    {
        $this->db->execute(
            'UPDATE modifier_groups SET name = ?, min_select = ?, max_select = ? WHERE id = ? AND restaurant_id = ?',
            [$name, $min, $max, $id, $this->tenant->id()],
        );
    }

    public function deleteGroup(int $id): void
    {
        $this->db->execute('DELETE FROM modifier_groups WHERE id = ? AND restaurant_id = ?', [$id, $this->tenant->id()]);
    }

    public function findModifier(int $id): ?Modifier
    {
        $row = $this->db->selectOne('SELECT * FROM modifiers WHERE id = ? AND restaurant_id = ?', [$id, $this->tenant->id()]);

        return $row === null ? null : Modifier::fromRow($row);
    }

    public function modifierNameTaken(int $groupId, string $name, ?int $exceptId = null): bool
    {
        return $this->db->scalar(
            'SELECT 1 FROM modifiers WHERE modifier_group_id = ? AND name = ? AND id <> ?',
            [$groupId, $name, $exceptId ?? 0],
        ) !== null;
    }

    public function createModifier(int $groupId, string $name, int $priceMinor): int
    {
        return $this->db->insert(
            'INSERT INTO modifiers (restaurant_id, modifier_group_id, name, price_minor, sort_order)
             SELECT ?, ?, ?, ?, COALESCE(MAX(sort_order), 0) + 1 FROM modifiers WHERE modifier_group_id = ?',
            [$this->tenant->id(), $groupId, $name, $priceMinor, $groupId],
        );
    }

    public function updateModifier(int $id, string $name, int $priceMinor, bool $available): void
    {
        $this->db->execute(
            'UPDATE modifiers SET name = ?, price_minor = ?, is_available = ? WHERE id = ? AND restaurant_id = ?',
            [$name, $priceMinor, (int) $available, $id, $this->tenant->id()],
        );
    }

    public function deleteModifier(int $id): void
    {
        $this->db->execute('DELETE FROM modifiers WHERE id = ? AND restaurant_id = ?', [$id, $this->tenant->id()]);
    }

    /**
     * Groups (with all their modifiers) offered on the given items, by group id.
     *
     * @param list<int> $itemIds
     * @return array{groups: array<int, ModifierGroup>, byItem: array<int, list<int>>}
     */
    public function forItems(array $itemIds): array
    {
        $byItem = $this->groupIdsForItems($itemIds);
        $ids = array_values(array_unique(array_merge([], ...array_values($byItem))));
        if ($ids === []) {
            return ['groups' => [], 'byItem' => $byItem];
        }
        $rows = $this->db->select(
            'SELECT * FROM modifier_groups WHERE restaurant_id = ? AND id IN (' . Connection::placeholders(count($ids)) . ') ORDER BY sort_order, name',
            [$this->tenant->id(), ...$ids],
        );
        $groups = [];
        foreach ($this->withModifiers($rows) as $group) {
            $groups[$group->id] = $group;
        }

        return ['groups' => $groups, 'byItem' => $byItem];
    }

    /**
     * Group ids attached to each item.
     *
     * @param list<int> $itemIds
     * @return array<int, list<int>> item id => group ids in display order
     */
    public function groupIdsForItems(array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }
        $rows = $this->db->select(
            'SELECT l.menu_item_id, l.modifier_group_id FROM menu_item_modifier_groups l
             JOIN modifier_groups g ON g.id = l.modifier_group_id
             WHERE g.restaurant_id = ? AND l.menu_item_id IN (' . Connection::placeholders(count($itemIds)) . ')
             ORDER BY l.sort_order, g.sort_order',
            [$this->tenant->id(), ...$itemIds],
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['menu_item_id']][] = (int) $row['modifier_group_id'];
        }

        return $map;
    }

    /**
     * Replace the groups offered on an item. Ids of other restaurants are dropped.
     *
     * @param list<int> $groupIds
     */
    public function syncItemGroups(int $itemId, array $groupIds): void
    {
        $this->db->execute(
            'DELETE l FROM menu_item_modifier_groups l JOIN menu_items m ON m.id = l.menu_item_id
             WHERE l.menu_item_id = ? AND m.restaurant_id = ?',
            [$itemId, $this->tenant->id()],
        );
        if ($groupIds === []) {
            return;
        }
        $this->db->execute(
            'INSERT INTO menu_item_modifier_groups (menu_item_id, modifier_group_id, sort_order)
             SELECT m.id, g.id, g.sort_order FROM menu_items m JOIN modifier_groups g ON g.restaurant_id = m.restaurant_id
             WHERE m.id = ? AND m.restaurant_id = ? AND g.id IN (' . Connection::placeholders(count($groupIds)) . ')',
            [$itemId, $this->tenant->id(), ...$groupIds],
        );
    }

    /**
     * @param list<array<string, mixed>> $groupRows
     * @return list<ModifierGroup>
     */
    private function withModifiers(array $groupRows): array
    {
        if ($groupRows === []) {
            return [];
        }
        $ids = array_map(static fn (array $g): int => (int) $g['id'], $groupRows);
        $byGroup = [];
        foreach ($this->db->select(
            'SELECT * FROM modifiers WHERE restaurant_id = ? AND modifier_group_id IN (' . Connection::placeholders(count($ids)) . ')
             ORDER BY sort_order, name',
            [$this->tenant->id(), ...$ids],
        ) as $row) {
            $byGroup[(int) $row['modifier_group_id']][] = Modifier::fromRow($row);
        }

        return array_map(static fn (array $g): ModifierGroup => ModifierGroup::fromRow($g, $byGroup[(int) $g['id']] ?? []), $groupRows);
    }
}
