<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Services;

use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\I18n\Translator;
use App\Core\Validation\ValidationException;
use App\Modules\Catalog\Domain\Category;
use App\Modules\Catalog\Repositories\CategoryRepository;
use App\Modules\Catalog\Repositories\StationRepository;

final class CategoryService
{
    public function __construct(
        private CategoryRepository $categories,
        private StationRepository $stations,
        private Translator $translator,
    )
    {
    }

    /** @param array{name: string, sort_order?: ?int, is_active?: bool} $data */
    public function create(array $data): int
    {
        $this->ensureUniqueName($data['name'], null);

        return $this->categories->create([
            'name' => $data['name'],
            'sort_order' => $data['sort_order'] ?? $this->categories->nextSortOrder(),
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    /** @param array{name: string, sort_order?: ?int, is_active?: bool, station_id?: ?int} $data */
    public function update(int $id, array $data): void
    {
        $category = $this->find($id);
        $this->ensureUniqueName($data['name'], $id);

        $this->categories->update($id, [
            'name' => $data['name'],
            'sort_order' => $data['sort_order'] ?? $category->sortOrder,
            'is_active' => $data['is_active'] ?? $category->isActive,
            'station_id' => $this->stationId($data['station_id'] ?? null),
        ]);
    }

    public function delete(int $id): void
    {
        $this->find($id);
        if ($this->categories->hasItems($id)) {
            throw new DomainException('catalog.category_has_items');
        }
        $this->categories->delete($id);
    }

    public function find(int $id): Category
    {
        return $this->categories->find($id) ?? throw new NotFoundException();
    }

    private function stationId(?int $id): ?int
    {
        if ($id === null) {
            return null;
        }

        return ($this->stations->find($id) ?? throw ValidationException::withMessage('station_id', $this->translator->get('catalog.station_unknown')))->id;
    }

    private function ensureUniqueName(string $name, ?int $exceptId): void
    {
        if ($this->categories->nameTaken($name, $exceptId)) {
            throw ValidationException::withMessage('name', $this->translator->get('catalog.category_name_taken'), ['name' => $name]);
        }
    }
}
