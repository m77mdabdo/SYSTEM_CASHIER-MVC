<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http;

use App\Core\Config;
use App\Core\Exceptions\NotFoundException;
use App\Core\Http\JsonResponse;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Session\Session;
use App\Core\Support\Paginator;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Auth\Services\Auth;
use App\Modules\Orders\Domain\OrderStatus;
use App\Modules\Orders\Repositories\OrderRepositoryInterface;
use App\Modules\Orders\Repositories\RefundRepository;
use App\Modules\Orders\Services\OrderService;
use App\Modules\Shifts\Services\ShiftService;
use App\Modules\Terminals\Services\TerminalService;
use App\Modules\Tenancy\TenantContext;

final class OrderController
{
    public function __construct(
        private OrderRepositoryInterface $orders,
        private OrderService $service,
        private TenantContext $tenant,
        private Auth $auth,
        private Validator $validator,
        private View $view,
        private Session $session,
        private Translator $translator,
        private Config $config,
        private \App\Core\Support\Clock $clock,
        private RefundRepository $refunds,
        private ShiftService $shifts,
        private TerminalService $terminals,
    ) {
    }

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);

        return new Response($this->view->render('orders/index', [
            'page' => $this->orders->paginate($filters, Paginator::pageFrom($request->query('page'))),
            'filters' => $filters,
        ]));
    }

    public function show(int $id): Response
    {
        return new Response($this->view->render('orders/show', [
            'order' => $this->orders->find($id) ?? throw new NotFoundException(),
            'refunds' => $this->refunds->forOrder($id),
        ]));
    }

    /** Hand the order to the customer (ready → completed). */
    public function complete(Request $request, int $id): Response
    {
        $order = $this->service->advance($id, OrderStatus::Ready);

        if ($request->wantsJson()) {
            return new JsonResponse(PosController::present($order));
        }
        $this->session->flash('flash.success', $this->translator->get('orders.completed_flash', ['number' => $order->displayNumber()]));

        return $this->back($request);
    }

    public function cancel(Request $request, int $id): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), ['reason' => 'required|string|between:3,255']);
        $order = $this->orders->find($id) ?? throw new NotFoundException();

        // Cash goes back from the drawer of the device doing the refund, so a
        // register device needs its shift open; card refunds need no drawer.
        $device = $this->terminals->current($request);
        $shiftId = $order->isPaid && $order->cashMinor > $order->refundedCashMinor
            ? $this->shifts->forSale($device)
            : $this->shifts->currentFor($device)?->id;
        $left = $order->totalMinor - $order->refundedMinor;

        $order = $this->service->cancel($id, $this->auth->userOrFail(), $input['reason'], $shiftId);
        $key = $order->isPaid ? 'orders.refunded_flash' : 'orders.cancelled_flash';
        $this->session->flash('flash.success', $this->translator->get($key, ['number' => $order->displayNumber(), 'amount' => money($left)]));

        return $this->back($request);
    }

    /** GET /orders/{id}/refund : choose lines and quantities to give back. */
    public function refundForm(int $id): Response
    {
        $order = $this->orders->find($id) ?? throw new NotFoundException();
        if (! $order->isPaid || $order->status === OrderStatus::Cancelled) {
            throw new NotFoundException();
        }

        return new Response($this->view->render('orders/refund', ['order' => $order]));
    }

    /** POST /orders/{id}/refund  {lines: {itemId: qty}, method: cash|card, reason} */
    public function refund(Request $request, int $id): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), [
            'lines' => 'required|array|max:100',
            'lines.*' => 'nullable|integer|between:0,999',
            'method' => 'required|in:cash,card',
            'reason' => 'required|string|between:3,255',
        ]);
        $order = $this->orders->find($id) ?? throw new NotFoundException();
        $quantities = [];
        foreach ((array) $input['lines'] as $itemId => $qty) {
            if ((int) $qty > 0) {
                $quantities[(int) $itemId] = (int) $qty;
            }
        }

        $device = $this->terminals->current($request);
        $shiftId = $input['method'] === 'cash' && $order->cashMinor > $order->refundedCashMinor
            ? $this->shifts->forSale($device)
            : $this->shifts->currentFor($device)?->id;

        $result = $this->service->refundItems($id, $quantities, $input['method'], $this->auth->userOrFail(), $input['reason'], $shiftId);
        $refund = $this->refunds->find($result['refund_id']);
        $this->session->flash('flash.success', $this->translator->get('orders.refunded_items_flash', [
            'number' => $result['order']->displayNumber(),
            'amount' => money($refund['total_minor'] ?? 0),
        ]));

        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . '/orders/' . $id, 303);
    }

    /** GET /refunds/{id}/receipt : the credit note for a refund. */
    public function creditNote(int $id): Response
    {
        $refund = $this->refunds->find($id) ?? throw new NotFoundException();
        $order = $this->orders->find($refund['order_id']) ?? throw new NotFoundException();

        return new Response($this->view->render('orders/credit_note', [
            'refund' => $refund,
            'lines' => $this->refunds->lines($id),
            'order' => $order,
            'restaurant' => $this->tenant->restaurant(),
        ]), 200, ['X-Frame-Options' => 'SAMEORIGIN']);
    }

    /** @return array{date: ?string, status: ?string, number: ?int} */
    private function filters(Request $request): array
    {
        $today = $this->tenant->restaurant()->businessDate($this->clock->now());
        $date = (string) $request->query('date', $today);
        $status = (string) $request->query('status', '');
        $number = filter_var($request->query('number'), FILTER_VALIDATE_INT);

        return [
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : null,
            'status' => in_array($status, OrderStatus::values(), true) ? $status : null,
            'number' => $number !== false && $number > 0 ? $number : null,
        ];
    }

    private function back(Request $request): RedirectResponse
    {
        $base = rtrim((string) $this->config->get('app.url'), '/');
        $referer = (string) $request->referer();

        return new RedirectResponse(str_starts_with($referer, $base . '/') ? $referer : $base . '/orders', 303);
    }
}
