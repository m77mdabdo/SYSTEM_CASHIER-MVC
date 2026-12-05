<?php /** @var array{percent: ?float, direction: string} $change */ ?>
<?php if ($change['percent'] !== null): ?>
    <span class="delta delta--<?= e($change['direction']) ?>">
        <?= $change['direction'] === 'up' ? '▲' : ($change['direction'] === 'down' ? '▼' : '•') ?>
        <span class="num"><?= e(abs($change['percent'])) ?>%</span>
    </span> <?= e($label) ?>
<?php endif ?>
