<?php

declare(strict_types=1);

namespace App\Core\Support;

use DateTimeImmutable;

interface Clock
{
    /** Current instant in UTC. */
    public function now(): DateTimeImmutable;
}
