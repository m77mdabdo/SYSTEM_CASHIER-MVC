<?php

declare(strict_types=1);

namespace App\Modules\Users\Domain;

enum Role: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Cashier = 'cashier';
    case Kitchen = 'kitchen';

    /** @return list<string> */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => Permission::all(),
            self::Manager => array_values(array_diff(Permission::all(), [Permission::SETTINGS_MANAGE, Permission::AUDIT_VIEW])),
            self::Cashier => [Permission::POS_USE, Permission::ORDERS_VIEW, Permission::KITCHEN_VIEW],
            self::Kitchen => [Permission::KITCHEN_VIEW, Permission::KITCHEN_UPDATE],
        };
    }

    public function can(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /** Where this role lands after login. */
    public function homePath(): string
    {
        return match ($this) {
            self::Owner, self::Manager => '/dashboard',
            self::Cashier => '/pos',
            self::Kitchen => '/kitchen',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $r): string => $r->value, self::cases());
    }
}
