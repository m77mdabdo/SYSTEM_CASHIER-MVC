<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http;

use App\Core\Config;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\TooManyRequestsException;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\RateLimiter;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Auth\Services\AuthService;
use App\Modules\Tenancy\Services\OnboardingService;

final class OnboardingController
{
    private const MAX_SIGNUPS_PER_HOUR = 3;

    public function __construct(
        private OnboardingService $onboarding,
        private AuthService $auth,
        private RateLimiter $limiter,
        private Validator $validator,
        private View $view,
        private Config $config,
    ) {
    }

    public function show(): Response
    {
        $this->ensureOpen();

        return new Response($this->view->render('auth/register'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureOpen();
        $key = 'signup|' . $request->ip();
        if ($this->limiter->tooManyAttempts($key, self::MAX_SIGNUPS_PER_HOUR)) {
            throw new TooManyRequestsException($this->limiter->availableIn($key));
        }

        $input = $this->validator->validate($request->all(), [
            'restaurant_name' => 'required|string|between:2,120',
            'name' => 'required|string|between:2,120',
            'email' => 'required|email',
            'password' => 'required|string|between:8,200|confirmed',
            'locale' => 'required|in:ar,en',
        ]);
        // Passwords are used exactly as typed (the validator trims strings).
        $input['password'] = (string) $request->input('password');

        $owner = $this->onboarding->register($input);
        $this->limiter->hit($key, 3600);
        $this->auth->login($owner);

        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . $owner->role->homePath(), 303);
    }

    /** A private deployment (REGISTRATION_ENABLED=false) has no sign-up page at all. */
    private function ensureOpen(): void
    {
        if (! $this->config->get('app.registration', true)) {
            throw new NotFoundException();
        }
    }
}
