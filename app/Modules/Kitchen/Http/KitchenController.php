<?php

declare(strict_types=1);

namespace App\Modules\Kitchen\Http;

use App\Core\Http\JsonResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Kitchen\Services\KitchenFeed;
use App\Modules\Orders\Domain\OrderStatus;
use App\Modules\Orders\Services\OrderService;

final class KitchenController
{
    public function __construct(
        private KitchenFeed $feed,
        private OrderService $orders,
        private Validator $validator,
        private View $view,
    ) {
    }

    public function index(): Response
    {
        return new Response($this->view->render('kitchen/index'));
    }

    /** GET /kitchen/feed — answers 304 after a single primary-key read when nothing changed. */
    public function feed(Request $request): Response
    {
        $version = $this->feed->version();
        $etag = KitchenFeed::etag($version);

        if ($request->header('if-none-match') === $etag) {
            return (new Response('', 304))->setHeader('ETag', $etag)->setHeader('Cache-Control', 'no-cache, private');
        }

        return (new JsonResponse($this->feed->snapshot($version)))
            ->setHeader('ETag', $etag)
            ->setHeader('Cache-Control', 'no-cache, private');
    }

    /** POST /kitchen/orders/{id}/advance  {from: "pending"} — "from" stops two screens double-advancing. */
    public function advance(Request $request, int $id): JsonResponse
    {
        $input = $this->validator->validate($request->all(), ['from' => 'required|in:pending,preparing,ready']);
        $order = $this->orders->advance($id, OrderStatus::from($input['from']));

        return new JsonResponse(KitchenFeed::present($order));
    }
}
