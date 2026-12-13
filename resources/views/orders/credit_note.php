<?php
/** @var array{id: int, order_id: int, cash_minor: int, card_minor: int, total_minor: int, tax_minor: int, is_full: bool, reason: string, refunded_by: ?string, created_at: string} $refund */
/** @var list<array{name: string, quantity: int, amount_minor: int}> $lines */
/** @var \App\Modules\Orders\Domain\Order $order */
/** @var \App\Modules\Tenancy\Domain\Restaurant $restaurant */
?>
<!doctype html>
<html lang="<?= e(app(\App\Core\I18n\Translator::class)->locale()) ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(__('orders.credit_note')) ?> #<?= e($order->displayNumber()) ?>-R<?= e($refund['id']) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/receipt.css')) ?>">
    <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
    <?php if ($restaurant->receiptWidth === 58): ?><link rel="stylesheet" href="<?= e(asset('css/receipt-58.css')) ?>"><?php endif ?>
</head>
<body>
<div class="toolbar">
    <button class="tool" type="button" data-print><?= e(__('orders.print')) ?></button>
</div>
<main class="receipt">
    <header class="center">
        <h1><?= e($restaurant->name) ?></h1>
        <?php if ($restaurant->address): ?><p><?= e($restaurant->address) ?></p><?php endif ?>
        <?php if ($restaurant->vatNumber): ?><p><?= e(__('orders.vat_number')) ?>: <span class="ltr"><?= e($restaurant->vatNumber) ?></span></p><?php endif ?>
        <p class="doc-title"><?= e(__('orders.credit_note')) ?></p>
    </header>

    <div class="big-number">R<?= e($refund['id']) ?></div>
    <dl class="meta">
        <dt><?= e(__('orders.date')) ?></dt><dd class="ltr"><?= e(local_time($refund['created_at'], 'Y-m-d H:i')) ?></dd>
        <dt><?= e(__('orders.original_invoice')) ?></dt><dd class="ltr">#<?= e($order->displayNumber()) ?> · <?= e(local_time($order->paidAt ?? $order->placedAt, 'Y-m-d')) ?></dd>
        <dt><?= e(__('orders.refund_reason')) ?></dt><dd><?= e($refund['reason']) ?></dd>
        <dt><?= e(__('orders.refunded_by')) ?></dt><dd><?= e($refund['refunded_by'] ?? '') ?></dd>
    </dl>

    <table class="lines">
        <thead><tr><th><?= e(__('catalog.item')) ?></th><th class="n"><?= e(__('orders.qty')) ?></th><th class="n"><?= e(__('orders.amount')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($lines as $line): ?>
            <tr><td><?= e($line['name']) ?></td><td class="n"><?= e($line['quantity']) ?></td><td class="n"><?= e(money($line['amount_minor'], false)) ?></td></tr>
        <?php endforeach ?>
        </tbody>
    </table>

    <dl class="totals">
        <dt><?= e(__('orders.subtotal')) ?></dt><dd><?= e(money($refund['total_minor'] - $refund['tax_minor'], false)) ?></dd>
        <dt><?= e(__('orders.vat', ['rate' => rtrim(rtrim(number_format($order->taxRateBps / 100, 2), '0'), '.')])) ?></dt><dd><?= e(money($refund['tax_minor'], false)) ?></dd>
        <dt class="grand"><?= e(__('orders.refund_total')) ?></dt><dd class="grand"><?= e(money($refund['total_minor'])) ?></dd>
        <?php if ($refund['cash_minor'] > 0): ?><dt><?= e(__('orders.refund_cash')) ?></dt><dd><?= e(money($refund['cash_minor'], false)) ?></dd><?php endif ?>
        <?php if ($refund['card_minor'] > 0): ?><dt><?= e(__('orders.refund_card')) ?></dt><dd><?= e(money($refund['card_minor'], false)) ?></dd><?php endif ?>
    </dl>
    <footer class="center"><p><?= e(__('orders.credit_note_footer')) ?></p></footer>
</main>
<script src="<?= e(asset('js/receipt.js')) ?>" defer></script>
</body>
</html>
