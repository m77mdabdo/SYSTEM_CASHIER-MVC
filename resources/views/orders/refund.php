<?php
/** @var \App\Modules\Orders\Domain\Order $order */
$this->extend('layouts/app');
$cashLeft = $order->cashMinor - $order->refundedCashMinor;
$cardLeft = $order->cardMinor - $order->refundedCardMinor;
?>
<?php $this->section('title') ?><?= e(__('orders.refund_items')) ?> #<?= e($order->displayNumber()) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', [
    'title' => __('orders.refund_items') . ' · #' . $order->displayNumber(),
    'subtitle' => __('orders.refund_items_hint'),
    'actions' => '<a class="btn" href="' . e(url('/orders/' . $order->id)) . '">' . e(__('common.back')) . '</a>',
]) ?>
<form class="grid-3" method="post" action="<?= e(url('/orders/' . $order->id . '/refund')) ?>" novalidate>
    <?= csrf_field() ?>
    <section class="card">
        <table class="table">
            <thead><tr><th><?= e(__('catalog.item')) ?></th><th class="num"><?= e(__('orders.sold')) ?></th><th class="num"><?= e(__('orders.refund_qty')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($order->liveItems() as $item): ?>
                <?php $left = $item['quantity'] - $item['refunded_qty'] ?>
                <tr>
                    <td><span class="cell-title"><?= e($item['name']) ?></span><?php if ($item['modifiers'] !== []): ?><br><span class="cell-sub"><?= e(implode(' · ', array_column($item['modifiers'], 'name'))) ?></span><?php endif ?>
                        <?php if ($item['refunded_qty'] > 0): ?><br><span class="badge"><?= e(__('orders.already_refunded', ['count' => $item['refunded_qty']])) ?></span><?php endif ?></td>
                    <td class="num"><?= e($item['quantity']) ?> × <?= e(money($item['unit_price_minor'], false)) ?></td>
                    <td class="num">
                        <label class="visually-hidden" for="line-<?= $item['id'] ?>"><?= e(__('orders.refund_qty')) ?> <?= e($item['name']) ?></label>
                        <input class="input input--narrow num" id="line-<?= $item['id'] ?>" type="number" name="lines[<?= $item['id'] ?>]" min="0" max="<?= $left ?>" value="<?= e((string) old('lines.' . $item['id'], '0')) ?>" <?= $left === 0 ? 'disabled' : '' ?> inputmode="numeric">
                    </td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
        <?php if (error('lines')): ?><div class="card__body"><p class="field__error"><?= e(error('lines')) ?></p></div><?php endif ?>
    </section>
    <div class="card">
        <div class="card__head"><h2><?= e(__('orders.refund_title')) ?></h2></div>
        <div class="card__body form">
            <fieldset class="field stack-sm">
                <legend class="label"><?= e(__('orders.refund_method')) ?></legend>
                <label class="checkbox"><input type="radio" name="method" value="cash" <?= $cashLeft > 0 ? 'checked' : 'disabled' ?>> <span><?= e(__('orders.payment_cash')) ?> <span class="muted">(<?= e(money($cashLeft)) ?>)</span></span></label>
                <label class="checkbox"><input type="radio" name="method" value="card" <?= $cashLeft === 0 ? 'checked' : '' ?> <?= $cardLeft === 0 ? 'disabled' : '' ?>> <span><?= e(__('orders.payment_card')) ?> <span class="muted">(<?= e(money($cardLeft)) ?>)</span></span></label>
            </fieldset>
            <?= $this->partial('partials/field', ['name' => 'reason', 'label' => __('orders.refund_reason'), 'attrs' => 'required maxlength="255"']) ?>
            <p class="small muted"><?= e(__('orders.refund_amount_hint')) ?></p>
            <button class="btn btn--danger btn--block" type="submit"><?= e(__('orders.refund_items')) ?></button>
        </div>
    </div>
</form>
