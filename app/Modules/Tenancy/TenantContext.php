<?php

declare(strict_types=1);

namespace App\Modules\Tenancy;

use App\Modules\Tenancy\Domain\Restaurant;
use LogicException;

/**
 * The restaurant of the authenticated user for this request.
 *
 * Repositories read the tenant id ONLY from here — never from request input —
 * which is what keeps one restaurant's data invisible to another.
 */
final class TenantContext
{
    private ?Restaurant $restaurant = null;

    public function set(Restaurant $restaurant): void
    {
        $this->restaurant = $restaurant;
    }

    public function clear(): void
    {
        $this->restaurant = null;
    }

    public function hasRestaurant(): bool
    {
        return $this->restaurant !== null;
    }

    public function restaurant(): Restaurant
    {
        return $this->restaurant ?? throw new LogicException('No tenant resolved for this request.');
    }

    public function id(): int
    {
        return $this->restaurant()->id;
    }
}
