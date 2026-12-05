<?php

declare(strict_types=1);

namespace App\Modules\Tables\Http;

use App\Core\Config;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Session\Session;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Tables\Repositories\DiningTableRepository;
use App\Modules\Tables\Services\DiningTableService;

final class DiningTableController
{
    private const RULES = [
        'name' => 'required|string|between:1,40',
        'seats' => 'required|integer|between:1,50',
        'is_active' => 'boolean',
        'sort_order' => 'nullable|integer|between:0,9999',
    ];

    public function __construct(
        private DiningTableService $service,
        private DiningTableRepository $tables,
        private Validator $validator,
        private View $view,
        private Session $session,
        private Translator $translator,
        private Config $config,
    ) {
    }

    public function index(): Response
    {
        return new Response($this->view->render('tables/index', ['tables' => $this->tables->all()]));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->service->create($this->validator->validate($request->all(), self::RULES));

        return $this->back('common.created');
    }

    public function edit(int $id): Response
    {
        return new Response($this->view->render('tables/edit', ['table' => $this->service->find($id)]));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $data = $this->validator->validate($request->all(), self::RULES);
        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        $this->service->update($id, $data);

        return $this->back('common.saved');
    }

    public function destroy(int $id): RedirectResponse
    {
        $this->service->delete($id);

        return $this->back('common.deleted');
    }

    private function back(string $message): RedirectResponse
    {
        $this->session->flash('flash.success', $this->translator->get($message));

        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . '/tables', 303);
    }
}
