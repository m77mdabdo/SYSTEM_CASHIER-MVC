<?php $this->extend('layouts/app') ?>
<?php $this->section('title') ?><?= e(__('orders.order')) ?> #<?= e($order->displayNumber()) ?><?php $this->end() ?>
<?php ob_start() ?>
    <a class="btn" href="<?= e(url('/orders/' . $order->id . '/receipt')) ?>" target="_blank" rel="noopener"><?= e(__('orders.print')) ?></a>
    <?php if ($order->status->value === 'ready' && can('pos.use')): ?>
        <form method="post" action="<?= e(url('/orders/' . $order->id . '/complete')) ?>"><?= csrf_field() ?>
            <button class="btn btn--primary" type="submit"><?= e(__('orders.complete')) ?></button>
        </form>
    <?php endif ?>
    <?php if (in_array($order->status->value, ['pending', 'preparing'], true) && can('orders.cancel')): ?>
        <form method="post" action="<?= e(url('/orders/' . $order->id . '/cancel')) ?>" data-confirm="<?= e(__('orders.cancel_confirm', ['number' => $order->displayNumber()])) ?>" data-confirm-label="<?= e(__('orders.cancel')) ?>" data-confirm-reason>
            <?= csrf_field() ?>
            <button class="btn btn--danger" type="submit"><?= e(__('orders.cancel')) ?></button>
        </form>
    <?php endif ?>
<?php $actions = (string) ob_get_clean() ?>
<?= $this->partial('partials/page_head', [
    'title' => __('orders.order') . ' #' . $order->displayNumber(),
    'subtitle' => local_time($order->placedAt, 'Y-m-d H:i') . ' · ' . __('orders.type_' . $order->type->value) . ($order->tableName ? ' · ' . $order->tableName : ''),
    'actions' => $actions,
]) ?>
<div class="grid-3">
    <div class="card">
        <div class="card__head"><h2><?= e(__('orders.items')) ?></h2><?= $this->partial('orders/partials/status', ['status' => $order->status]) ?></div>
        <table class="table">
            <thead><tr><th><?= e(__('catalog.item')) ?></th><th class="num"><?= e(__('orders.qty')) ?></th><th class="num"><?= e(__('orders.price')) ?></th><th class="num"><?= e(__('orders.amount')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($order->items as $item): ?>
                <tr>
                    <td><span class="cell-title"><?= e($item['name']) ?></span><?php if ($item['modifiers'] !== []): ?><br><span class="cell-sub"><?= e(implode(' · ', array_map(static fn ($m) => $m['name'] . ($m['price_minor'] > 0 ? ' +' . money($m['price_minor'], false) : ''), $item['modifiers']))) ?></span><?php endif ?><?php if ($item['note']): ?><br><span class="cell-sub"><?= e($item['note']) ?></span><?php endif ?></td>
                    <td class="num"><?= e($item['quantity']) ?></td>
                    <td class="num"><?= e(money($item['unit_price_minor'], false)) ?></td>
                    <td class="num cell-title"><?= e(money($item['line_total_minor'], false)) ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
        <div class="card__foot">
            <dl class="dl">
                <dt><?= e(__('orders.subtotal')) ?></dt><dd class="num"><?= e(money($order->subtotalMinor)) ?></dd>
                <dt><?= e(__('orders.vat', ['rate' => rtrim(rtrim(number_format($order->taxRateBps / 100, 2), '0'), '.')])) ?></dt><dd class="num"><?= e(money($order->taxMinor)) ?></dd>
                <dt class="cell-title"><?= e(__('orders.total')) ?></dt><dd class="num cell-title"><?= e(money($order->totalMinor)) ?></dd>
                <dt><?= e(__('orders.paid')) ?> (<?= e(__('orders.payment_' . $order->paymentMethod->value)) ?>)</dt><dd class="num"><?= e(money($order->paidMinor)) ?></dd>
                <dt><?= e(__('orders.change')) ?></dt><dd class="num"><?= e(money($order->changeMinor)) ?></dd>
            </dl>
        </div>
    </div>
    <div class="stack">
        <div class="card">
            <div class="card__head"><h2><?= e(__('orders.timeline')) ?></h2></div>
            <div class="card__body">
                <dl class="dl">
                    <?php foreach (['pending' => $order->placedAt, 'preparing' => $order->preparingAt, 'ready' => $order->readyAt, 'completed' => $order->completedAt, 'cancelled' => $order->cancelledAt] as $status => $at): ?>
                        <?php if ($at !== null): ?><dt><?= e(__('orders.status_' . $status)) ?></dt><dd class="num"><?= e(local_time($at, 'H:i:s')) ?></dd><?php endif ?>
                    <?php endforeach ?>
                    <dt><?= e(__('orders.cashier')) ?></dt><dd><?= e($order->cashierName ?? __('common.none')) ?></dd>
                </dl>
            </div>
        </div>
        <?php if ($order->note || $order->cancelReason): ?>
            <div class="card"><div class="card__body stack-sm">
                <?php if ($order->note): ?><p><strong><?= e(__('orders.note')) ?>:</strong> <?= e($order->note) ?></p><?php endif ?>
                <?php if ($order->cancelReason): ?><p class="alert alert--error"><?= e(__('orders.cancel_reason')) ?>: <?= e($order->cancelReason) ?></p><?php endif ?>
            </div></div>
        <?php endif ?>
    </div>
</div>
