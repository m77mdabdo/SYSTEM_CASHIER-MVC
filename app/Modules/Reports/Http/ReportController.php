<?php

declare(strict_types=1);

namespace App\Modules\Reports\Http;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Support\Clock;
use App\Core\View\View;
use App\Modules\Reports\Services\DateRange;
use App\Modules\Reports\Services\SalesReportService;
use App\Modules\Tenancy\TenantContext;

final class ReportController
{
    public function __construct(
        private SalesReportService $reports,
        private TenantContext $tenant,
        private Clock $clock,
        private Translator $translator,
        private View $view,
    ) {
    }

    public function index(Request $request): Response
    {
        $range = $this->range($request);

        return new Response($this->view->render('reports/index', [
            'range' => $range,
            'report' => $this->reports->report($range),
        ]));
    }

    public function export(Request $request): Response
    {
        $range = $this->range($request);
        $headers = [];
        foreach (['date', 'number', 'time', 'type', 'table', 'payment', 'status', 'subtotal', 'vat_amount', 'total', 'cashier', 'cancel_reason'] as $key) {
            $headers[$key] = $this->translator->get('reports.csv_' . $key);
        }

        $csv = '';
        foreach ($this->reports->csv($range, $headers, fn (string $key): string => $this->translator->get($key)) as $line) {
            $csv .= $line;
        }

        $filename = sprintf('sales_%s_%s.csv', $range->from, $range->to);

        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    private function range(Request $request): DateRange
    {
        $restaurant = $this->tenant->restaurant();

        return DateRange::fromInput($request->query('from'), $request->query('to'), $this->clock->now(), $restaurant->timezone, $restaurant->dayCutoffHour);
    }
}
