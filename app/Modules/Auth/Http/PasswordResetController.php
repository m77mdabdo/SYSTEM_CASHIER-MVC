<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http;

use App\Core\Config;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Session\Session;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Auth\Services\PasswordResetService;

final class PasswordResetController
{
    public function __construct(
        private PasswordResetService $resets,
        private Validator $validator,
        private View $view,
        private Session $session,
        private Translator $translator,
        private Config $config,
    ) {
    }

    public function create(): Response
    {
        return new Response($this->view->render('auth/forgot'));
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), ['email' => 'required|email']);
        $this->resets->request($input['email'], $request->ip());
        $this->session->flash('flash.success', $this->translator->get('auth.reset_sent'));

        return new RedirectResponse($this->baseUrl() . '/forgot-password', 303);
    }

    public function edit(string $token): Response
    {
        $valid = $this->resets->userFor($token) !== null;

        return new Response($this->view->render('auth/reset', ['token' => $token, 'valid' => $valid]), $valid ? 200 : 410, [
            // The token is in the URL: keep it out of Referer headers.
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function update(Request $request, string $token): RedirectResponse
    {
        $this->validator->validate($request->all(), ['password' => 'required|string|between:8,200|confirmed']);

        if (! $this->resets->reset($token, (string) $request->input('password'))) {
            $this->session->flash('flash.error', $this->translator->get('auth.reset_invalid'));

            return new RedirectResponse($this->baseUrl() . '/forgot-password', 303);
        }
        $this->session->regenerate();
        $this->session->flash('flash.success', $this->translator->get('auth.reset_done'));

        return new RedirectResponse($this->baseUrl() . '/login', 303);
    }

    private function baseUrl(): string
    {
        return rtrim((string) $this->config->get('app.url'), '/');
    }
}
