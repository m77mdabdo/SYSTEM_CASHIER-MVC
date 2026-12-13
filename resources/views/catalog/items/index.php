<?php $this->extend('layouts/app') ?>
<?php $this->section('title') ?><?= e(__('nav.items')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', [
    'title' => __('catalog.items_title'),
    'subtitle' => __('catalog.items_subtitle'),
    'actions' => '<a class="btn btn--primary" href="' . e(url('/catalog/items/create')) . '">' . e(__('catalog.add_item')) . '</a>',
]) ?>
<div class="card">
    <form class="card__head filters" method="get" action="<?= e(url('/catalog/items')) ?>" role="search">
        <div class="field grow">
            <label class="visually-hidden" for="q"><?= e(__('common.search')) ?></label>
            <input class="input" id="q" type="search" name="q" value="<?= e($search) ?>" placeholder="<?= e(__('catalog.search_placeholder')) ?>">
        </div>
        <div class="field">
            <label class="visually-hidden" for="category"><?= e(__('attributes.category_id')) ?></label>
            <select class="select" id="category" name="category" data-autosubmit>
                <option value=""><?= e(__('catalog.all_categories')) ?></option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= e($category->id) ?>" <?= $categoryId === $category->id ? 'selected' : '' ?>><?= e($category->name) ?></option>
                <?php endforeach ?>
            </select>
        </div>
        <button class="btn" type="submit"><?= e(__('common.search')) ?></button>
    </form>
    <?php if ($page->items === []): ?>
        <div class="empty">
            <h3><?= e(__($search !== '' || $categoryId ? 'catalog.no_results' : 'catalog.no_items')) ?></h3>
            <?php if ($search === '' && ! $categoryId): ?><p><?= e(__('catalog.no_items_hint')) ?></p><?php endif ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr>
                    <th><?= e(__('catalog.item')) ?></th>
                    <th><?= e(__('attributes.category_id')) ?></th>
                    <th class="num"><?= e(__('attributes.price')) ?></th>
                    <th><?= e(__('catalog.availability')) ?></th>
                    <th class="actions"><span class="visually-hidden"><?= e(__('common.actions')) ?></span></th>
                </tr></thead>
                <tbody>
                <?php foreach ($page->items as $item): ?>
                    <tr>
                        <td>
                            <span class="cell-title"><?= e($item->name) ?></span><br>
                            <span class="cell-sub ltr"><?= e($item->sku) ?></span>
                        </td>
                        <td class="muted"><?= e($item->categoryName) ?></td>
                        <td class="num cell-title"><?= e(money($item->priceMinor)) ?></td>
                        <td>
                            <form method="post" action="<?= e(url('/catalog/items/' . $item->id . '/toggle')) ?>">
                                <?= csrf_field() ?>
                                <button class="badge <?= $item->isAvailable ? 'badge--ok' : 'badge--danger' ?> js-toggle" type="submit" title="<?= e(__('catalog.toggle_hint')) ?>">
                                    <?= e(__($item->isAvailable ? 'catalog.available' : 'catalog.sold_out')) ?>
                                </button>
                            </form>
                        </td>
                        <td class="actions">
                            <a class="btn btn--sm" href="<?= e(url('/catalog/items/' . $item->id . '/edit')) ?>"><?= e(__('common.edit')) ?></a>
                            <?php if (can('inventory.manage')): ?><a class="btn btn--sm" href="<?= e(url('/inventory/recipes/' . $item->id)) ?>"><?= e(__('inventory.recipe')) ?></a><?php endif ?>
                            <form method="post" action="<?= e(url('/catalog/items/' . $item->id . '/delete')) ?>" data-confirm="<?= e(__('catalog.delete_item_confirm', ['name' => $item->name])) ?>" data-confirm-label="<?= e(__('common.delete')) ?>">
                                <?= csrf_field() ?>
                                <button class="btn btn--sm btn--danger btn--icon" type="submit" aria-label="<?= e(__('common.delete')) ?>"><?= icon('trash-2', 'icon--sm') ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/pagination', ['page' => $page, 'path' => '/catalog/items', 'query' => array_filter(['q' => $search, 'category' => $categoryId])]) ?>
    <?php endif ?>
</div>
