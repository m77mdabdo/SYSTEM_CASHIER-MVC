<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http;

use App\Core\Config;
use App\Core\Http\JsonResponse;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Session\Session;
use App\Core\Support\Money;
use App\Core\Support\Paginator;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Catalog\Repositories\CategoryRepository;
use App\Modules\Catalog\Repositories\ModifierRepository;
use App\Modules\Catalog\Repositories\MenuItemRepository;
use App\Modules\Catalog\Services\MenuItemService;

final class MenuItemController
{
    /** 99,999.99 — far above any menu price, far below INT UNSIGNED. */
    private const MAX_PRICE_MINOR = 9_999_999;

    public function __construct(
        private MenuItemService $service,
        private MenuItemRepository $items,
        private CategoryRepository $categories,
        private ModifierRepository $modifiers,
        private Validator $validator,
        private View $view,
        private Session $session,
        private Translator $translator,
        private Config $config,
    ) {
    }

    public function index(Request $request): Response
    {
        $categoryId = filter_var($request->query('category'), FILTER_VALIDATE_INT) ?: null;
        $search = trim((string) $request->query('q', ''));

        return new Response($this->view->render('catalog/items/index', [
            'page' => $this->items->paginate($categoryId, $search, Paginator::pageFrom($request->query('page'))),
            'categories' => $this->categories->all(),
            'categoryId' => $categoryId,
            'search' => $search,
        ]));
    }

    public function create(): Response
    {
        return new Response($this->view->render('catalog/items/form', [
            'item' => null,
            'categories' => $this->categories->all(),
            'groups' => $this->modifiers->groups(),
            'selectedGroups' => [],
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->service->create($this->validated($request));

        return $this->toIndex('common.created');
    }

    public function edit(int $id): Response
    {
        return new Response($this->view->render('catalog/items/form', [
            'item' => $this->service->find($id),
            'categories' => $this->categories->all(),
            'groups' => $this->modifiers->groups(),
            'selectedGroups' => $this->modifiers->groupIdsForItems([$id])[$id] ?? [],
        ]));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $data = $this->validated($request);
        $data['is_available'] = (bool) ($data['is_available'] ?? false);
        $this->service->update($id, $data);

        return $this->toIndex('common.saved');
    }

    /** Quick "sold out" switch from the list (JSON for the inline toggle, redirect otherwise). */
    public function toggle(Request $request, int $id): Response
    {
        $available = $this->service->toggleAvailability($id);

        return $request->wantsJson()
            ? new JsonResponse(['is_available' => $available])
            : $this->toIndex('common.saved');
    }

    public function destroy(int $id): RedirectResponse
    {
        $this->service->delete($id);

        return $this->toIndex('common.deleted');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $this->validator->validate($request->all(), [
            'category_id' => 'required|integer',
            'name' => 'required|string|between:1,120',
            'sku' => 'nullable|string|regex:/^[A-Za-z0-9_-]{1,32}$/',
            'description' => 'nullable|string|max:255',
            'price' => ['required', 'money', static fn ($v): ?string => Money::parse((string) $v) <= self::MAX_PRICE_MINOR ? null : 'catalog.price_range'],
            'is_available' => 'boolean',
            'sort_order' => 'nullable|integer|between:0,9999',
            'modifier_groups' => 'nullable|array|max:20',
            'modifier_groups.*' => 'integer',
        ]);
        $data['price_minor'] = Money::parse((string) $data['price']);
        $data['modifier_groups'] = array_values(array_unique(array_map('intval', (array) ($data['modifier_groups'] ?? []))));
        unset($data['price']);

        return $data;
    }

    private function toIndex(string $message): RedirectResponse
    {
        $this->session->flash('flash.success', $this->translator->get($message));

        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . '/catalog/items', 303);
    }
}
