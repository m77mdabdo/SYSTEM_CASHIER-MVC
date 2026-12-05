<?php
/** @var list<\App\Modules\Shifts\Domain\Shift> $shifts */
$this->extend('layouts/app');
?>
<?php $this->section('title') ?><?= e(__('shifts.history')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', ['title' => __('shifts.history'), 'subtitle' => __('reports.range', ['from' => $range->from, 'to' => $range->to])]) ?>
<div class="stack">
    <form class="card card__body filters" method="get" action="<?= e(url('/shifts')) ?>">
        <div class="field"><label class="label" for="from"><?= e(__('reports.from')) ?></label><input class="input" type="date" id="from" name="from" value="<?= e($range->from) ?>"></div>
        <div class="field"><label class="label" for="to"><?= e(__('reports.to')) ?></label><input class="input" type="date" id="to" name="to" value="<?= e($range->to) ?>"></div>
        <button class="btn btn--primary" type="submit"><?= e(__('reports.apply')) ?></button>
    </form>
    <div class="card">
        <?php if ($shifts === []): ?>
            <div class="empty"><?= icon('wallet') ?><h3><?= e(__('shifts.none')) ?></h3><p><?= e(__('shifts.none_hint')) ?></p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr>
                        <th><?= e(__('shifts.register')) ?></th>
                        <th><?= e(__('shifts.opened')) ?></th>
                        <th><?= e(__('shifts.closed_col')) ?></th>
                        <th class="num"><?= e(__('shifts.expected_cash')) ?></th>
                        <th class="num"><?= e(__('shifts.counted_cash')) ?></th>
                        <th class="num"><?= e(__('shifts.difference')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($shifts as $shift): $diff = $shift->differenceMinor(); ?>
                        <tr>
                            <td class="cell-title"><a class="link" href="<?= e(url('/shifts/' . $shift->id)) ?>"><bdi><?= e($shift->registerName) ?></bdi></a></td>
                            <td><span class="num"><?= e(local_time($shift->openedAt, 'd/m H:i')) ?></span> <span class="muted">· <bdi><?= e($shift->openedByName) ?></bdi></span></td>
                            <td><?= $shift->isOpen()
                                ? '<span class="badge badge--info">' . e(__('shifts.open_now')) . '</span>'
                                : '<span class="num">' . e(local_time((string) $shift->closedAt, 'd/m H:i')) . '</span>' ?></td>
                            <td class="num"><?= $shift->expectedCashMinor !== null ? e(money($shift->expectedCashMinor, false)) : '<span class="muted">—</span>' ?></td>
                            <td class="num"><?= $shift->countedCashMinor !== null ? e(money($shift->countedCashMinor, false)) : '<span class="muted">—</span>' ?></td>
                            <td class="num"><?= $this->partial('shifts/_difference', ['diff' => $diff]) ?></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>
    </div>
</div>
