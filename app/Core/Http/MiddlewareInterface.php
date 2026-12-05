<?php

declare(strict_types=1);

namespace App\Core\Http;

use Closure;

interface MiddlewareInterface
{
    /**
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next, string ...$parameters): Response;
}
