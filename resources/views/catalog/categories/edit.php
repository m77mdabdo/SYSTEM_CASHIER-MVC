<?php $this->extend('layouts/app') ?>
<?php $this->section('title') ?><?= e(__('catalog.edit_category')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', ['title' => __('catalog.edit_category'), 'subtitle' => $category->name]) ?>
<form class="card narrow" method="post" action="<?= e(url('/catalog/categories/' . $category->id)) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="card__body form">
        <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.name'), 'value' => $category->name, 'attrs' => 'required maxlength="80"']) ?>
        <?php if ($stations !== []): ?>
            <?php $stationOptions = ['' => __('catalog.station_all')];
            foreach ($stations as $station) {
                $stationOptions[(string) $station->id] = $station->name;
            } ?>
            <?= $this->partial('partials/field', ['name' => 'station_id', 'label' => __('catalog.station'), 'type' => 'select', 'options' => $stationOptions, 'value' => (string) $category->stationId, 'hint' => __('catalog.station_hint')]) ?>
        <?php endif ?>
        <?= $this->partial('partials/field', ['name' => 'sort_order', 'label' => __('attributes.sort_order'), 'type' => 'number', 'value' => $category->sortOrder, 'attrs' => 'min="0" max="9999"']) ?>
        <input type="hidden" name="is_active" value="0">
        <label class="switch">
            <input type="checkbox" name="is_active" value="1" <?= old('is_active', $category->isActive ? '1' : '0') === '1' ? 'checked' : '' ?>>
            <span class="switch__track"></span><?= e(__('catalog.show_on_pos')) ?>
        </label>
    </div>
    <div class="card__foot form-actions">
        <a class="btn" href="<?= e(url('/catalog/categories')) ?>"><?= e(__('common.cancel')) ?></a>
        <button class="btn btn--primary" type="submit"><?= e(__('common.save_changes')) ?></button>
    </div>
</form>
