<?php
use App\Core\View\BarChart;

$this->extend('layouts/app');
$s = $report['summary'];
$dayPoints = [];
foreach ($report['days'] as $day => $row) {
    $dayPoints[] = ['label' => (new DateTimeImmutable($day))->format('d/m'), 'value' => $row['gross'], 'tip' => $day . ' — ' . money($row['gross']) . ' · ' . __('dashboard.orders_n', ['count' => $row['orders']])];
}
$hourPoints = [];
foreach ($report['hours'] as $hour => $row) {
    $hourPoints[] = ['label' => sprintf('%02d', $hour), 'value' => $row['orders'], 'tip' => sprintf('%02d:00', $hour) . ' — ' . __('dashboard.orders_n', ['count' => $row['orders']]) . ' · ' . money($row['gross'])];
}
$dayLabelEvery = max(1, (int) ceil(count($dayPoints) / 14));
$maxTop = $report['top_items'] === [] ? 0 : max(array_column($report['top_items'], 'quantity'));
$query = ['from' => $range->from, 'to' => $range->to];
?>
<?php $this->section('title') ?><?= e(__('nav.reports')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', [
    'title' => __('reports.title'),
    'subtitle' => __('reports.range', ['from' => $range->from, 'to' => $range->to]),
    'actions' => '<a class="btn" href="' . e(url('/reports/export', $query)) . '">' . e(__('reports.export')) . '</a>',
]) ?>
<div class="stack">
    <form class="card card__body filters" method="get" action="<?= e(url('/reports')) ?>">
        <div class="field"><label class="label" for="from"><?= e(__('reports.from')) ?></label><input class="input" type="date" id="from" name="from" value="<?= e($range->from) ?>"></div>
        <div class="field"><label class="label" for="to"><?= e(__('reports.to')) ?></label><input class="input" type="date" id="to" name="to" value="<?= e($range->to) ?>"></div>
        <button class="btn btn--primary" type="submit"><?= e(__('reports.apply')) ?></button>
        <p class="hint grow"><?= e(__('reports.cancelled_excluded')) ?></p>
    </form>

    <div class="stats">
        <div class="stat">
            <p class="stat__label"><?= e(__('reports.gross')) ?></p>
            <p class="stat__value"><?= e(money($s['gross'])) ?></p>
            <p class="stat__meta"><?= $this->partial('partials/delta', ['change' => $report['change'], 'label' => __('reports.vs_previous')]) ?></p>
        </div>
        <div class="stat"><p class="stat__label"><?= e(__('reports.net')) ?></p><p class="stat__value"><?= e(money($s['net'])) ?></p><p class="stat__meta"><?= e(__('reports.vat_line', ['amount' => money($s['tax'])])) ?></p></div>
        <div class="stat"><p class="stat__label"><?= e(__('reports.orders')) ?></p><p class="stat__value"><?= e(number_format($s['orders'])) ?></p><p class="stat__meta"><?= e(__('reports.average', ['amount' => money($s['average'])])) ?></p></div>
        <div class="stat"><p class="stat__label"><?= e(__('reports.cancelled')) ?></p><p class="stat__value"><?= e(number_format($s['cancelled'])) ?></p><p class="stat__meta"><?= e(money($s['cancelled_amount'])) ?><?php if ($s['refunded'] > 0): ?> · <?= e(__('reports.partial_refunds', ['amount' => money($s['refunded'])])) ?><?php endif ?></p></div>
    </div>

    <section class="card">
        <div class="card__head"><h2><?= e(__('reports.sales_by_day')) ?> <span class="muted small">(<?= e(__('currency.' . tenant()->restaurant()->currency)) ?>)</span></h2></div>
        <div class="card__body"><?= BarChart::render($dayPoints, static fn (int $v): string => number_format(intdiv($v, 100)), __('reports.sales_by_day'), $dayLabelEvery) ?></div>
    </section>

    <div class="grid-3">
        <section class="card">
            <div class="card__head"><h2><?= e(__('reports.orders_by_hour')) ?></h2></div>
            <div class="card__body"><?= BarChart::render($hourPoints, static fn (int $v): string => number_format($v), __('reports.orders_by_hour'), 3) ?></div>
        </section>
        <section class="card">
            <div class="card__head"><h2><?= e(__('dashboard.payment_mix')) ?></h2></div>
            <div class="card__body"><?= $this->partial('partials/payment_split', ['cash' => $s['cash'], 'card' => $s['card']]) ?></div>
        </section>
    </div>

    <div class="grid-2">
        <section class="card">
            <div class="card__head"><h2><?= e(__('reports.top_items')) ?></h2></div>
            <table class="table">
                <thead><tr><th><?= e(__('catalog.item')) ?></th><th></th><th class="num"><?= e(__('orders.qty')) ?></th><th class="num"><?= e(__('reports.gross')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($report['top_items'] as $item): ?>
                    <tr>
                        <td class="cell-title"><?= e($item['name']) ?></td>
                        <td class="grow"><?= $this->partial('partials/meter', ['value' => $item['quantity'], 'max' => $maxTop]) ?></td>
                        <td class="num"><?= e(number_format($item['quantity'])) ?></td>
                        <td class="num"><?= e(money($item['gross'], false)) ?></td>
                    </tr>
                <?php endforeach ?>
                <?php if ($report['top_items'] === []): ?><tr><td colspan="4" class="muted"><?= e(__('dashboard.no_sales_yet')) ?></td></tr><?php endif ?>
                </tbody>
            </table>
        </section>
        <section class="card">
            <div class="card__head"><h2><?= e(__('reports.by_cashier')) ?></h2></div>
            <table class="table">
                <thead><tr><th><?= e(__('orders.cashier')) ?></th><th class="num"><?= e(__('reports.orders')) ?></th><th class="num"><?= e(__('reports.gross')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($report['cashiers'] as $row): ?>
                    <tr><td class="cell-title"><?= e($row['name']) ?></td><td class="num"><?= e(number_format($row['orders'])) ?></td><td class="num"><?= e(money($row['gross'])) ?></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </section>
    </div>

    <section class="card">
        <div class="card__head"><h2><?= e(__('reports.daily_table')) ?></h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th><?= e(__('orders.date')) ?></th><th class="num"><?= e(__('reports.orders')) ?></th><th class="num"><?= e(__('reports.gross')) ?></th></tr></thead>
                <tbody>
                <?php foreach (array_reverse($report['days'], true) as $day => $row): ?>
                    <tr><td class="num"><?= e($day) ?></td><td class="num"><?= e($row['orders']) ?></td><td class="num cell-title"><?= e(money($row['gross'])) ?></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
