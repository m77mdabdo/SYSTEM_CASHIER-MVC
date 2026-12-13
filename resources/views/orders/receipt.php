<!doctype html>
<html lang="<?= e(app(\App\Core\I18n\Translator::class)->locale()) ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(__('orders.receipt')) ?> #<?= e($order->displayNumber()) ?></title>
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
        <?php if ($restaurant->phone): ?><p class="ltr"><?= e($restaurant->phone) ?></p><?php endif ?>
        <?php if ($restaurant->vatNumber): ?><p><?= e(__('orders.vat_number')) ?>: <span class="ltr"><?= e($restaurant->vatNumber) ?></span></p><?php endif ?>
        <p class="doc-title"><?= e(__($order->isPaid ? 'orders.receipt_title' : 'orders.bill_title')) ?></p>
    </header>

    <div class="big-number">#<?= e($order->displayNumber()) ?></div>
    <dl class="meta">
        <dt><?= e(__('orders.date')) ?></dt><dd class="ltr"><?= e(local_time($order->placedAt, 'Y-m-d H:i')) ?></dd>
        <dt><?= e(__('orders.type')) ?></dt><dd><?= e(__('orders.type_' . $order->type->value)) ?><?= $order->tableName ? ' · ' . e($order->tableName) : '' ?></dd>
        <dt><?= e(__('orders.cashier')) ?></dt><dd><?= e($order->cashierName ?? '') ?></dd>
    </dl>

    <table class="lines">
        <thead><tr><th><?= e(__('catalog.item')) ?></th><th class="n"><?= e(__('orders.qty')) ?></th><th class="n"><?= e(__('orders.amount')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($order->liveItems() as $item): ?>
            <tr>
                <td><?= e($item['name']) ?><?php foreach ($item['modifiers'] as $modifier): ?><small><?= e($modifier['name']) ?><?= $modifier['price_minor'] > 0 ? ' +' . e(money($modifier['price_minor'], false)) : '' ?></small><?php endforeach ?><?php if ($item['note']): ?><small><?= e($item['note']) ?></small><?php endif ?></td>
                <td class="n"><?= e($item['quantity']) ?> × <?= e(money($item['unit_price_minor'], false)) ?></td>
                <td class="n"><?= e(money($item['line_total_minor'], false)) ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>

    <dl class="totals">
        <?php if ($order->discountMinor > 0): ?>
            <dt><?= e(__('orders.items_total')) ?></dt><dd><?= e(money($order->itemsTotalMinor, false)) ?></dd>
            <dt><?= e(__('orders.discount')) ?></dt><dd class="ltr">-<?= e(money($order->discountMinor, false)) ?></dd>
        <?php endif ?>
        <dt><?= e(__('orders.subtotal')) ?></dt><dd><?= e(money($order->subtotalMinor, false)) ?></dd>
        <dt><?= e(__('orders.vat', ['rate' => rtrim(rtrim(number_format($order->taxRateBps / 100, 2), '0'), '.')])) ?></dt><dd><?= e(money($order->taxMinor, false)) ?></dd>
        <dt class="grand"><?= e(__('orders.total')) ?></dt><dd class="grand"><?= e(money($order->totalMinor)) ?></dd>
        <?php if ($order->isPaid): ?>
            <?php if ($order->cashMinor > 0): ?><dt><?= e(__('orders.payment_cash')) ?></dt><dd><?= e(money($order->cashMinor + $order->changeMinor, false)) ?></dd><?php endif ?>
            <?php if ($order->cardMinor > 0): ?><dt><?= e(__('orders.payment_card')) ?></dt><dd><?= e(money($order->cardMinor, false)) ?></dd><?php endif ?>
        <?php endif ?>
        <?php if ($order->changeMinor > 0): ?><dt><?= e(__('orders.change')) ?></dt><dd><?= e(money($order->changeMinor, false)) ?></dd><?php endif ?>
    </dl>

    <?php if ($order->status->value === 'cancelled'): ?><p class="center void"><?= e(__('orders.status_cancelled')) ?></p><?php endif ?>
    <?php if ($qr !== null): ?><img class="qr" src="<?= e($qr) ?>" alt="ZATCA QR"><?php endif ?>
    <footer class="center">
        <p><?= e($restaurant->receiptFooter ?: __('orders.thank_you')) ?></p>
    </footer>
</main>
<script src="<?= e(asset('js/receipt.js')) ?>" defer></script>
</body>
</html>
