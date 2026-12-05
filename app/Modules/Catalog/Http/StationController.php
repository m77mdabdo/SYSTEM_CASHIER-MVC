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
use App\Modules\Catalog\Repositories\StationRepository;
use App\Modules\Catalog\Services\StationService;

final class StationController
{
    private const RULES = ['name' => 'required|string|between:1,60', 'sort_order' => 'nullable|integer|between:0,999'];

    public function __construct(
        private StationService $service,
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
        return new Response($this->view->render('catalog/stations/index', ['stations' => $this->stations->all()]));
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), self::RULES);
        $this->service->create($input['name'], (int) ($input['sort_order'] ?? 0));

        return $this->back('common.created');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), self::RULES);
        $this->service->update($id, $input['name'], (int) ($input['sort_order'] ?? 0));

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

        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . '/catalog/stations', 303);
    }
}
