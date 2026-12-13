<?php $this->extend('layouts/app') ?>
<?php $this->section('title') ?><?= e(__('orders.order')) ?> #<?= e($order->displayNumber()) ?><?php $this->end() ?>
<?php ob_start() ?>
    <a class="btn" href="<?= e(url('/orders/' . $order->id . '/receipt')) ?>" target="_blank" rel="noopener"><?= e(__('orders.print')) ?></a>
    <?php if ($order->status->value === 'ready' && can('pos.use')): ?>
        <form method="post" action="<?= e(url('/orders/' . $order->id . '/complete')) ?>"><?= csrf_field() ?>
            <button class="btn btn--primary" type="submit"><?= e(__('orders.complete')) ?></button>
        </form>
    <?php endif ?>
    <?php if ($order->status->canTransitionTo(\App\Modules\Orders\Domain\OrderStatus::Cancelled) && can('orders.cancel')): ?>
        <?php $refunding = $order->isPaid ?>
        <?php if ($refunding): ?><a class="btn" href="<?= e(url('/orders/' . $order->id . '/refund')) ?>"><?= e(__('orders.refund_items')) ?></a><?php endif ?>
        <form method="post" action="<?= e(url('/orders/' . $order->id . '/cancel')) ?>" data-confirm="<?= e($refunding ? __('orders.refund_confirm', ['number' => $order->displayNumber(), 'amount' => money($order->totalMinor - $order->refundedMinor)]) : __('orders.cancel_confirm', ['number' => $order->displayNumber()])) ?>" data-confirm-label="<?= e(__($refunding ? 'orders.refund' : 'orders.cancel')) ?>" data-confirm-reason>
            <?= csrf_field() ?>
            <button class="btn btn--danger" type="submit"><?= e(__($refunding ? ($order->refundedMinor > 0 ? 'orders.refund_rest' : 'orders.refund') : 'orders.cancel')) ?></button>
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
                <tr class="<?= $item['voided'] ? 'is-voided' : '' ?>">
                    <td><span class="cell-title"><?= e($item['name']) ?></span><?php if ($item['modifiers'] !== []): ?><br><span class="cell-sub"><?= e(implode(' · ', array_map(static fn ($m) => $m['name'] . ($m['price_minor'] > 0 ? ' +' . money($m['price_minor'], false) : ''), $item['modifiers']))) ?></span><?php endif ?><?php if ($item['note']): ?><br><span class="cell-sub"><?= e($item['note']) ?></span><?php endif ?><?php if ($item['refunded_qty'] > 0 && ! $item['voided']): ?><br><span class="badge badge--warn"><?= e(__('orders.already_refunded', ['count' => $item['refunded_qty']])) ?></span><?php endif ?><?php if ($item['voided']): ?><br><span class="badge badge--danger"><?= e(__('orders.voided')) ?></span> <span class="cell-sub"><?= e((string) $item['void_reason']) ?></span><?php endif ?></td>
                    <td class="num"><?= e($item['quantity']) ?></td>
                    <td class="num"><?= e(money($item['unit_price_minor'], false)) ?></td>
                    <td class="num cell-title"><?= e(money($item['line_total_minor'], false)) ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
        <div class="card__foot">
            <dl class="dl">
                <?php if ($order->discountMinor > 0): ?>
                    <dt><?= e(__('orders.items_total')) ?></dt><dd class="num"><?= e(money($order->itemsTotalMinor)) ?></dd>
                    <dt><?= e(__('orders.discount')) ?><?= $order->discountReason ? ' · ' . e($order->discountReason) : '' ?></dt><dd class="num"><bdi dir="ltr">−<?= e(money($order->discountMinor, false)) ?></bdi></dd>
                <?php endif ?>
                <dt><?= e(__('orders.subtotal')) ?></dt><dd class="num"><?= e(money($order->subtotalMinor)) ?></dd>
                <dt><?= e(__('orders.vat', ['rate' => rtrim(rtrim(number_format($order->taxRateBps / 100, 2), '0'), '.')])) ?></dt><dd class="num"><?= e(money($order->taxMinor)) ?></dd>
                <dt class="cell-title"><?= e(__('orders.total')) ?></dt><dd class="num cell-title"><?= e(money($order->totalMinor)) ?></dd>
                <?php if (! $order->isPaid): ?>
                    <dt><?= e(__('orders.payment')) ?></dt><dd><span class="badge badge--warn"><?= e(__('orders.unpaid')) ?></span></dd>
                <?php else: ?>
                    <?php if ($order->cashMinor > 0): ?><dt><?= e(__('orders.payment_cash')) ?></dt><dd class="num"><?= e(money($order->cashMinor + $order->changeMinor)) ?></dd><?php endif ?>
                    <?php if ($order->cardMinor > 0): ?><dt><?= e(__('orders.payment_card')) ?></dt><dd class="num"><?= e(money($order->cardMinor)) ?></dd><?php endif ?>
                    <?php if ($order->changeMinor > 0): ?><dt><?= e(__('orders.change')) ?></dt><dd class="num"><?= e(money($order->changeMinor)) ?></dd><?php endif ?>
                <?php endif ?>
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
                    <?php if ($order->customerName !== null || $order->customerId !== null): ?>
                        <dt><?= e(__('customers.customer')) ?></dt>
                        <dd><?php if ($order->customerId !== null && can('customers.manage')): ?><a class="link" href="<?= e(url('/customers/' . $order->customerId)) ?>"><?= e($order->customerName ?? __('customers.no_name')) ?></a><?php else: ?><?= e((string) $order->customerName) ?><?php endif ?></dd>
                    <?php endif ?>
                </dl>
            </div>
        </div>
        <?php if ($refunds !== []): ?>
            <div class="card">
                <div class="card__head"><h2><?= e(__('orders.refund_title')) ?></h2><?php if ($order->status->value === 'cancelled'): ?><span class="badge badge--danger"><?= e(__('orders.refunded_badge')) ?></span><?php endif ?></div>
                <table class="table table--compact">
                    <tbody>
                    <?php foreach ($refunds as $r): ?>
                        <tr>
                            <td><span class="cell-title"><?= e(money($r['total_minor'])) ?></span><br><span class="cell-sub"><?= e(local_time($r['created_at'], 'Y-m-d H:i')) ?> · <?= e($r['refunded_by'] ?? '') ?></span><br><span class="cell-sub"><?= e($r['reason']) ?></span></td>
                            <td class="muted small"><?= $r['cash_minor'] > 0 ? e(__('orders.payment_cash')) . ' ' . e(money($r['cash_minor'], false)) : '' ?><?= $r['card_minor'] > 0 ? ' ' . e(__('orders.payment_card')) . ' ' . e(money($r['card_minor'], false)) : '' ?></td>
                            <td class="actions"><a class="btn btn--sm" href="<?= e(url('/refunds/' . $r['id'] . '/receipt')) ?>" target="_blank" rel="noopener"><?= icon('printer', 'icon--sm') ?><span class="visually-hidden"><?= e(__('orders.credit_note')) ?></span></a></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>
        <?php if ($order->note || $order->cancelReason): ?>
            <div class="card"><div class="card__body stack-sm">
                <?php if ($order->note): ?><p><strong><?= e(__('orders.note')) ?>:</strong> <?= e($order->note) ?></p><?php endif ?>
                <?php if ($order->cancelReason): ?><p class="alert alert--error"><?= e(__('orders.cancel_reason')) ?>: <?= e($order->cancelReason) ?></p><?php endif ?>
            </div></div>
        <?php endif ?>
    </div>
</div>
