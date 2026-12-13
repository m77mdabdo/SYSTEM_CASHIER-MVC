<?php /** @var list<\App\Modules\Catalog\Domain\ModifierGroup> $groups */ ?>
<?php $this->extend('layouts/app') ?>
<?php $this->section('title') ?><?= e(__('catalog.modifiers')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', ['title' => __('catalog.modifiers'), 'subtitle' => __('catalog.modifiers_subtitle')]) ?>
<div class="grid-3">
    <div class="stack">
        <?php if ($groups === []): ?>
            <div class="card"><div class="empty"><?= icon('layers') ?><h3><?= e(__('catalog.no_modifier_groups')) ?></h3><p><?= e(__('catalog.no_modifier_groups_hint')) ?></p></div></div>
        <?php endif ?>
        <?php foreach ($groups as $group): ?>
            <section class="card">
                <form class="card__head group-head" method="post" action="<?= e(url('/catalog/modifiers/' . $group->id)) ?>" novalidate>
                    <?= csrf_field() ?>
                    <label class="visually-hidden" for="group-<?= $group->id ?>"><?= e(__('attributes.name')) ?></label>
                    <input class="input group-head__name" id="group-<?= $group->id ?>" name="name" value="<?= e($group->name) ?>" required maxlength="60">
                    <label class="group-head__limit"><span><?= e(__('catalog.min_select')) ?></span><input class="input input--narrow num" name="min_select" type="number" min="0" max="20" value="<?= e($group->minSelect) ?>"></label>
                    <label class="group-head__limit"><span><?= e(__('catalog.max_select')) ?></span><input class="input input--narrow num" name="max_select" type="number" min="1" max="20" value="<?= e($group->maxSelect) ?>"></label>
                    <button class="btn btn--sm" type="submit"><?= e(__('common.save')) ?></button>
                    <button class="btn btn--sm btn--danger btn--icon" type="submit" form="delete-group-<?= $group->id ?>" aria-label="<?= e(__('common.delete')) ?>"><?= icon('trash-2', 'icon--sm') ?></button>
                </form>
                <form id="delete-group-<?= $group->id ?>" method="post" action="<?= e(url('/catalog/modifiers/' . $group->id . '/delete')) ?>" data-confirm="<?= e(__('catalog.group_delete_confirm')) ?>" data-confirm-label="<?= e(__('common.delete')) ?>" hidden><?= csrf_field() ?></form>
                <p class="group-rule"><?= e(__('catalog.rule_' . ($group->minSelect > 0 ? ($group->minSelect === $group->maxSelect ? 'exact' : 'range') : 'optional'), ['min' => $group->minSelect, 'max' => $group->maxSelect])) ?></p>
                <ul class="rows">
                    <?php foreach ($group->modifiers as $modifier): ?>
                        <li>
                            <form class="row-form" method="post" action="<?= e(url('/catalog/modifiers/options/' . $modifier->id)) ?>" novalidate>
                                <?= csrf_field() ?>
                                <label class="visually-hidden" for="mod-<?= $modifier->id ?>"><?= e(__('attributes.name')) ?></label>
                                <input class="input" id="mod-<?= $modifier->id ?>" name="name" value="<?= e($modifier->name) ?>" required maxlength="60">
                                <label class="visually-hidden" for="mod-price-<?= $modifier->id ?>"><?= e(__('attributes.price')) ?></label>
                                <input class="input input--price num" id="mod-price-<?= $modifier->id ?>" name="price" inputmode="decimal" dir="ltr" value="<?= e(money($modifier->priceMinor, false)) ?>">
                                <label class="checkbox"><input type="checkbox" name="is_available" value="1" <?= $modifier->isAvailable ? 'checked' : '' ?>> <?= e(__('catalog.available')) ?></label>
                                <button class="btn btn--sm" type="submit"><?= e(__('common.save')) ?></button>
                                <?php if (can('inventory.manage')): ?><a class="btn btn--sm btn--ghost" href="<?= e(url('/inventory/modifiers/' . $modifier->id)) ?>"><?= e(__('inventory.recipe')) ?></a><?php endif ?>
                                <button class="btn btn--sm btn--ghost btn--icon" type="submit" form="delete-mod-<?= $modifier->id ?>" aria-label="<?= e(__('common.delete')) ?>"><?= icon('x', 'icon--sm') ?></button>
                            </form>
                            <form id="delete-mod-<?= $modifier->id ?>" method="post" action="<?= e(url('/catalog/modifiers/options/' . $modifier->id . '/delete')) ?>" hidden><?= csrf_field() ?></form>
                        </li>
                    <?php endforeach ?>
                    <li>
                        <form class="row-form row-form--add" method="post" action="<?= e(url('/catalog/modifiers/' . $group->id . '/options')) ?>" novalidate>
                            <?= csrf_field() ?>
                            <label class="visually-hidden" for="new-mod-<?= $group->id ?>"><?= e(__('catalog.new_option')) ?></label>
                            <input class="input" id="new-mod-<?= $group->id ?>" name="name" required maxlength="60" placeholder="<?= e(__('catalog.new_option')) ?>">
                            <label class="visually-hidden" for="new-mod-price-<?= $group->id ?>"><?= e(__('attributes.price')) ?></label>
                            <input class="input input--price num" id="new-mod-price-<?= $group->id ?>" name="price" inputmode="decimal" dir="ltr" placeholder="0.00">
                            <button class="btn btn--sm" type="submit"><?= icon('plus', 'icon--sm') ?><?= e(__('common.add')) ?></button>
                        </form>
                    </li>
                </ul>
            </section>
        <?php endforeach ?>
    </div>
    <form class="card" method="post" action="<?= e(url('/catalog/modifiers')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="card__head"><h2><?= e(__('catalog.add_modifier_group')) ?></h2></div>
        <div class="card__body form">
            <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.name'), 'attrs' => 'required maxlength="60"', 'hint' => __('catalog.modifier_group_hint')]) ?>
            <div class="form-grid">
                <?= $this->partial('partials/field', ['name' => 'min_select', 'label' => __('catalog.min_select'), 'type' => 'number', 'value' => 0, 'attrs' => 'required min="0" max="20"']) ?>
                <?= $this->partial('partials/field', ['name' => 'max_select', 'label' => __('catalog.max_select'), 'type' => 'number', 'value' => 1, 'attrs' => 'required min="1" max="20"']) ?>
            </div>
            <p class="hint"><?= e(__('catalog.limits_hint')) ?></p>
            <button class="btn btn--primary btn--block" type="submit"><?= e(__('common.add')) ?></button>
        </div>
    </form>
</div>
