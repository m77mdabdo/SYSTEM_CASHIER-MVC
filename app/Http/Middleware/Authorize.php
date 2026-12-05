<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Exceptions\ForbiddenException;
use App\Core\Http\MiddlewareInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Modules\Auth\Services\Auth;
use Closure;

/** Route middleware "can:permission" — requires Authenticate to run first. */
final class Authorize implements MiddlewareInterface
{
    public function __construct(private Auth $auth)
    {
    }

    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        $user = $this->auth->user();
        foreach ($parameters as $permission) {
            if ($user === null || ! $user->can($permission)) {
                throw new ForbiddenException();
            }
        }

        return $next($request);
    }
}
