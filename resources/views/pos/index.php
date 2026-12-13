<?php
/**
 * @var \App\Modules\Tenancy\Domain\Restaurant $restaurant
 * @var list<\App\Modules\Catalog\Domain\Category> $categories
 * @var list<\App\Modules\Catalog\Domain\MenuItem> $items
 * @var list<\App\Modules\Catalog\Domain\ModifierGroup> $modifierGroups
 * @var array<int, list<int>> $itemGroups
 * @var list<\App\Modules\Tables\Domain\DiningTable> $tables
 * @var \App\Modules\Terminals\Domain\Device|null $device
 * @var \App\Modules\Shifts\Domain\Shift|null $shift
 */
$this->extend('layouts/pos');
$currency = __('currency.' . $restaurant->currency);
$categoryHue = [];
foreach ($categories as $i => $category) {
    $categoryHue[$category->id] = $i % 8;
}
$data = [
    'categories' => array_map(static fn ($c) => ['id' => $c->id, 'name' => $c->name, 'hue' => $categoryHue[$c->id]], $categories),
    'items' => array_map(static fn ($i) => [
        'id' => $i->id, 'category_id' => $i->categoryId, 'name' => $i->name, 'sku' => $i->sku,
        'price' => $i->priceMinor, 'groups' => $itemGroups[$i->id] ?? [], 'hue' => $categoryHue[$i->categoryId] ?? 0,
    ], $items),
    'modifier_groups' => array_map(static fn ($g) => [
        'id' => $g->id, 'name' => $g->name, 'min' => $g->minSelect, 'max' => $g->maxSelect,
        'options' => array_map(static fn ($m) => ['id' => $m->id, 'name' => $m->name, 'price' => $m->priceMinor], $g->available()),
    ], $modifierGroups),
    'tables' => array_map(static fn ($t) => ['id' => $t->id, 'name' => $t->name, 'seats' => $t->seats], $tables),
    'tax_rate_bps' => $restaurant->taxRateBps,
    'prices_include_tax' => $restaurant->pricesIncludeTax,
    'currency' => $currency,
    'icons' => url('assets/img/icons.svg'),
    'storage_key' => 'pos.draft.' . $restaurant->id . '.' . auth()->id,
    'outbox_key' => 'pos.outbox.' . $restaurant->id . '.' . auth()->id,
    'printer_key' => 'pos.printer.' . $restaurant->id,
    'auto_print' => $restaurant->autoPrint,
    // What a receipt printed offline needs (the server one has the order number and is final).
    'receipt' => [
        'name' => $restaurant->name, 'vat_number' => $restaurant->vatNumber, 'address' => $restaurant->address,
        'phone' => $restaurant->phone, 'footer' => $restaurant->receiptFooter, 'width' => $restaurant->receiptWidth,
    ],
    'can' => ['discount' => can('orders.discount'), 'void' => can('orders.cancel')],
    'urls' => [
        'orders' => url('/pos/orders'),
        'tickets' => url('/pos/tickets'),
        'approvers' => url('/pos/approvers'),
        'customers' => url('/pos/customers'),
        'receipt_data' => url('/orders/__ID__/receipt.json'),
        'drawer' => url('/pos/drawer'),
    ],
];
foreach (['add_items', 'empty_cart', 'pay', 'paying', 'change_due', 'order_placed', 'print', 'new_order', 'clear', 'clear_confirm',
    'pick_table', 'note_placeholder', 'insufficient', 'exact', 'items_count', 'remove', 'busy', 'no_match', 'offline_retry',
    'cancel', 'mods_pick', 'mods_range', 'mods_optional', 'mods_add', 'send', 'send_more', 'sent', 'round', 'takeaway', 'dine_in',
    'table', 'guests', 'customer', 'discount', 'discount_remove', 'percent', 'amount', 'apply', 'void', 'void_title', 'void_reasons',
    'reason', 'approval_title', 'approval_hint', 'approver', 'pin', 'approve', 'print_bill', 'total_due', 'remaining', 'paid_so_far',
    'cash', 'card', 'split', 'add_tender', 'complete_payment', 'tendered', 'free', 'occupied', 'min_ago', 'no_tickets', 'no_tables',
    'open_ticket', 'ticket_for', 'conflict', 'saved_send', 'payment_done', 'items_total', 'subtotal', 'vat', 'total', 'new_items',
    'unsent', 'discard_changes', 'change_label', 'table_required', 'pay_later', 'seats', 'no_approvers', 'phone', 'customer_returning', 'customer_new',
    'outbox_pending', 'outbox_failed', 'outbox_title', 'outbox_saved', 'outbox_saved_hint', 'outbox_sent', 'outbox_retry',
    'outbox_discard', 'outbox_discard_confirm', 'outbox_waiting', 'offline_receipt_title', 'offline_receipt_ref', 'offline_receipt_note',
    'vat_number', 'qty', 'paid_cash', 'paid_card', 'print_offline', 'printer_title', 'printer_connected', 'printer_none',
    'printer_connect', 'printer_forget', 'printer_test', 'printer_baud', 'printer_cut', 'printer_drawer', 'printer_open_drawer',
    'printer_unsupported', 'printer_failed', 'printer_hint'] as $key) {
    $data['strings']['pos.' . $key] = __('pos.' . $key, ['rate' => $restaurant->taxRatePercent()]);
}
$this->share('jsStrings', $data['strings']);
unset($data['strings']);
?>
<?php $this->section('status') ?>
    <button class="pbar__chip" type="button" id="pos-outbox" hidden><?= icon('wifi-off', 'icon--sm') ?><span id="pos-outbox-label"></span></button>
    <?php if ($device?->registerId !== null): ?>
        <a class="pbar__chip" href="<?= e(url('/shift')) ?>" data-full>
            <span class="dot <?= $shift !== null ? 'dot--ok' : 'dot--warn' ?>" aria-hidden="true"></span>
            <span><bdi><?= e((string) $device->registerName) ?></bdi> · <?= e($shift !== null ? __('shifts.shift_open_short', ['time' => local_time($shift->openedAt, 'H:i')]) : __('shifts.no_shift_short')) ?></span>
        </a>
    <?php endif ?>
