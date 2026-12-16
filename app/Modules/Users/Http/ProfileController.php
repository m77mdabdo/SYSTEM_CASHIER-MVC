<?php

declare(strict_types=1);

namespace App\Modules\Users\Http;

use App\Core\Config;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Security\PasswordHasher;
use App\Core\Session\Session;
use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Auth\Services\Auth;
use App\Modules\Auth\Services\PinService;
use App\Modules\Users\Domain\DemoAccount;
use App\Modules\Users\Repositories\UserRepository;

/** The signed-in user's own name, language, theme and password. Open to every role. */
final class ProfileController
{
    public function __construct(
        private UserRepository $users,
        private Auth $auth,
        private PasswordHasher $hasher,
        private Validator $validator,
        private View $view,
        private Session $session,
        private Translator $translator,
        private Config $config,
        private PinService $pins,
        private DemoAccount $demo,
    ) {
    }

    public function show(): Response
    {
        $user = $this->auth->userOrFail();

        return new Response($this->view->render('profile/show', ['user' => $user, 'hasPin' => $this->users->hasPin($user->id)]));
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $this->auth->userOrFail();
        $input = $this->validator->validate($request->all(), [
            'name' => 'required|string|between:2,120',
            'locale' => 'required|in:ar,en',
            'theme' => 'required|in:system,light,dark',
        ]);

        $this->users->updateProfile($user->id, $input['name'], $input['locale'], $input['theme']);
        $this->session->put('locale', $input['locale']);
        $this->session->flash('flash.success', $this->translator->get('common.saved', [], $input['locale']));

        return $this->back();
    }

    public function password(Request $request): RedirectResponse
    {
        $user = $this->auth->userOrFail();
        $this->demo->guard($user->email, 'current_password');
        $this->validator->validate($request->all(), [
            'current_password' => 'required|string',
            'password' => 'required|string|between:8,200|confirmed',
        ]);

        $this->verifyPassword($user->id, (string) $request->input('current_password'), 'current_password');

        $this->users->setPassword($user->id, $this->hasher->hash((string) $request->input('password')));
        $this->session->regenerate();
        // Other devices signed in as this user are signed out; this one stays.
        $this->session->put(\App\Modules\Auth\Services\AuthService::EPOCH_KEY, $this->users->authEpoch($user->id));
        $this->session->flash('flash.success', $this->translator->get('profile.password_changed'));

        return $this->back();
    }

    /** Setting a PIN asks for the password: a PIN opens every paired terminal. */
    public function pin(Request $request): RedirectResponse
    {
        $user = $this->auth->userOrFail();
        $this->demo->guard($user->email, 'pin_password');
        $this->validator->validate($request->all(), [
            'pin_password' => 'required|string',
            'pin' => 'required|string|confirmed',
        ]);
        $this->verifyPassword($user->id, (string) $request->input('pin_password'), 'pin_password');

        $this->pins->set($user, (string) $request->input('pin'));
        $this->session->flash('flash.success', $this->translator->get('profile.pin_saved'));

        return $this->back();
    }

    public function removePin(): RedirectResponse
    {
        $this->demo->guard($this->auth->userOrFail()->email);
        $this->pins->remove($this->auth->userOrFail());
        $this->session->flash('flash.success', $this->translator->get('profile.pin_removed'));

        return $this->back();
    }

    private function verifyPassword(int $userId, string $password, string $field): void
    {
        if (! $this->hasher->verify($password, $this->users->passwordHash($userId))) {
            throw ValidationException::withMessage($field, $this->translator->get('profile.wrong_password'));
        }
    }

    private function back(): RedirectResponse
    {
        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . '/profile', 303);
    }
}
