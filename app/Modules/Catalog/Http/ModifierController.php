<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http;

use App\Core\Config;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Session\Session;
use App\Core\Support\Money;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Catalog\Repositories\ModifierRepository;
use App\Modules\Catalog\Services\ModifierService;

/** Modifier groups ("Size", "Extras") and their options. */
final class ModifierController
{
    private const GROUP_RULES = [
        'name' => 'required|string|between:1,60',
        'min_select' => 'required|integer|between:0,20',
        'max_select' => 'required|integer|between:1,20',
    ];

    private const MODIFIER_RULES = [
        'name' => 'required|string|between:1,60',
        'price' => 'nullable|money',
        'is_available' => 'boolean',
    ];

    public function __construct(
        private ModifierService $service,
        private ModifierRepository $modifiers,
        private Validator $validator,
        private View $view,
        private Session $session,
        private Translator $translator,
        private Config $config,
    ) {
    }

    public function index(): Response
    {
        return new Response($this->view->render('catalog/modifiers/index', ['groups' => $this->modifiers->groups()]));
    }

    public function storeGroup(Request $request): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), self::GROUP_RULES);
        $this->service->createGroup($input['name'], (int) $input['min_select'], (int) $input['max_select']);

        return $this->back('common.created');
    }

    public function updateGroup(Request $request, int $id): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), self::GROUP_RULES);
        $this->service->updateGroup($id, $input['name'], (int) $input['min_select'], (int) $input['max_select']);

        return $this->back('common.saved');
    }

    public function destroyGroup(int $id): RedirectResponse
    {
        $this->service->deleteGroup($id);

        return $this->back('common.deleted');
    }

    public function storeModifier(Request $request, int $id): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), self::MODIFIER_RULES);
        $this->service->createModifier($id, $input['name'], self::price($input));

        return $this->back('common.created');
    }

    public function updateModifier(Request $request, int $id): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), self::MODIFIER_RULES);
        $this->service->updateModifier($id, $input['name'], self::price($input), (bool) ($input['is_available'] ?? false));

        return $this->back('common.saved');
    }

    public function destroyModifier(int $id): RedirectResponse
    {
        $this->service->deleteModifier($id);

        return $this->back('common.deleted');
    }

    /** @param array<string, mixed> $input */
    private static function price(array $input): int
    {
        return isset($input['price']) && $input['price'] !== '' ? Money::parse((string) $input['price']) : 0;
    }

    private function back(string $message): RedirectResponse
    {
        $this->session->flash('flash.success', $this->translator->get($message));

        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . '/catalog/modifiers', 303);
    }
}
