<?php /** @var list<\App\Modules\Catalog\Domain\Station> $stations */ ?>
<?php $this->extend('layouts/app') ?>
<?php $this->section('title') ?><?= e(__('catalog.stations')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', ['title' => __('catalog.stations'), 'subtitle' => __('catalog.stations_subtitle')]) ?>
<div class="grid-3">
    <section class="card">
        <?php if ($stations === []): ?>
            <div class="empty"><?= icon('chef-hat') ?><h3><?= e(__('catalog.no_stations')) ?></h3><p><?= e(__('catalog.no_stations_hint')) ?></p></div>
        <?php else: ?>
            <ul class="rows">
                <?php foreach ($stations as $station): ?>
                    <li>
                        <form class="row-form" method="post" action="<?= e(url('/catalog/stations/' . $station->id)) ?>" novalidate>
                            <?= csrf_field() ?>
                            <label class="visually-hidden" for="station-<?= $station->id ?>"><?= e(__('attributes.name')) ?></label>
                            <input class="input" id="station-<?= $station->id ?>" name="name" value="<?= e($station->name) ?>" required maxlength="60">
                            <label class="visually-hidden" for="station-order-<?= $station->id ?>"><?= e(__('attributes.sort_order')) ?></label>
                            <input class="input input--narrow num" id="station-order-<?= $station->id ?>" name="sort_order" type="number" min="0" max="999" value="<?= e($station->sortOrder) ?>">
                            <button class="btn btn--sm" type="submit"><?= e(__('common.save')) ?></button>
                            <button class="btn btn--sm btn--danger btn--icon" type="submit" form="delete-station-<?= $station->id ?>" aria-label="<?= e(__('common.delete')) ?>"><?= icon('trash-2', 'icon--sm') ?></button>
                        </form>
                        <form id="delete-station-<?= $station->id ?>" method="post" action="<?= e(url('/catalog/stations/' . $station->id . '/delete')) ?>" data-confirm="<?= e(__('catalog.station_delete_confirm')) ?>" data-confirm-label="<?= e(__('common.delete')) ?>" hidden><?= csrf_field() ?></form>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </section>
    <form class="card" method="post" action="<?= e(url('/catalog/stations')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="card__head"><h2><?= e(__('catalog.add_station')) ?></h2></div>
        <div class="card__body form">
            <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.name'), 'attrs' => 'required maxlength="60"', 'hint' => __('catalog.station_name_hint')]) ?>
            <button class="btn btn--primary btn--block" type="submit"><?= e(__('common.add')) ?></button>
        </div>
    </form>
</div>
