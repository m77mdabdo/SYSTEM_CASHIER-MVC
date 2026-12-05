<?php
$this->extend('layouts/app');
$editing = $item !== null;
$options = [];
foreach ($categories as $category) {
    $options[$category->id] = $category->name . ($category->isActive ? '' : ' (' . __('catalog.hidden') . ')');
}
?>
<?php $this->section('title') ?><?= e(__($editing ? 'catalog.edit_item' : 'catalog.add_item')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', ['title' => __($editing ? 'catalog.edit_item' : 'catalog.add_item'), 'subtitle' => $editing ? $item->name : __('catalog.add_item_subtitle')]) ?>
<?php if ($categories === []): ?>
    <div class="alert alert--info"><span><?= e(__('catalog.need_category')) ?> <a class="cell-title" href="<?= e(url('/catalog/categories')) ?>"><?= e(__('catalog.add_category')) ?></a></span></div>
<?php else: ?>
<form class="card" method="post" action="<?= e(url($editing ? '/catalog/items/' . $item->id : '/catalog/items')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="card__body form">
        <div class="form-grid">
            <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.name'), 'value' => $item?->name, 'attrs' => 'required maxlength="120"']) ?>
            <?= $this->partial('partials/field', ['name' => 'category_id', 'label' => __('attributes.category_id'), 'type' => 'select', 'options' => $options, 'value' => $item?->categoryId]) ?>
            <?= $this->partial('partials/field', [
                'name' => 'price', 'label' => __('attributes.price'), 'type' => 'text',
                'value' => $item ? \App\Core\Support\Money::toDecimal($item->priceMinor) : '',
                'attrs' => 'required inputmode="decimal" pattern="\d+(\.\d{1,2})?" placeholder="0.00"',
                'addon' => __('currency.' . tenant()->restaurant()->currency),
                'hint' => tenant()->restaurant()->pricesIncludeTax ? __('catalog.price_incl_vat') : __('catalog.price_excl_vat'),
            ]) ?>
            <?= $this->partial('partials/field', ['name' => 'sku', 'label' => __('attributes.sku'), 'value' => $item?->sku, 'attrs' => 'maxlength="32" dir="ltr" autocomplete="off"', 'hint' => __('catalog.sku_hint')]) ?>
            <?= $this->partial('partials/field', ['name' => 'description', 'label' => __('attributes.description') . ' (' . __('common.optional') . ')', 'type' => 'textarea', 'value' => $item?->description, 'attrs' => 'maxlength="255" rows="2"', 'class' => 'span-2']) ?>
            <?= $this->partial('partials/field', ['name' => 'sort_order', 'label' => __('attributes.sort_order'), 'type' => 'number', 'value' => $item?->sortOrder ?? 0, 'attrs' => 'min="0" max="9999"']) ?>
        </div>
        <input type="hidden" name="is_available" value="0">
        <label class="switch">
            <input type="checkbox" name="is_available" value="1" <?= old('is_available', ($item?->isAvailable ?? true) ? '1' : '0') === '1' ? 'checked' : '' ?>>
            <span class="switch__track"></span><?= e(__('catalog.available_for_sale')) ?>
        </label>
        <?php if ($groups !== []): ?>
            <?php $picked = array_map('intval', (array) old('modifier_groups', $selectedGroups)); ?>
            <fieldset class="choice-list">
                <legend class="label"><?= e(__('catalog.modifier_groups')) ?></legend>
                <?php foreach ($groups as $group): ?>
                    <label class="checkbox">
                        <input type="checkbox" name="modifier_groups[]" value="<?= e($group->id) ?>" <?= in_array($group->id, $picked, true) ? 'checked' : '' ?>>
                        <span><?= e($group->name) ?> <span class="muted small">· <?= e(implode('، ', array_map(static fn ($m) => $m->name, $group->modifiers))) ?></span></span>
                    </label>
                <?php endforeach ?>
            </fieldset>
        <?php else: ?>
            <p class="hint"><?= e(__('catalog.no_groups_yet')) ?> <a class="link" href="<?= e(url('/catalog/modifiers')) ?>"><?= e(__('catalog.modifiers')) ?></a></p>
        <?php endif ?>
    </div>
    <div class="card__foot form-actions">
        <a class="btn" href="<?= e(url('/catalog/items')) ?>"><?= e(__('common.cancel')) ?></a>
        <button class="btn btn--primary" type="submit"><?= e(__($editing ? 'common.save_changes' : 'catalog.add_item')) ?></button>
    </div>
</form>
<?php endif ?>
