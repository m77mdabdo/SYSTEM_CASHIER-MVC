<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Config;
use App\Core\Http\MiddlewareInterface;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Modules\Auth\Services\AuthService;
use App\Modules\Users\Repositories\UserRepository;
use Closure;

final class RedirectIfAuthenticated implements MiddlewareInterface
{
    public function __construct(private AuthService $authService, private UserRepository $users, private Config $config)
    {
    }

    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        $id = $this->authService->currentUserId();
        $user = $id !== null ? $this->users->findForSession($id) : null;

        if ($user !== null && $user->isActive) {
            return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . $user->role->homePath());
        }

        return $next($request);
    }
}
