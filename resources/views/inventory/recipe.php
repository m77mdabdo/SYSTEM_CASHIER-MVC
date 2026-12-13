<?php
/** @var string $name */
/** @var string $base */
/** @var bool $forModifier */
/** @var array{0: string, 1: string} $back */
/** @var list<array{ingredient_id: int, name: string, unit: string, qty_milli: int}> $lines */
/** @var list<\App\Modules\Inventory\Domain\Ingredient> $ingredients */
use App\Modules\Inventory\Domain\Quantity;

$this->extend('layouts/app');
$title = __($forModifier ? 'inventory.modifier_recipe_title' : 'inventory.recipe_title', ['name' => $name]);
?>
<?php $this->section('title') ?><?= e($title) ?><?php $this->end() ?>
<?= $this->partial('partials/page_head', [
    'title' => $title,
    'subtitle' => __($forModifier ? 'inventory.modifier_recipe_subtitle' : 'inventory.recipe_subtitle'),
    'actions' => '<a class="btn" href="' . e(url($back[0])) . '">' . e(__($back[1])) . '</a>',
]) ?>
<div class="grid-3">
    <section class="card">
        <?php if ($lines === []): ?>
            <div class="empty"><?= icon('package') ?><p><?= e(__($forModifier ? 'inventory.modifier_recipe_empty' : 'inventory.recipe_empty')) ?></p></div>
        <?php else: ?>
            <table class="table">
                <thead><tr><th><?= e(__('inventory.ingredient')) ?></th><th class="num"><?= e(__('inventory.per_portion')) ?></th><th class="actions"><span class="visually-hidden"><?= e(__('common.actions')) ?></span></th></tr></thead>
                <tbody>
                <?php foreach ($lines as $line): ?>
                    <tr>
                        <td class="cell-title"><?= e($line['name']) ?></td>
                        <td class="num"><bdi dir="ltr"><?= e(($forModifier && $line['qty_milli'] > 0 ? '+' : '') . Quantity::format($line['qty_milli'])) ?></bdi> <?= e(__('inventory.unit_' . $line['unit'])) ?></td>
                        <td class="actions">
                            <form method="post" action="<?= e(url($base . '/lines/' . $line['ingredient_id'] . '/delete')) ?>">
                                <?= csrf_field() ?>
                                <button class="btn btn--sm btn--danger btn--icon" type="submit" aria-label="<?= e(__('common.delete')) ?>"><?= icon('trash-2', 'icon--sm') ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        <?php endif ?>
    </section>
    <form class="card" method="post" action="<?= e(url($base)) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="card__head"><h2><?= e(__('inventory.recipe_add')) ?></h2></div>
        <div class="card__body form">
            <?php if ($ingredients === []): ?>
                <p class="muted"><?= e(__('inventory.no_ingredients')) ?> <a class="link" href="<?= e(url('/inventory')) ?>"><?= e(__('inventory.title')) ?></a></p>
            <?php else: ?>
                <?php $options = []; foreach ($ingredients as $ingredient) { $options[(string) $ingredient->id] = $ingredient->name . ' (' . __('inventory.unit_' . $ingredient->unit) . ')'; } ?>
                <?= $this->partial('partials/field', ['name' => 'ingredient_id', 'label' => __('inventory.ingredient'), 'type' => 'select', 'options' => $options]) ?>
                <?= $this->partial('partials/field', ['name' => 'quantity', 'label' => __('inventory.per_portion'), 'attrs' => 'required inputmode="decimal" dir="ltr"', 'hint' => $forModifier ? __('inventory.modifier_qty_hint') : null]) ?>
                <button class="btn btn--primary btn--block" type="submit"><?= e(__('common.save')) ?></button>
            <?php endif ?>
        </div>
    </form>
</div>
