<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http;

use App\Core\Config;
use App\Core\Exceptions\NotFoundException;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Session\Session;
use App\Core\Support\Money;
use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Auth\Services\Auth;
use App\Modules\Catalog\Repositories\MenuItemRepository;
use App\Modules\Catalog\Repositories\ModifierRepository;
use App\Modules\Inventory\Domain\Ingredient;
use App\Modules\Inventory\Domain\Quantity;
use App\Modules\Inventory\Repositories\IngredientRepository;
use App\Modules\Inventory\Services\StockService;

final class InventoryController
{
    private const MAX_COST_MINOR = 100_000_000;

    public function __construct(
        private IngredientRepository $ingredients,
        private MenuItemRepository $items,
        private ModifierRepository $modifiers,
        private StockService $stock,
        private AuditLogger $audit,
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
        $all = $this->ingredients->all();

        return new Response($this->view->render('inventory/index', [
            'ingredients' => $all,
            'value' => array_sum(array_map(static fn (Ingredient $i): int => $i->valueMinor(), $all)),
            'lowCount' => count(array_filter($all, static fn (Ingredient $i): bool => $i->isActive && $i->isLow())),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), $this->rules(true));
        $name = trim($input['name']);
        $this->ensureUnique($name, null);
        $id = $this->ingredients->create([
            'name' => $name,
            'unit' => $input['unit'],
            'low_milli' => Quantity::parse($input['low'] ?? '0') ?? 0,
            'cost_minor' => Money::parse((string) ($input['cost'] ?? '0')),
        ]);
        $this->audit->log('ingredient.created', 'ingredient', $id, ['name' => $name, 'unit' => $input['unit']]);

        return $this->redirect('/inventory/' . $id, 'common.created');
    }

    public function show(int $id): Response
    {
        $ingredient = $this->ingredients->find($id) ?? throw new NotFoundException();

        return new Response($this->view->render('inventory/show', [
            'ingredient' => $ingredient,
            'movements' => $this->ingredients->movements($id),
        ]));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $ingredient = $this->ingredients->find($id) ?? throw new NotFoundException();
        $input = $this->validator->validate($request->all(), $this->rules(false));
        $name = trim($input['name']);
        $this->ensureUnique($name, $id);
        $this->ingredients->update($id, [
            'name' => $name,
            'low_milli' => Quantity::parse($input['low'] ?? '0') ?? 0,
            'cost_minor' => Money::parse((string) ($input['cost'] ?? '0')),
            'is_active' => (bool) ($input['is_active'] ?? false),
        ]);
        $this->audit->log('ingredient.updated', 'ingredient', $id, ['name' => $name, 'was' => $ingredient->name]);

        return $this->redirect('/inventory/' . $id, 'common.saved');
    }

    public function destroy(int $id): RedirectResponse
    {
        $ingredient = $this->ingredients->find($id) ?? throw new NotFoundException();
        if ($this->ingredients->hasMovements($id)) {
            // Keep the history: hide it instead.
            $this->ingredients->update($id, ['name' => $ingredient->name, 'low_milli' => $ingredient->lowMilli, 'cost_minor' => $ingredient->costMinor, 'is_active' => false]);
            $this->audit->log('ingredient.deactivated', 'ingredient', $id, ['name' => $ingredient->name]);

            return $this->redirect('/inventory', 'inventory.deactivated');
        }
        $this->ingredients->delete($id);
        $this->audit->log('ingredient.deleted', 'ingredient', $id, ['name' => $ingredient->name]);

        return $this->redirect('/inventory', 'common.deleted');
    }

    /** Delivery, waste or count. */
    public function move(Request $request, int $id): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), [
            'type' => 'required|in:' . implode(',', StockService::MANUAL_TYPES),
            'quantity' => ['required', static fn ($v): ?string => Quantity::parse($v) === null ? 'inventory.invalid_quantity' : null],
            'note' => 'nullable|string|max:160',
        ]);
        $this->stock->record($id, $input['type'], (int) Quantity::parse($input['quantity']), $input['note'] ?? null, $this->auth->userOrFail()->id);

        return $this->redirect('/inventory/' . $id, 'inventory.moved_' . $input['type']);
    }

    public function recipe(int $id): Response
    {
        $item = $this->items->find($id) ?? throw new NotFoundException();

        return $this->recipePage($item->name, '/inventory/recipes/' . $item->id, $this->ingredients->recipe($item->id), false, ['/catalog/items', 'nav.items']);
    }

    public function saveRecipeLine(Request $request, int $id): RedirectResponse
    {
        $item = $this->items->find($id) ?? throw new NotFoundException();
        [$ingredient, $qty] = $this->recipeInput($request, false);
        $this->ingredients->setRecipeLine($item->id, $ingredient->id, $qty);
        $this->audit->log('recipe.updated', 'menu_item', $item->id, ['ingredient' => $ingredient->name, 'quantity' => Quantity::format($qty) . ' ' . $ingredient->unit]);

        return $this->redirect('/inventory/recipes/' . $item->id, 'common.saved');
    }

    public function removeRecipeLine(int $id, int $ingredientId): RedirectResponse
    {
        $item = $this->items->find($id) ?? throw new NotFoundException();
        $this->ingredients->removeRecipeLine($item->id, $ingredientId);
        $this->audit->log('recipe.updated', 'menu_item', $item->id, ['removed' => $ingredientId]);

        return $this->redirect('/inventory/recipes/' . $item->id, 'common.deleted');
    }

    /** A modifier option's effect on stock: extra cheese +20 g, no onions -15 g. */
    public function modifierRecipe(int $id): Response
    {
        $modifier = $this->modifiers->findModifier($id) ?? throw new NotFoundException();

        return $this->recipePage($modifier->name, '/inventory/modifiers/' . $modifier->id, $this->ingredients->modifierRecipe($modifier->id), true, ['/catalog/modifiers', 'nav.modifiers']);
    }

    public function saveModifierRecipeLine(Request $request, int $id): RedirectResponse
    {
        $modifier = $this->modifiers->findModifier($id) ?? throw new NotFoundException();
        [$ingredient, $qty] = $this->recipeInput($request, true);
        $this->ingredients->setModifierRecipeLine($modifier->id, $ingredient->id, $qty);
        $this->audit->log('recipe.updated', 'modifier', $modifier->id, ['ingredient' => $ingredient->name, 'quantity' => Quantity::format($qty) . ' ' . $ingredient->unit]);

        return $this->redirect('/inventory/modifiers/' . $modifier->id, 'common.saved');
    }

    public function removeModifierRecipeLine(int $id, int $ingredientId): RedirectResponse
    {
        $modifier = $this->modifiers->findModifier($id) ?? throw new NotFoundException();
        $this->ingredients->removeModifierRecipeLine($modifier->id, $ingredientId);
        $this->audit->log('recipe.updated', 'modifier', $modifier->id, ['removed' => $ingredientId]);

        return $this->redirect('/inventory/modifiers/' . $modifier->id, 'common.deleted');
    }

    /**
     * @param list<array{ingredient_id: int, name: string, unit: string, qty_milli: int}> $lines
     * @param array{0: string, 1: string} $back
     */
    private function recipePage(string $name, string $base, array $lines, bool $forModifier, array $back): Response
    {
        return new Response($this->view->render('inventory/recipe', [
            'name' => $name,
            'base' => $base,
            'lines' => $lines,
            'ingredients' => $this->ingredients->all(true),
            'forModifier' => $forModifier,
            'back' => $back,
        ]));
    }

    /** @return array{0: Ingredient, 1: int} */
    private function recipeInput(Request $request, bool $allowNegative): array
    {
        $input = $this->validator->validate($request->all(), [
            'ingredient_id' => 'required|integer',
            'quantity' => ['required', static fn ($v): ?string => (Quantity::parse($v, $allowNegative) ?? 0) !== 0 ? null : 'inventory.invalid_quantity'],
        ]);
        $ingredient = $this->ingredients->find((int) $input['ingredient_id'])
            ?? throw ValidationException::withMessage('ingredient_id', $this->translator->get('inventory.unknown_ingredient'));

        return [$ingredient, (int) Quantity::parse($input['quantity'], $allowNegative)];
    }

    /** @return array<string, string|list<string|\Closure>> */
    private function rules(bool $creating): array
    {
        $quantity = static fn ($v): ?string => $v === null || $v === '' || Quantity::parse($v) !== null ? null : 'inventory.invalid_quantity';
        $cost = static fn ($v): ?string => $v === null || $v === '' || Money::parse((string) $v) <= self::MAX_COST_MINOR ? null : 'inventory.invalid_cost';

        return [
            'name' => 'required|string|between:1,120',
            'low' => ['nullable', $quantity],
            'cost' => ['nullable', 'money', $cost],
        ] + ($creating ? ['unit' => 'required|in:' . implode(',', Ingredient::UNITS)] : ['is_active' => 'nullable|boolean']);
    }

    private function ensureUnique(string $name, ?int $exceptId): void
    {
        if ($this->ingredients->nameTaken($name, $exceptId)) {
            throw ValidationException::withMessage('name', $this->translator->get('inventory.name_taken'), ['name' => $name]);
        }
    }

    private function redirect(string $path, string $message): RedirectResponse
    {
        $this->session->flash('flash.success', $this->translator->get($message));

        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . $path, 303);
    }
}
