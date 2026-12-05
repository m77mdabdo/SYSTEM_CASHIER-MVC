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
    ) {
    }

    public function show(): Response
    {
        return new Response($this->view->render('profile/show', ['user' => $this->auth->userOrFail()]));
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
        $this->validator->validate($request->all(), [
            'current_password' => 'required|string',
            'password' => 'required|string|between:8,200|confirmed',
        ]);

        if (! $this->hasher->verify((string) $request->input('current_password'), $this->users->passwordHash($user->id))) {
            throw ValidationException::withMessage('current_password', $this->translator->get('profile.wrong_password'));
        }

        $this->users->setPassword($user->id, $this->hasher->hash((string) $request->input('password')));
        $this->session->regenerate();
        $this->session->flash('flash.success', $this->translator->get('profile.password_changed'));

        return $this->back();
    }

    private function back(): RedirectResponse
    {
        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . '/profile', 303);
    }
}
