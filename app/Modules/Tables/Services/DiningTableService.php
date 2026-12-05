<?php

declare(strict_types=1);

namespace App\Modules\Tables\Services;

use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\I18n\Translator;
use App\Core\Validation\ValidationException;
use App\Modules\Tables\Domain\DiningTable;
use App\Modules\Tables\Repositories\DiningTableRepository;

final class DiningTableService
{
    public function __construct(private DiningTableRepository $tables, private Translator $translator)
    {
    }

    /** @param array{name: string, seats: int, is_active?: bool, sort_order?: ?int} $data */
    public function create(array $data): int
    {
        $this->ensureUniqueName($data['name'], null);

        return $this->tables->create([
            'name' => $data['name'],
            'seats' => $data['seats'],
            'is_active' => $data['is_active'] ?? true,
            'sort_order' => $data['sort_order'] ?? $this->tables->nextSortOrder(),
        ]);
    }

    /** @param array{name: string, seats: int, is_active: bool, sort_order?: ?int} $data */
    public function update(int $id, array $data): void
    {
        $table = $this->find($id);
        $this->ensureUniqueName($data['name'], $id);

        $this->tables->update($id, [
            'name' => $data['name'],
            'seats' => $data['seats'],
            'is_active' => $data['is_active'],
            'sort_order' => $data['sort_order'] ?? $table->sortOrder,
        ]);
    }

    public function delete(int $id): void
    {
        $this->find($id);
        if ($this->tables->openOrders($id) > 0) {
            throw new DomainException('tables.has_open_orders');
        }
        $this->tables->delete($id);
    }

    public function find(int $id): DiningTable
    {
        return $this->tables->find($id) ?? throw new NotFoundException();
    }

    private function ensureUniqueName(string $name, ?int $exceptId): void
    {
        if ($this->tables->nameTaken($name, $exceptId)) {
            throw ValidationException::withMessage('name', $this->translator->get('tables.name_taken'), ['name' => $name]);
        }
    }
}
