<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http;

use App\Core\Exceptions\NotFoundException;
use App\Core\Http\Response;
use App\Core\View\View;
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
    ) {
    }

    public function show(int $id): Response
    {
        $order = $this->orders->find($id) ?? throw new NotFoundException();
        $restaurant = $this->tenant->restaurant();

        $qr = null;
        if ($restaurant->vatNumber !== null) {
            $qr = $this->qr->svgDataUri($this->qr->payload(
                $restaurant->name,
                $restaurant->vatNumber,
                new DateTimeImmutable($order->placedAt, new DateTimeZone('UTC')),
                $order->totalMinor,
                $order->taxMinor,
            ));
        }

        return new Response($this->view->render('orders/receipt', [
            'order' => $order,
            'restaurant' => $restaurant,
            'qr' => $qr,
        ]));
    }
}
