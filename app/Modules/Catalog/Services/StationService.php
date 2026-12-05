<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Services;

use App\Core\Exceptions\NotFoundException;
use App\Core\I18n\Translator;
use App\Core\Validation\ValidationException;
use App\Modules\Catalog\Domain\Station;
use App\Modules\Catalog\Repositories\StationRepository;

final class StationService
{
    public function __construct(private StationRepository $stations, private Translator $translator)
    {
    }

    public function create(string $name, int $sortOrder): int
    {
        $this->ensureUnique($name, null);

        return $this->stations->create($name, $sortOrder);
    }

    public function update(int $id, string $name, int $sortOrder): void
    {
        $this->find($id);
        $this->ensureUnique($name, $id);
        $this->stations->update($id, $name, $sortOrder);
    }

    public function delete(int $id): void
    {
        $this->find($id);
        $this->stations->delete($id);
    }

    public function find(int $id): Station
    {
        return $this->stations->find($id) ?? throw new NotFoundException();
    }

    private function ensureUnique(string $name, ?int $exceptId): void
    {
        if ($this->stations->nameTaken($name, $exceptId)) {
            throw ValidationException::withMessage('name', $this->translator->get('catalog.station_name_taken'), ['name' => $name]);
        }
    }
}
