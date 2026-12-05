<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http;

use App\Core\Http\JsonResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Support\Money;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Auth\Services\Auth;
use App\Modules\Catalog\Repositories\CategoryRepository;
use App\Modules\Catalog\Repositories\MenuItemRepository;
use App\Modules\Catalog\Repositories\ModifierRepository;
use App\Modules\Orders\Domain\Order;
use App\Modules\Orders\Services\OrderService;
use App\Modules\Shifts\Services\ShiftService;
use App\Modules\Tables\Repositories\DiningTableRepository;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Terminals\Services\TerminalService;

final class PosController
{
    public function __construct(
        private OrderService $orders,
        private CategoryRepository $categories,
        private MenuItemRepository $menu,
        private DiningTableRepository $tables,
        private TenantContext $tenant,
        private Auth $auth,
        private Validator $validator,
        private View $view,
        private TerminalService $terminals,
        private ShiftService $shifts,
        private ModifierRepository $modifiers,
    ) {
    }

    public function index(Request $request): Response
    {
        $restaurant = $this->tenant->restaurant();
        $device = $this->terminals->current($request);
        $items = $this->menu->forPos();

        return new Response($this->view->render('pos/index', [
            'categories' => $this->categories->active(),
            'items' => $items,
            'itemGroups' => $this->modifiers->groupIdsForItems(array_map(static fn ($i): int => $i->id, $items)),
            'modifierGroups' => $this->modifiers->groups(),
            'tables' => $this->tables->all(true),
            'restaurant' => $restaurant,
            'device' => $device,
            'shift' => $this->shifts->currentFor($device),
        ]));
    }

    /** POST /pos/orders — JSON in, JSON out (see docs/04-flows.md §3). */
    public function store(Request $request): JsonResponse
    {
        $input = $this->validator->validate($request->all(), [
            'idempotency_key' => 'required|uuid',
            'type' => 'required|in:dine_in,takeaway',
            'dining_table_id' => 'nullable|integer',
            'payment_method' => 'required|in:cash,card',
            'paid' => 'nullable|money',
            'note' => 'nullable|string|max:255',
            'items' => 'required|array|between:1,100',
            'items.*.id' => 'required|integer|min:1',
            'items.*.qty' => 'required|integer|between:1,999',
            'items.*.note' => 'nullable|string|max:120',
            'items.*.modifiers' => 'nullable|array|max:30',
            'items.*.modifiers.*' => 'integer|min:1',
        ]);
        $input['paid_minor'] = isset($input['paid']) ? Money::parse((string) $input['paid']) : null;

        // A retry after the shift closed must still get its order back, not an error.
        $existing = $this->orders->alreadyPlaced($input['idempotency_key']);
        if ($existing !== null) {
            return new JsonResponse(self::present($existing), 200);
        }
        $input['shift_id'] = $this->shifts->forSale($this->terminals->current($request));

        $result = $this->orders->place($this->auth->userOrFail(), $input);

        return new JsonResponse(self::present($result['order']), $result['created'] ? 201 : 200);
    }

    /** @return array<string, mixed> */
    public static function present(Order $order): array
    {
        return [
            'id' => $order->id,
            'number' => $order->displayNumber(),
            'status' => $order->status->value,
            'total_minor' => $order->totalMinor,
            'paid_minor' => $order->paidMinor,
            'change_minor' => $order->changeMinor,
            'receipt_url' => url('/orders/' . $order->id . '/receipt'),
        ];
    }
}
