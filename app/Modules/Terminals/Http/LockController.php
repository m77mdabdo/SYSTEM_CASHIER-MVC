<?php

declare(strict_types=1);

namespace App\Modules\Terminals\Http;

use App\Core\Config;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Auth\Services\AuthService;
use App\Modules\Auth\Services\PinService;
use App\Modules\Tenancy\Repositories\RestaurantRepository;
use App\Modules\Terminals\Domain\Device;
use App\Modules\Terminals\Services\TerminalService;
use App\Modules\Users\Repositories\UserRepository;

/**
 * The lock screen of a paired device: pick your name, type your PIN.
 * Browsers that are not paired are sent to the normal sign-in page.
 */
final class LockController
{
    public function __construct(
        private TerminalService $terminals,
        private PinService $pins,
        private AuthService $auth,
        private UserRepository $users,
        private RestaurantRepository $restaurants,
        private Validator $validator,
        private View $view,
        private Translator $translator,
        private Config $config,
    ) {
    }

    public function show(Request $request): Response
    {
        $device = $this->terminals->current($request);
        if ($device === null) {
            return $this->redirect('/login');
        }
        $restaurant = $this->restaurants->find($device->restaurantId);
        if ($restaurant === null || ! $restaurant->isActive) {
            return $this->redirect('/login');
        }

        return new Response($this->view->render('auth/lock', [
            'device' => $device,
            'restaurant' => $restaurant,
            'staff' => $this->users->withPin($device->restaurantId),
            'selected' => (int) $request->query('user', 0),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $device = $this->terminals->current($request) ?? throw new ForbiddenException();
        $input = $this->validator->validate($request->all(), [
            'user_id' => 'required|integer',
            'pin' => 'required|string|max:6',
        ]);

        $user = $this->pins->attempt($device, (int) $input['user_id'], (string) $request->input('pin'));
        if ($user === null) {
            throw ValidationException::withMessage('pin', $this->translator->get('auth.pin_failed'), ['user_id' => $input['user_id']]);
        }

        $this->auth->login($user);

        return $this->redirect($user->role->homePath());
    }

    /** Sign the current user out but keep the device ready for the next one. */
    public function lock(Request $request): RedirectResponse
    {
        $paired = $this->terminals->current($request) instanceof Device;
        $this->auth->logout();

        return $this->redirect($paired ? '/lock' : '/login');
    }

    private function redirect(string $path): RedirectResponse
    {
        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . $path, 303);
    }
}
