<?php /** @var int|null $diff */ ?>
<?php if ($diff === null): ?>
    <span class="muted">—</span>
<?php elseif ($diff === 0): ?>
    <span class="badge badge--ok"><?= e(__('shifts.balanced')) ?></span>
<?php else: ?>
    <span class="badge <?= $diff > 0 ? 'badge--warn' : 'badge--danger' ?>"><bdi dir="ltr"><?= $diff > 0 ? '+' : '−' ?><?= e(money(abs($diff), false)) ?></bdi> <?= e(__($diff > 0 ? 'shifts.over' : 'shifts.short')) ?></span>
<?php endif ?>
