<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http;

use App\Core\Exceptions\NotFoundException;
use App\Core\Http\JsonResponse;
use App\Core\Http\Request;
use App\Core\Support\Money;
use App\Core\Validation\Validator;
use App\Modules\Auth\Services\ApprovalService;
use App\Modules\Auth\Services\Auth;
use App\Modules\Orders\Repositories\OrderRepositoryInterface;
use App\Modules\Orders\Services\TicketService;
use App\Modules\Shifts\Services\ShiftService;
use App\Modules\Terminals\Services\TerminalService;
use App\Modules\Users\Domain\Permission;

/** JSON API for open tickets (tables and pickups waiting to pay). */
final class TicketController
{
    private const APPROVAL_RULES = [
        'approval' => 'nullable|array',
        'approval.user_id' => 'nullable|integer',
        'approval.pin' => 'nullable|string|max:6',
    ];

    public function __construct(
        private TicketService $tickets,
        private OrderRepositoryInterface $orders,
        private ApprovalService $approvals,
        private ShiftService $shifts,
        private TerminalService $terminals,
        private Auth $auth,
        private Validator $validator,
    ) {
    }

    /** GET /pos/tickets */
    public function index(): JsonResponse
    {
        return new JsonResponse(['tickets' => array_map(PosController::present(...), $this->orders->unpaid())]);
    }

    /** GET /pos/tickets/{id} */
    public function show(int $id): JsonResponse
    {
        return new JsonResponse(PosController::present($this->orders->find($id) ?? throw new NotFoundException()));
    }

    /** POST /pos/tickets/{id}/items */
    public function addItems(Request $request, int $id): JsonResponse
    {
        $input = $this->validator->validate($request->all(), PosController::ITEM_RULES + ['version' => 'required|integer']);

        return $this->ok($this->tickets->addItems($id, (int) $input['version'], $input['items']));
    }

    /** POST /pos/tickets/{id}/lines/{line}/void */
    public function voidLine(Request $request, int $id, int $lineId): JsonResponse
    {
        $input = $this->validator->validate($request->all(), self::APPROVAL_RULES + [
            'version' => 'required|integer',
            'reason' => 'required|string|between:3,160',
        ]);

        return $this->ok($this->tickets->voidLine($id, (int) $input['version'], $lineId, $input['reason'], $this->auth->userOrFail(), $input['approval'] ?? null));
    }

    /** POST /pos/tickets/{id}/discount  {type: amount|percent|none, value: "10" (SAR or %)} */
    public function discount(Request $request, int $id): JsonResponse
    {
        $input = $this->validator->validate($request->all(), self::APPROVAL_RULES + [
            'version' => 'required|integer',
            'type' => 'required|in:amount,percent,none',
            'value' => 'nullable|money',
            'reason' => 'nullable|string|max:160',
        ]);
        $type = $input['type'] === 'none' ? null : $input['type'];
        // Both kinds arrive as "12.5": SAR for an amount, percent for a percentage (→ basis points).
        $value = $type === null ? 0 : Money::parse((string) ($input['value'] ?? '0'));

        return $this->ok($this->tickets->discount($id, (int) $input['version'], $type, $value, $input['reason'] ?? null, $this->auth->userOrFail(), $input['approval'] ?? null));
    }

    /** POST /pos/tickets/{id}/pay */
    public function pay(Request $request, int $id): JsonResponse
    {
        $input = $this->validator->validate($request->all(), PosController::PAYMENT_RULES + ['version' => 'required|integer']);
        $tenders = PosController::tenders($input) ?? [];
        $shiftId = $this->shifts->forSale($this->terminals->current($request));

        return $this->ok($this->tickets->pay($id, (int) $input['version'], $tenders, $this->auth->userOrFail(), $shiftId));
    }

    /** GET /pos/approvers?for=discount|void — who can approve, for the PIN prompt. */
    public function approvers(Request $request): JsonResponse
    {
        $permission = $request->query('for') === 'discount' ? Permission::ORDERS_DISCOUNT : Permission::ORDERS_CANCEL;
        $user = $this->auth->userOrFail();

        return new JsonResponse([
            'allowed' => $user->can($permission),
            'approvers' => array_map(static fn ($u): array => ['id' => $u->id, 'name' => $u->name], $this->approvals->approvers($user->restaurantId, $permission)),
        ]);
    }

    private function ok(\App\Modules\Orders\Domain\Order $order): JsonResponse
    {
        return new JsonResponse(PosController::present($order));
    }
}
