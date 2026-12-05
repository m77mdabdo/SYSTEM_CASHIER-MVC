<?php
$this->extend('layouts/app');
$strings = [];
foreach (['start', 'ready', 'served', 'new', 'preparing', 'ready_col', 'empty', 'min', 'dine_in', 'takeaway', 'sound_on', 'sound_off', 'offline', 'moved'] as $key) {
    $strings['kitchen.' . $key] = __('kitchen.' . $key);
}
$this->share('jsStrings', $strings);
?>
<?php $this->section('styles') ?><link rel="stylesheet" href="<?= e(asset('css/kds.css')) ?>"><?php $this->end() ?>
<?php $this->section('full_page') ?>1<?php $this->end() ?>
<?php $this->section('title') ?><?= e(__('nav.kitchen')) ?><?php $this->end() ?>
<?php $this->section('body_class') ?>kds-mode<?php $this->end() ?>
<?php $this->section('content_class') ?>content--kds<?php $this->end() ?>
<?php $this->section('actions') ?>
    <span class="kds__status" id="kds-status" aria-live="polite"></span>
    <?php if ($stations !== []): ?>
        <label class="visually-hidden" for="kds-station"><?= e(__('catalog.station')) ?></label>
        <select class="select select--sm" id="kds-station">
            <option value=""><?= e(__('catalog.station_all')) ?></option>
            <?php foreach ($stations as $station): ?>
                <option value="<?= e($station->id) ?>"><?= e($station->name) ?></option>
            <?php endforeach ?>
        </select>
    <?php endif ?>
    <button class="btn btn--ghost btn--sm" type="button" id="kds-sound" aria-pressed="false"><?= icon('bell-off', 'icon--sm') ?><span><?= e(__('kitchen.sound_off')) ?></span></button>
<?php $this->end() ?>
<?php $this->section('scripts') ?><script src="<?= e(asset('js/kitchen.js')) ?>" defer></script><?php $this->end() ?>
<?= json_script('kds-data', [
    'feed' => url('/kitchen/feed'),
    'advance' => url('/kitchen/orders/__ID__/advance'),
    'can_update' => can('kitchen.update'),
    'interval' => 4000,
    'storage_key' => 'kds.station.' . tenant()->id(),
]) ?>
<div class="kds" id="kds">
    <?php foreach (['pending' => 'kitchen.new', 'preparing' => 'kitchen.preparing', 'ready' => 'kitchen.ready_col'] as $status => $label): ?>
        <section class="kds__col kds__col--<?= e($status) ?>" aria-labelledby="col-<?= e($status) ?>">
            <header class="kds__col-head">
                <h2 id="col-<?= e($status) ?>"><?= e(__($label)) ?></h2>
                <span class="kds__count" data-count="<?= e($status) ?>">0</span>
            </header>
            <div class="kds__list" data-list="<?= e($status) ?>"></div>
        </section>
    <?php endforeach ?>
</div>
