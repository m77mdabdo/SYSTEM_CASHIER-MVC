<?php
$this->extend('layouts/app');
$currency = __('currency.' . $restaurant->currency);
$data = [
    'categories' => array_map(static fn ($c) => ['id' => $c->id, 'name' => $c->name], $categories),
    'items' => array_map(static fn ($i) => ['id' => $i->id, 'category_id' => $i->categoryId, 'name' => $i->name, 'sku' => $i->sku, 'price' => $i->priceMinor, 'groups' => $itemGroups[$i->id] ?? []], $items),
    'modifier_groups' => array_map(static fn ($g) => [
        'id' => $g->id, 'name' => $g->name, 'min' => $g->minSelect, 'max' => $g->maxSelect,
        'options' => array_map(static fn ($m) => ['id' => $m->id, 'name' => $m->name, 'price' => $m->priceMinor], $g->available()),
    ], $modifierGroups),
    'tables' => array_map(static fn ($t) => ['id' => $t->id, 'name' => $t->name, 'busy' => $t->openOrders > 0], $tables),
    'tax_rate_bps' => $restaurant->taxRateBps,
    'prices_include_tax' => $restaurant->pricesIncludeTax,
    'currency' => $currency,
    'endpoint' => url('/pos/orders'),
    'icons' => url('assets/img/icons.svg'),
    'storage_key' => 'pos.cart.' . $restaurant->id . '.' . auth()->id,
];
$jsStrings = [];
foreach (['add_items', 'empty_cart', 'pay', 'paying', 'change_due', 'order_placed', 'print', 'new_order', 'clear', 'clear_confirm',
          'pick_table', 'note_placeholder', 'insufficient', 'exact', 'items_count', 'remove', 'busy', 'no_match', 'offline_retry',
          'cancel', 'mods_pick', 'mods_range', 'mods_optional', 'mods_add'] as $key) {
    $jsStrings['pos.' . $key] = __('pos.' . $key);
}
$this->share('jsStrings', $jsStrings);
?>
<?php $this->section('styles') ?><link rel="stylesheet" href="<?= e(asset('css/pos.css')) ?>"><?php $this->end() ?>
<?php $this->section('full_page') ?>1<?php $this->end() ?>
<?php $this->section('title') ?><?= e(__('nav.pos')) ?><?php $this->end() ?>
<?php $this->section('content_class') ?>content--pos<?php $this->end() ?>
<?php $this->section('scripts') ?><script src="<?= e(asset('js/pos.js')) ?>" defer></script><?php $this->end() ?>
<?= json_script('pos-data', $data) ?>
<?php if ($device?->registerId !== null && $shift === null): ?>
    <div class="pos-gate" role="alert">
        <div class="pos-gate__card">
            <span class="pos-gate__icon" aria-hidden="true"><?= icon('wallet') ?></span>
            <h2><?= e(__('shifts.gate_title', ['register' => (string) $device->registerName])) ?></h2>
            <p><?= e(__('shifts.gate_body')) ?></p>
            <a class="btn btn--primary btn--lg" href="<?= e(url('/shift')) ?>"><?= e(__('shifts.open_shift')) ?></a>
        </div>
    </div>
