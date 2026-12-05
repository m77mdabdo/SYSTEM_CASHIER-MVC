<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Services;

use App\Core\Exceptions\NotFoundException;
use App\Core\I18n\Translator;
use App\Core\Validation\ValidationException;
use App\Modules\Catalog\Domain\Modifier;
use App\Modules\Catalog\Domain\ModifierGroup;
use App\Modules\Catalog\Repositories\ModifierRepository;

final class ModifierService
{
    public const MAX_SELECT = 20;

    public function __construct(private ModifierRepository $modifiers, private Translator $translator)
    {
    }

    public function createGroup(string $name, int $min, int $max): int
    {
        $this->validateGroup($name, $min, $max, null);

        return $this->modifiers->createGroup($name, $min, $max);
    }

    public function updateGroup(int $id, string $name, int $min, int $max): void
    {
        $this->findGroup($id);
        $this->validateGroup($name, $min, $max, $id);
        $this->modifiers->updateGroup($id, $name, $min, $max);
    }

    public function deleteGroup(int $id): void
    {
        $this->findGroup($id);
        $this->modifiers->deleteGroup($id);
    }

    public function createModifier(int $groupId, string $name, int $priceMinor): int
    {
        $this->findGroup($groupId);
        $this->ensureUniqueModifier($groupId, $name, null);

        return $this->modifiers->createModifier($groupId, $name, $priceMinor);
    }

    public function updateModifier(int $id, string $name, int $priceMinor, bool $available): void
    {
        $modifier = $this->findModifier($id);
        $this->ensureUniqueModifier($modifier->groupId, $name, $id);
        $this->modifiers->updateModifier($id, $name, $priceMinor, $available);
    }

    public function deleteModifier(int $id): void
    {
        $this->findModifier($id);
        $this->modifiers->deleteModifier($id);
    }

    public function findGroup(int $id): ModifierGroup
    {
        return $this->modifiers->findGroup($id) ?? throw new NotFoundException();
    }

    private function findModifier(int $id): Modifier
    {
        return $this->modifiers->findModifier($id) ?? throw new NotFoundException();
    }

    private function validateGroup(string $name, int $min, int $max, ?int $exceptId): void
    {
        if ($max < 1 || $max > self::MAX_SELECT || $min > $max) {
            throw ValidationException::withMessage('max_select', $this->translator->get('catalog.modifier_limits_invalid'), ['name' => $name, 'min_select' => $min, 'max_select' => $max]);
        }
        if ($this->modifiers->groupNameTaken($name, $exceptId)) {
            throw ValidationException::withMessage('name', $this->translator->get('catalog.modifier_group_taken'), ['name' => $name]);
        }
    }

    private function ensureUniqueModifier(int $groupId, string $name, ?int $exceptId): void
    {
        if ($this->modifiers->modifierNameTaken($groupId, $name, $exceptId)) {
            throw ValidationException::withMessage('name', $this->translator->get('catalog.modifier_taken'), ['name' => $name]);
        }
    }
}