<?php $this->end() ?>
<?= json_script('pos-data', $data) ?>

<?php if ($device?->registerId !== null && $shift === null): ?>
    <div class="pos-gate" role="alert">
        <div class="pos-gate__card">
            <span class="pos-gate__icon" aria-hidden="true"><?= icon('wallet') ?></span>
            <h2><?= e(__('shifts.gate_title', ['register' => (string) $device->registerName])) ?></h2>
            <p><?= e(__('shifts.gate_body')) ?></p>
            <a class="btn btn--primary btn--lg" href="<?= e(url('/shift')) ?>" data-full><?= e(__('shifts.open_shift')) ?></a>
        </div>
    </div>
<?php endif ?>

<main class="pos" id="pos" data-view="order">
    <!-- New order / ticket being edited -->
    <section class="pos__menu" data-pane="order" aria-label="<?= e(__('pos.menu')) ?>">
        <nav class="rail" id="pos-categories" aria-label="<?= e(__('nav.categories')) ?>">
            <button class="rail__item" type="button" data-category="" aria-pressed="true"><span class="rail__swatch rail__swatch--all"></span><?= e(__('common.all')) ?></button>
            <?php foreach ($categories as $category): ?>
                <button class="rail__item" type="button" data-category="<?= e($category->id) ?>" aria-pressed="false"><span class="rail__swatch hue-<?= $categoryHue[$category->id] ?>"></span><?= e($category->name) ?></button>
            <?php endforeach ?>
        </nav>
        <div class="menu">
            <div class="menu__search">
                <?= icon('search', 'icon--sm') ?>
                <input class="input" type="search" id="pos-search" placeholder="<?= e(__('pos.search')) ?>" autocomplete="off" aria-label="<?= e(__('pos.search')) ?>">
                <span class="kbd" aria-hidden="true">/</span>
            </div>
            <div class="menu__grid" id="pos-grid" aria-live="polite">
                <?php if ($items === []): ?>
                    <div class="empty"><?= icon('utensils') ?><h3><?= e(__('catalog.no_items')) ?></h3>
                        <?php if (can('catalog.manage')): ?><a class="btn btn--primary" href="<?= e(url('/catalog/items/create')) ?>" data-full><?= e(__('catalog.add_item')) ?></a><?php endif ?>
                    </div>
                <?php endif ?>
            </div>
        </div>
    </section>

    <!-- Floor: every table, free or with its open ticket -->
    <section class="pos__floor" data-pane="tables" hidden aria-label="<?= e(__('pos.view_tables')) ?>">
        <div class="floor" id="pos-floor"></div>
    </section>

    <!-- Every unpaid ticket (tables and pickups) -->
    <section class="pos__floor" data-pane="tickets" hidden aria-label="<?= e(__('pos.view_tickets')) ?>">
        <div class="ticket-list" id="pos-tickets"></div>
    </section>

    <!-- The ticket: a receipt you build -->
    <aside class="ticket" id="pos-ticket" aria-label="<?= e(__('pos.current_order')) ?>">
        <header class="ticket__head">
            <div class="ticket__title">
                <span class="stub stub--sm"><span class="stub__number" id="pos-number"><?= e(__('pos.new_order')) ?></span></span>
                <span class="ticket__where" id="pos-where"></span>
            </div>
            <button class="btn btn--ghost btn--sm" type="button" id="pos-clear"><?= icon('x', 'icon--sm') ?><span id="pos-clear-label"><?= e(__('pos.clear')) ?></span></button>
        </header>
        <div class="ticket__setup" id="pos-setup">
            <div class="segmented segmented--block" role="group" aria-label="<?= e(__('orders.type')) ?>">
                <button type="button" data-type="takeaway" aria-pressed="true"><?= icon('package', 'icon--sm') ?><?= e(__('orders.type_takeaway')) ?></button>
                <button type="button" data-type="dine_in" aria-pressed="false"><?= icon('armchair', 'icon--sm') ?><?= e(__('orders.type_dine_in')) ?></button>
            </div>
            <div class="ticket__fields" id="pos-dine" hidden>
                <label class="visually-hidden" for="pos-table"><?= e(__('orders.table')) ?></label>
                <select class="select" id="pos-table"></select>
                <label class="visually-hidden" for="pos-guests"><?= e(__('pos.guests')) ?></label>
                <input class="input" id="pos-guests" type="number" min="1" max="99" inputmode="numeric" placeholder="<?= e(__('pos.guests')) ?>">
            </div>
            <div class="ticket__fields ticket__fields--customer">
                <label class="visually-hidden" for="pos-phone"><?= e(__('pos.phone')) ?></label>
                <input class="input" id="pos-phone" type="tel" inputmode="tel" maxlength="20" autocomplete="off" dir="ltr" placeholder="<?= e(__('pos.phone')) ?>">
                <label class="visually-hidden" for="pos-customer"><?= e(__('pos.customer')) ?></label>
                <input class="input" id="pos-customer" maxlength="80" autocomplete="off" placeholder="<?= e(__('pos.customer')) ?>">
            </div>
            <p class="ticket__hint" id="pos-customer-hint" aria-live="polite" hidden></p>
        </div>

        <ol class="lines" id="pos-lines"></ol>

        <footer class="ticket__foot">
            <dl class="sums" id="pos-sums"></dl>
            <div class="ticket__tools">
                <button class="btn" type="button" id="pos-discount"><?= icon('percent', 'icon--sm') ?><?= e(__('pos.discount')) ?></button>
                <button class="btn" type="button" id="pos-bill" hidden><?= icon('printer', 'icon--sm') ?><?= e(__('pos.print_bill')) ?></button>
            </div>
            <div class="ticket__actions">
                <button class="btn btn--lg" type="button" id="pos-send" hidden><?= icon('chef-hat', 'icon--sm') ?><span id="pos-send-label"><?= e(__('pos.send')) ?></span></button>
                <button class="btn btn--accent btn--lg pay-btn" type="button" id="pos-pay" disabled>
                    <span><?= e(__('pos.pay')) ?></span><span class="num" id="pos-pay-total"></span>
                </button>
            </div>
        </footer>
    </aside>
</main>
