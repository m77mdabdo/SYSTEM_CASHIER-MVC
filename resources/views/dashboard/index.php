<?php
use App\Core\Support\Money;
use App\Core\View\BarChart;

$this->extend('layouts/app');
$points = [];
foreach ($days as $day => $row) {
    $date = new DateTimeImmutable($day);
    $points[] = [
        'label' => $date->format('d/m'),
        'value' => $row['gross'],
        'tip' => $date->format('Y-m-d') . ' — ' . money($row['gross']) . ' · ' . __('dashboard.orders_n', ['count' => $row['orders']]),
    ];
}
$maxTop = $topItems === [] ? 0 : max(array_column($topItems, 'quantity'));
?>
<?php $this->section('title') ?><?= e(__('nav.dashboard')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', [
    'title' => __('dashboard.greeting', ['name' => auth()->name]),
    'subtitle' => __('dashboard.subtitle'),
    'actions' => '<a class="btn btn--accent" href="' . e(url('/pos')) . '">' . icon('monitor') . e(__('nav.pos')) . '</a>',
]) ?>
<div class="stack">
    <div class="stats">
        <div class="card stat">
            <p class="stat__label"><?= icon('wallet', 'icon--sm') ?><?= e(__('dashboard.sales_today')) ?></p>
            <p class="stat__value"><?= e(money($today['gross'])) ?></p>
            <p class="stat__meta"><?= $this->partial('partials/delta', ['change' => $salesChange, 'label' => __('dashboard.vs_yesterday')]) ?></p>
        </div>
        <div class="card stat">
            <p class="stat__label"><?= icon('receipt', 'icon--sm') ?><?= e(__('dashboard.orders_today')) ?></p>
            <p class="stat__value"><?= e(number_format($today['orders'])) ?></p>
            <p class="stat__meta"><?= $this->partial('partials/delta', ['change' => $ordersChange, 'label' => __('dashboard.vs_yesterday')]) ?></p>
        </div>
        <div class="card stat">
            <p class="stat__label"><?= icon('trending-up', 'icon--sm') ?><?= e(__('dashboard.average_ticket')) ?></p>
            <p class="stat__value"><?= e(money($today['average'])) ?></p>
            <p class="stat__meta"><?= e(__('dashboard.vat_collected', ['amount' => money($today['tax'])])) ?></p>
        </div>
        <a class="card stat" href="<?= e(url('/kitchen')) ?>">
            <p class="stat__label"><?= icon('chef-hat', 'icon--sm') ?><?= e(__('dashboard.open_orders')) ?></p>
            <p class="stat__value"><?= e($open) ?></p>
            <p class="stat__meta"><?= e(__('dashboard.open_orders_hint')) ?></p>
        </a>
    </div>

    <div class="grid-3">
        <section class="card">
            <div class="card__head"><h2><?= e(__('dashboard.sales_14_days')) ?> <span class="muted small">(<?= e(__('currency.' . tenant()->restaurant()->currency)) ?>)</span></h2><a class="btn btn--sm btn--ghost" href="<?= e(url('/reports')) ?>"><?= e(__('dashboard.full_report')) ?></a></div>
            <div class="card__body">
                <?= BarChart::render($points, static fn (int $v): string => number_format(intdiv($v, 100)), __('dashboard.sales_14_days'), 2) ?>
            </div>
        </section>
        <section class="card">
            <div class="card__head"><h2><?= e(__('dashboard.payment_mix')) ?></h2></div>
            <div class="card__body stack">
                <?= $this->partial('partials/payment_split', ['cash' => $today['cash'], 'card' => $today['card']]) ?>
                <?php if ($today['cancelled'] > 0): ?>
                    <p class="small muted"><?= e(__('dashboard.cancelled_today', ['count' => $today['cancelled'], 'amount' => money($today['cancelled_amount'])])) ?></p>
                <?php endif ?>
            </div>
        </section>
    </div>

    <div class="grid-2">
        <section class="card">
            <div class="card__head"><h2><?= e(__('dashboard.top_items_today')) ?></h2></div>
            <?php if ($topItems === []): ?>
                <div class="empty"><?= icon('utensils') ?><p><?= e(__('dashboard.no_sales_yet')) ?></p></div>
            <?php else: ?>
                <table class="table">
                    <tbody>
                    <?php foreach ($topItems as $item): ?>
                        <tr>
                            <td class="cell-title"><?= e($item['name']) ?></td>
                            <td class="grow"><?= $this->partial('partials/meter', ['value' => $item['quantity'], 'max' => $maxTop]) ?></td>
                            <td class="num"><?= e($item['quantity']) ?></td>
                            <td class="num muted"><?= e(money($item['gross'], false)) ?></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            <?php endif ?>
        </section>
        <section class="card">
            <div class="card__head"><h2><?= e(__('dashboard.latest_orders')) ?></h2><a class="btn btn--sm btn--ghost" href="<?= e(url('/orders')) ?>"><?= e(__('dashboard.all_orders')) ?></a></div>
            <?php if ($recent === []): ?>
                <div class="empty"><?= icon('receipt') ?><p><?= e(__('dashboard.no_sales_yet')) ?></p></div>
            <?php else: ?>
                <table class="table">
                    <tbody>
                    <?php foreach ($recent as $order): ?>
                        <tr>
                            <td><a class="cell-title num" href="<?= e(url('/orders/' . $order->id)) ?>">#<?= e($order->displayNumber()) ?></a></td>
                            <td class="num muted"><?= e(local_time($order->placedAt, 'H:i')) ?></td>
                            <td><?= $this->partial('orders/partials/status', ['status' => $order->status]) ?></td>
                            <td class="num cell-title"><?= e(money($order->totalMinor)) ?></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            <?php endif ?>
        </section>
    </div>
</div>
