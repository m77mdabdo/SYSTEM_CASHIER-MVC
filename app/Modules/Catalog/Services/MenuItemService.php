<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Services;

use App\Core\Database\Connection;
use App\Core\Exceptions\NotFoundException;
use App\Core\I18n\Translator;
use App\Core\Validation\ValidationException;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Catalog\Domain\MenuItem;
use App\Modules\Catalog\Repositories\CategoryRepository;
use App\Modules\Catalog\Repositories\MenuItemRepository;
use App\Modules\Catalog\Repositories\ModifierRepository;

final class MenuItemService
{
    public function __construct(
        private MenuItemRepository $items,
        private CategoryRepository $categories,
        private AuditLogger $audit,
        private Translator $translator,
        private Connection $db,
        private ModifierRepository $modifiers,
    ) {
    }

    /**
     * @param array{category_id: int, sku?: ?string, name: string, description?: ?string, price_minor: int, is_available?: bool, sort_order?: ?int, modifier_groups?: list<int>} $data
     */
    public function create(array $data): int
    {
        $groups = $data['modifier_groups'] ?? [];
        $data = $this->prepare($data, null);

        return $this->db->transaction(function () use ($data, $groups): int {
            $id = $this->items->create($data);
            $this->modifiers->syncItemGroups($id, $groups);

            return $id;
        });
    }

    /**
     * @param array{category_id: int, sku?: ?string, name: string, description?: ?string, price_minor: int, is_available?: bool, sort_order?: ?int, modifier_groups?: list<int>} $data
     */
    public function update(int $id, array $data): void
    {
        $current = $this->find($id);
        $groups = $data['modifier_groups'] ?? null;
        $data = $this->prepare($data, $current);

        $this->db->transaction(function () use ($id, $data, $current, $groups): void {
            $this->items->update($id, $data);
            if ($groups !== null) {
                $this->modifiers->syncItemGroups($id, $groups);
            }
            if ($current->priceMinor !== $data['price_minor']) {
                $this->audit->log('menu_item.price_changed', 'menu_item', $id, [
                    'name' => $current->name,
                    'from' => $current->priceMinor,
                    'to' => $data['price_minor'],
                ]);
            }
        });
    }

    public function toggleAvailability(int $id): bool
    {
        $item = $this->find($id);
        $this->items->setAvailability($id, ! $item->isAvailable);

        return ! $item->isAvailable;
    }

    /** Orders keep their own name/price snapshot, so deleting an item never changes history. */
    public function delete(int $id): void
    {
        $this->find($id);
        $this->items->delete($id);
    }

    public function find(int $id): MenuItem
    {
        return $this->items->find($id) ?? throw new NotFoundException();
    }

    /**
     * @param array<string, mixed> $data
     * @return array{category_id: int, sku: string, name: string, description: ?string, price_minor: int, is_available: bool, sort_order: int}
     */
    private function prepare(array $data, ?MenuItem $current): array
    {
        if ($this->categories->find((int) $data['category_id']) === null) {
            throw ValidationException::withMessage('category_id', $this->translator->get('validation.in', ['attribute' => $this->translator->get('attributes.category_id')]), $data);
        }

        $sku = strtoupper(trim((string) ($data['sku'] ?? '')));
        if ($sku === '') {
            $sku = $current->sku ?? $this->generateSku();
        }
        if ($this->items->skuTaken($sku, $current?->id)) {
            throw ValidationException::withMessage('sku', $this->translator->get('catalog.sku_taken'), $data);
        }

        return [
            'category_id' => (int) $data['category_id'],
            'sku' => $sku,
            'name' => (string) $data['name'],
            'description' => isset($data['description']) && $data['description'] !== '' ? (string) $data['description'] : null,
            'price_minor' => (int) $data['price_minor'],
            'is_available' => (bool) ($data['is_available'] ?? $current->isAvailable ?? true),
            'sort_order' => (int) ($data['sort_order'] ?? $current->sortOrder ?? 0),
        ];
    }

    private function generateSku(): string
    {
        do {
            $sku = 'M' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        } while ($this->items->skuTaken($sku));

        return $sku;
    }
}
