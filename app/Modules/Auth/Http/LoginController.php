<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http;

use App\Core\Config;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Auth\Services\AuthService;

final class LoginController
{
    public function __construct(
        private AuthService $auth,
        private Validator $validator,
        private View $view,
        private Translator $translator,
        private Config $config,
    ) {
    }

    public function show(): Response
    {
        return new Response($this->view->render('auth/login'));
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string|max:200',
        ]);

        $user = $this->auth->attempt($input['email'], (string) $request->input('password'), $request->ip());
        if ($user === null) {
            throw ValidationException::withMessage('email', $this->translator->get('auth.failed'), ['email' => $input['email']]);
        }

        $this->auth->login($user);

        return new RedirectResponse($this->baseUrl() . $user->role->homePath(), 303);
    }

    public function destroy(): RedirectResponse
    {
        $this->auth->logout();

        return new RedirectResponse($this->baseUrl() . '/login', 303);
    }

    /** "/" sends signed-in users to their role's home, guests to the login page. */
    public function home(): RedirectResponse
    {
        return new RedirectResponse($this->baseUrl() . '/login');
    }

    private function baseUrl(): string
    {
        return rtrim((string) $this->config->get('app.url'), '/');
    }
}
