<?php

declare(strict_types=1);

namespace App\Modules\Reports\Services;

use App\Core\Support\Money;
use App\Modules\Reports\Repositories\SalesReportRepository;
use App\Modules\Tenancy\TenantContext;
use DateTimeImmutable;
use DateTimeZone;

final class SalesReportService
{
    public function __construct(private SalesReportRepository $reports, private TenantContext $tenant)
    {
    }

    /** @return array<string, mixed> */
    public function report(DateRange $range): array
    {
        $summary = $this->reports->summary($range->from, $range->to);
        $previous = $this->reports->summary($range->previous()->from, $range->previous()->to);
        $byDay = $this->reports->byDay($range->from, $range->to);

        $days = [];
        foreach ($range->days() as $day) {
            $days[$day] = $byDay[$day] ?? ['orders' => 0, 'gross' => 0];
        }

        $hours = $this->reports->byHour($range->from, $range->to, $this->utcOffset());
        $byHour = [];
        for ($h = 0; $h < 24; $h++) {
            $byHour[$h] = $hours[$h] ?? ['orders' => 0, 'gross' => 0];
        }

        return [
            'summary' => $summary + ['average' => $summary['orders'] > 0 ? intdiv($summary['gross'], $summary['orders']) : 0],
            'change' => self::change($summary['gross'], $previous['gross']),
            'days' => $days,
            'hours' => $byHour,
            'top_items' => $this->reports->topItems($range->from, $range->to),
            'cashiers' => $this->reports->byCashier($range->from, $range->to),
        ];
    }

    /**
     * CSV export with a UTF-8 BOM (Excel shows Arabic correctly) and cells
     * neutralised against spreadsheet formula injection.
     *
     * @param array<string, string> $headers column key => translated title
     * @return \Generator<int, string>
     */
    public function csv(DateRange $range, array $headers, callable $translate): \Generator
    {
        yield "\u{FEFF}" . self::csvLine(array_values($headers));
        foreach ($this->reports->exportRows($range->from, $range->to) as $row) {
            yield self::csvLine([
                $row['business_date'],
                str_pad((string) $row['number'], 3, '0', STR_PAD_LEFT),
                $this->local((string) $row['placed_at']),
                $translate('orders.type_' . $row['type']),
                $row['table_name'] ?? '',
                $translate('orders.payment_' . ($row['payment_method'] ?? 'unpaid')),
                $translate('orders.status_' . $row['status']),
                Money::toDecimal((int) $row['subtotal_minor']),
                Money::toDecimal((int) $row['tax_minor']),
                Money::toDecimal((int) $row['total_minor']),
                $row['cashier_name'] ?? '',
                $row['cancel_reason'] ?? '',
            ]);
        }
    }

    /** @param list<mixed> $cells */
    public static function csvLine(array $cells): string
    {
        $out = [];
        foreach ($cells as $cell) {
            $cell = (string) $cell;
            // A leading = + - @ (or tab / CR) would run as a formula in Excel / Sheets.
            if ($cell !== '' && preg_match('/^[=+\-@\t\r]/', $cell) === 1 && ! is_numeric($cell)) {
                $cell = "'" . $cell;
            }
            $out[] = '"' . str_replace('"', '""', $cell) . '"';
        }

        return implode(',', $out) . "\r\n";
    }

    /** @return array{percent: ?float, direction: string} */
    public static function change(int $current, int $previous): array
    {
        if ($previous === 0) {
            return ['percent' => null, 'direction' => $current > 0 ? 'up' : 'flat'];
        }
        $percent = round(($current - $previous) / $previous * 100, 1);

        return ['percent' => $percent, 'direction' => $percent > 0 ? 'up' : ($percent < 0 ? 'down' : 'flat')];
    }

    private function utcOffset(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone($this->tenant->restaurant()->timezone)))->format('P');
    }

    private function local(string $utc): string
    {
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone($this->tenant->restaurant()->timezone))
            ->format('H:i');
    }
}