<?php endif ?>
<div class="pos" id="pos">
    <section class="pos__menu" aria-label="<?= e(__('pos.menu')) ?>">
        <div class="pos__toolbar">
            <div class="pos__search">
                <?= icon('search', 'icon--sm') ?>
                <input class="input" type="search" id="pos-search" placeholder="<?= e(__('pos.search')) ?>" autocomplete="off" aria-label="<?= e(__('pos.search')) ?>">
                <span class="kbd" aria-hidden="true">/</span>
            </div>
            <?php if ($device?->registerId !== null): ?>
                <a class="btn btn--lg pos__shift" href="<?= e(url('/shift')) ?>">
                    <span class="dot <?= $shift !== null ? 'dot--ok' : 'dot--warn' ?>" aria-hidden="true"></span>
                    <span><?= e($shift !== null ? __('shifts.shift_open_short', ['time' => local_time($shift->openedAt, 'H:i')]) : __('shifts.no_shift_short')) ?></span>
                </a>
            <?php endif ?>
        </div>
        <div class="chips pos__cats" id="pos-categories" role="toolbar" aria-label="<?= e(__('nav.categories')) ?>">
            <button class="chip" type="button" data-category="" aria-pressed="true"><?= e(__('common.all')) ?></button>
            <?php foreach ($categories as $category): ?>
                <button class="chip" type="button" data-category="<?= e($category->id) ?>" aria-pressed="false"><?= e($category->name) ?></button>
            <?php endforeach ?>
        </div>
        <div class="pos__grid" id="pos-grid" aria-live="polite">
            <?php if ($items === []): ?>
                <div class="empty"><?= icon('utensils') ?><h3><?= e(__('catalog.no_items')) ?></h3>
                    <?php if (can('catalog.manage')): ?><a class="btn btn--primary" href="<?= e(url('/catalog/items/create')) ?>"><?= e(__('catalog.add_item')) ?></a><?php endif ?>
                </div>
            <?php endif ?>
        </div>
    </section>

    <a class="pos__jump" href="#pos-cart-section" id="pos-jump"><span><?= e(__('pos.current_order')) ?> · <span id="pos-jump-count">0</span></span><span class="num" id="pos-jump-total">0.00</span></a>

    <aside class="pos__cart" id="pos-cart-section" aria-label="<?= e(__('pos.current_order')) ?>">
        <div class="pos__cart-head">
            <div class="segmented" role="group" aria-label="<?= e(__('orders.type')) ?>">
                <button type="button" data-type="takeaway" aria-pressed="true"><?= icon('package', 'icon--sm') ?><?= e(__('orders.type_takeaway')) ?></button>
                <button type="button" data-type="dine_in" aria-pressed="false"><?= icon('armchair', 'icon--sm') ?><?= e(__('orders.type_dine_in')) ?></button>
            </div>
            <button class="btn btn--ghost btn--sm" type="button" id="pos-clear"><?= icon('rotate-ccw', 'icon--sm') ?><?= e(__('pos.clear')) ?></button>
        </div>
        <div class="pos__table" id="pos-table-wrap" hidden>
            <label class="label" for="pos-table"><?= e(__('orders.table')) ?></label>
            <select class="select" id="pos-table"></select>
        </div>

        <ol class="cart" id="pos-cart"></ol>

        <div class="pos__checkout">
            <dl class="pos__totals">
                <dt><?= e(__('orders.subtotal')) ?></dt><dd class="num" id="pos-subtotal">0.00</dd>
                <dt><?= e(__('orders.vat', ['rate' => $restaurant->taxRatePercent()])) ?></dt><dd class="num" id="pos-tax">0.00</dd>
                <dt class="pos__grand"><?= e(__('orders.total')) ?></dt><dd class="num pos__grand"><span id="pos-total">0.00</span> <small><?= e($currency) ?></small></dd>
            </dl>
            <div class="segmented segmented--block" role="group" aria-label="<?= e(__('orders.payment')) ?>">
                <button type="button" data-method="cash" aria-pressed="true"><?= icon('banknote', 'icon--sm') ?><?= e(__('orders.payment_cash')) ?></button>
                <button type="button" data-method="card" aria-pressed="false"><?= icon('credit-card', 'icon--sm') ?><?= e(__('orders.payment_card')) ?></button>
            </div>
            <div class="pos__cash" id="pos-cash">
                <div class="field">
                    <label class="label" for="pos-paid"><?= e(__('pos.cash_received')) ?></label>
                    <div class="input-group">
                        <input class="input pos__paid" id="pos-paid" inputmode="decimal" autocomplete="off" placeholder="0.00">
                        <span class="input-group__addon"><?= e($currency) ?></span>
                    </div>
                </div>
                <div class="pos__quick" id="pos-quick"></div>
                <p class="pos__change" id="pos-change" aria-live="polite"></p>
            </div>
            <button class="btn btn--accent btn--lg btn--block pos__pay" type="button" id="pos-pay" disabled>
                <span id="pos-pay-label"><?= e(__('pos.pay')) ?></span><span class="kbd">Ctrl ↵</span>
            </button>
        </div>
    </aside>
</div>
