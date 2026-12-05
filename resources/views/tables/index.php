<?php $this->extend('layouts/app') ?>
<?php $this->section('title') ?><?= e(__('nav.tables')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', ['title' => __('tables.title'), 'subtitle' => __('tables.subtitle')]) ?>
<div class="grid-3">
    <div class="card">
        <?php if ($tables === []): ?>
            <div class="empty"><?= icon('armchair') ?><h3><?= e(__('tables.empty')) ?></h3></div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr>
                    <th><?= e(__('attributes.name')) ?></th>
                    <th class="num"><?= e(__('attributes.seats')) ?></th>
                    <th><?= e(__('tables.now')) ?></th>
                    <th><?= e(__('staff.status')) ?></th>
                    <th class="actions"><span class="visually-hidden"><?= e(__('common.actions')) ?></span></th>
                </tr></thead>
                <tbody>
                <?php foreach ($tables as $table): ?>
                    <tr>
                        <td class="cell-title"><?= e($table->name) ?></td>
                        <td class="num"><?= e($table->seats) ?></td>
                        <td><?= $table->openOrders > 0
                            ? '<span class="badge badge--pending">' . e(__('tables.occupied', ['count' => $table->openOrders])) . '</span>'
                            : '<span class="badge badge--success">' . e(__('tables.free')) . '</span>' ?></td>
                        <td><span class="badge <?= $table->isActive ? 'badge--success' : 'badge--muted' ?> badge--plain"><?= e(__($table->isActive ? 'common.active' : 'common.inactive')) ?></span></td>
                        <td class="actions">
                            <a class="btn btn--sm" href="<?= e(url('/tables/' . $table->id . '/edit')) ?>"><?= icon('pencil', 'icon--sm') ?><?= e(__('common.edit')) ?></a>
                            <form method="post" action="<?= e(url('/tables/' . $table->id . '/delete')) ?>" data-confirm="<?= e(__('common.delete_confirm')) ?>" data-confirm-label="<?= e(__('common.delete')) ?>">
                                <?= csrf_field() ?>
                                <button class="btn btn--sm btn--danger btn--icon" type="submit" aria-label="<?= e(__('common.delete')) ?>"><?= icon('trash-2', 'icon--sm') ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <?php endif ?>
    </div>
    <form class="card" method="post" action="<?= e(url('/tables')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="card__head"><h2><?= e(__('tables.add')) ?></h2></div>
        <div class="card__body form">
            <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.name'), 'attrs' => 'required maxlength="40"', 'hint' => __('tables.name_hint')]) ?>
            <?= $this->partial('partials/field', ['name' => 'seats', 'label' => __('attributes.seats'), 'type' => 'number', 'value' => 4, 'attrs' => 'required min="1" max="50"']) ?>
            <button class="btn btn--primary btn--block" type="submit"><?= icon('plus') ?><?= e(__('common.add')) ?></button>
        </div>
    </form>
</div>
