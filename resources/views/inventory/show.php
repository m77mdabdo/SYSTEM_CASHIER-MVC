<?php
/** @var \App\Modules\Inventory\Domain\Ingredient $ingredient */
/** @var list<array<string, mixed>> $movements */
use App\Core\Support\Money;
use App\Modules\Inventory\Domain\Quantity;
use App\Modules\Inventory\Services\StockService;

$this->extend('layouts/app');
$unit = __('inventory.unit_' . $ingredient->unit);
?>
<?php $this->section('title') ?><?= e($ingredient->name) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', [
    'title' => $ingredient->name,
    'subtitle' => __('inventory.on_hand') . ': ' . Quantity::format($ingredient->stockMilli) . ' ' . $unit,
    'actions' => '<a class="btn" href="' . e(url('/inventory')) . '">' . e(__('inventory.title')) . '</a>',
]) ?>
<div class="grid-3">
    <section class="card">
        <div class="card__head"><h2><?= e(__('inventory.history')) ?></h2></div>
        <?php if ($movements === []): ?>
            <div class="card__body muted"><?= e(__('inventory.no_history')) ?></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr>
                        <th><?= e(__('inventory.type')) ?></th>
                        <th class="num"><?= e(__('inventory.change')) ?></th>
                        <th class="num"><?= e(__('inventory.balance')) ?></th>
                        <th><?= e(__('inventory.note')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($movements as $m): ?>
                        <tr>
                            <td><span class="cell-title"><?= e(__('inventory.type_' . $m['type'])) ?></span><br><span class="cell-sub"><?= e(local_time($m['created_at'], 'Y-m-d H:i')) ?><?= $m['user'] !== null ? ' · ' . e($m['user']) : '' ?></span></td>
                            <td class="num"><bdi dir="ltr"><?= e(($m['qty_milli'] > 0 ? '+' : '') . Quantity::format($m['qty_milli'])) ?></bdi></td>
                            <td class="num cell-title"><bdi dir="ltr"><?= e(Quantity::format($m['balance_milli'])) ?></bdi></td>
                            <td class="muted">
                                <?php if ($m['order_id'] !== null): ?><a class="link" href="<?= e(url('/orders/' . $m['order_id'])) ?>"><?= e(__('inventory.order', ['number' => (string) $m['order_number']])) ?></a><?php endif ?>
                                <?= e((string) $m['note']) ?>
                            </td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>
    </section>
    <div class="stack">
        <form class="card" method="post" action="<?= e(url('/inventory/' . $ingredient->id . '/move')) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="card__head"><h2><?= e(__('inventory.record')) ?></h2></div>
            <div class="card__body form">
                <fieldset class="field stack-sm">
                    <legend class="label"><?= e(__('inventory.type')) ?></legend>
                    <?php foreach (StockService::MANUAL_TYPES as $type): ?>
                        <label class="checkbox"><input type="radio" name="type" value="<?= e($type) ?>" <?= (old('type') ?? 'purchase') === $type ? 'checked' : '' ?>> <span><strong><?= e(__('inventory.type_' . $type)) ?></strong> <span class="muted"><?= e(__('inventory.type_' . $type . '_hint')) ?></span></span></label>
                    <?php endforeach ?>
                </fieldset>
                <?= $this->partial('partials/field', ['name' => 'quantity', 'label' => __('inventory.quantity') . ' (' . $unit . ')', 'attrs' => 'required inputmode="decimal" dir="ltr"']) ?>
                <?= $this->partial('partials/field', ['name' => 'note', 'label' => __('inventory.note'), 'attrs' => 'maxlength="160"']) ?>
                <button class="btn btn--primary btn--block" type="submit"><?= e(__('inventory.record')) ?></button>
            </div>
        </form>
        <form class="card" method="post" action="<?= e(url('/inventory/' . $ingredient->id)) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="card__head"><h2><?= e(__('common.edit')) ?></h2></div>
            <div class="card__body form">
                <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.name'), 'value' => $ingredient->name, 'attrs' => 'required maxlength="120"']) ?>
                <?= $this->partial('partials/field', ['name' => 'low', 'label' => __('inventory.low') . ' (' . $unit . ')', 'value' => $ingredient->lowMilli > 0 ? Quantity::format($ingredient->lowMilli) : '', 'attrs' => 'inputmode="decimal" dir="ltr"']) ?>
                <?= $this->partial('partials/field', ['name' => 'cost', 'label' => __('inventory.cost_per_' . $ingredient->unit), 'value' => $ingredient->costMinor > 0 ? Money::format($ingredient->costMinor) : '', 'attrs' => 'inputmode="decimal" dir="ltr"']) ?>
                <label class="checkbox"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" <?= $ingredient->isActive ? 'checked' : '' ?>> <span><?= e(__('inventory.active')) ?></span></label>
                <button class="btn btn--block" type="submit"><?= e(__('common.save')) ?></button>
            </div>
        </form>
        <form method="post" action="<?= e(url('/inventory/' . $ingredient->id . '/delete')) ?>" data-confirm="<?= e(__('inventory.delete_confirm')) ?>" data-confirm-label="<?= e(__('common.delete')) ?>">
            <?= csrf_field() ?>
            <button class="btn btn--danger btn--block" type="submit"><?= icon('trash-2', 'icon--sm') ?><?= e(__('common.delete')) ?></button>
        </form>
    </div>
</div>
