<?php
/** @var list<\App\Modules\Inventory\Domain\Ingredient> $ingredients */
use App\Modules\Inventory\Domain\Ingredient;
use App\Modules\Inventory\Domain\Quantity;

$this->extend('layouts/app');
?>
<?php $this->section('title') ?><?= e(__('inventory.title')) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', ['title' => __('inventory.title'), 'subtitle' => __('inventory.subtitle')]) ?>
<?php if ($ingredients !== []): ?>
    <div class="stats">
        <div class="stat"><p class="stat__label"><?= e(__('inventory.value')) ?></p><p class="stat__value"><?= e(money($value)) ?></p></div>
        <div class="stat"><p class="stat__label"><?= e(__('inventory.low_count')) ?></p><p class="stat__value"><?= e(number_format($lowCount)) ?></p></div>
    </div>
<?php endif ?>
<div class="grid-3">
    <section class="card">
        <?php if ($ingredients === []): ?>
            <div class="empty"><?= icon('package') ?><h3><?= e(__('inventory.empty')) ?></h3><p><?= e(__('inventory.empty_hint')) ?></p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr>
                        <th><?= e(__('inventory.ingredient')) ?></th>
                        <th class="num"><?= e(__('inventory.on_hand')) ?></th>
                        <th class="num"><?= e(__('inventory.low')) ?></th>
                        <th class="actions"><span class="visually-hidden"><?= e(__('common.actions')) ?></span></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($ingredients as $ingredient): ?>
                        <tr class="<?= $ingredient->isActive ? '' : 'is-muted' ?>">
                            <td>
                                <a class="cell-title link" href="<?= e(url('/inventory/' . $ingredient->id)) ?>"><?= e($ingredient->name) ?></a>
                                <?php if (! $ingredient->isActive): ?> <span class="badge"><?= e(__('inventory.inactive')) ?></span>
                                <?php elseif ($ingredient->stockMilli < 0): ?> <span class="badge badge--danger"><?= e(__('inventory.short_badge')) ?></span>
                                <?php elseif ($ingredient->isLow()): ?> <span class="badge badge--warn"><?= e(__('inventory.low_badge')) ?></span><?php endif ?>
                            </td>
                            <td class="num cell-title"><bdi dir="ltr"><?= e(Quantity::format($ingredient->stockMilli)) ?></bdi> <?= e(__('inventory.unit_' . $ingredient->unit)) ?></td>
                            <td class="num muted"><?= $ingredient->lowMilli > 0 ? e(Quantity::format($ingredient->lowMilli)) . ' ' . e(__('inventory.unit_' . $ingredient->unit)) : '—' ?></td>
                            <td class="actions"><a class="btn btn--sm" href="<?= e(url('/inventory/' . $ingredient->id)) ?>"><?= e(__('inventory.show')) ?></a></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>
    </section>
    <form class="card" method="post" action="<?= e(url('/inventory')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="card__head"><h2><?= e(__('inventory.add')) ?></h2></div>
        <div class="card__body form">
            <?= $this->partial('partials/field', ['name' => 'name', 'label' => __('attributes.name'), 'attrs' => 'required maxlength="120"']) ?>
            <?= $this->partial('partials/field', ['name' => 'unit', 'label' => __('inventory.unit'), 'type' => 'select', 'options' => array_combine(Ingredient::UNITS, array_map(static fn (string $u): string => __('inventory.unit_name_' . $u), Ingredient::UNITS))]) ?>
            <?= $this->partial('partials/field', ['name' => 'low', 'label' => __('inventory.low'), 'attrs' => 'inputmode="decimal" dir="ltr"', 'hint' => __('inventory.low_hint')]) ?>
            <?= $this->partial('partials/field', ['name' => 'cost', 'label' => __('inventory.cost'), 'attrs' => 'inputmode="decimal" dir="ltr"', 'hint' => __('inventory.cost_hint')]) ?>
            <button class="btn btn--primary btn--block" type="submit"><?= e(__('common.add')) ?></button>
        </div>
    </form>
</div>
