<?php $this->extend('layouts/app') ?>
<?php $this->section('title') ?><?= e(__('nav.orders')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', [
    'title' => __('orders.title'),
    'subtitle' => __('orders.subtitle'),
    'actions' => can('pos.use') ? '<a class="btn btn--primary" href="' . e(url('/pos')) . '" data-full>' . e(__('nav.pos')) . '</a>' : '',
]) ?>
<div class="card">
    <form class="card__head filters" method="get" action="<?= e(url('/orders')) ?>">
        <div class="field">
            <label class="label" for="date"><?= e(__('orders.date')) ?></label>
            <input class="input" type="date" id="date" name="date" value="<?= e($filters['date']) ?>" data-autosubmit>
        </div>
        <div class="field">
            <label class="label" for="status"><?= e(__('orders.status')) ?></label>
            <select class="select" id="status" name="status" data-autosubmit>
                <option value=""><?= e(__('orders.any_status')) ?></option>
                <?php foreach (\App\Modules\Orders\Domain\OrderStatus::cases() as $status): ?>
                    <option value="<?= e($status->value) ?>" <?= $filters['status'] === $status->value ? 'selected' : '' ?>><?= e(__('orders.status_' . $status->value)) ?></option>
                <?php endforeach ?>
            </select>
        </div>
        <div class="field">
            <label class="label" for="number"><?= e(__('orders.search_number')) ?></label>
            <input class="input" type="number" id="number" name="number" min="1" value="<?= e($filters['number']) ?>">
        </div>
        <button class="btn" type="submit"><?= e(__('common.filter')) ?></button>
    </form>
    <?php if ($page->items === []): ?>
        <div class="empty"><h3><?= e(__('orders.empty')) ?></h3></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr>
                    <th><?= e(__('orders.number')) ?></th>
                    <th><?= e(__('orders.time')) ?></th>
                    <th><?= e(__('orders.type')) ?></th>
                    <th class="num"><?= e(__('orders.items')) ?></th>
                    <th class="num"><?= e(__('orders.total')) ?></th>
                    <th><?= e(__('orders.payment')) ?></th>
                    <th><?= e(__('orders.status')) ?></th>
                    <th><?= e(__('orders.cashier')) ?></th>
                    <th class="actions"><span class="visually-hidden"><?= e(__('common.actions')) ?></span></th>
                </tr></thead>
                <tbody>
                <?php foreach ($page->items as $order): ?>
                    <tr>
                        <td><a class="row-link" href="<?= e(url('/orders/' . $order->id)) ?>"><span class="stub stub--sm"><span class="stub__number">#<?= e($order->displayNumber()) ?></span></span></a></td>
                        <td class="num muted"><?= e(local_time($order->placedAt, 'H:i')) ?></td>
                        <td><?= e(__('orders.type_' . $order->type->value)) ?><?= $order->tableName ? ' · <span class="muted">' . e($order->tableName) . '</span>' : '' ?></td>
                        <td class="num"><?= e($order->itemCount()) ?></td>
                        <td class="num cell-title"><?= e(money($order->totalMinor)) ?></td>
                        <td class="secondary"><?= $order->isPaid ? e(__('orders.payment_' . ($order->paymentMethod?->value ?? 'cash'))) : '<span class="badge badge--warn">' . e(__('orders.unpaid')) . '</span>' ?></td>
                        <td><?= $this->partial('orders/partials/status', ['status' => $order->status]) ?></td>
                        <td class="muted"><?= e($order->cashierName ?? __('common.none')) ?></td>
                        <td class="actions">
                            <a class="btn btn--sm btn--icon" href="<?= e(url('/orders/' . $order->id . '/receipt')) ?>" target="_blank" rel="noopener" title="<?= e(__('orders.receipt')) ?>" aria-label="<?= e(__('orders.receipt')) ?>"><?= icon('printer', 'icon--sm') ?></a>
                            <a class="btn btn--sm" href="<?= e(url('/orders/' . $order->id)) ?>"><?= e(__('orders.view')) ?></a>
                        </td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/pagination', ['page' => $page, 'path' => '/orders', 'query' => array_filter($filters)]) ?>
    <?php endif ?>
</div>
