<?php
$total = $cash + $card;
$cashPct = $total > 0 ? round($cash / $total * 100, 1) : 0;
$cardPct = $total > 0 ? 100 - $cashPct : 0;
?>
<div class="stack-sm">
    <?php if ($total > 0): ?>
        <svg class="split" viewBox="0 0 100 12" preserveAspectRatio="none" role="img" aria-label="<?= e(__('orders.payment_cash') . ' ' . $cashPct . '%, ' . __('orders.payment_card') . ' ' . $cardPct . '%') ?>">
            <?php $gap = ($cashPct > 0 && $cardPct > 0) ? 0.6 : 0; ?>
            <?php if ($cashPct > 0): ?><rect class="fill-cash" x="0" y="0" width="<?= e(max(0, $cashPct - $gap / 2)) ?>" height="12" rx="2"/><?php endif ?>
            <?php if ($cardPct > 0): ?><rect class="fill-card" x="<?= e($cashPct + $gap / 2) ?>" y="0" width="<?= e(max(0, $cardPct - $gap / 2)) ?>" height="12" rx="2"/><?php endif ?>
        </svg>
    <?php endif ?>
    <div class="row row--between small">
        <span><span class="swatch swatch--cash"></span> <?= e(__('orders.payment_cash')) ?> · <span class="num"><?= e($cashPct) ?>%</span></span>
        <span class="num cell-title"><?= e(money($cash)) ?></span>
    </div>
    <div class="row row--between small">
        <span><span class="swatch swatch--card"></span> <?= e(__('orders.payment_card')) ?> · <span class="num"><?= e($cardPct) ?>%</span></span>
        <span class="num cell-title"><?= e(money($card)) ?></span>
    </div>
</div>
