<?php

declare(strict_types=1);

namespace App\Modules\Users\Http;

use App\Core\Config;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Session\Session;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Auth\Services\Auth;
use App\Modules\Users\Domain\Role;
use App\Modules\Users\Policies\UserPolicy;
use App\Modules\Users\Repositories\UserRepository;
use App\Modules\Users\Services\UserService;

final class StaffController
{
    public function __construct(
        private UserService $service,
        private UserRepository $users,
        private UserPolicy $policy,
        private Auth $auth,
        private Validator $validator,
        private View $view,
        private Session $session,
        private Translator $translator,
        private Config $config,
    ) {
    }

    public function index(): Response
    {
        $actor = $this->auth->userOrFail();

        return new Response($this->view->render('staff/index', [
            'users' => $this->users->all(),
            'actor' => $actor,
            'policy' => $this->policy,
        ]));
    }

    public function create(): Response
    {
        return new Response($this->view->render('staff/form', [
            'user' => null,
            'roles' => $this->policy->assignableRoles($this->auth->userOrFail()),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validator->validate($request->all(), $this->rules(true));
        $data['password'] = (string) $request->input('password');
        $this->service->create($this->auth->userOrFail(), $data);
        $this->session->flash('flash.success', $this->translator->get('staff.created'));

        return $this->toIndex();
    }

    public function edit(int $id): Response
    {
        $actor = $this->auth->userOrFail();

        return new Response($this->view->render('staff/form', [
            'user' => $this->service->findManageable($actor, $id),
            'roles' => $this->policy->assignableRoles($actor),
        ]));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        // Authorize before validating so nothing is revealed about accounts you cannot manage.
        $this->service->findManageable($this->auth->userOrFail(), $id);
        $data = $this->validator->validate($request->all(), $this->rules(false));
        $data['password'] = (string) $request->input('password', '') ?: null;
        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        $this->service->update($this->auth->userOrFail(), $id, $data);
        $this->session->flash('flash.success', $this->translator->get('common.saved'));

        return $this->toIndex();
    }

    /** @return array<string, string> */
    private function rules(bool $creating): array
    {
        return [
            'name' => 'required|string|between:2,120',
            'email' => 'required|email',
            'role' => 'required|in:' . implode(',', Role::values()),
            'password' => ($creating ? 'required' : 'nullable') . '|string|between:8,200',
            'is_active' => 'boolean',
            'locale' => 'nullable|in:ar,en',
        ];
    }

    private function toIndex(): RedirectResponse
    {
        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . '/staff', 303);
    }
}
