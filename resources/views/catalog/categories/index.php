<?php $this->extend('layouts/app') ?>
<?php $this->section('title') ?><?= e(__('nav.categories')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', ['title' => __('catalog.categories_title'), 'subtitle' => __('catalog.categories_subtitle')]) ?>
<div class="grid-3">
    <div class="card">
        <?php if ($categories === []): ?>
            <div class="empty"><?= icon('layers') ?><h3><?= e(__('catalog.no_categories')) ?></h3></div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr>
                    <th><?= e(__('attributes.name')) ?></th>
                    <th class="num"><?= e(__('catalog.items_count')) ?></th>
                    <th class="num"><?= e(__('attributes.sort_order')) ?></th>
                    <th><?= e(__('staff.status')) ?></th>
                    <th class="actions"><span class="visually-hidden"><?= e(__('common.actions')) ?></span></th>
                </tr></thead>
                <tbody>
                <?php foreach ($categories as $category): ?>
                    <tr>
                        <td class="cell-title"><a href="<?= e(url('/catalog/items', ['category' => $category->id])) ?>"><?= e($category->name) ?></a></td>
                        <td class="num"><?= e($category->itemsCount) ?></td>
                        <td class="num muted"><?= e($category->sortOrder) ?></td>
                        <td><span class="badge <?= $category->isActive ? 'badge--success' : 'badge--muted' ?>"><?= e(__($category->isActive ? 'catalog.visible' : 'catalog.hidden')) ?></span></td>
                        <td class="actions">
                            <a class="btn btn--sm" href="<?= e(url('/catalog/categories/' . $category->id . '/edit')) ?>"><?= icon('pencil', 'icon--sm') ?><?= e(__('common.edit')) ?></a>
                            <?php if ($category->itemsCount === 0): ?>
                                <form method="post" action="<?= e(url('/catalog/categories/' . $category->id . '/delete')) ?>" data-confirm="<?= e(__('common.delete_confirm')) ?>" data-confirm-label="<?= e(__('common.delete')) ?>">
                                    <?= csrf_field() ?>
                                    <button class="btn btn--sm btn--danger btn--icon" type="submit" aria-label="<?= e(__('common.delete')) ?>"><?= icon('trash-2', 'icon--sm') ?></button>
                                </form>
                            <?php endif ?>
                        </td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <?php endif ?>
    </div>
    <form class="card" method="post" action="<?= e(url('/catalog/categories')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="card__head"><h2><?= e(__('catalog.add_category')) ?></h2></div>
        <div class="card__body form">
            <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.name'), 'attrs' => 'required maxlength="80"']) ?>
            <?= $this->partial('partials/field', ['name' => 'sort_order', 'label' => __('attributes.sort_order'), 'type' => 'number', 'attrs' => 'min="0" max="9999"', 'hint' => __('catalog.sort_hint')]) ?>
            <button class="btn btn--primary btn--block" type="submit"><?= icon('plus') ?><?= e(__('common.add')) ?></button>
        </div>
    </form>
</div>
