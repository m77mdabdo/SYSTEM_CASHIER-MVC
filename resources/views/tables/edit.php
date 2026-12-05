<?php $this->extend('layouts/app') ?>
<?php $this->section('title') ?><?= e(__('tables.edit')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', ['title' => __('tables.edit'), 'subtitle' => $table->name]) ?>
<form class="card narrow" method="post" action="<?= e(url('/tables/' . $table->id)) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="card__body form">
        <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.name'), 'value' => $table->name, 'attrs' => 'required maxlength="40"']) ?>
        <div class="form-grid">
            <?= $this->partial('partials/field', ['name' => 'seats', 'label' => __('attributes.seats'), 'type' => 'number', 'value' => $table->seats, 'attrs' => 'required min="1" max="50"']) ?>
            <?= $this->partial('partials/field', ['name' => 'sort_order', 'label' => __('attributes.sort_order'), 'type' => 'number', 'value' => $table->sortOrder, 'attrs' => 'min="0" max="9999"']) ?>
        </div>
        <input type="hidden" name="is_active" value="0">
        <label class="switch">
            <input type="checkbox" name="is_active" value="1" <?= old('is_active', $table->isActive ? '1' : '0') === '1' ? 'checked' : '' ?>>
            <span class="switch__track"></span><?= e(__('tables.in_use')) ?>
        </label>
    </div>
    <div class="card__foot form-actions">
        <a class="btn" href="<?= e(url('/tables')) ?>"><?= e(__('common.cancel')) ?></a>
        <button class="btn btn--primary" type="submit"><?= e(__('common.save_changes')) ?></button>
    </div>
</form>
