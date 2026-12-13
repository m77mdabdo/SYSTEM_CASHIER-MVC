<?php

declare(strict_types=1);

namespace App\Modules\Users\Domain;

/** Every permission in the system. The role matrix lives in Role::permissions(). */
final class Permission
{
    public const DASHBOARD_VIEW = 'dashboard.view';
    public const POS_USE = 'pos.use';
    public const ORDERS_VIEW = 'orders.view';
    public const ORDERS_CANCEL = 'orders.cancel';
    public const ORDERS_DISCOUNT = 'orders.discount';
    public const KITCHEN_VIEW = 'kitchen.view';
    public const KITCHEN_UPDATE = 'kitchen.update';
    public const CATALOG_MANAGE = 'catalog.manage';
    public const INVENTORY_MANAGE = 'inventory.manage';
    public const CUSTOMERS_MANAGE = 'customers.manage';
    public const TABLES_MANAGE = 'tables.manage';
    public const USERS_MANAGE = 'users.manage';
    public const REPORTS_VIEW = 'reports.view';
    public const DEVICES_MANAGE = 'devices.manage';
    public const SETTINGS_MANAGE = 'settings.manage';
    public const AUDIT_VIEW = 'audit.view';

    /** @return list<string> */
    public static function all(): array
    {
        return array_values((new \ReflectionClass(self::class))->getConstants());
    }
}
