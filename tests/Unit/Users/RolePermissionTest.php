<?php

declare(strict_types=1);

namespace Tests\Unit\Users;

use App\Modules\Users\Domain\Permission;
use App\Modules\Users\Domain\Role;
use PHPUnit\Framework\TestCase;

/** Locks the permission matrix documented in docs/06-security.md. */
final class RolePermissionTest extends TestCase
{
    public function test_matrix_matches_the_security_document(): void
    {
        $matrix = [
            //                                 owner manager cashier kitchen
            Permission::DASHBOARD_VIEW => [true, true, false, false],
            Permission::POS_USE => [true, true, true, false],
            Permission::ORDERS_VIEW => [true, true, true, false],
            Permission::ORDERS_CANCEL => [true, true, false, false],
            Permission::ORDERS_DISCOUNT => [true, true, false, false],
            Permission::KITCHEN_VIEW => [true, true, true, true],
            Permission::KITCHEN_UPDATE => [true, true, false, true],
            Permission::CATALOG_MANAGE => [true, true, false, false],
            Permission::INVENTORY_MANAGE => [true, true, false, false],
            Permission::CUSTOMERS_MANAGE => [true, true, false, false],
            Permission::TABLES_MANAGE => [true, true, false, false],
            Permission::USERS_MANAGE => [true, true, false, false],
            Permission::REPORTS_VIEW => [true, true, false, false],
            Permission::DEVICES_MANAGE => [true, true, false, false],
            Permission::SETTINGS_MANAGE => [true, false, false, false],
            Permission::AUDIT_VIEW => [true, false, false, false],
        ];

        $this->assertEqualsCanonicalizing(array_keys($matrix), Permission::all(), 'Every permission must be in the matrix.');

        foreach ($matrix as $permission => $expected) {
            foreach ([Role::Owner, Role::Manager, Role::Cashier, Role::Kitchen] as $i => $role) {
                $this->assertSame($expected[$i], $role->can($permission), "{$role->value} → {$permission}");
            }
        }
    }

    public function test_each_role_lands_on_a_page_it_may_open(): void
    {
        $this->assertSame('/dashboard', Role::Owner->homePath());
        $this->assertSame('/pos', Role::Cashier->homePath());
        $this->assertSame('/kitchen', Role::Kitchen->homePath());
        $this->assertTrue(Role::Cashier->can(Permission::POS_USE));
        $this->assertTrue(Role::Kitchen->can(Permission::KITCHEN_VIEW));
    }
}
