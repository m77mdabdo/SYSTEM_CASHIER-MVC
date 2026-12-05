<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Exceptions\TokenMismatchException;
use App\Core\Http\MiddlewareInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\Csrf;
use Closure;

final class VerifyCsrfToken implements MiddlewareInterface
{
    public function __construct(private Csrf $csrf)
    {
    }

    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        if (! $request->isReadOnly() && ! $this->csrf->isValid($request)) {
            throw new TokenMismatchException();
        }

        return $next($request);
    }
}
