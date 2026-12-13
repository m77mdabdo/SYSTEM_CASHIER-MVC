<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http;

use App\Core\Exceptions\NotFoundException;
use App\Core\Http\JsonResponse;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Support\Money;
use App\Core\View\View;
use App\Modules\Orders\Domain\Order;
use App\Modules\Orders\Repositories\OrderRepositoryInterface;
use App\Modules\Orders\Services\ZatcaQr;
use App\Modules\Tenancy\TenantContext;
use DateTimeImmutable;
use DateTimeZone;

final class ReceiptController
{
    public function __construct(
        private OrderRepositoryInterface $orders,
        private ZatcaQr $qr,
        private TenantContext $tenant,
        private View $view,
        private Translator $translator,
    ) {
    }

    public function show(int $id): Response
    {
        $order = $this->orders->find($id) ?? throw new NotFoundException();
        $restaurant = $this->tenant->restaurant();
        $payload = $this->qrPayload($order);
        $qr = $payload !== null ? $this->qr->svgDataUri($payload) : null;

        return new Response($this->view->render('orders/receipt', [
            'order' => $order,
            'restaurant' => $restaurant,
            'qr' => $qr,
        ]), 200, ['X-Frame-Options' => 'SAMEORIGIN']);
    }

    /**
     * GET /orders/{id}/receipt.json : the same receipt, laid out for the thermal
     * printer driver in the POS (it draws it and sends it as ESC/POS).
     */
    public function data(int $id): JsonResponse
    {
        $order = $this->orders->find($id) ?? throw new NotFoundException();
        $r = $this->tenant->restaurant();
        $t = $this->translator;
        $rate = rtrim(rtrim(number_format($order->taxRateBps / 100, 2), '0'), '.');

        $totals = [];
        if ($order->discountMinor > 0) {
            $totals[] = [$t->get('orders.items_total'), Money::format($order->itemsTotalMinor), false];
            $totals[] = [$t->get('orders.discount'), '-' . Money::format($order->discountMinor), false];
        }
        $totals[] = [$t->get('orders.subtotal'), Money::format($order->subtotalMinor), false];
        $totals[] = [$t->get('orders.vat', ['rate' => $rate]), Money::format($order->taxMinor), false];
        $totals[] = [$t->get('orders.total'), money($order->totalMinor), true];
        if ($order->isPaid) {
            if ($order->cashMinor > 0) {
                $totals[] = [$t->get('orders.payment_cash'), Money::format($order->cashMinor + $order->changeMinor), false];
            }
            if ($order->cardMinor > 0) {
                $totals[] = [$t->get('orders.payment_card'), Money::format($order->cardMinor), false];
            }
            if ($order->changeMinor > 0) {
                $totals[] = [$t->get('orders.change'), Money::format($order->changeMinor), false];
            }
        }

        return new JsonResponse([
            'width' => $r->receiptWidth,
            'rtl' => $t->locale() === 'ar',
            'header' => array_values(array_filter([
                $r->name,
                $r->address,
                $r->phone,
                $r->vatNumber !== null ? $t->get('orders.vat_number') . ': ' . $r->vatNumber : null,
            ])),
            'title' => $t->get($order->isPaid ? 'orders.receipt_title' : 'orders.bill_title'),
            'big' => '#' . $order->displayNumber(),
            'meta' => array_values(array_filter([
                [$t->get('orders.date'), local_time($order->paidAt ?? $order->placedAt, 'Y-m-d H:i')],
                [$t->get('orders.type'), $t->get('orders.type_' . $order->type->value) . ($order->tableName ? ' · ' . $order->tableName : '')],
                $order->cashierName !== null ? [$t->get('orders.cashier'), $order->cashierName] : null,
            ])),
            'lines' => array_map(static fn (array $i): array => [
                'name' => $i['name'],
                'detail' => implode(' · ', array_filter([implode(' · ', array_column($i['modifiers'], 'name')), $i['note']])),
                'qty' => $i['quantity'],
                'total' => Money::format($i['line_total_minor']),
            ], $order->liveItems()),
            'totals' => $totals,
            'qr' => $this->qrPayload($order),
            'notes' => array_values(array_filter([
                $order->status->value === 'cancelled' ? $t->get('orders.status_cancelled') : null,
                $r->receiptFooter ?: $t->get('orders.thank_you'),
            ])),
            'cash' => $order->cashMinor > 0,
        ]);
    }

    /** Only a paid order is a tax invoice; an open table gets a bill without the QR. */
    private function qrPayload(Order $order): ?string
    {
        $restaurant = $this->tenant->restaurant();
        if ($restaurant->vatNumber === null || ! $order->isPaid) {
            return null;
        }

        return $this->qr->payload(
            $restaurant->name,
            $restaurant->vatNumber,
            new DateTimeImmutable($order->paidAt ?? $order->placedAt, new DateTimeZone('UTC')),
            $order->totalMinor,
            $order->taxMinor,
        );
    }
}
