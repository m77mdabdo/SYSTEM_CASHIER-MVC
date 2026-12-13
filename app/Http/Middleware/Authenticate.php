<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Config;
use App\Core\Http\JsonResponse;
use App\Core\Http\MiddlewareInterface;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Logging\Logger;
use App\Core\Session\Session;
use App\Modules\Auth\Services\Auth;
use App\Modules\Auth\Services\AuthService;
use App\Modules\Tenancy\Repositories\RestaurantRepository;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Users\Repositories\UserRepository;
use Closure;

/**
 * Resolves the signed-in user and their restaurant (the tenant) for the
 * request. Deactivated users or restaurants are signed out immediately.
 */
final class Authenticate implements MiddlewareInterface
{
    public function __construct(
        private AuthService $authService,
        private Auth $auth,
        private UserRepository $users,
        private RestaurantRepository $restaurants,
        private TenantContext $tenant,
        private Session $session,
        private Translator $translator,
        private Logger $logger,
        private Config $config,
    ) {
    }

    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        $id = $this->authService->currentUserId();
        $user = $id !== null ? $this->users->findForSession($id) : null;
        $restaurant = $user !== null ? $this->restaurants->find($user->restaurantId) : null;

        $stale = $user !== null && (int) $this->session->get(AuthService::EPOCH_KEY, 0) !== $user->authEpoch;
        if ($user === null || $stale || ! $user->isActive || $restaurant === null || ! $restaurant->isActive) {
            if ($id !== null) {
                $this->authService->logout();
            }

            return $request->wantsJson()
                ? new JsonResponse(['message' => $this->translator->get('auth.unauthenticated')], 401)
                : new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . '/login', 302);
        }

        $this->auth->setUser($user);
        $this->tenant->set($restaurant);
        if (! $this->session->has('locale')) {
            $this->translator->setLocale($user->locale ?? $restaurant->locale);
        }
        $this->logger->withContext('restaurant_id', $restaurant->id);
        $this->logger->withContext('user_id', $user->id);

        return $next($request);
    }
}
