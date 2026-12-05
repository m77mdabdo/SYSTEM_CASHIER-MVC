<?php

declare(strict_types=1);

namespace App\Modules\Shifts\Http;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Support\Clock;
use App\Core\View\View;
use App\Modules\Reports\Services\DateRange;
use App\Modules\Shifts\Repositories\ShiftRepository;
use App\Modules\Shifts\Services\ShiftService;
use App\Modules\Tenancy\TenantContext;

/** Shift history with expected vs counted cash, and the X/Z report of one shift. */
final class ShiftReportController
{
    public function __construct(
        private ShiftService $shifts,
        private ShiftRepository $repository,
        private TenantContext $tenant,
        private Clock $clock,
        private View $view,
    ) {
    }

    public function index(Request $request): Response
    {
        $restaurant = $this->tenant->restaurant();
        $range = DateRange::fromInput($request->query('from'), $request->query('to'), $this->clock->now(), $restaurant->timezone, $restaurant->dayCutoffHour);

        return new Response($this->view->render('shifts/index', [
            'shifts' => $this->repository->between($range->from, $range->to),
            'range' => $range,
        ]));
    }

    public function show(int $id): Response
    {
        $shift = $this->shifts->find($id);

        return new Response($this->view->render('shifts/report', [
            'shift' => $shift,
            'totals' => $this->repository->totals($shift),
            'movements' => $this->repository->movements($shift->id),
            'restaurant' => $this->tenant->restaurant(),
        ]));
    }
}
