<?php

declare(strict_types=1);

namespace App\Modules\Reports\Http;

use App\Core\Http\Response;
use App\Core\Support\Clock;
use App\Core\View\View;
use App\Modules\Auth\Services\Auth;
use App\Modules\Inventory\Repositories\IngredientRepository;
use App\Modules\Users\Domain\Permission;
use App\Modules\Orders\Repositories\OrderRepositoryInterface;
use App\Modules\Reports\Repositories\SalesReportRepository;
use App\Modules\Reports\Services\DateRange;
use App\Modules\Reports\Services\SalesReportService;
use App\Modules\Tenancy\TenantContext;

final class DashboardController
{
    public function __construct(
        private SalesReportRepository $reports,
        private OrderRepositoryInterface $orders,
        private TenantContext $tenant,
        private Clock $clock,
        private View $view,
        private IngredientRepository $ingredients,
        private Auth $auth,
    ) {
    }

    public function index(): Response
    {
        $restaurant = $this->tenant->restaurant();
        $week = DateRange::lastDays(14, $this->clock->now(), $restaurant->timezone, $restaurant->dayCutoffHour);
        $today = DateRange::day($week->to);
        $yesterday = $today->previous();

        $todaySummary = $this->reports->summary($today->from, $today->to);
        // Compare with yesterday up to the same time of day, not with the whole of yesterday.
        $sameTimeYesterday = $this->clock->now()->modify('-1 day')->format('Y-m-d H:i:s');
        $yesterdaySummary = $this->reports->summary($yesterday->from, $yesterday->to, $sameTimeYesterday);
        $byDay = $this->reports->byDay($week->from, $week->to);
        $days = [];
        foreach ($week->days() as $day) {
            $days[$day] = $byDay[$day] ?? ['orders' => 0, 'gross' => 0];
        }

        $recent = $this->orders->paginate(['date' => $today->from], 1, 6)->items;

        return new Response($this->view->render('dashboard/index', [
            'today' => $todaySummary + ['average' => $todaySummary['orders'] > 0 ? intdiv($todaySummary['gross'], $todaySummary['orders']) : 0],
            'salesChange' => SalesReportService::change($todaySummary['gross'], $yesterdaySummary['gross']),
            'ordersChange' => SalesReportService::change($todaySummary['orders'], $yesterdaySummary['orders']),
            'open' => count($this->orders->active()),
            'days' => $days,
            'topItems' => $this->reports->topItems($today->from, $today->to, 5),
            'recent' => $recent,
            'lowStock' => $this->auth->user()?->can(Permission::INVENTORY_MANAGE) === true ? $this->ingredients->low(6) : [],
        ]));
    }
}
