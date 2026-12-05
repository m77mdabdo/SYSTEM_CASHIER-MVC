<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http;

use App\Core\Config;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Session\Session;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Catalog\Repositories\CategoryRepository;
use App\Modules\Catalog\Repositories\StationRepository;
use App\Modules\Catalog\Services\CategoryService;

final class CategoryController
{
    private const RULES = [
        'name' => 'required|string|between:1,80',
        'sort_order' => 'nullable|integer|between:0,9999',
        'is_active' => 'boolean',
    ];

    public function __construct(
        private CategoryService $service,
        private CategoryRepository $categories,
        private StationRepository $stations,
        private Validator $validator,
        private View $view,
        private Session $session,
        private Translator $translator,
        private Config $config,
    ) {
    }

    public function index(): Response
    {
        return new Response($this->view->render('catalog/categories/index', ['categories' => $this->categories->all()]));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->service->create($this->validator->validate($request->all(), self::RULES));

        return $this->back('common.created');
    }

    public function edit(int $id): Response
    {
        return new Response($this->view->render('catalog/categories/edit', [
            'category' => $this->service->find($id),
            'stations' => $this->stations->all(),
        ]));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $data = $this->validator->validate($request->all(), self::RULES + ['station_id' => 'nullable|integer']);
        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        $data['station_id'] = isset($data['station_id']) && $data['station_id'] !== '' ? (int) $data['station_id'] : null;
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

        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . '/catalog/categories', 303);
    }
}
