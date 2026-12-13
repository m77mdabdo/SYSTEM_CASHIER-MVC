<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http;

use App\Core\Http\JsonResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Support\Clock;
use App\Core\Support\Money;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Audit\Services\AuditLogger;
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
        private Clock $clock,
        private AuditLogger $audit,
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

    /**
     * POST /pos/orders — JSON in, JSON out (see docs/04-flows.md §3).
     * Send "payments" to pay now, or nothing to open a ticket paid later.
     * The older single-tender form ("payment_method" + "paid") still works.
     */
    public function store(Request $request): JsonResponse
    {
        $input = $this->validator->validate($request->all(), self::ITEM_RULES + self::PAYMENT_RULES + [
            'idempotency_key' => 'required|uuid',
            'type' => 'required|in:dine_in,takeaway',
            'dining_table_id' => 'nullable|integer',
            'payment_method' => 'nullable|in:cash,card',
            'paid' => 'nullable|money',
            'note' => 'nullable|string|max:255',
            'customer_name' => 'nullable|string|max:80',
            'customer_phone' => 'nullable|string|max:20',
            'sold_at' => ['nullable', 'string', fn ($v): ?string => $v === null || $v === '' || $this->validSaleTime((string) $v) ? null : 'orders.sold_at_invalid'],
            'discount' => 'nullable|array',
            'discount.type' => 'nullable|in:amount,percent',
            'discount.value' => 'nullable|money',
            'discount.reason' => 'nullable|string|max:160',
            'discount.approval' => 'nullable|array',
            'discount.approval.user_id' => 'nullable|integer',
            'discount.approval.pin' => 'nullable|string|max:6',
            'guests' => 'nullable|integer|between:1,99',
        ]);
        $input['payments'] = self::tenders($input);
        if (! empty($input['discount']['type'])) {
            // "12.5" means SAR for an amount and percent for a percentage (→ basis points), as on tickets.
            $input['discount']['value'] = Money::parse((string) ($input['discount']['value'] ?? '0'));
        } else {
            unset($input['discount']);
        }
        if (empty($input['sold_at']) || $input['payments'] === null) {
            unset($input['sold_at']);
        } else {
            $input['sold_at'] = (new \DateTimeImmutable((string) $input['sold_at']))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }

        // A retry after the shift closed must still get its order back, not an error.
        $existing = $this->orders->alreadyPlaced($input['idempotency_key']);
        if ($existing !== null) {
            return new JsonResponse(self::present($existing), 200);
        }
        $input['shift_id'] = $this->shifts->forSale($this->terminals->current($request));

        $result = $this->orders->place($this->auth->userOrFail(), $input);

        return new JsonResponse(self::present($result['order']), $result['created'] ? 201 : 200);
    }

    /** POST /pos/drawer : the cashier opened the drawer without a sale; it is logged, like on any till. */
    public function drawer(Request $request): JsonResponse
    {
        $input = $this->validator->validate($request->all(), ['reason' => 'nullable|string|max:120']);
        $shift = $this->shifts->currentFor($this->terminals->current($request));
        $this->audit->log('drawer.opened', 'shift', $shift?->id, ['reason' => $input['reason'] ?? null]);

        return new JsonResponse(['ok' => true]);
    }

    /** An offline sale's own time: an ISO 8601 instant in the last 48 hours (5 minutes of clock skew allowed). */
    private function validSaleTime(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,3})?(Z|[+-]\d{2}:\d{2})$/', $value) !== 1) {
            return false;
        }
        try {
            $at = new \DateTimeImmutable($value);
        } catch (\Exception) {
            return false;
        }
        $now = $this->clock->now()->getTimestamp();

        return $at->getTimestamp() >= $now - 48 * 3600 && $at->getTimestamp() <= $now + 300;
    }

    public const ITEM_RULES = [
        'items' => 'required|array|between:1,100',
        'items.*.id' => 'required|integer|min:1',
        'items.*.qty' => 'required|integer|between:1,999',
        'items.*.note' => 'nullable|string|max:120',
        'items.*.modifiers' => 'nullable|array|max:30',
        'items.*.modifiers.*' => 'integer|min:1',
    ];

    public const PAYMENT_RULES = [
        'payments' => 'nullable|array|max:6',
        'payments.*.method' => 'required|in:cash,card',
        'payments.*.amount' => 'nullable|money',
    ];

    /**
     * @param array<string, mixed> $input
     * @return list<array{method: string, amount_minor: ?int}>|null null = not paying now
     */
    public static function tenders(array $input): ?array
    {
        if (! empty($input['payment_method'])) {
            $cash = $input['payment_method'] === 'cash' && isset($input['paid']) ? Money::parse((string) $input['paid']) : null;

            return [['method' => (string) $input['payment_method'], 'amount_minor' => $cash]];
        }
        if (! isset($input['payments']) || ! is_array($input['payments']) || $input['payments'] === []) {
            return null;
        }

        return array_values(array_map(static fn (array $p): array => [
            'method' => (string) $p['method'],
            'amount_minor' => isset($p['amount']) && $p['amount'] !== '' ? Money::parse((string) $p['amount']) : null,
        ], $input['payments']));
    }

    /** @return array<string, mixed> the whole ticket, as the POS shows it */
    public static function present(Order $order): array
    {
        return [
            'id' => $order->id,
            'number' => $order->displayNumber(),
            'version' => $order->version,
            'status' => $order->status->value,
            'is_paid' => $order->isPaid,
            'type' => $order->type->value,
            'table_id' => $order->diningTableId,
            'table' => $order->tableName,
            'customer_name' => $order->customerName,
            'guests' => $order->guests,
            'note' => $order->note,
            'placed_at' => str_replace(' ', 'T', $order->placedAt) . 'Z',
            'items' => array_map(static fn (array $i): array => [
                'id' => $i['id'],
                'menu_item_id' => $i['menu_item_id'],
                'name' => $i['name'],
                'qty' => $i['quantity'],
                'unit_minor' => $i['unit_price_minor'],
                'total_minor' => $i['line_total_minor'],
                'note' => $i['note'],
                'modifiers' => array_map(static fn (array $m): string => $m['name'], $i['modifiers']),
                'round' => $i['round'],
                'voided' => $i['voided'],
            ], $order->items),
            'items_total_minor' => $order->itemsTotalMinor,
            'discount_minor' => $order->discountMinor,
            'discount_type' => $order->discountType,
            'discount_value' => $order->discountValue,
            'subtotal_minor' => $order->subtotalMinor,
            'tax_minor' => $order->taxMinor,
            'total_minor' => $order->totalMinor,
            'paid_minor' => $order->paidMinor,
            'change_minor' => $order->changeMinor,
            'cash_minor' => $order->cashMinor,
            'receipt_url' => url('/orders/' . $order->id . '/receipt'),
        ];
    }
}
