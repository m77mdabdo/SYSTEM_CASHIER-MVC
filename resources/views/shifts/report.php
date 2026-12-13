<?php
/** @var \App\Modules\Shifts\Domain\Shift $shift */
/** @var \App\Modules\Shifts\Domain\ShiftTotals $totals */
/** @var list<\App\Modules\Shifts\Domain\CashMovement> $movements */
/** @var \App\Modules\Tenancy\Domain\Restaurant $restaurant */
$this->extend('layouts/app');
$kind = $shift->isOpen() ? 'x' : 'z';
$expected = $shift->expectedCashMinor ?? $totals->expectedCash();
?>
<?php $this->section('title') ?><?= e(__('shifts.' . $kind . '_report')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', [
    'title' => __('shifts.' . $kind . '_report') . ' · ' . $shift->registerName,
    'subtitle' => __('shifts.report_' . $kind . '_hint'),
    'actions' => '<button class="btn no-print" type="button" data-print-page>' . icon('printer', 'icon--sm') . e(__('orders.print')) . '</button>',
]) ?>
<div class="grid-3 shift-report">
    <div class="stack">
        <div class="stats">
            <div class="stat"><p class="stat__label"><?= e(__('shifts.sales')) ?></p><p class="stat__value"><?= e(money($totals->sales())) ?></p><p class="stat__meta"><?= e(__('reports.vat_line', ['amount' => money($totals->tax)])) ?></p></div>
            <div class="stat"><p class="stat__label"><?= e(__('reports.orders')) ?></p><p class="stat__value"><?= e(number_format($totals->orders)) ?></p><p class="stat__meta"><?= e(__('reports.average', ['amount' => money($totals->averageTicket())])) ?></p></div>
            <div class="stat"><p class="stat__label"><?= e(__('shifts.refunds')) ?></p><p class="stat__value"><?= e(number_format($totals->refunds)) ?></p><p class="stat__meta"><?= e(money($totals->refundTotal())) ?></p></div>
        </div>

        <section class="card">
            <div class="card__head"><h2><?= e(__('shifts.cash_drawer')) ?></h2></div>
            <div class="card__body">
                <dl class="dl">
                    <dt><?= e(__('shifts.opening_float')) ?></dt><dd><?= e(money($totals->openingFloat)) ?></dd>
                    <dt><?= e(__('shifts.cash_sales')) ?></dt><dd><bdi dir="ltr">+<?= e(money($totals->cashSales, false)) ?></bdi></dd>
                    <?php if ($totals->cashRefunds > 0): ?><dt><?= e(__('shifts.cash_refunds')) ?></dt><dd><bdi dir="ltr">−<?= e(money($totals->cashRefunds, false)) ?></bdi></dd><?php endif ?>
                    <dt><?= e(__('shifts.cash_in')) ?></dt><dd><bdi dir="ltr">+<?= e(money($totals->cashIn, false)) ?></bdi></dd>
                    <dt><?= e(__('shifts.cash_out')) ?></dt><dd><bdi dir="ltr">−<?= e(money($totals->cashOut, false)) ?></bdi></dd>
                    <dt class="total"><?= e(__('shifts.expected_cash')) ?></dt><dd class="total"><?= e(money($expected)) ?></dd>
                    <?php if (! $shift->isOpen()): ?>
                        <dt><?= e(__('shifts.counted_cash')) ?></dt><dd><?= e(money((int) $shift->countedCashMinor)) ?></dd>
                        <dt><?= e(__('shifts.difference')) ?></dt><dd><?= $this->partial('shifts/_difference', ['diff' => $shift->differenceMinor()]) ?></dd>
                    <?php endif ?>
                </dl>
            </div>
        </section>

        <section class="card">
            <div class="card__head"><h2><?= e(__('shifts.cash_movements')) ?></h2></div>
            <?php if ($movements === []): ?>
                <div class="card__body muted"><?= e(__('shifts.no_movements')) ?></div>
            <?php else: ?>
                <?= $this->partial('shifts/_movements', ['movements' => $movements]) ?>
            <?php endif ?>
        </section>
    </div>

    <section class="card">
        <div class="card__head"><h2><?= e(__('shifts.details')) ?></h2></div>
        <div class="card__body">
            <dl class="dl">
                <dt><?= e(__('shifts.register')) ?></dt><dd><bdi><?= e($shift->registerName) ?></bdi></dd>
                <dt><?= e(__('shifts.business_date')) ?></dt><dd><?= e($shift->businessDate) ?></dd>
                <dt><?= e(__('shifts.opened')) ?></dt><dd><?= e(local_time($shift->openedAt)) ?></dd>
                <dt><?= e(__('shifts.by')) ?></dt><dd><bdi><?= e($shift->openedByName) ?></bdi></dd>
                <dt><?= e(__('shifts.closed_col')) ?></dt><dd><?= $shift->isOpen() ? '<span class="badge badge--info">' . e(__('shifts.open_now')) . '</span>' : e(local_time((string) $shift->closedAt)) ?></dd>
                <?php if ($shift->closedByName !== null): ?>
                    <dt><?= e(__('shifts.closed_by')) ?></dt><dd><bdi><?= e($shift->closedByName) ?></bdi></dd>
                <?php endif ?>
                <dt><?= e(__('shifts.card_sales')) ?></dt><dd><?= e(money($totals->cardSales)) ?></dd>
            </dl>
            <?php if ($shift->closeNote !== null): ?>
                <p class="shift-report__note"><bdi><?= e($shift->closeNote) ?></bdi></p>
            <?php endif ?>
        </div>
    </section>
</div>
