<?php
/** @var \App\Modules\Terminals\Domain\Device|null $device */
/** @var \App\Modules\Shifts\Domain\Shift|null $shift */
/** @var list<\App\Modules\Shifts\Domain\CashMovement> $movements */
/** @var \App\Modules\Shifts\Domain\ShiftTotals|null $totals */
$this->extend('layouts/app');
$currency = __('currency.' . tenant()->restaurant()->currency);
?>
<?php $this->section('title') ?><?= e(__('shifts.title')) ?><?php $this->end() ?>

<?php if ($device?->registerId === null): ?>
    <?= $this->partial('partials/page_head', ['title' => __('shifts.title')]) ?>
    <div class="card">
        <div class="empty">
            <?= icon('wallet') ?>
            <h3><?= e(__('shifts.needs_register')) ?></h3>
            <p><?= e(__($device === null ? 'shifts.needs_register_unpaired' : 'shifts.needs_register_unlinked')) ?></p>
            <?php if (can('devices.manage')): ?><a class="btn btn--primary" href="<?= e(url('/devices')) ?>"><?= e(__('nav.devices')) ?></a><?php endif ?>
        </div>
    </div>

<?php elseif ($shift === null): ?>
    <?= $this->partial('partials/page_head', ['title' => __('shifts.title'), 'subtitle' => $device->registerName]) ?>
    <form class="card narrow" method="post" action="<?= e(url('/shift/open')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="card__head"><h2><?= e(__('shifts.open_shift')) ?></h2></div>
        <div class="card__body form">
            <p class="muted small"><?= e(__('shifts.open_hint')) ?></p>
            <?= $this->partial('partials/field', ['name' => 'opening_float', 'label' => __('shifts.opening_float'), 'value' => '0.00', 'addon' => $currency, 'attrs' => 'required inputmode="decimal" autocomplete="off" dir="ltr" autofocus']) ?>
            <button class="btn btn--primary btn--lg btn--block" type="submit"><?= e(__('shifts.open_shift')) ?></button>
        </div>
    </form>

<?php else: ?>
    <?= $this->partial('partials/page_head', [
        'title' => __('shifts.title'),
        'subtitle' => __('shifts.opened_by', ['register' => $shift->registerName, 'name' => $shift->openedByName, 'time' => local_time($shift->openedAt, 'H:i')]),
        'actions' => can('reports.view') ? '<a class="btn" href="' . e(url('/shifts/' . $shift->id)) . '">' . e(__('shifts.x_report')) . '</a>' : '',
    ]) ?>
    <div class="stack">
        <?php if ($totals !== null): ?>
            <div class="stats">
                <div class="stat"><p class="stat__label"><?= e(__('shifts.expected_cash')) ?></p><p class="stat__value"><?= e(money($totals->expectedCash())) ?></p><p class="stat__meta"><?= e(__('shifts.float_line', ['amount' => money($totals->openingFloat)])) ?></p></div>
                <div class="stat"><p class="stat__label"><?= e(__('shifts.cash_sales')) ?></p><p class="stat__value"><?= e(money($totals->cashSales)) ?></p></div>
                <div class="stat"><p class="stat__label"><?= e(__('shifts.card_sales')) ?></p><p class="stat__value"><?= e(money($totals->cardSales)) ?></p></div>
                <div class="stat"><p class="stat__label"><?= e(__('reports.orders')) ?></p><p class="stat__value"><?= e(number_format($totals->orders)) ?></p></div>
            </div>
        <?php endif ?>

        <div class="grid-3">
            <section class="card">
                <div class="card__head"><h2><?= e(__('shifts.cash_movements')) ?></h2></div>
                <?php if ($movements === []): ?>
                    <div class="empty"><h3><?= e(__('shifts.no_movements')) ?></h3><p><?= e(__('shifts.movements_hint')) ?></p></div>
                <?php else: ?>
                    <?= $this->partial('shifts/_movements', ['movements' => $movements]) ?>
                <?php endif ?>
                <form class="card__body form movement-form" method="post" action="<?= e(url('/shift/cash')) ?>" novalidate>
                    <?= csrf_field() ?>
                    <div class="form-grid">
                        <?= $this->partial('partials/field', ['name' => 'type', 'label' => __('shifts.movement_type'), 'type' => 'select', 'options' => ['out' => __('shifts.cash_out'), 'in' => __('shifts.cash_in')], 'value' => 'out']) ?>
                        <?= $this->partial('partials/field', ['name' => 'amount', 'label' => __('shifts.amount'), 'addon' => $currency, 'attrs' => 'required inputmode="decimal" autocomplete="off" dir="ltr"']) ?>
                    </div>
                    <?= $this->partial('partials/field', ['name' => 'reason', 'label' => __('shifts.reason'), 'attrs' => 'required maxlength="160"', 'hint' => __('shifts.reason_hint')]) ?>
                    <div class="form-actions"><button class="btn" type="submit"><?= e(__('shifts.record')) ?></button></div>
                </form>
            </section>

            <form class="card" method="post" action="<?= e(url('/shift/close')) ?>" data-confirm="<?= e(__('shifts.close_confirm')) ?>" data-confirm-label="<?= e(__('shifts.close_shift')) ?>" novalidate>
                <?= csrf_field() ?>
                <div class="card__head"><h2><?= e(__('shifts.close_shift')) ?></h2></div>
                <div class="card__body form">
                    <p class="muted small"><?= e(__('shifts.close_hint')) ?></p>
                    <?= $this->partial('partials/field', ['name' => 'counted_cash', 'label' => __('shifts.counted_cash'), 'addon' => $currency, 'attrs' => 'required inputmode="decimal" autocomplete="off" dir="ltr"']) ?>
                    <?= $this->partial('partials/field', ['name' => 'close_note', 'label' => __('shifts.close_note'), 'type' => 'textarea', 'attrs' => 'rows="2" maxlength="255"']) ?>
                    <button class="btn btn--primary btn--block" type="submit"><?= e(__('shifts.close_shift')) ?></button>
                </div>
            </form>
        </div>
    </div>
<?php endif ?>
