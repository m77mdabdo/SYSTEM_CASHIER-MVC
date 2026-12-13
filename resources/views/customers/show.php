<?php
/** @var \App\Modules\Customers\Domain\Customer $customer */
/** @var list<array{id: int, number: string, placed_at: string, total_minor: int, status: string, is_paid: bool}> $orders */
$this->extend('layouts/app');
$title = $customer->name ?? __('customers.no_name');
?>
<?php $this->section('title') ?><?= e($title) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', [
    'title' => $title,
    'subtitle' => $customer->phone,
    'actions' => '<a class="btn" href="' . e(url('/customers')) . '">' . e(__('customers.title')) . '</a>',
]) ?>
<div class="stats">
    <div class="stat"><p class="stat__label"><?= e(__('customers.visits')) ?></p><p class="stat__value"><?= e(number_format($customer->visits)) ?></p></div>
    <div class="stat"><p class="stat__label"><?= e(__('customers.spent')) ?></p><p class="stat__value"><?= e(money($customer->spentMinor)) ?></p><p class="stat__meta"><?= e(__('customers.average', ['amount' => money($customer->visits > 0 ? intdiv($customer->spentMinor, $customer->visits) : 0)])) ?></p></div>
    <div class="stat"><p class="stat__label"><?= e(__('customers.last_visit')) ?></p><p class="stat__value"><?= $customer->lastVisit !== null ? e(local_time($customer->lastVisit, 'Y-m-d')) : '—' ?></p></div>
</div>
<div class="grid-3">
    <section class="card">
        <div class="card__head"><h2><?= e(__('customers.orders')) ?></h2></div>
        <?php if ($orders === []): ?>
            <div class="card__body muted"><?= e(__('customers.no_orders')) ?></div>
        <?php else: ?>
            <table class="table table--compact">
                <tbody>
                <?php foreach ($orders as $order): ?>
                    <tr>
                        <td><a class="row-link" href="<?= e(url('/orders/' . $order['id'])) ?>"><span class="stub stub--sm"><span class="stub__number">#<?= e($order['number']) ?></span></span></a></td>
                        <td class="num muted"><?= e(local_time($order['placed_at'], 'Y-m-d H:i')) ?></td>
                        <td><?= $this->partial('orders/partials/status', ['status' => \App\Modules\Orders\Domain\OrderStatus::from($order['status'])]) ?><?= $order['is_paid'] ? '' : ' <span class="badge badge--warn">' . e(__('orders.unpaid')) . '</span>' ?></td>
                        <td class="num cell-title"><?= e(money($order['total_minor'])) ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        <?php endif ?>
    </section>
    <form class="card" method="post" action="<?= e(url('/customers/' . $customer->id)) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="card__head"><h2><?= e(__('common.edit')) ?></h2></div>
        <div class="card__body form">
            <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.name'), 'value' => $customer->name, 'attrs' => 'maxlength="80"']) ?>
            <?= $this->partial('partials/field', ['name' => 'notes', 'label' => __('customers.notes'), 'type' => 'textarea', 'value' => $customer->notes, 'attrs' => 'maxlength="255" rows="3"', 'hint' => __('customers.notes_hint')]) ?>
            <button class="btn btn--primary btn--block" type="submit"><?= e(__('common.save')) ?></button>
        </div>
    </form>
</div>
